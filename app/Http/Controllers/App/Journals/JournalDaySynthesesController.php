<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalDaySynthesis;
use App\Services\MobileAgent\DailyLifeSynthesizer;
use App\Services\MobileAgent\EvidenceNoiseFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalDaySynthesesController extends Controller
{
    public function index(Request $request, DailyLifeSynthesizer $synthesizer): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $pendingReviews = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->where('status', JournalDaySynthesis::STATUS_PENDING_REVIEW)
            ->orderByDesc('synthesis_date')
            ->get();

        $recentHistory = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->whereIn('status', [
                JournalDaySynthesis::STATUS_APPROVED,
                JournalDaySynthesis::STATUS_AUTO_APPLIED,
                JournalDaySynthesis::STATUS_REJECTED,
            ])
            ->orderByDesc('synthesis_date')
            ->limit(25)
            ->get();

        $pendingRawDates = $synthesizer->pendingDates($journal, 30);

        return view('app.journal.syntheses.index', [
            'journal' => $journal,
            'pendingReviews' => $pendingReviews,
            'recentHistory' => $recentHistory,
            'pendingRawDates' => $pendingRawDates,
        ]);
    }

    public function generate(Request $request, DailyLifeSynthesizer $synthesizer): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'batch_pending' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('batch_pending')) {
            $dates = array_slice($synthesizer->pendingDates($journal, 15), 0, 10);
            foreach ($dates as $row) {
                $synthesizer->synthesizeDate($journal, $row['date'], userId: $request->user()?->id);
            }

            return back()->with('status', __('Generated AI daily synthesis for :count pending day(s).', ['count' => count($dates)]));
        }

        if (!is_string($validated['date'] ?? null) || $validated['date'] === '') {
            $request->validate([
                'date' => ['required', 'date_format:Y-m-d'],
            ]);
        }

        $synthesizer->synthesizeDate($journal, (string) $validated['date'], userId: $request->user()?->id);

        return back()->with('status', __('AI daily synthesis generated.'));
    }

    public function approve(Request $request, string $slug, int $synthesis, DailyLifeSynthesizer $synthesizer): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($synthesis);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:50000'],
        ]);

        $synthesizer->applySynthesis($record, [
            'notes' => $validated['notes'] ?? $record->proposed_notes,
        ]);

        return back()->with('status', __('Synthesis approved and applied to journal entry.'));
    }

    public function reject(Request $request, string $slug, int $synthesis, DailyLifeSynthesizer $synthesizer): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($synthesis);

        $synthesizer->rejectSynthesis($record);

        return back()->with('status', __('Synthesis draft discarded.'));
    }

    public function updateMode(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'mobile_synthesis_mode' => ['required', 'string', 'in:review_required,auto_apply'],
        ]);

        $journal->update([
            'mobile_synthesis_mode' => $validated['mobile_synthesis_mode'],
        ]);

        return back()->with('status', __('Mobile AI synthesis mode updated.'));
    }

    public function purgeNoise(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $res = EvidenceNoiseFilter::purgeExistingNoise($journal);

        return back()->with('status', __('Purged :ev noisy records and :pe bogus phone contacts.', [
            'ev' => $res['purged_evidence'],
            'pe' => $res['purged_people'],
        ]));
    }
}
