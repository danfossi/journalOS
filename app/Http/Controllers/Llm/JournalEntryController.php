<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\GetJournalEntryMarkdownForLLM;
use App\Actions\LogJournalLlmAccess;
use App\Actions\UpdateJournalEntryForLLM;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\Journal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class JournalEntryController extends Controller
{
    public function show(Request $request, string $accessKey, string $year, string $month, string $day): Response
    {
        $this->ensureValidDate($year, $month, $day);

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            action: LlmAccessAction::READ,
        )->execute();

        try {
            $markdown = new GetJournalEntryMarkdownForLLM(
                journal: $journal,
                year: (int) $year,
                month: (int) $month,
                day: (int) $day,
            )->execute();
        } catch (ValidationException|ModelNotFoundException) {
            abort(404);
        }

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
        ]);
    }

    public function update(Request $request, string $accessKey, string $year, string $month, string $day): Response|JsonResponse
    {
        $this->ensureValidDate($year, $month, $day);

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $contentType = mb_strtolower((string) $request->header('Content-Type', ''));
        $isPlainBody = str_starts_with($contentType, 'text/plain') || str_starts_with($contentType, 'text/markdown');

        if ($isPlainBody) {
            $entry = new UpdateJournalEntryForLLM(
                journal: $journal,
                year: (int) $year,
                month: (int) $month,
                day: (int) $day,
                notes: $request->getContent(),
                appendNotes: $request->boolean('append') || $request->boolean('append_notes'),
            )->execute();
        } else {
            $validated = $request->validate([
                'notes' => ['nullable', 'string', 'max:100000'],
                'append_notes' => ['sometimes', 'boolean'],
                'append' => ['sometimes', 'boolean'],
                'reset_notes' => ['sometimes', 'boolean'],
                'modules' => ['sometimes', 'array'],
                'reset_modules' => ['sometimes', 'array'],
                'add_books' => ['sometimes', 'array'],
                'remove_books' => ['sometimes', 'array'],
                'provenance' => ['sometimes', 'nullable', 'array'],
                'assertions' => ['sometimes', 'array'],
                'events' => ['sometimes', 'array'],
            ]);

            $entry = new UpdateJournalEntryForLLM(
                journal: $journal,
                year: (int) $year,
                month: (int) $month,
                day: (int) $day,
                notes: array_key_exists('notes', $validated) ? $validated['notes'] : null,
                appendNotes: (bool) ($validated['append_notes'] ?? $validated['append'] ?? false),
                resetNotes: (bool) ($validated['reset_notes'] ?? false),
                modules: $validated['modules'] ?? [],
                resetModules: $validated['reset_modules'] ?? [],
                addBooks: $validated['add_books'] ?? [],
                removeBooks: $validated['remove_books'] ?? [],
                provenance: $validated['provenance'] ?? null,
                assertions: $validated['assertions'] ?? [],
                events: $validated['events'] ?? [],
            )->execute();
        }

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        $markdown = new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
        )->execute();

        $accept = mb_strtolower((string) $request->header('Accept', ''));
        if (str_contains($accept, 'text/markdown') && !str_contains($accept, 'application/json')) {
            return response($markdown, 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
            ]);
        }

        return response()->json([
            'data' => new JournalEntryResource($entry),
            'markdown' => $markdown,
        ], 200);
    }

    private function ensureValidDate(string $year, string $month, string $day): void
    {
        if (
            $year === ''
            || !ctype_digit($year)
            || $month === ''
            || !ctype_digit($month)
            || $day === ''
            || !ctype_digit($day)
        ) {
            abort(404);
        }

        if (!checkdate((int) $month, (int) $day, (int) $year)) {
            abort(404);
        }
    }
}
