<?php

declare(strict_types=1);

namespace App\Services\Ml;

use App\Models\Journal;
use App\Models\MlModel;
use App\Models\MlModelVersion;
use App\Models\User;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Manages ML model registration, versioning, gated promotion, and safe rollback.
 */
final class ModelRegistry
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function defaultModelSpecs(): array
    {
        return [
            [
                'model_key' => 'mood_forecaster',
                'name' => 'Mood Temporal Forecaster',
                'domain' => 'emotional',
                'task_type' => 'forecasting',
                'algorithm' => 'temporal_lagged_ridge',
                'min_samples_required' => 30,
                'feature_schema' => ['mood_lag_1', 'energy_lag_1', 'sleep_lag_1', 'mood_rolling_7d', 'energy_rolling_7d', 'sleep_rolling_7d', 'workout_rolling_7d', 'day_of_week_sin', 'day_of_week_cos', 'is_weekend'],
                'config' => ['target' => 'mood_score', 'horizon_days' => 1, 'alpha' => 1.5],
            ],
            [
                'model_key' => 'energy_forecaster',
                'name' => 'Energy Temporal Forecaster',
                'domain' => 'emotional',
                'task_type' => 'forecasting',
                'algorithm' => 'temporal_lagged_ridge',
                'min_samples_required' => 30,
                'feature_schema' => ['energy_lag_1', 'mood_lag_1', 'sleep_lag_1', 'energy_rolling_7d', 'mood_rolling_7d', 'sleep_rolling_7d', 'workout_rolling_7d', 'day_of_week_sin', 'day_of_week_cos', 'is_weekend'],
                'config' => ['target' => 'energy_score', 'horizon_days' => 1, 'alpha' => 1.5],
            ],
            [
                'model_key' => 'sleep_regressor',
                'name' => 'Sleep Duration Regressor',
                'domain' => 'health',
                'task_type' => 'regression',
                'algorithm' => 'ridge_regression',
                'min_samples_required' => 30,
                'feature_schema' => ['sleep_lag_1', 'sleep_rolling_7d', 'did_workout', 'work_load_score', 'mood_lag_1', 'energy_lag_1', 'is_weekend'],
                'config' => ['target' => 'sleep_hours', 'alpha' => 2.0],
            ],
            [
                'model_key' => 'low_energy_risk_classifier',
                'name' => 'Low-Energy Risk Classifier',
                'domain' => 'productivity',
                'task_type' => 'classification',
                'algorithm' => 'logistic_regression',
                'min_samples_required' => 30,
                'feature_schema' => ['sleep_hours', 'sleep_lag_1', 'work_load_score', 'did_workout', 'mood_lag_1', 'energy_rolling_7d', 'is_weekend'],
                'config' => ['target' => 'energy_score', 'threshold_lte' => 2.0, 'l2' => 1.0],
            ],
            [
                'model_key' => 'event_category_classifier',
                'name' => 'Event Category Text Classifier',
                'domain' => 'knowledge',
                'task_type' => 'classification',
                'algorithm' => 'multinomial_naive_bayes',
                'min_samples_required' => 15,
                'feature_schema' => ['name', 'description'],
                'config' => ['source' => 'life_events'],
            ],
            [
                'model_key' => 'behavioral_day_clusters',
                'name' => 'Behavioral Day Clustering',
                'domain' => 'owner_intelligence',
                'task_type' => 'clustering',
                'algorithm' => 'kmeans_pp',
                'min_samples_required' => 30,
                'feature_schema' => ['mood_score', 'energy_score', 'sleep_hours', 'did_workout', 'work_load_score', 'social_density_score'],
                'config' => ['k' => 3, 'seed' => 42],
            ],
            [
                'model_key' => 'multivariate_anomaly_detector',
                'name' => 'Multivariate Behavioral Anomaly Detector',
                'domain' => 'analytics',
                'task_type' => 'anomaly_detection',
                'algorithm' => 'isolation_forest',
                'min_samples_required' => 30,
                'feature_schema' => ['mood_score', 'energy_score', 'sleep_hours', 'did_workout', 'work_load_score', 'social_density_score'],
                'config' => ['num_trees' => 60, 'sample_size' => 64, 'threshold' => 0.62, 'seed' => 42],
            ],
        ];
    }

    /**
     * @return Collection<int, MlModel>
     */
    public function ensureDefaultModels(Journal $journal, User $owner): Collection
    {
        $models = [];
        foreach (self::defaultModelSpecs() as $spec) {
            $models[] = MlModel::query()->firstOrCreate(
                [
                    'journal_id' => $journal->id,
                    'model_key' => $spec['model_key'],
                ],
                [
                    'user_id' => $owner->id,
                    'name' => $spec['name'],
                    'domain' => $spec['domain'],
                    'task_type' => $spec['task_type'],
                    'algorithm' => $spec['algorithm'],
                    'framework' => 'native_php',
                    'status' => 'experimental',
                    'config' => $spec['config'],
                    'feature_schema' => $spec['feature_schema'],
                    'min_samples_required' => $spec['min_samples_required'],
                ],
            );
        }

        return collect($models);
    }

    public function nextVersionNumber(MlModel $model): int
    {
        $max = MlModelVersion::query()
            ->where('ml_model_id', $model->id)
            ->max('version');

        return is_numeric($max) ? ((int) $max + 1) : 1;
    }

    /**
     * Promote a candidate version to active ONLY if evaluation metrics exist and acceptance criteria pass.
     */
    public function promoteVersion(MlModel $model, MlModelVersion $version, bool $allowForce = false): MlModelVersion
    {
        if ($version->ml_model_id !== $model->id) {
            throw new RuntimeException('Model version does not belong to the specified model.');
        }

        if ($version->evaluation_metrics === null || $version->evaluation_metrics === []) {
            throw new RuntimeException('Cannot promote a model version without evaluation metrics.');
        }

        if (!$allowForce && !$version->beats_baseline) {
            throw new RuntimeException('Candidate model version did not beat baseline acceptance criteria.');
        }

        MlModelVersion::query()
            ->where('ml_model_id', $model->id)
            ->where('status', 'active')
            ->update(['status' => 'deprecated']);

        $version->update([
            'status' => 'active',
            'promoted_at' => now(),
        ]);

        $model->update([
            'status' => 'active',
            'active_version_id' => $version->id,
            'last_evaluated_at' => now(),
        ]);

        return $version->fresh() ?? $version;
    }

    public function rollbackToVersion(MlModel $model, int $targetVersionNumber): MlModelVersion
    {
        $target = MlModelVersion::query()
            ->where('ml_model_id', $model->id)
            ->where('version', $targetVersionNumber)
            ->firstOrFail();

        if ($target->artifact_path === null) {
            throw new RuntimeException('Target model version has no persisted artifact.');
        }

        if ($model->active_version_id !== null && $model->active_version_id !== $target->id) {
            MlModelVersion::query()
                ->whereKey($model->active_version_id)
                ->update([
                    'status' => 'rolled_back',
                    'rolled_back_at' => now(),
                ]);
        }

        $target->update([
            'status' => 'active',
            'promoted_at' => now(),
        ]);

        $model->update([
            'status' => 'active',
            'active_version_id' => $target->id,
        ]);

        return $target->fresh() ?? $target;
    }
}
