<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\Intelligence\AnswerLifeIntelligenceQuery;
use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JournalIntelligenceQueryController extends Controller
{
    public function query(Request $request): Response|JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'format' => ['nullable', 'string', 'in:json,markdown'],
        ]);

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        $answer = new AnswerLifeIntelligenceQuery(
            journal: $journal,
            question: $validated['question'],
            from: $validated['from'] ?? null,
            to: $validated['to'] ?? null,
        )->execute();

        $wantsMarkdown = ($validated['format'] ?? null) === 'markdown'
            || str_contains((string) $request->header('Accept', ''), 'text/markdown');

        if ($wantsMarkdown) {
            return response(AnswerLifeIntelligenceQuery::toMarkdown($journal, $answer), 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
            ]);
        }

        return response()->json($answer, 200);
    }
}
