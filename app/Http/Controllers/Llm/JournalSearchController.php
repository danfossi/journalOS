<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\LogJournalLlmAccess;
use App\Actions\SearchJournalEntries;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JournalSearchController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        $result = new SearchJournalEntries(
            journal: $journal,
            query: $this->nullableString($request->input('q') ?? $request->input('query')),
            from: $this->nullableString($request->input('from')),
            to: $this->nullableString($request->input('to')),
            mood: $this->nullableString($request->input('mood')),
            energy: $this->nullableString($request->input('energy')),
            health: $this->nullableString($request->input('health')),
            dayType: $this->nullableString($request->input('day_type')),
            workMode: $this->nullableString($request->input('work_mode')),
            workLoad: $this->nullableString($request->input('work_load')),
            workProcrastinated: $this->nullableString($request->input('work_procrastinated')),
            physicalActivity: $this->nullableString($request->input('physical_activity')),
            sexualActivity: $this->nullableString($request->input('sexual_activity')),
            hobbies: $this->nullableString($request->input('hobbies')),
            weather: $this->nullableString($request->input('weather')),
            people: $this->parseListParam($request->input('people')),
            tags: $this->parseListParam($request->input('tags')),
            sort: $request->input('sort') === 'oldest' ? 'oldest' : 'newest',
            page: max(1, (int) $request->input('page', 1)),
            perPage: max(1, min(100, (int) $request->input('per_page', 25))),
        )->execute();

        $wantsMarkdown = $request->input('format') === 'markdown'
            || str_contains((string) $request->header('Accept', ''), 'text/markdown');

        if ($wantsMarkdown) {
            return response(SearchJournalEntries::toMarkdown($journal, $result), 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
            ]);
        }

        return response()->json($result, 200);
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = mb_trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @return array<int, string>
     */
    private function parseListParam(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(
                array_map(static fn(mixed $item): string => is_string($item) ? mb_trim($item) : '', $value),
                static fn(string $item): bool => $item !== '',
            ));
        }

        if (is_string($value) && mb_trim($value) !== '') {
            return array_values(array_filter(
                array_map(mb_trim(...), preg_split('/[,;\n]+/u', $value) ?: []),
                static fn(string $item): bool => $item !== '',
            ));
        }

        return [];
    }
}
