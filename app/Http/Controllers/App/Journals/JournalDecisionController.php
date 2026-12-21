<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Decision;
use App\Models\Journal;
use App\Services\Intelligence\DecisionIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalDecisionController extends Controller
{
    public function index(Request $request, DecisionIntelligenceService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        return view('app.journal.decisions.index', [
            'journal' => $journal,
            'summary' => $service->retrospectiveSummary($journal),
            'domains' => Decision::DOMAINS,
            'alignments' => Decision::ALIGNMENTS,
        ]);
    }

    public function store(Request $request, DecisionIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'decided_at' => ['required', 'date'],
            'domain' => ['required', 'string', 'in:' . implode(',', Decision::DOMAINS)],
            'context' => ['nullable', 'string', 'max:5000'],
            'problem' => ['nullable', 'string', 'max:5000'],
            'alternatives_text' => ['nullable', 'string', 'max:3000'],
            'selected_option' => ['nullable', 'string', 'max:1000'],
            'reasoning' => ['nullable', 'string', 'max:5000'],
            'expected_outcomes' => ['nullable', 'string', 'max:5000'],
            'risks' => ['nullable', 'string', 'max:5000'],
            'related_people_text' => ['nullable', 'string', 'max:1000'],
            'related_project' => ['nullable', 'string', 'max:160'],
            'review_intervals_days' => ['nullable', 'array'],
            'review_intervals_days.*' => ['integer', 'min:1', 'max:3650'],
        ]);

        $decision = $service->createDecision($journal, $validated);

        return back()->with('status', __('Decision ":title" logged with automatic review checkpoints.', ['title' => $decision->title]));
    }

    public function review(Request $request, string $slug, int $decision, DecisionIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = Decision::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($decision);

        $validated = $request->validate([
            'actual_outcome' => ['required', 'string', 'max:5000'],
            'outcome_score' => ['nullable', 'integer', 'min:1', 'max:10'],
            'outcome_alignment' => ['nullable', 'string', 'in:' . implode(',', Decision::ALIGNMENTS)],
            'lessons_learned' => ['nullable', 'string', 'max:5000'],
            'would_decide_again' => ['nullable', 'boolean'],
        ]);

        $validated['would_decide_again'] = $request->boolean('would_decide_again', true);
        $service->submitReview($record, $validated);

        return back()->with('status', __('Retrospective review recorded for ":title".', ['title' => $record->title]));
    }

    public function destroy(Request $request, string $slug, int $decision): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        Decision::query()
            ->where('journal_id', $journal->id)
            ->whereKey($decision)
            ->delete();

        return back()->with('status', __('Decision deleted.'));
    }
}
