<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\GetJournalAnalytics;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalAnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $range = is_string($request->input('range')) && in_array($request->input('range'), GetJournalAnalytics::RANGES, true)
            ? $request->input('range')
            : 'year';

        $year = $request->filled('year') && is_numeric($request->input('year'))
            ? (int) $request->input('year')
            : null;

        $month = $request->filled('month') && is_numeric($request->input('month'))
            ? (int) $request->input('month')
            : null;

        $analytics = new GetJournalAnalytics(
            journal: $journal,
            range: $range,
            date: is_string($request->input('date')) ? $request->input('date') : null,
            year: $year,
            month: $month,
            from: is_string($request->input('from')) ? $request->input('from') : null,
            to: is_string($request->input('to')) ? $request->input('to') : null,
        )->execute();

        return view('app.journal.analytics.index', [
            'journal' => $journal,
            'analytics' => $analytics,
        ]);
    }
}
