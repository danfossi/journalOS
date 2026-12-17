<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Journal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class BulkUpdateJournalEntriesForLLM
{
    public const int MAX_ENTRIES = 100;

    /**
     * @param  array<int, mixed>  $entries
     */
    public function __construct(
        private Journal $journal,
        private array $entries,
        private bool $atomic = false,
    ) {}

    /**
     * @return array{
     *   total: int,
     *   succeeded: int,
     *   failed: int,
     *   atomic: bool,
     *   results: array<int, array<string, mixed>>
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(): array
    {
        if (!$this->journal->canLlmWrite()) {
            throw new AuthorizationException('LLM write access is not enabled for this journal.');
        }

        if ($this->entries === []) {
            throw ValidationException::withMessages([
                'entries' => 'At least one entry is required.',
            ]);
        }

        if (count($this->entries) > self::MAX_ENTRIES) {
            throw ValidationException::withMessages([
                'entries' => sprintf('You may update at most %d entries per bulk request.', self::MAX_ENTRIES),
            ]);
        }

        if ($this->atomic) {
            return DB::transaction(fn(): array => $this->processEntries(throwOnError: true));
        }

        return $this->processEntries(throwOnError: false);
    }

    /**
     * @return array{
     *   total: int,
     *   succeeded: int,
     *   failed: int,
     *   atomic: bool,
     *   results: array<int, array<string, mixed>>
     * }
     */
    private function processEntries(bool $throwOnError): array
    {
        $results = [];
        $succeeded = 0;
        $failed = 0;

        foreach (array_values($this->entries) as $index => $rawItem) {
            if (!is_array($rawItem)) {
                $errorMsg = 'Each entry must be a JSON object.';
                if ($throwOnError) {
                    throw ValidationException::withMessages(["entries.{$index}" => [$errorMsg]]);
                }
                $failed++;
                $results[] = [
                    'index' => $index,
                    'date' => null,
                    'status' => 'error',
                    'code' => 422,
                    'error' => $errorMsg,
                ];
                continue;
            }

            $parsedDate = $this->parseItemDate($rawItem);
            if ($parsedDate === null) {
                $errorMsg = 'Each entry must include a valid date (YYYY-MM-DD) or integer year, month, and day.';
                if ($throwOnError) {
                    throw ValidationException::withMessages(["entries.{$index}.date" => [$errorMsg]]);
                }
                $failed++;
                $results[] = [
                    'index' => $index,
                    'date' => is_string($rawItem['date'] ?? null) ? $rawItem['date'] : null,
                    'status' => 'error',
                    'code' => 422,
                    'error' => $errorMsg,
                ];
                continue;
            }

            [$year, $month, $day] = $parsedDate;
            $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);

            try {
                new UpdateJournalEntryForLLM(
                    journal: $this->journal,
                    year: $year,
                    month: $month,
                    day: $day,
                    notes: is_string($rawItem['notes'] ?? null) ? $rawItem['notes'] : null,
                    appendNotes: (bool) ($rawItem['append_notes'] ?? $rawItem['append'] ?? false),
                    resetNotes: (bool) ($rawItem['reset_notes'] ?? false),
                    modules: is_array($rawItem['modules'] ?? null) ? $rawItem['modules'] : [],
                    resetModules: is_array($rawItem['reset_modules'] ?? null) ? $rawItem['reset_modules'] : [],
                    addBooks: is_array($rawItem['add_books'] ?? null) ? $rawItem['add_books'] : [],
                    removeBooks: is_array($rawItem['remove_books'] ?? null) ? $rawItem['remove_books'] : [],
                    provenance: is_array($rawItem['provenance'] ?? null) ? $rawItem['provenance'] : null,
                    assertions: is_array($rawItem['assertions'] ?? null) ? $rawItem['assertions'] : [],
                    events: is_array($rawItem['events'] ?? null) ? $rawItem['events'] : [],
                )->execute();

                $succeeded++;
                $results[] = [
                    'index' => $index,
                    'date' => $dateStr,
                    'status' => 'ok',
                    'code' => 200,
                ];
            } catch (ValidationException $e) {
                if ($throwOnError) {
                    $prefixed = [];
                    foreach ($e->errors() as $key => $messages) {
                        $prefixed["entries.{$index}.{$key}"] = $messages;
                    }
                    throw ValidationException::withMessages($prefixed);
                }
                $failed++;
                $results[] = [
                    'index' => $index,
                    'date' => $dateStr,
                    'status' => 'error',
                    'code' => 422,
                    'errors' => $e->errors(),
                ];
            } catch (AuthorizationException $e) {
                if ($throwOnError) {
                    throw $e;
                }
                $failed++;
                $results[] = [
                    'index' => $index,
                    'date' => $dateStr,
                    'status' => 'error',
                    'code' => 403,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'total' => count($this->entries),
            'succeeded' => $succeeded,
            'failed' => $failed,
            'atomic' => $this->atomic,
            'results' => $results,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{0: int, 1: int, 2: int}|null
     */
    private function parseItemDate(array $item): ?array
    {
        if (isset($item['date']) && is_string($item['date'])) {
            $clean = mb_trim($item['date']);
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $clean, $m) === 1) {
                $y = (int) $m[1];
                $mo = (int) $m[2];
                $d = (int) $m[3];
                if (checkdate($mo, $d, $y)) {
                    return [$y, $mo, $d];
                }
            }

            return null;
        }

        if (isset($item['year'], $item['month'], $item['day'])) {
            $y = filter_var($item['year'], FILTER_VALIDATE_INT);
            $mo = filter_var($item['month'], FILTER_VALIDATE_INT);
            $d = filter_var($item['day'], FILTER_VALIDATE_INT);

            if ($y !== false && $mo !== false && $d !== false && checkdate($mo, $d, $y)) {
                return [$y, $mo, $d];
            }
        }

        return null;
    }
}
