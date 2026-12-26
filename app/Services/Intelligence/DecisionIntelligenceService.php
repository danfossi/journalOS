<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\Decision;
use App\Models\DecisionReview;
use App\Models\Journal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class DecisionIntelligenceService
{
    /**
     * Record a structured decision and automatically schedule 30/90/180-day (or custom) reviews.
     *
     * @param  array<string, mixed>  $data
     */
    public function createDecision(Journal $journal, array $data): Decision
    {
        return DB::transaction(function () use ($journal, $data): Decision {
            $decidedAt = isset($data['decided_at']) && is_string($data['decided_at'])
                ? Carbon::parse($data['decided_at'])
                : now();

            $intervals = is_array($data['review_intervals_days'] ?? null) && $data['review_intervals_days'] !== []
                ? array_values(array_unique(array_map('intval', $data['review_intervals_days'])))
                : [30, 90, 180];
            sort($intervals);

            $nextReview = $intervals !== [] ? $decidedAt->copy()->addDays($intervals[0])->toDateString() : null;

            $alternatives = is_array($data['alternatives'] ?? null)
                ? array_values(array_filter(array_map('strval', $data['alternatives'])))
                : (is_string($data['alternatives_text'] ?? null)
                    ? array_values(array_filter(array_map('mb_trim', preg_split('/[\r\n,;]+/', $data['alternatives_text']) ?: [])))
                    : null);

            $people = is_array($data['related_people'] ?? null)
                ? array_values(array_filter(array_map('strval', $data['related_people'])))
                : (is_string($data['related_people_text'] ?? null)
                    ? array_values(array_filter(array_map('mb_trim', explode(',', $data['related_people_text']))))
                    : null);

            $decision = Decision::query()->create([
                'journal_id' => $journal->id,
                'journal_entry_id' => isset($data['journal_entry_id']) ? (int) $data['journal_entry_id'] : null,
                'title' => mb_substr(mb_trim((string) $data['title']), 0, 200),
                'decided_at' => $decidedAt->toDateString(),
                'domain' => in_array($data['domain'] ?? null, Decision::DOMAINS, true) ? (string) $data['domain'] : 'personal',
                'status' => in_array($data['status'] ?? null, Decision::STATUSES, true) ? (string) $data['status'] : 'decided',
                'context' => $data['context'] ?? null,
                'problem' => $data['problem'] ?? null,
                'alternatives' => $alternatives,
                'selected_option' => $data['selected_option'] ?? null,
                'reasoning' => $data['reasoning'] ?? null,
                'expected_outcomes' => $data['expected_outcomes'] ?? null,
                'risks' => $data['risks'] ?? null,
                'actual_outcomes' => $data['actual_outcomes'] ?? null,
                'lessons_learned' => $data['lessons_learned'] ?? null,
                'outcome_alignment' => in_array($data['outcome_alignment'] ?? null, Decision::ALIGNMENTS, true) ? (string) $data['outcome_alignment'] : null,
                'confidence' => isset($data['confidence']) && is_numeric($data['confidence']) ? (float) $data['confidence'] : null,
                'related_people' => $people,
                'related_project' => isset($data['related_project']) && is_string($data['related_project']) ? mb_substr($data['related_project'], 0, 160) : null,
                'review_intervals_days' => $intervals,
                'next_review_date' => $nextReview,
            ]);

            foreach ($intervals as $days) {
                if ($days <= 0) {
                    continue;
                }
                DecisionReview::query()->create([
                    'decision_id' => $decision->id,
                    'journal_id' => $journal->id,
                    'interval_days' => $days,
                    'scheduled_for' => $decidedAt->copy()->addDays($days)->toDateString(),
                    'status' => 'pending',
                ]);
            }

            return $decision->load('reviews');
        });
    }

    /**
     * Record a retrospective decision review comparing expected outcomes with actual recorded outcomes.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitReview(Decision $decision, array $data): DecisionReview
    {
        return DB::transaction(function () use ($decision, $data): DecisionReview {
            $pending = DecisionReview::query()
                ->where('decision_id', $decision->id)
                ->where('status', 'pending')
                ->orderBy('scheduled_for')
                ->first();

            $score = isset($data['outcome_score']) && is_numeric($data['outcome_score'])
                ? max(1, min(10, (int) $data['outcome_score']))
                : null;

            $alignment = $data['outcome_alignment'] ?? match (true) {
                $score === null => 'matched',
                $score >= 9 => 'exceeded',
                $score >= 7 => 'matched',
                $score >= 5 => 'partial',
                default => 'diverged',
            };

            if ($pending !== null) {
                $pending->update([
                    'reviewed_at' => now(),
                    'status' => 'completed',
                    'actual_outcome' => $data['actual_outcome'] ?? null,
                    'expectation_comparison' => $data['expectation_comparison'] ?? $this->compareExpectationToActual($decision->expected_outcomes, $data['actual_outcome'] ?? null),
                    'outcome_score' => $score,
                    'lessons_learned' => $data['lessons_learned'] ?? null,
                    'would_decide_again' => isset($data['would_decide_again']) ? (bool) $data['would_decide_again'] : null,
                ]);
                $review = $pending;
            } else {
                $review = DecisionReview::query()->create([
                    'decision_id' => $decision->id,
                    'journal_id' => $decision->journal_id,
                    'scheduled_for' => now()->toDateString(),
                    'reviewed_at' => now(),
                    'status' => 'completed',
                    'actual_outcome' => $data['actual_outcome'] ?? null,
                    'expectation_comparison' => $data['expectation_comparison'] ?? $this->compareExpectationToActual($decision->expected_outcomes, $data['actual_outcome'] ?? null),
                    'outcome_score' => $score,
                    'lessons_learned' => $data['lessons_learned'] ?? null,
                    'would_decide_again' => isset($data['would_decide_again']) ? (bool) $data['would_decide_again'] : null,
                ]);
            }

            $nextPending = DecisionReview::query()
                ->where('decision_id', $decision->id)
                ->where('status', 'pending')
                ->orderBy('scheduled_for')
                ->first();

            $decision->update([
                'status' => 'reviewed',
                'actual_outcomes' => $data['actual_outcome'] ?? $decision->actual_outcomes,
                'lessons_learned' => $data['lessons_learned'] ?? $decision->lessons_learned,
                'outcome_alignment' => in_array($alignment, Decision::ALIGNMENTS, true) ? $alignment : 'matched',
                'next_review_date' => $nextPending?->scheduled_for?->format('Y-m-d'),
            ]);

            return $review;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function retrospectiveSummary(Journal $journal): array
    {
        $decisions = Decision::query()
            ->where('journal_id', $journal->id)
            ->with('reviews')
            ->orderByDesc('decided_at')
            ->get();

        $dueReviews = $decisions->filter(static fn(Decision $d): bool => $d->next_review_date !== null && $d->next_review_date->lte(now()))->values();
        $byAlignment = [];
        $byDomain = [];

        foreach ($decisions as $d) {
            $byDomain[$d->domain] = ($byDomain[$d->domain] ?? 0) + 1;
            if ($d->outcome_alignment !== null) {
                $byAlignment[$d->outcome_alignment] = ($byAlignment[$d->outcome_alignment] ?? 0) + 1;
            }
        }

        return [
            'total_decisions' => $decisions->count(),
            'due_for_review_count' => $dueReviews->count(),
            'due_decisions' => $dueReviews,
            'by_alignment' => $byAlignment,
            'by_domain' => $byDomain,
            'decisions' => $decisions,
        ];
    }

    private function compareExpectationToActual(?string $expected, ?string $actual): string
    {
        if ($expected === null || mb_trim($expected) === '') {
            return 'No initial expected outcome was recorded for comparison.';
        }
        if ($actual === null || mb_trim($actual) === '') {
            return sprintf('Initial expectation: "%s". Actual outcome not yet detailed.', mb_trim($expected));
        }

        return sprintf('Expected: "%s" | Actual: "%s".', mb_trim($expected), mb_trim($actual));
    }

    /**
     * Analyze historical decision quality and flag evidence-grounded cognitive bias hypotheses.
     * Hypotheses are strictly analytical prompts for reflection — never psychological diagnoses.
     *
     * @return array<string, mixed>
     */
    public function analyzeQualityAndBiases(Journal $journal): array
    {
        $decisions = Decision::query()
            ->where('journal_id', $journal->id)
            ->with('reviews')
            ->orderByDesc('decided_at')
            ->get();

        $reviewed = $decisions->filter(static fn(Decision $d): bool => $d->outcome_alignment !== null)->values();
        $accurate = $reviewed->filter(static fn(Decision $d): bool => in_array($d->outcome_alignment, ['matched', 'exceeded'], true))->count();
        $scores = $decisions->flatMap(static fn(Decision $d) => $d->reviews->pluck('outcome_score'))->filter(static fn($v): bool => $v !== null)->values()->all();
        $wouldAgain = $decisions->flatMap(static fn(Decision $d) => $d->reviews->pluck('would_decide_again'))->filter(static fn($v): bool => $v !== null)->values()->all();
        $confidences = $decisions->pluck('confidence')->filter(static fn($v): bool => $v !== null)->map(static fn($v): float => (float) $v)->values()->all();

        $overdue = $decisions->filter(static fn(Decision $d): bool => $d->next_review_date !== null && $d->next_review_date->lt(now()->startOfDay()))->count();

        $highConfMisses = $reviewed->filter(static fn(Decision $d): bool => $d->confidence !== null && (float) $d->confidence >= 0.80 && $d->outcome_alignment === 'diverged')->values();
        $noAltDiverged = $reviewed->filter(static fn(Decision $d): bool => (empty($d->alternatives) || count($d->alternatives) < 2) && $d->outcome_alignment === 'diverged')->values();
        $overdueList = $decisions->filter(static fn(Decision $d): bool => $d->next_review_date !== null && $d->next_review_date->lt(now()->startOfDay()))->values();
        $lowScoreDomains = $reviewed->filter(static fn(Decision $d): bool => $d->outcome_alignment === 'diverged')->groupBy('domain')->filter(static fn($g): bool => $g->count() >= 2);

        $biases = [];
        $disclaimer = (string) __('Analytical hypothesis based on recorded decision outcomes — never a clinical or psychological diagnosis.');

        if ($highConfMisses->count() >= 1) {
            $biases[] = [
                'bias_key' => 'overconfidence',
                'title' => (string) __('Possible overconfidence pattern'),
                'hypothesis_statement' => sprintf('%d high-confidence (>=80%%) decision(s) diverged from expected outcomes.', $highConfMisses->count()),
                'supporting_decision_ids' => $highConfMisses->pluck('id')->all(),
                'evidence_count' => $highConfMisses->count(),
                'confidence' => round(min(0.80, 0.35 + $highConfMisses->count() * 0.15), 2),
                'disclaimer' => $disclaimer,
            ];
        }

        if ($noAltDiverged->count() >= 1) {
            $biases[] = [
                'bias_key' => 'confirmation_bias',
                'title' => (string) __('Possible confirmation / narrow-framing pattern'),
                'hypothesis_statement' => sprintf('%d diverged decision(s) documented fewer than 2 alternatives before committing.', $noAltDiverged->count()),
                'supporting_decision_ids' => $noAltDiverged->pluck('id')->all(),
                'evidence_count' => $noAltDiverged->count(),
                'confidence' => round(min(0.75, 0.35 + $noAltDiverged->count() * 0.12), 2),
                'disclaimer' => $disclaimer,
            ];
        }

        if ($overdueList->count() >= 2) {
            $biases[] = [
                'bias_key' => 'planning_fallacy',
                'title' => (string) __('Possible planning fallacy / review delay'),
                'hypothesis_statement' => sprintf('%d decision reviews are currently overdue beyond their scheduled checkpoint.', $overdueList->count()),
                'supporting_decision_ids' => $overdueList->pluck('id')->all(),
                'evidence_count' => $overdueList->count(),
                'confidence' => round(min(0.70, 0.35 + $overdueList->count() * 0.10), 2),
                'disclaimer' => $disclaimer,
            ];
        }

        foreach ($lowScoreDomains as $dom => $grp) {
            $biases[] = [
                'bias_key' => 'sunk_cost_' . $dom,
                'title' => (string) __('Repeated divergence in :domain (possible sunk-cost inertia)', ['domain' => (string) $dom]),
                'hypothesis_statement' => sprintf('%d decisions in "%s" diverged from expected outcomes.', $grp->count(), (string) $dom),
                'supporting_decision_ids' => $grp->pluck('id')->all(),
                'evidence_count' => $grp->count(),
                'confidence' => round(min(0.75, 0.40 + $grp->count() * 0.10), 2),
                'disclaimer' => $disclaimer,
            ];
        }

        return [
            'total_decisions' => $decisions->count(),
            'reviewed_count' => $reviewed->count(),
            'expectation_accuracy_pct' => $reviewed->isNotEmpty() ? round(($accurate / $reviewed->count()) * 100.0, 1) : null,
            'avg_outcome_score' => $scores !== [] ? round(array_sum($scores) / count($scores), 2) : null,
            'would_decide_again_pct' => $wouldAgain !== [] ? round((count(array_filter($wouldAgain)) / count($wouldAgain)) * 100.0, 1) : null,
            'avg_confidence' => $confidences !== [] ? round(array_sum($confidences) / count($confidences), 2) : null,
            'overdue_reviews_count' => $overdue,
            'bias_hypotheses' => $biases,
        ];
    }
}
