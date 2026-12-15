<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\GetJournalEntriesMarkdownForLLM;
use App\Actions\GetJournalEntryMarkdownForLLM;
use App\Actions\LogJournalLlmAccess;
use App\Actions\UpdateJournalEntryForLLM;
use App\Enums\LlmAccessAction;
use App\Helpers\LlmModuleSchema;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use stdClass;

final class McpController extends Controller
{
    private const array SUPPORTED_PROTOCOL_VERSIONS = [
        '2025-11-25',
        '2025-06-18',
        '2025-03-26',
        '2024-11-05',
    ];

    private const string DEFAULT_PROTOCOL_VERSION = '2025-06-18';

    private const array WRITE_TOOLS = [
        'update_entry',
        'update_notes',
        'reset_notes',
        'update_module',
        'reset_module',
        'manage_reading_books',
    ];

    private const array ALL_TOOLS = [
        'get_journal_schema',
        'get_entry',
        'get_entries',
        'update_entry',
        'update_notes',
        'reset_notes',
        'update_module',
        'reset_module',
        'manage_reading_books',
    ];

    public function handle(Request $request): Response|JsonResponse
    {
        if ($request->isMethod('GET')) {
            return response('', 405, [
                'Allow' => 'POST, DELETE',
            ]);
        }

        if ($request->isMethod('DELETE')) {
            return response('', 204);
        }

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $rawContent = $request->getContent();
        $payload = json_decode($rawContent, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload) || array_is_list($payload)) {
            return $this->jsonRpcError(null, -32700, 'Parse error', 400);
        }

        if (($payload['jsonrpc'] ?? null) !== '2.0' || !is_string($payload['method'] ?? null)) {
            return $this->jsonRpcError($payload['id'] ?? null, -32600, 'Invalid Request', 400);
        }

        $method = $payload['method'];
        $params = $payload['params'] ?? [];
        $hasId = array_key_exists('id', $payload);
        $id = $payload['id'] ?? null;

        if (!$hasId || str_starts_with($method, 'notifications/')) {
            return response('', 202, [
                'MCP-Protocol-Version' => $this->resolveProtocolVersion($request, is_array($params) ? $params : []),
            ]);
        }

        if (!is_array($params)) {
            return $this->jsonRpcError($id, -32602, 'Invalid params', 200);
        }

        $protocolVersion = $this->resolveProtocolVersion($request, $params);

