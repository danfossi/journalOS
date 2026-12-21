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
                'title' => sprintf('Positive impact to encourage: %s (+%.2f composite)', $pos['label'], $pos['composite_impact']),
                'description' => sprintf(
                    'Across %d recorded days involving "%s", average mood delta is %+.2f and energy delta is %+.2f versus your personal baseline (%.2f / %.2f).',
                    $pos['sample_size'],
                    $pos['label'],
                    $pos['mood_delta'],
                    $pos['energy_delta'],
                    $impacts['baseline']['mood'] ?? 0.0,
                    $impacts['baseline']['energy'] ?? 0.0,
                ),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => $pos,
                'evidence_references' => array_map(static fn(string $d): array => ['date' => $d, 'type' => 'journal_entry'], $pos['supporting_dates']),
                'sample_size' => (int) $pos['sample_size'],
                'confidence' => min(0.95, 0.55 + ($pos['sample_size'] * 0.03)),
                'inference_level' => 'calculated',
                'alternative_explanations' => [
                    'Association may reflect weekend/leisure timing or pre-existing high energy enabling this activity/social contact.',
                ],
                'related_domains' => [$pos['kind'], 'mood', 'energy'],
                'generated_at' => $now,
            ]);
        }

        // 2. Negative Life Impacts to Review or Eliminate (Mission #11)
        foreach (array_slice($impacts['eliminate_or_review'], 0, 4) as $neg) {
            $persisted[] = $this->upsertInsight($journal, 'impact_neg_' . md5($neg['kind'] . ':' . $neg['label']), [
                'category' => 'negative_impact',
                'title' => sprintf('Friction factor to review or reduce: %s (%.2f composite)', $neg['label'], $neg['composite_impact']),
                'description' => sprintf(
                    'Across %d recorded days associated with "%s", mood delta is %+.2f and energy delta is %+.2f relative to your personal baseline.',
                    $neg['sample_size'],
                    $neg['label'],
                    $neg['mood_delta'],
                    $neg['energy_delta'],
                ),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => $neg,
                'evidence_references' => array_map(static fn(string $d): array => ['date' => $d, 'type' => 'journal_entry'], $neg['supporting_dates']),
                'sample_size' => (int) $neg['sample_size'],
                'confidence' => min(0.95, 0.55 + ($neg['sample_size'] * 0.03)),
                'inference_level' => 'calculated',
                'alternative_explanations' => [
                    'Statistical correlation does not prove direct causation; external stressors (sleep debt, illness, deadlines) may co-occur.',
                ],
                'related_domains' => [$neg['kind'], 'mood', 'energy'],
                'generated_at' => $now,
            ]);
        }

        // 3. Correlations from Analytics Engine
        foreach (array_slice($analytics['correlations']['insights'] ?? [], 0, 4) as $idx => $corr) {
            $persisted[] = $this->upsertInsight($journal, 'corr_' . md5((string) ($corr['title'] ?? $idx)), [
                'category' => 'correlation',
                'title' => (string) ($corr['title'] ?? 'Cross-domain correlation'),
                'description' => (string) ($corr['detail'] ?? ''),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => $corr,
                'evidence_references' => [],
                'sample_size' => (int) ($analytics['summary']['entries_with_content'] ?? 0),
                'confidence' => 0.8,
                'inference_level' => 'calculated',
                'alternative_explanations' => ['Observational association across historical days; confounding lifestyle variables may contribute.'],
                'related_domains' => ['analytics', 'wellbeing'],
                'generated_at' => $now,
            ]);
        }

        // 4. Anomalies from AdvancedAnalyticsEngine
        foreach (array_slice($analytics['advanced']['anomalies'] ?? [], 0, 3) as $anom) {
            $date = (string) ($anom['date'] ?? 'unknown');
            $metric = (string) ($anom['metric'] ?? 'metric');
            $persisted[] = $this->upsertInsight($journal, 'anomaly_' . $metric . '_' . $date, [
                'category' => 'anomaly',
                'title' => sprintf('Behavioral anomaly on %s (%s, z=%+.2f)', $date, $metric, (float) ($anom['z_score'] ?? 0.0)),
                'description' => sprintf(
                    'Recorded %s value %.2f deviated significantly from your rolling personal baseline (%.2f).',
                    $metric,
                    (float) ($anom['value'] ?? 0.0),
                    (float) ($anom['baseline_mean'] ?? 0.0),
                ),
                'period_start' => $date !== 'unknown' ? $date : $periodStart,
                'period_end' => $date !== 'unknown' ? $date : $periodEnd,
                'supporting_data' => $anom,
                'evidence_references' => [['date' => $date, 'type' => 'journal_entry']],
                'sample_size' => 30,
                'confidence' => 0.85,
                'inference_level' => 'calculated',
                'alternative_explanations' => ['May reflect travel, acute event, or measurement outlier.'],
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
                'title' => sprintf('Decision due for retrospective review: "%s"', $dec->title),
                'description' => sprintf(
                    'Decided on %s in domain "%s". Compare expected outcomes ("%s") against actual recorded developments.',
                    $dec->decided_at->format('Y-m-d'),
                    $dec->domain,
                    $dec->expected_outcomes ?? 'not specified',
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
                'title' => sprintf('%d active goal(s) below 25%% completion', $stalledGoals->count()),
                'description' => sprintf('Active objectives requiring renewed consistency or scope adjustment: %s.', $titles),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'supporting_data' => ['stalled_count' => $stalledGoals->count()],
                'evidence_references' => $stalledGoals->take(4)->map(static fn(Goal $g): array => ['goal_id' => $g->id, 'title' => $g->title])->values()->all(),
                'sample_size' => $stalledGoals->count(),
                'confidence' => 0.9,
                'inference_level' => 'calculated',
                'alternative_explanations' => ['Progress may have occurred without logging recent milestones.'],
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
