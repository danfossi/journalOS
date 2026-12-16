<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\GetJournalAnalytics;
use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JournalStatsController extends Controller
{
    public function show(Request $request): Response|JsonResponse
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

        $from = is_string($request->input('from')) && mb_trim($request->input('from')) !== ''
            ? $request->input('from')
            : null;
        $to = is_string($request->input('to')) && mb_trim($request->input('to')) !== ''
            ? $request->input('to')
            : null;

        $defaultRange = ($from !== null || $to !== null) ? 'custom' : 'all';
        $range = is_string($request->input('range')) && mb_trim($request->input('range')) !== ''
            ? $request->input('range')
            : $defaultRange;

        $year = $request->filled('year') && is_numeric($request->input('year'))
            ? (int) $request->input('year')
            : null;

        $month = $request->filled('month') && is_numeric($request->input('month'))
            ? (int) $request->input('month')
            : null;

        $stats = new GetJournalAnalytics(
            journal: $journal,
            range: $range,
            date: is_string($request->input('date')) ? $request->input('date') : null,
            year: $year,
            month: $month,
            from: $from,
            to: $to,
        )->execute();

        $wantsMarkdown = $request->input('format') === 'markdown'
            || str_contains((string) $request->header('Accept', ''), 'text/markdown');

        if ($wantsMarkdown) {
            return response(GetJournalAnalytics::toMarkdown($journal, $stats), 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
            ]);
        }

        // Omit raw SVG polyline paths & 365-day heatmap grid from JSON API payload to keep LLM JSON compact
        $apiPayload = [
            'period' => $stats['period'],
            'summary' => $stats['summary'],
            'previous_period' => $stats['previous_period'],
            'day_detail' => $stats['day_detail'],
            'monthly_trends' => $stats['trends']['monthly'],
            'distributions' => $stats['distributions'],
            'streaks' => $stats['streaks'],
            'multi_year' => $stats['multi_year'],
            'correlations' => $stats['correlations'],
        ];

        return response()->json($apiPayload, 200);
    }
}
