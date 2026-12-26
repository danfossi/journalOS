<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Actions\GetJournalAnalytics;
use App\Models\Decision;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\LifeInsight;

/**
 * Generates and persists evidence-backed LifeInsight records covering patterns, correlations,
 * anomalies, positive/negative life impacts (Mission #11), goal consistency, decision reviews,
 * and bounded trend projections.
 */
final class LifeInsightsEngine
{
    public function __construct(
        private readonly KnowledgeGraphService $graphService,
    ) {}

    /**
     * @return array<int, LifeInsight>
     */
    public function generateAndPersist(Journal $journal): array
    {
        $analytics = new GetJournalAnalytics($journal, 'all')->execute();
        $impacts = $this->graphService->analyzeLifeImpacts($journal);
        $periodStart = $analytics['range']['from'] ?? null;
        $periodEnd = $analytics['range']['to'] ?? null;
        $now = now();

        $persisted = [];

        // 1. Positive Life Impacts to Encourage (Mission #11)
        foreach (array_slice($impacts['encourage'], 0, 4) as $pos) {
            $persisted[] = $this->upsertInsight($journal, 'impact_pos_' . md5($pos['kind'] . ':' . $pos['label']), [
                'category' => 'positive_impact',
                'title' => (string) __('Positive impact to encourage: :label (+:score composite)', [
                    'label' => $pos['label'],
                    'score' => number_format((float) $pos['composite_impact'], 2),
                ]),
                'description' => (string) __(
                    'Across :days recorded days involving ":label", average mood delta is :mood and energy delta is :energy versus your personal baseline (:bm / :be).',
                    [
                        'days' => (int) $pos['sample_size'],
                        'label' => $pos['label'],
                        'mood' => sprintf('%+.2f', (float) $pos['mood_delta']),
                        'energy' => sprintf('%+.2f', (float) $pos['energy_delta']),
                        'bm' => number_format((float) ($impacts['baseline']['mood'] ?? 0.0), 2),
                        'be' => number_format((float) ($impacts['baseline']['energy'] ?? 0.0), 2),
                    ],
                ),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => $pos,
                'evidence_references' => array_map(static fn(string $d): array => ['date' => $d, 'type' => 'journal_entry'], $pos['supporting_dates']),
                'sample_size' => (int) $pos['sample_size'],
                'confidence' => min(0.95, 0.55 + ($pos['sample_size'] * 0.03)),
                'inference_level' => 'calculated',
                'alternative_explanations' => [
                    (string) __('Association may reflect weekend/leisure timing or pre-existing high energy enabling this activity/social contact.'),
                ],
                'related_domains' => [$pos['kind'], 'mood', 'energy'],
                'generated_at' => $now,
            ]);
        }

        // 2. Negative Life Impacts to Review or Eliminate (Mission #11)
        foreach (array_slice($impacts['eliminate_or_review'], 0, 4) as $neg) {
            $persisted[] = $this->upsertInsight($journal, 'impact_neg_' . md5($neg['kind'] . ':' . $neg['label']), [
                'category' => 'negative_impact',
                'title' => (string) __('Friction factor to review or reduce: :label (:score composite)', [
                    'label' => $neg['label'],
                    'score' => number_format((float) $neg['composite_impact'], 2),
                ]),
                'description' => (string) __(
                    'Across :days recorded days associated with ":label", mood delta is :mood and energy delta is :energy relative to your personal baseline.',
                    [
                        'days' => (int) $neg['sample_size'],
                        'label' => $neg['label'],
                        'mood' => sprintf('%+.2f', (float) $neg['mood_delta']),
                        'energy' => sprintf('%+.2f', (float) $neg['energy_delta']),
                    ],
                ),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => $neg,
                'evidence_references' => array_map(static fn(string $d): array => ['date' => $d, 'type' => 'journal_entry'], $neg['supporting_dates']),
                'sample_size' => (int) $neg['sample_size'],
                'confidence' => min(0.95, 0.55 + ($neg['sample_size'] * 0.03)),
                'inference_level' => 'calculated',
                'alternative_explanations' => [
                    (string) __('Statistical correlation does not prove direct causation; external stressors (sleep debt, illness, deadlines) may co-occur.'),
                ],
                'related_domains' => [$neg['kind'], 'mood', 'energy'],
                'generated_at' => $now,
            ]);
        }

        // 3. Correlations from Analytics Engine
        foreach (array_slice($analytics['correlations']['insights'] ?? [], 0, 4) as $idx => $corr) {
            $persisted[] = $this->upsertInsight($journal, 'corr_' . md5((string) ($corr['title'] ?? $idx)), [
                'category' => 'correlation',
                'title' => (string) ($corr['title'] ?? __('Cross-domain correlation')),
                'description' => (string) ($corr['detail'] ?? ''),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => $corr,
                'evidence_references' => [],
                'sample_size' => (int) ($analytics['summary']['entries_with_content'] ?? 0),
                'confidence' => 0.8,
                'inference_level' => 'calculated',
                'alternative_explanations' => [(string) __('Observational association across historical days; confounding lifestyle variables may contribute.')],
                'related_domains' => ['analytics', 'wellbeing'],
                'generated_at' => $now,
            ]);
        }

        // 4. Anomalies from AdvancedAnalyticsEngine
        foreach (array_slice($analytics['advanced']['anomalies'] ?? [], 0, 3) as $anom) {
            $date = (string) ($anom['date'] ?? 'unknown');
            $metric = (string) ($anom['metric'] ?? 'metric');
            $obsVal = (float) ($anom['observed_value'] ?? $anom['value'] ?? 0.0);
            $baseVal = (float) ($anom['baseline_mean'] ?? $anom['baseline'] ?? 0.0);
            $persisted[] = $this->upsertInsight($journal, 'anomaly_' . $metric . '_' . $date, [
                'category' => 'anomaly',
                'title' => (string) __('Behavioral anomaly on :date (:metric, z=:z)', [
                    'date' => $date,
                    'metric' => __($metric),
                    'z' => sprintf('%+.2f', (float) ($anom['z_score'] ?? 0.0)),
                ]),
                'description' => (string) __(
                    'Recorded :metric value :obs deviated significantly from your rolling personal baseline (:base).',
                    [
                        'metric' => __($metric),
                        'obs' => number_format($obsVal, 2),
                        'base' => number_format($baseVal, 2),
                    ],
                ),
                'period_start' => $date !== 'unknown' ? $date : $periodStart,
                'period_end' => $date !== 'unknown' ? $date : $periodEnd,
                'supporting_data' => $anom,
                'evidence_references' => [['date' => $date, 'type' => 'journal_entry']],
                'sample_size' => 30,
                'confidence' => 0.85,
                'inference_level' => 'calculated',
                'alternative_explanations' => [(string) __('May reflect travel, acute event, or measurement outlier.')],
                'related_domains' => [$metric],
                'generated_at' => $now,
            ]);
        }

        // 5. Decisions due for review
        $dueDecisions = Decision::query()
            ->where('journal_id', $journal->id)
            ->whereNotNull('next_review_date')
            ->whereDate('next_review_date', '<=', now()->toDateString())
            ->limit(3)
            ->get();

        foreach ($dueDecisions as $dec) {
            $persisted[] = $this->upsertInsight($journal, 'decision_due_' . $dec->id, [
                'category' => 'decision_outcome',
                'title' => (string) __('Decision due for retrospective review: ":title"', ['title' => $dec->title]),
                'description' => (string) __(
                    'Decided on :date in domain ":domain". Compare expected outcomes (":expected") against actual recorded developments.',
                    [
                        'date' => $dec->decided_at->format('Y-m-d'),
                        'domain' => __($dec->domain),
                        'expected' => $dec->expected_outcomes ?? (string) __('not specified'),
                    ],
                ),
                'period_start' => $dec->decided_at->format('Y-m-d'),
                'period_end' => now()->toDateString(),
                'supporting_data' => ['decision_id' => $dec->id],
                'evidence_references' => [['decision_id' => $dec->id, 'date' => $dec->decided_at->format('Y-m-d')]],
                'sample_size' => 1,
                'confidence' => 1.0,
                'inference_level' => 'observed',
                'alternative_explanations' => [],
                'related_domains' => ['decisions', $dec->domain],
                'generated_at' => $now,
            ]);
        }

        // 6. Neglected / Stalled Active Goals
        $stalledGoals = Goal::query()
            ->where('journal_id', $journal->id)
            ->where('status', 'active')
            ->get()
            ->filter(static fn(Goal $g): bool => ($g->progressPercent() ?? 0.0) < 25.0);

        if ($stalledGoals->isNotEmpty()) {
            $titles = $stalledGoals->pluck('title')->take(4)->implode(', ');
            $persisted[] = $this->upsertInsight($journal, 'goals_stalled_overview', [
                'category' => 'goal_alignment',
                'title' => (string) __(':count active goal(s) below 25% completion', ['count' => $stalledGoals->count()]),
                'description' => (string) __('Active objectives requiring renewed consistency or scope adjustment: :titles.', ['titles' => $titles]),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => ['stalled_count' => $stalledGoals->count()],
                'evidence_references' => $stalledGoals->take(4)->map(static fn(Goal $g): array => ['goal_id' => $g->id, 'title' => $g->title])->values()->all(),
                'sample_size' => $stalledGoals->count(),
                'confidence' => 0.9,
                'inference_level' => 'calculated',
                'alternative_explanations' => [(string) __('Progress may have occurred without logging recent milestones.')],
                'related_domains' => ['goals'],
                'generated_at' => $now,
            ]);
        }

        return $persisted;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertInsight(Journal $journal, string $key, array $attributes): LifeInsight
    {
        return LifeInsight::query()->updateOrCreate([
            'journal_id' => $journal->id,
            'insight_key' => $key,
        ], $attributes);
    }
}
