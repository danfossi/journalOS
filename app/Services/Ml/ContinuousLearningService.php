<?php

declare(strict_types=1);

namespace App\Services\Ml;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\MlFeedback;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Models\User;

/**
 * Phase 8: Continuous learning loop — evaluates matured predictions against observed outcomes,
 * detects MAE drift, determines retraining eligibility, and safely retrains via baseline gate.
 */
final readonly class ContinuousLearningService
{
    public function __construct(
        private MlConfiguration $config = new MlConfiguration(),
        private FeatureStore $featureStore = new FeatureStore(),
        private MlEngine $engine = new MlEngine(),
    ) {}

    /**
     * @return array{evaluated: int}
     */
    public function evaluateMaturedPredictions(Journal $journal): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['evaluated' => 0];
        }

        $today = now()->toDateString();
        $pending = MlPrediction::query()
            ->where('journal_id', $journal->id)
            ->where('validation_status', 'unverified')
            ->whereNotNull('target_date')
            ->whereNotNull('target_metric')
            ->whereNotNull('predicted_value')
            ->whereDate('target_date', '<=', $today)
            ->limit(200)
            ->get();

        if ($pending->isEmpty()) {
            return ['evaluated' => 0];
        }

        $matrix = $this->featureStore->buildDailyMatrix($journal, null, $today, $this->config->allowSensitiveFeatures($journal));
        $byDate = [];
        foreach ($matrix['rows'] as $row) {
            $byDate[(string) $row['date']] = $row;
        }

        $evaluated = 0;
        foreach ($pending as $pred) {
            $dateStr = $pred->target_date?->format('Y-m-d');
            if ($dateStr === null || !isset($byDate[$dateStr])) {
                continue;
            }
            $metric = (string) $pred->target_metric;
            $actual = $byDate[$dateStr][$metric] ?? null;
            if (!is_numeric($actual)) {
                continue;
            }
            $actualFloat = (float) $actual;
            $absErr = abs($actualFloat - (float) $pred->predicted_value);

            $pred->update([
                'actual_value' => round($actualFloat, 4),
                'absolute_error' => round($absErr, 4),
                'validation_status' => 'evaluated',
                'evaluated_at' => now(),
            ]);
            $evaluated++;
        }

        return ['evaluated' => $evaluated];
    }

    /**
     * @return array{drift_detected: bool, recent_mae: float|null, baseline_mae: float|null, evaluated_count: int}
     */
    public function detectDrift(Journal $journal, MlModel $model): array
    {
        $model->loadMissing('activeVersion');
        $baselineMae = is_numeric($model->activeVersion?->evaluation_metrics['mae'] ?? null)
            ? (float) $model->activeVersion->evaluation_metrics['mae']
            : null;

        $recentErrors = MlPrediction::query()
            ->where('journal_id', $journal->id)
            ->where('ml_model_id', $model->id)
            ->where('validation_status', 'evaluated')
            ->whereNotNull('absolute_error')
            ->orderByDesc('evaluated_at')
            ->limit(30)
            ->pluck('absolute_error')
            ->map(static fn(mixed $v): float => (float) $v)
            ->all();

        $count = count($recentErrors);
        if ($count < 5 || $baselineMae === null) {
            return [
                'drift_detected' => false,
                'recent_mae' => $count > 0 ? round(array_sum($recentErrors) / $count, 4) : null,
                'baseline_mae' => $baselineMae,
                'evaluated_count' => $count,
            ];
        }

        $recentMae = array_sum($recentErrors) / $count;
        $threshold = max(0.05, $baselineMae) * (1.0 + $this->config->driftMaeIncreaseThreshold());

        return [
            'drift_detected' => $recentMae > $threshold,
            'recent_mae' => round($recentMae, 4),
            'baseline_mae' => round($baselineMae, 4),
            'evaluated_count' => $count,
        ];
    }

    /**
     * @return array{
     *   eligible: bool,
     *   reasons: array<int, string>,
     *   new_entries_since_train: int,
     *   eligible_feedback_count: int,
     *   drift: array<string, mixed>
     * }
     */
    public function assessRetrainingEligibility(Journal $journal, MlModel $model): array
    {
        $reasons = [];
        $since = $model->last_trained_at;

        $newEntries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->when($since !== null, static fn($q) => $q->where('created_at', '>', $since))
            ->count();

        if ($newEntries >= $this->config->retrainMinNewRows()) {
            $reasons[] = "new_entries>={$this->config->retrainMinNewRows()}";
        }

        $eligibleFeedback = MlFeedback::query()
            ->where('journal_id', $journal->id)
            ->where('ml_model_id', $model->id)
            ->where('is_eligible_for_training', true)
            ->when($since !== null, static fn($q) => $q->where('created_at', '>', $since))
            ->count();

        if ($eligibleFeedback >= 5) {
            $reasons[] = 'eligible_feedback>=5';
        }

        $drift = $this->detectDrift($journal, $model);
        if ($drift['drift_detected']) {
            $reasons[] = 'mae_drift_detected';
        }

        return [
            'eligible' => $reasons !== [],
            'reasons' => $reasons,
            'new_entries_since_train' => $newEntries,
            'eligible_feedback_count' => $eligibleFeedback,
            'drift' => $drift,
        ];
    }

    /**
     * @return array{enabled: bool, evaluated: int, eligible_models: array<int, string>, retrained: array<int, string>}
     */
    public function runMaintenanceCycle(Journal $journal, User $owner, bool $allowRetrain = false): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['enabled' => false, 'evaluated' => 0, 'eligible_models' => [], 'retrained' => []];
        }

        $eval = $this->evaluateMaturedPredictions($journal);
        $models = MlModel::query()->where('journal_id', $journal->id)->get();
        $eligible = [];
        $retrained = [];

        foreach ($models as $model) {
            $assessment = $this->assessRetrainingEligibility($journal, $model);
            if ($assessment['eligible']) {
                $eligible[] = $model->model_key;
                if ($allowRetrain) {
                    $run = $this->engine->trainModel($journal, $owner, $model->model_key, 'scheduled', true);
                    if ($run->status === 'completed') {
                        $retrained[] = $model->model_key;
                    }
                }
            }
        }

        return [
            'enabled' => true,
            'evaluated' => $eval['evaluated'],
            'eligible_models' => $eligible,
            'retrained' => $retrained,
        ];
    }
}
