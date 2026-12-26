<?php

declare(strict_types=1);

namespace App\Services\Ml;

use App\Models\Journal;
use App\Models\LifeEvent;
use App\Models\MlFeedback;
use App\Models\MlModel;
use App\Models\MlModelVersion;
use App\Models\MlPrediction;
use App\Models\MlTrainingRun;
use App\Models\User;
use App\Services\Ml\Algorithms\IsolationForestDetector;
use App\Services\Ml\Algorithms\KMeansClusterer;
use App\Services\Ml\Algorithms\LogisticRegressionClassifier;
use App\Services\Ml\Algorithms\NaiveBayesTextClassifier;
use App\Services\Ml\Algorithms\RidgeRegressor;
use App\Services\Ml\Algorithms\TemporalLaggedForecaster;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Unified ML Engine facade shared across JournalOS subsystems.
 * Enforces kill switches, temporal validation, baseline gating, HMAC-signed JSON artifacts,
 * explicit explanations, feedback tracking, and safe rollback.
 */
final readonly class MlEngine
{
    public function __construct(
        private MlConfiguration $config = new MlConfiguration(),
        private FeatureRegistry $featureRegistry = new FeatureRegistry(),
        private FeatureStore $featureStore = new FeatureStore(),
        private ModelRegistry $modelRegistry = new ModelRegistry(),
        private MlArtifactStore $artifactStore = new MlArtifactStore(),
        private EvaluationEngine $evaluator = new EvaluationEngine(),
        private RidgeRegressor $ridge = new RidgeRegressor(),
        private LogisticRegressionClassifier $logReg = new LogisticRegressionClassifier(),
        private NaiveBayesTextClassifier $naiveBayes = new NaiveBayesTextClassifier(),
        private KMeansClusterer $kmeans = new KMeansClusterer(),
        private IsolationForestDetector $isolationForest = new IsolationForestDetector(),
        private TemporalLaggedForecaster $forecaster = new TemporalLaggedForecaster(),
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function status(Journal $journal): array
    {
        $enabled = $this->config->isEnabledForJournal($journal);
        $models = MlModel::query()->where('journal_id', $journal->id)->with('activeVersion')->get();

        return [
            'enabled' => $enabled,
            'global_enabled' => $this->config->isGloballyEnabled(),
            'journal_enabled' => (bool) ($journal->ml_enabled ?? true),
            'hardware' => $this->config->hardwareProfile(),
            'models_count' => $models->count(),
            'active_models_count' => $models->where('status', 'active')->count(),
            'recent_runs_count' => MlTrainingRun::query()->where('journal_id', $journal->id)->count(),
            'predictions_count' => MlPrediction::query()->where('journal_id', $journal->id)->count(),
            'feedback_count' => MlFeedback::query()->where('journal_id', $journal->id)->count(),
        ];
    }

    /**
     * @return Collection<int, MlModel>
     */
    public function registerDefaultModels(Journal $journal, User $owner): Collection
    {
        $this->featureRegistry->syncToDatabase();

        return $this->modelRegistry->ensureDefaultModels($journal, $owner);
    }

    public function trainModel(
        Journal $journal,
        User $owner,
        string $modelKey,
        string $triggerSource = 'manual',
        bool $autoPromote = true,
    ): MlTrainingRun {
        $this->registerDefaultModels($journal, $owner);

        $model = MlModel::query()
            ->where('journal_id', $journal->id)
            ->where('model_key', $modelKey)
            ->firstOrFail();

        $run = MlTrainingRun::query()->create([
            'ml_model_id' => $model->id,
            'journal_id' => $journal->id,
            'user_id' => $owner->id,
            'run_uuid' => Str::uuid()->toString(),
            'status' => 'running',
            'trigger_source' => $triggerSource,
            'split_strategy' => $model->task_type === 'clustering' || $model->task_type === 'anomaly_detection' ? 'full_baseline' : 'temporal_holdout',
            'started_at' => now(),
        ]);

        if (!$this->config->isEnabledForJournal($journal)) {
            $run->update([
                'status' => 'cancelled',
                'error_message' => 'ML Engine is disabled globally or for this journal.',
                'completed_at' => now(),
            ]);

            return $run->fresh() ?? $run;
        }

        $t0 = microtime(true);

        try {
            $includeSensitive = $this->config->allowSensitiveFeatures($journal);
            $result = match ($model->algorithm) {
                'temporal_lagged_ridge' => $this->trainForecaster($journal, $model, $includeSensitive),
                'ridge_regression' => $this->trainRidge($journal, $model, $includeSensitive),
                'logistic_regression' => $this->trainLogistic($journal, $model, $includeSensitive),
                'multinomial_naive_bayes' => $this->trainEventNaiveBayes($journal, $model),
                'kmeans_pp' => $this->trainKMeans($journal, $model, $includeSensitive),
                'isolation_forest' => $this->trainIsolationForest($journal, $model, $includeSensitive),
                default => throw new RuntimeException("Unsupported algorithm: {$model->algorithm}"),
            };

            $nextVersion = $this->modelRegistry->nextVersionNumber($model);
            $artifactMeta = $this->artifactStore->save($journal->id, $model->model_key, $nextVersion, $result['artifact']);

            $version = MlModelVersion::query()->create([
                'ml_model_id' => $model->id,
                'journal_id' => $journal->id,
                'version' => $nextVersion,
                'status' => 'candidate',
                'artifact_path' => $artifactMeta['artifact_path'],
                'artifact_sha256' => $artifactMeta['artifact_sha256'],
                'artifact_hmac' => $artifactMeta['artifact_hmac'],
                'artifact_bytes' => $artifactMeta['artifact_bytes'],
                'feature_schema_version' => FeatureRegistry::SCHEMA_VERSION,
                'hyperparameters' => $model->config,
                'training_summary' => [
                    'sample_count' => $result['sample_count'],
                    'train_count' => $result['train_count'],
                    'validation_count' => $result['validation_count'],
                ],
                'evaluation_metrics' => $result['metrics'],
                'baseline_metrics' => $result['baseline_metrics'],
                'beats_baseline' => $result['beats_baseline'],
            ]);

            $model->update([
                'last_trained_at' => now(),
                'last_evaluated_at' => now(),
                'status' => $model->active_version_id !== null ? 'active' : 'candidate',
            ]);

            $logs = [sprintf('Trained %s v%d on %d samples.', $model->model_key, $nextVersion, $result['sample_count'])];
            if ($autoPromote && $result['beats_baseline']) {
                $this->modelRegistry->promoteVersion($model, $version);
                $logs[] = "Promoted v{$nextVersion} to active (passed baseline gate).";
            } elseif (!$result['beats_baseline']) {
                $logs[] = "Kept v{$nextVersion} as candidate (did not pass baseline gate).";
            }

            $run->update([
                'ml_model_version_id' => $version->id,
                'status' => 'completed',
                'sample_count' => $result['sample_count'],
                'train_count' => $result['train_count'],
                'validation_count' => $result['validation_count'],
                'window_from' => $result['window_from'] ?? null,
                'window_to' => $result['window_to'] ?? null,
                'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
                'memory_peak_mb' => round(memory_get_peak_usage(true) / (1024 * 1024), 2),
                'logs' => $logs,
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $run->update([
                'status' => 'failed',
                'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'completed_at' => now(),
            ]);
        }

        return $run->fresh() ?? $run;
    }

    /**
     * Run lightweight synchronous inference against the active signed artifact.
     * Degrades gracefully when ML is disabled or no active model version exists.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function infer(
        Journal $journal,
        User $owner,
        string $modelKey,
        array $input = [],
        ?string $targetDate = null,
        bool $persist = true,
    ): array {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['ok' => false, 'status' => 'disabled', 'message' => 'ML Engine is disabled for this journal.'];
        }

        $model = MlModel::query()
            ->where('journal_id', $journal->id)
            ->where('model_key', $modelKey)
            ->with('activeVersion')
            ->first();

        if ($model === null || $model->activeVersion === null) {
            return ['ok' => false, 'status' => 'no_active_model', 'message' => "No active version trained for '{$modelKey}'."];
        }

        $version = $model->activeVersion;
        $artifact = $this->artifactStore->load($version);

        /** @var array<string, float|null> $numInput */
        $numInput = [];
        foreach ($input as $k => $v) {
            $numInput[(string) $k] = is_numeric($v) ? (float) $v : null;
        }

        $predValue = null;
        $predLabel = null;
        $prob = null;
        $low = null;
        $high = null;
        $importances = [];
        $explanation = '';

        switch ($model->algorithm) {
            case 'temporal_lagged_ridge':
            case 'ridge_regression':
                $predValue = $this->ridge->predict($artifact, $numInput);
                $importances = array_slice($this->ridge->explain($artifact, $numInput), 0, 8, true);
                /** @var array<string, float> $q */
                $q = (array) ($artifact['residual_quantiles'] ?? ['p10' => -0.5, 'p90' => 0.5]);
                $low = round($predValue + (float) ($q['p10'] ?? -0.5), 4);
                $high = round($predValue + (float) ($q['p90'] ?? 0.5), 4);
                $explanation = "Predicted {$predValue} (interval [{$low}, {$high}]) based on standardized linear contributions.";
                break;

            case 'logistic_regression':
                $prob = $this->logReg->predictProba($artifact, $numInput);
                $predLabel = $prob >= 0.5 ? 'positive' : 'negative';
                $predValue = $prob;
                $importances = array_slice($this->logReg->explain($artifact, $numInput), 0, 8, true);
                $explanation = sprintf('Estimated probability %.1f%% (%s) from standardized log-odds.', $prob * 100.0, $predLabel);
                break;

            case 'multinomial_naive_bayes':
                $text = is_string($input['text'] ?? null) ? $input['text'] : mb_trim((string) ($input['name'] ?? '') . ' ' . (string) ($input['description'] ?? ''));
                $nb = $this->naiveBayes->predict($artifact, $text);
                $predLabel = $nb['label'];
                $prob = $nb['probability'];
                $importances = $nb['top_tokens'];
                $explanation = sprintf('Classified as "%s" (%.1f%% relative score) from key tokens.', $predLabel, $prob * 100.0);
                break;

            case 'kmeans_pp':
                $cl = $this->kmeans->predict($artifact, $numInput);
                $predLabel = 'cluster_' . $cl['cluster_id'];
                $predValue = (float) $cl['cluster_id'];
                $importances = $cl['profile'];
                $explanation = sprintf('Assigned to behavioral group %s (centroid distance %.3f). Not a clinical label.', $predLabel, $cl['distance']);
                break;

            case 'isolation_forest':
                $iso = $this->isolationForest->score($artifact, $numInput);
                $predValue = $iso['score'];
                $predLabel = $iso['is_anomaly'] ? 'anomaly' : 'normal';
                $importances = array_slice($iso['deviations'], 0, 8, true);
                $explanation = sprintf('Isolation score %.3f (%s). Higher scores reflect unusual combinations of features.', $iso['score'], $predLabel);
                break;

            default:
                return ['ok' => false, 'status' => 'unsupported', 'message' => "Unsupported algorithm '{$model->algorithm}'."];
        }

        $prediction = null;
        if ($persist) {
            $prediction = MlPrediction::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'ml_model_id' => $model->id,
                'ml_model_version_id' => $version->id,
                'prediction_uuid' => Str::uuid()->toString(),
                'prediction_type' => $model->task_type,
                'domain' => $model->domain,
                'target_metric' => is_string($model->config['target'] ?? null) ? $model->config['target'] : null,
                'target_date' => $targetDate,
                'predicted_value' => $predValue,
                'predicted_label' => $predLabel,
                'calibrated_probability' => $prob,
                'uncertainty_low' => $low,
                'uncertainty_high' => $high,
                'confidence' => $prob ?? ($version->beats_baseline ? 0.65 : 0.45),
                'feature_importances' => $importances,
                'explanation_text' => $explanation,
                'evidence_references' => $targetDate !== null ? [$targetDate] : [],
                'limitations' => 'ML output is an observational estimate grounded in personal historical patterns, never a guaranteed fact or medical diagnosis.',
                'validation_status' => 'unverified',
                'predicted_at' => now(),
            ]);
        }

        return [
            'ok' => true,
            'model_key' => $model->model_key,
            'version' => $version->version,
            'task_type' => $model->task_type,
            'predicted_value' => $predValue,
            'predicted_label' => $predLabel,
            'probability' => $prob,
            'uncertainty_low' => $low,
            'uncertainty_high' => $high,
            'feature_importances' => $importances,
            'explanation' => $explanation,
            'prediction_id' => $prediction?->id,
            'prediction_uuid' => $prediction?->prediction_uuid,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function compareVersions(MlModel $model): array
    {
        $versions = MlModelVersion::query()
            ->where('ml_model_id', $model->id)
            ->orderByDesc('version')
            ->get();

        return [
            'model_key' => $model->model_key,
            'active_version_id' => $model->active_version_id,
            'versions' => $versions->map(static fn(MlModelVersion $v): array => [
                'version' => $v->version,
                'status' => $v->status,
                'beats_baseline' => $v->beats_baseline,
                'evaluation_metrics' => $v->evaluation_metrics,
                'baseline_metrics' => $v->baseline_metrics,
                'training_summary' => $v->training_summary,
                'promoted_at' => $v->promoted_at?->toIso8601String(),
            ])->all(),
        ];
    }

    public function rollbackModel(MlModel $model, int $targetVersion): MlModelVersion
    {
        return $this->modelRegistry->rollbackToVersion($model, $targetVersion);
    }

    public function recordFeedback(
        Journal $journal,
        User $owner,
        string $feedbackType,
        ?int $predictionId = null,
        ?int $modelId = null,
        ?string $correctedLabel = null,
        ?float $correctedValue = null,
        ?string $note = null,
    ): MlFeedback {
        $eligible = in_array($feedbackType, ['confirm', 'correct'], true)
            && ($correctedLabel !== null || $correctedValue !== null || $feedbackType === 'confirm');

        $fb = MlFeedback::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $owner->id,
            'ml_prediction_id' => $predictionId,
            'ml_model_id' => $modelId,
            'feedback_type' => $feedbackType,
            'corrected_label' => $correctedLabel,
            'corrected_value' => $correctedValue,
            'note' => $note,
            'is_eligible_for_training' => $eligible,
            'reviewed_at' => now(),
        ]);

        if ($predictionId !== null) {
            $pred = MlPrediction::query()->where('journal_id', $journal->id)->find($predictionId);
            if ($pred !== null) {
                $status = match ($feedbackType) {
                    'confirm' => 'confirmed',
                    'reject' => 'rejected',
                    default => $pred->validation_status,
                };
                $pred->update(['validation_status' => $status]);
            }
        }

        return $fb;
    }

    /**
     * @return array<string, mixed>
     */
    private function trainForecaster(Journal $journal, MlModel $model, bool $includeSensitive): array
    {
        $matrix = $this->featureStore->buildDailyMatrix($journal, null, null, $includeSensitive);
        $this->featureStore->persistSnapshot($journal, $matrix);
        $target = (string) ($model->config['target'] ?? 'mood_score');
        /** @var array<int, string> $features */
        $features = (array) ($model->feature_schema ?? []);

        $usable = array_values(array_filter($matrix['rows'], static fn(array $r): bool => isset($r[$target]) && is_numeric($r[$target])));
        if (count($usable) < $model->min_samples_required) {
            throw new RuntimeException(sprintf('Insufficient historical observations for %s: %d found, %d required.', $model->model_key, count($usable), $model->min_samples_required));
        }

        $res = $this->forecaster->fitAndEvaluate(
            $matrix['rows'],
            $features,
            $target,
            (float) ($model->config['alpha'] ?? 1.5),
            $this->config->temporalValidationRatio(),
        );

        return array_merge($res, [
            'sample_count' => count($usable),
            'window_from' => $matrix['window_from'],
            'window_to' => $matrix['window_to'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function trainRidge(Journal $journal, MlModel $model, bool $includeSensitive): array
    {
        return $this->trainForecaster($journal, $model, $includeSensitive);
    }

    /**
     * @return array<string, mixed>
     */
    private function trainLogistic(Journal $journal, MlModel $model, bool $includeSensitive): array
    {
        $matrix = $this->featureStore->buildDailyMatrix($journal, null, null, $includeSensitive);
        $this->featureStore->persistSnapshot($journal, $matrix);
        $target = (string) ($model->config['target'] ?? 'energy_score');
        $threshold = (float) ($model->config['threshold_lte'] ?? 2.0);
        /** @var array<int, string> $features */
        $features = (array) ($model->feature_schema ?? []);

        $usable = array_values(array_filter($matrix['rows'], static fn(array $r): bool => isset($r[$target]) && is_numeric($r[$target])));
        if (count($usable) < $model->min_samples_required) {
            throw new RuntimeException(sprintf('Insufficient historical observations for %s: %d found, %d required.', $model->model_key, count($usable), $model->min_samples_required));
        }

        $split = $this->evaluator->temporalSplit($usable, $this->config->temporalValidationRatio());
        $yTrain = array_map(static fn(array $r): int => ((float) $r[$target] <= $threshold) ? 1 : 0, $split['train']);
        $yVal = array_map(static fn(array $r): int => ((float) $r[$target] <= $threshold) ? 1 : 0, $split['validation']);

        $xTrain = $this->extractNumericRows($split['train'], $features);
        $xVal = $this->extractNumericRows($split['validation'], $features);

        $fitted = $this->logReg->fit($xTrain, $features, $yTrain, (float) ($model->config['l2'] ?? 1.0));
        $probs = [];
        $preds = [];
        foreach ($xVal as $xr) {
            $p = $this->logReg->predictProba($fitted, $xr);
            $probs[] = $p;
            $preds[] = $p >= 0.5 ? 1 : 0;
        }

        $majority = array_sum($yTrain) >= (count($yTrain) / 2.0) ? 1 : 0;
        $basePreds = array_fill(0, count($yVal), $majority);

        $metrics = $this->evaluator->binaryClassificationMetrics($yVal, $preds, $probs);
        $baseMetrics = $this->evaluator->binaryClassificationMetrics($yVal, $basePreds);

        return [
            'artifact' => $fitted,
            'metrics' => $metrics,
            'baseline_metrics' => ['majority_class' => $baseMetrics],
            'beats_baseline' => $metrics['accuracy'] >= $baseMetrics['accuracy'],
            'sample_count' => count($usable),
            'train_count' => count($split['train']),
            'validation_count' => count($split['validation']),
            'window_from' => $matrix['window_from'],
            'window_to' => $matrix['window_to'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trainEventNaiveBayes(Journal $journal, MlModel $model): array
    {
        $events = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->orderBy('event_date')
            ->orderBy('id')
            ->get(['name', 'description', 'event_type', 'event_date']);

        if ($events->count() < $model->min_samples_required) {
            throw new RuntimeException(sprintf('Insufficient life events for %s: %d found, %d required.', $model->model_key, $events->count(), $model->min_samples_required));
        }

        $rows = $events->map(static fn(LifeEvent $e): array => [
            'date' => $e->event_date?->format('Y-m-d') ?? '1970-01-01',
            'text' => mb_trim($e->name . ' ' . ($e->description ?? '')),
            'label' => $e->event_type,
        ])->all();

        $valCount = max(1, (int) round(count($rows) * $this->config->temporalValidationRatio()));
        $trainRows = array_slice($rows, 0, count($rows) - $valCount);
        $valRows = array_slice($rows, count($rows) - $valCount);

        $fitted = $this->naiveBayes->fit(
            array_column($trainRows, 'text'),
            array_column($trainRows, 'label'),
        );

        $valLabels = array_column($valRows, 'label');
        $preds = array_map(fn(array $r): string => $this->naiveBayes->predict($fitted, $r['text'])['label'], $valRows);
        $metrics = $this->evaluator->multiclassAccuracy($valLabels, $preds);

        $counts = array_count_values(array_column($trainRows, 'label'));
        arsort($counts);
        $majorityLabel = (string) array_key_first($counts);
        $baseMetrics = $this->evaluator->multiclassAccuracy($valLabels, array_fill(0, count($valLabels), $majorityLabel));

        return [
            'artifact' => $fitted,
            'metrics' => $metrics,
            'baseline_metrics' => ['majority_class' => $baseMetrics],
            'beats_baseline' => $metrics['accuracy'] >= $baseMetrics['accuracy'],
            'sample_count' => count($rows),
            'train_count' => count($trainRows),
            'validation_count' => count($valRows),
            'window_from' => $rows[0]['date'],
            'window_to' => $rows[count($rows) - 1]['date'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trainKMeans(Journal $journal, MlModel $model, bool $includeSensitive): array
    {
        $matrix = $this->featureStore->buildDailyMatrix($journal, null, null, $includeSensitive);
        $this->featureStore->persistSnapshot($journal, $matrix);
        /** @var array<int, string> $features */
        $features = (array) ($model->feature_schema ?? []);
        $usable = $this->filterRowsWithAnyFeature($matrix['rows'], $features);

        if (count($usable) < $model->min_samples_required) {
            throw new RuntimeException(sprintf('Insufficient observations for %s: %d found, %d required.', $model->model_key, count($usable), $model->min_samples_required));
        }

        $numRows = $this->extractNumericRows($usable, $features);
        $fitted = $this->kmeans->fit($numRows, $features, (int) ($model->config['k'] ?? 3), (int) ($model->config['seed'] ?? 42));
        $sil = (float) ($fitted['silhouette_score'] ?? 0.0);

        return [
            'artifact' => $fitted,
            'metrics' => ['silhouette_score' => $sil, 'k' => $fitted['k']],
            'baseline_metrics' => ['min_silhouette_threshold' => 0.10],
            'beats_baseline' => $sil >= 0.10,
            'sample_count' => count($usable),
            'train_count' => count($usable),
            'validation_count' => 0,
            'window_from' => $matrix['window_from'],
            'window_to' => $matrix['window_to'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trainIsolationForest(Journal $journal, MlModel $model, bool $includeSensitive): array
    {
        $matrix = $this->featureStore->buildDailyMatrix($journal, null, null, $includeSensitive);
        $this->featureStore->persistSnapshot($journal, $matrix);
        /** @var array<int, string> $features */
        $features = (array) ($model->feature_schema ?? []);
        $usable = $this->filterRowsWithAnyFeature($matrix['rows'], $features);

        if (count($usable) < $model->min_samples_required) {
            throw new RuntimeException(sprintf('Insufficient observations for %s: %d found, %d required.', $model->model_key, count($usable), $model->min_samples_required));
        }

        $numRows = $this->extractNumericRows($usable, $features);
        $fitted = $this->isolationForest->fit(
            $numRows,
            $features,
            (int) ($model->config['num_trees'] ?? 60),
            (int) ($model->config['sample_size'] ?? 64),
            (float) ($model->config['threshold'] ?? 0.62),
            (int) ($model->config['seed'] ?? 42),
        );

        $anomalies = 0;
        foreach ($numRows as $nr) {
            if ($this->isolationForest->score($fitted, $nr)['is_anomaly']) {
                $anomalies++;
            }
        }
        $rate = count($numRows) > 0 ? round($anomalies / count($numRows), 4) : 0.0;

        return [
            'artifact' => $fitted,
            'metrics' => ['anomaly_rate' => $rate, 'anomalies_flagged' => $anomalies],
            'baseline_metrics' => ['expected_max_rate' => 0.35],
            'beats_baseline' => $rate <= 0.35,
            'sample_count' => count($usable),
            'train_count' => count($usable),
            'validation_count' => 0,
            'window_from' => $matrix['window_from'],
            'window_to' => $matrix['window_to'],
        ];
    }

    /**
     * @param  array<int, array<string, float|string|null>>  $rows
     * @param  array<int, string>  $features
     * @return array<int, array<string, float|null>>
     */
    private function extractNumericRows(array $rows, array $features): array
    {
        return array_map(static function (array $r) use ($features): array {
            $out = [];
            foreach ($features as $f) {
                $out[$f] = isset($r[$f]) && is_numeric($r[$f]) ? (float) $r[$f] : null;
            }

            return $out;
        }, $rows);
    }

    /**
     * @param  array<int, array<string, float|string|null>>  $rows
     * @param  array<int, string>  $features
     * @return array<int, array<string, float|string|null>>
     */
    private function filterRowsWithAnyFeature(array $rows, array $features): array
    {
        return array_values(array_filter($rows, static function (array $r) use ($features): bool {
            foreach ($features as $f) {
                if (isset($r[$f]) && is_numeric($r[$f])) {
                    return true;
                }
            }

            return false;
        }));
    }
}