        return match ($method) {
            'initialize' => $this->handleInitialize($journal, $id, $protocolVersion),
            'ping' => $this->jsonRpcResult($id, new stdClass(), $protocolVersion),
            'tools/list' => $this->jsonRpcResult($id, [
                'tools' => $this->toolsForJournal($journal),
            ], $protocolVersion),
            'tools/call' => $this->handleToolCall($request, $journal, $id, $params, $protocolVersion),
            default => $this->jsonRpcError($id, -32601, sprintf('Method not found: %s', $method), 200, $protocolVersion),
        };
    }

    private function handleInitialize(Journal $journal, mixed $id, string $protocolVersion): JsonResponse
    {
        $mode = $journal->llmAccessMode()->value;
        $instructions = sprintf(
            'JournalOS MCP server for journal "%s" (access mode: %s). Call get_journal_schema to inspect active modules and allowed values.',
            $journal->name,
            $mode,
        );

        return $this->jsonRpcResult($id, [
            'protocolVersion' => $protocolVersion,
            'capabilities' => [
                'tools' => [
                    'listChanged' => false,
                ],
            ],
            'serverInfo' => [
                'name' => 'JournalOS',
                'version' => '0.6.0',
            ],
            'instructions' => $instructions,
        ], $protocolVersion);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function handleToolCall(
        Request $request,
        Journal $journal,
        mixed $id,
        array $params,
        string $protocolVersion,
    ): JsonResponse {
        $toolName = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];

        if (!is_string($toolName) || !is_array($arguments)) {
            return $this->jsonRpcError($id, -32602, 'Invalid params: expected tool name and arguments object.', 200, $protocolVersion);
        }

        if (!in_array($toolName, self::ALL_TOOLS, true)) {
            return $this->jsonRpcError($id, -32602, sprintf('Unknown tool: %s', $toolName), 200, $protocolVersion);
        }

        if (in_array($toolName, self::WRITE_TOOLS, true) && !$journal->canLlmWrite()) {
            return $this->toolError($id, 'LLM write access is not enabled for this journal.', $protocolVersion);
        }

        try {
            $text = match ($toolName) {
                'get_journal_schema' => $this->callGetJournalSchema($request, $journal),
                'get_entry' => $this->callGetEntry($request, $journal, $arguments),
                'get_entries' => $this->callGetEntries($request, $journal, $arguments),
                'update_entry' => $this->callUpdateEntry($request, $journal, $arguments),
                'update_notes' => $this->callUpdateNotes($request, $journal, $arguments),
                'reset_notes' => $this->callResetNotes($request, $journal, $arguments),
                'update_module' => $this->callUpdateModule($request, $journal, $arguments),
                'reset_module' => $this->callResetModule($request, $journal, $arguments),
                'manage_reading_books' => $this->callManageReadingBooks($request, $journal, $arguments),
            };
        } catch (ValidationException $e) {
            return $this->toolError($id, $this->formatValidationErrors($e), $protocolVersion);
        } catch (AuthorizationException $e) {
            return $this->toolError($id, $e->getMessage(), $protocolVersion);
        } catch (ModelNotFoundException) {
            return $this->toolError($id, 'No journal entry found for the requested date.', $protocolVersion);
        }

        return $this->jsonRpcResult($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $text,
                ],
            ],
            'isError' => false,
        ], $protocolVersion);
    }

    private function callGetJournalSchema(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_journal_schema',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        return LlmModuleSchema::toMarkdown($journal, url('/'));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetEntry(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!checkdate($month, $day, $year)) {
            throw ValidationException::withMessages(['date' => 'Date is invalid.']);
        }

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_entry',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::READ,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetEntries(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->optionalInt($arguments, 'month');

        if (!checkdate($month ?? 1, 1, $year)) {
            throw ValidationException::withMessages(['date' => 'Date is invalid.']);
        }

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_entries',
            year: $year,
            month: $month,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        return new GetJournalEntriesMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdateEntry(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        $notes = null;
        if (array_key_exists('notes', $arguments) && $arguments['notes'] !== null) {
            if (!is_string($arguments['notes'])) {
                throw ValidationException::withMessages(['notes' => 'Notes must be a string.']);
            }
            $notes = $arguments['notes'];
        }

        $modules = $arguments['modules'] ?? [];
        if (!is_array($modules)) {
            throw ValidationException::withMessages(['modules' => 'Modules must be an object.']);
        }

        $resetModules = $arguments['reset_modules'] ?? [];
        if (!is_array($resetModules)) {
            throw ValidationException::withMessages(['reset_modules' => 'reset_modules must be an array.']);
        }

        $addBooks = $arguments['add_books'] ?? [];
        if (!is_array($addBooks)) {
            throw ValidationException::withMessages(['add_books' => 'add_books must be an array.']);
        }

        $removeBooks = $arguments['remove_books'] ?? [];
        if (!is_array($removeBooks)) {
            throw ValidationException::withMessages(['remove_books' => 'remove_books must be an array.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            notes: $notes,
            appendNotes: (bool) ($arguments['append_notes'] ?? false),
            resetNotes: (bool) ($arguments['reset_notes'] ?? false),
            modules: $modules,
            resetModules: $resetModules,
            addBooks: $addBooks,
            removeBooks: $removeBooks,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:update_entry',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdateNotes(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!isset($arguments['notes']) || !is_string($arguments['notes'])) {
            throw ValidationException::withMessages(['notes' => 'Notes is required and must be a string.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            notes: $arguments['notes'],
            appendNotes: (bool) ($arguments['append'] ?? false),
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:update_notes',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callResetNotes(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            resetNotes: true,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:reset_notes',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdateModule(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!isset($arguments['module']) || !is_string($arguments['module'])) {
            throw ValidationException::withMessages(['module' => 'Module key is required and must be a string.']);
        }

        if (!isset($arguments['data']) || !is_array($arguments['data'])) {
            throw ValidationException::withMessages(['data' => 'Module data object is required.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            modules: [
                $arguments['module'] => $arguments['data'],
            ],
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:update_module:' . LlmModuleSchema::normalizeModuleKey($arguments['module']),
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callResetModule(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!isset($arguments['module']) || !is_string($arguments['module'])) {
            throw ValidationException::withMessages(['module' => 'Module key is required and must be a string.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            resetModules: [$arguments['module']],
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:reset_module:' . LlmModuleSchema::normalizeModuleKey($arguments['module']),
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callManageReadingBooks(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        $addBooks = $arguments['add_books'] ?? [];
        if (!is_array($addBooks)) {
            throw ValidationException::withMessages(['add_books' => 'add_books must be an array.']);
        }

        $removeBooks = $arguments['remove_books'] ?? [];
        if (!is_array($removeBooks)) {
            throw ValidationException::withMessages(['remove_books' => 'remove_books must be an array.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            addBooks: $addBooks,
            removeBooks: $removeBooks,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:manage_reading_books',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function toolsForJournal(Journal $journal): array
    {
        $dateProperties = [
            'year' => [
                'type' => 'integer',
                'description' => '4-digit year (e.g. 2026).',
            ],
            'month' => [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 12,
                'description' => 'Month number (1-12).',
            ],
            'day' => [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 31,
                'description' => 'Day of month (1-31).',
            ],
        ];

        $tools = [
            [
                'name' => 'get_journal_schema',
                'description' => 'Return journal metadata, access mode, active layout modules, and all module fields and allowed values.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'get_entry',
                'description' => 'Read a single journal entry for a specific date as Markdown.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => $dateProperties,
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'get_entries',
                'description' => 'Read all journal entries for a given year or specific year and month as Markdown.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'year' => $dateProperties['year'],
                        'month' => $dateProperties['month'],
                    ],
                    'required' => ['year'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
        ];

        if (!$journal->canLlmWrite()) {
            return $tools;
        }

        $moduleKeys = LlmModuleSchema::moduleKeys();

        array_push(
            $tools,
            [
                'name' => 'update_entry',
                'description' => 'Create or update a journal entry for a specific date, including notes, any module fields, resets, and reading books.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'notes' => [
                            'type' => 'string',
                            'maxLength' => 100000,
                            'description' => 'Entry notes text or Markdown.',
                        ],
                        'append_notes' => [
                            'type' => 'boolean',
                            'description' => 'If true, append notes to existing notes instead of replacing them.',
                        ],
                        'reset_notes' => [
                            'type' => 'boolean',
                            'description' => 'If true, clear existing notes.',
                        ],
                        'modules' => LlmModuleSchema::jsonSchemaForModulesObject(),
                        'reset_modules' => [
                            'type' => 'array',
                            'description' => 'List of module keys to clear on this entry.',
                            'items' => [
                                'type' => 'string',
                                'enum' => $moduleKeys,
                            ],
                        ],
                        'add_books' => LlmModuleSchema::bookAddSchema(),
                        'remove_books' => LlmModuleSchema::bookRemoveSchema(),
                    ]),
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'update_notes',
                'description' => 'Write or append notes on a journal entry for a specific date.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'notes' => [
                            'type' => 'string',
                            'maxLength' => 100000,
                            'description' => 'Notes content (plain text or Markdown).',
                        ],
                        'append' => [
                            'type' => 'boolean',
                            'description' => 'If true, append to existing notes instead of replacing.',
                        ],
                    ]),
                    'required' => ['year', 'month', 'day', 'notes'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'reset_notes',
                'description' => 'Clear notes on a journal entry for a specific date.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => $dateProperties,
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => true,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'update_module',
                'description' => 'Update a single module (such as sleep, mood, work, meals, reading, etc.) on a journal entry.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'module' => [
                            'type' => 'string',
                            'enum' => $moduleKeys,
                            'description' => 'Module key to update.',
                        ],
                        'data' => [
                            'type' => 'object',
                            'description' => 'Key-value fields for the selected module. Call get_journal_schema to see exact allowed values.',
                        ],
                    ]),
                    'required' => ['year', 'month', 'day', 'module', 'data'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'reset_module',
                'description' => 'Clear all data for a single module on a journal entry.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'module' => [
                            'type' => 'string',
                            'enum' => $moduleKeys,
                            'description' => 'Module key to reset.',
                        ],
                    ]),
                    'required' => ['year', 'month', 'day', 'module'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => true,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'manage_reading_books',
                'description' => 'Add or remove books logged on a journal entry.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'add_books' => LlmModuleSchema::bookAddSchema(),
                        'remove_books' => LlmModuleSchema::bookRemoveSchema(),
                    ]),
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
        );

        return $tools;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function requireInt(array $arguments, string $key): int
    {
        $value = $arguments[$key] ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            return (int) $value;
        }

        throw ValidationException::withMessages([
            $key => sprintf('The %s field must be an integer.', $key),
        ]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function optionalInt(array $arguments, string $key): ?int
    {
        if (!array_key_exists($key, $arguments) || $arguments[$key] === null) {
            return null;
        }

        return $this->requireInt($arguments, $key);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveProtocolVersion(Request $request, array $params): string
    {
        $requested = $params['protocolVersion'] ?? $request->header('MCP-Protocol-Version');

        if (is_string($requested) && in_array($requested, self::SUPPORTED_PROTOCOL_VERSIONS, true)) {
            return $requested;
        }

        return self::DEFAULT_PROTOCOL_VERSION;
    }

    private function formatValidationErrors(ValidationException $exception): string
    {
        $lines = ['Validation failed:'];

        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $lines[] = sprintf('- %s: %s', $field, $message);
            }
        }

        return implode("\n", $lines);
    }

    private function jsonRpcResult(mixed $id, mixed $result, string $protocolVersion): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ], 200, [
            'MCP-Protocol-Version' => $protocolVersion,
        ]);
    }

    private function toolError(mixed $id, string $message, string $protocolVersion): JsonResponse
    {
        return $this->jsonRpcResult($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $message,
                ],
            ],
            'isError' => true,
        ], $protocolVersion);
    }

    private function jsonRpcError(
        mixed $id,
        int $code,
        string $message,
        int $status = 200,
        string $protocolVersion = self::DEFAULT_PROTOCOL_VERSION,
    ): JsonResponse {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status, [
            'MCP-Protocol-Version' => $protocolVersion,
        ]);
    }
}
