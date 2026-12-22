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

        $pendingRawDates = $synthesizer->pendingDates($journal, 120);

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
            $batchLimit = $journal->local_llm_enabled ? 20 : 120;
            $dates = $synthesizer->pendingDates($journal, $batchLimit);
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

    public function approveAll(Request $request, DailyLifeSynthesizer $synthesizer): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $todayStr = now()->toDateString();

        // Discard any stray future-dated pending drafts instead of creating future journal entries
        JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->where('status', JournalDaySynthesis::STATUS_PENDING_REVIEW)
            ->whereDate('synthesis_date', '>', $todayStr)
            ->update([
                'status' => JournalDaySynthesis::STATUS_REJECTED,
                'reviewed_at' => now(),
            ]);

        $drafts = JournalDaySynthesis::query()
            ->with('journal')
            ->where('journal_id', $journal->id)
            ->where('status', JournalDaySynthesis::STATUS_PENDING_REVIEW)
            ->whereDate('synthesis_date', '<=', $todayStr)
            ->orderByDesc('synthesis_date')
            ->get();

        $count = 0;
        foreach ($drafts as $draft) {
            $synthesizer->applySynthesis($draft, allowReplaceMachineNotes: true);
            $count++;
        }

        return back()->with('status', __('Approved and applied :count synthesis draft(s).', ['count' => $count]));
    }

    public function resynthesizeAll(Request $request, DailyLifeSynthesizer $synthesizer): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $todayStr = now()->toDateString();

        $dates = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->where('source_engine', 'rule_assisted_fallback')
            ->whereDate('synthesis_date', '<=', $todayStr)
            ->orderByDesc('synthesis_date')
            ->limit(60)
            ->pluck('synthesis_date')
            ->map(static fn($d): string => $d->toDateString())
            ->unique()
            ->values()
            ->all();

        foreach ($dates as $dateStr) {
            $draft = $synthesizer->synthesizeDate($journal, $dateStr, forceAutoApply: true, userId: $request->user()?->id);
            $synthesizer->applySynthesis($draft, isAutoApply: false, allowReplaceMachineNotes: true);
        }

        return back()->with('status', __('Re-enriched :count previously basic day(s) with cross-source intelligence.', ['count' => count($dates)]));
    }

    public function approve(Request $request, string $slug, int $synthesis, DailyLifeSynthesizer $synthesizer): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalDaySynthesis::query()
            ->with('journal')
            ->where('journal_id', $journal->id)
            ->findOrFail($synthesis);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:50000'],
        ]);

        $synthesizer->applySynthesis($record, [
            'notes' => $validated['notes'] ?? $record->proposed_notes,
        ], allowReplaceMachineNotes: true);

        return back()->with('status', __('Synthesis approved and applied to journal entry.'));
    }

    public function reject(Request $request, string $slug, int $synthesis, DailyLifeSynthesizer $synthesizer): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalDaySynthesis::query()
            ->with('journal')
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
