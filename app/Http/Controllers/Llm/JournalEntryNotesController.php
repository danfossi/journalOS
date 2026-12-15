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
use App\Models\JournalEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JournalEntryNotesController extends Controller
{
    public function update(Request $request, string $accessKey, string $year, string $month, string $day): Response|JsonResponse
    {
        $this->ensureValidDate($year, $month, $day);

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $contentType = mb_strtolower((string) $request->header('Content-Type', ''));
        $isPlainBody = str_starts_with($contentType, 'text/plain') || str_starts_with($contentType, 'text/markdown');

        if ($isPlainBody) {
            $notes = $request->getContent();
            $append = $request->boolean('append') || $request->boolean('append_notes');
        } else {
            $validated = $request->validate([
                'notes' => ['required', 'string', 'max:100000'],
                'append' => ['sometimes', 'boolean'],
                'append_notes' => ['sometimes', 'boolean'],
            ]);

            $notes = $validated['notes'];
            $append = (bool) ($validated['append_notes'] ?? $validated['append'] ?? false);
        }

        $entry = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            notes: $notes,
            appendNotes: $append,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return $this->respond($request, $journal, $entry, (int) $year, (int) $month, (int) $day);
    }

    public function destroy(Request $request, string $accessKey, string $year, string $month, string $day): Response|JsonResponse
    {
        $this->ensureValidDate($year, $month, $day);

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $entry = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            resetNotes: true,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: (int) $year,
            month: (int) $month,
            day: (int) $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return $this->respond($request, $journal, $entry, (int) $year, (int) $month, (int) $day);
    }

    private function respond(
        Request $request,
        Journal $journal,
        JournalEntry $entry,
        int $year,
        int $month,
        int $day,
    ): Response|JsonResponse {
        $markdown = new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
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
