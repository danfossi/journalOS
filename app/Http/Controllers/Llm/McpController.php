<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\BulkUpdateJournalEntriesForLLM;
use App\Actions\GetJournalAnalytics;
use App\Actions\GetJournalEntriesMarkdownForLLM;
use App\Actions\GetJournalEntryMarkdownForLLM;
use App\Actions\LogJournalLlmAccess;
use App\Actions\SearchJournalEntries;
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
        'bulk_update_entries',
    ];

    private const array ALL_TOOLS = [
        'get_journal_schema',
        'get_entry',
        'get_entries',
        'search_entries',
        'get_stats',
        'update_entry',
        'update_notes',
        'reset_notes',
        'update_module',
        'reset_module',
        'manage_reading_books',
        'bulk_update_entries',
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
                'search_entries' => $this->callSearchEntries($request, $journal, $arguments),
                'get_stats' => $this->callGetStats($request, $journal, $arguments),
                'update_entry' => $this->callUpdateEntry($request, $journal, $arguments),
                'update_notes' => $this->callUpdateNotes($request, $journal, $arguments),
                'reset_notes' => $this->callResetNotes($request, $journal, $arguments),
                'update_module' => $this->callUpdateModule($request, $journal, $arguments),
                'reset_module' => $this->callResetModule($request, $journal, $arguments),
                'manage_reading_books' => $this->callManageReadingBooks($request, $journal, $arguments),
                'bulk_update_entries' => $this->callBulkUpdateEntries($request, $journal, $arguments),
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
    private function callSearchEntries(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:search_entries',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        $people = [];
        if (isset($arguments['people'])) {
            $people = is_array($arguments['people'])
                ? array_values(array_filter(array_map(static fn(mixed $v): string => is_string($v) ? $v : '', $arguments['people'])))
                : (is_string($arguments['people']) ? [$arguments['people']] : []);
        }

        $tags = [];
        if (isset($arguments['tags'])) {
            $tags = is_array($arguments['tags'])
                ? array_values(array_filter(array_map(static fn(mixed $v): string => is_string($v) ? $v : '', $arguments['tags'])))
                : (is_string($arguments['tags']) ? [$arguments['tags']] : []);
        }

        $result = new SearchJournalEntries(
            journal: $journal,
            query: is_string($arguments['query'] ?? ($arguments['q'] ?? null))
                ? (string) ($arguments['query'] ?? $arguments['q'])
                : null,
            from: is_string($arguments['from'] ?? null) ? $arguments['from'] : null,
            to: is_string($arguments['to'] ?? null) ? $arguments['to'] : null,
            mood: is_string($arguments['mood'] ?? null) ? $arguments['mood'] : null,
            energy: is_string($arguments['energy'] ?? null) ? $arguments['energy'] : null,
            health: is_string($arguments['health'] ?? null) ? $arguments['health'] : null,
            dayType: is_string($arguments['day_type'] ?? null) ? $arguments['day_type'] : null,
            workMode: is_string($arguments['work_mode'] ?? null) ? $arguments['work_mode'] : null,
            workLoad: is_string($arguments['work_load'] ?? null) ? $arguments['work_load'] : null,
            workProcrastinated: is_string($arguments['work_procrastinated'] ?? null) ? $arguments['work_procrastinated'] : null,
            physicalActivity: is_string($arguments['physical_activity'] ?? null) ? $arguments['physical_activity'] : null,
            sexualActivity: is_string($arguments['sexual_activity'] ?? null) ? $arguments['sexual_activity'] : null,
            hobbies: is_string($arguments['hobbies'] ?? null) ? $arguments['hobbies'] : null,
            weather: is_string($arguments['weather'] ?? null) ? $arguments['weather'] : null,
            people: $people,
            tags: $tags,
            sort: ($arguments['sort'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest',
            page: $this->optionalInt($arguments, 'page') ?? 1,
            perPage: $this->optionalInt($arguments, 'per_page') ?? 25,
        )->execute();

        return SearchJournalEntries::toMarkdown($journal, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetStats(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_stats',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        $from = is_string($arguments['from'] ?? null) ? $arguments['from'] : null;
        $to = is_string($arguments['to'] ?? null) ? $arguments['to'] : null;
        $defaultRange = ($from !== null || $to !== null) ? 'custom' : 'all';
        $range = is_string($arguments['range'] ?? null) ? $arguments['range'] : $defaultRange;

        $stats = new GetJournalAnalytics(
            journal: $journal,
            range: $range,
            date: is_string($arguments['date'] ?? null) ? $arguments['date'] : null,
            year: $this->optionalInt($arguments, 'year'),
            month: $this->optionalInt($arguments, 'month'),
            from: $from,
            to: $to,
        )->execute();

        return GetJournalAnalytics::toMarkdown($journal, $stats);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callBulkUpdateEntries(Request $request, Journal $journal, array $arguments): string
    {
        $entries = $arguments['entries'] ?? null;
        if (!is_array($entries)) {
            throw ValidationException::withMessages(['entries' => 'The entries field must be an array.']);
        }

        $result = new BulkUpdateJournalEntriesForLLM(
            journal: $journal,
            entries: $entries,
            atomic: (bool) ($arguments['atomic'] ?? false),
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:bulk_update_entries',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::WRITE,
        )->execute();

        return (string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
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
            [
                'name' => 'search_entries',
                'description' => 'Full-text search in notes and multi-criteria filtering across journal entries (date range, mood, energy, health, day_type, work, physical_activity, sexual_activity, hobbies, weather, people, tags).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Full-text search terms for entry notes.'],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Start date (YYYY-MM-DD).'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'End date (YYYY-MM-DD).'],
                        'mood' => ['type' => 'string', 'description' => 'Mood filter value.'],
                        'energy' => ['type' => 'string', 'description' => 'Energy filter value.'],
                        'health' => ['type' => 'string', 'description' => 'Health filter value.'],
                        'day_type' => ['type' => 'string', 'description' => 'Day type filter value.'],
                        'work_mode' => ['type' => 'string', 'description' => 'Work mode filter value.'],
                        'work_load' => ['type' => 'string', 'description' => 'Work load filter value.'],
                        'work_procrastinated' => ['type' => 'string', 'enum' => ['yes', 'no'], 'description' => 'Whether user procrastinated at work.'],
                        'physical_activity' => ['type' => 'string', 'description' => 'yes, no, or specific activity type (e.g. weights, running, motorsport).'],
                        'sexual_activity' => ['type' => 'string', 'description' => 'yes, no, or specific sexual activity type.'],
                        'hobbies' => ['type' => 'string', 'description' => 'yes, no, or specific hobby type (e.g. tech_homelab, concerts_live).'],
                        'weather' => ['type' => 'string', 'description' => 'Weather condition filter.'],
                        'people' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Filter by people names (matches entries containing all listed people).'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Filter by tags (matches entries containing all listed tags).'],
                        'sort' => ['type' => 'string', 'enum' => ['newest', 'oldest'], 'description' => 'Chronological sort order (default newest).'],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page number (default 1).'],
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Results per page (default 25, max 100).'],
                    ],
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
                'name' => 'get_stats',
                'description' => 'Compute multi-horizon analytics, averages, distributions, streaks, multi-year comparisons, and automatic correlations (mood/energy vs workouts, sleep, work, weather, social density, alcohol).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Optional start date (YYYY-MM-DD).'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Optional end date (YYYY-MM-DD).'],
                        'range' => ['type' => 'string', 'enum' => GetJournalAnalytics::RANGES, 'description' => 'Period horizon (day, week, month, year, all, custom).'],
                        'year' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 2100, 'description' => 'Optional year selector.'],
                        'month' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12, 'description' => 'Optional month selector (1-12).'],
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Optional anchor date for day/week range.'],
                    ],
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
            [
                'name' => 'bulk_update_entries',
                'description' => 'Batch create or update up to 100 journal entries in a single call.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'entries' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => BulkUpdateJournalEntriesForLLM::MAX_ENTRIES,
                            'description' => 'Array of entry payloads (each with date YYYY-MM-DD or year/month/day, plus notes/modules/reset_modules/add_books/remove_books).',
                            'items' => ['type' => 'object'],
                        ],
                        'atomic' => [
                            'type' => 'boolean',
                            'description' => 'If true, roll back the entire batch if any entry fails validation or authorization.',
                        ],
                    ],
                    'required' => ['entries'],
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
