<?php

declare(strict_types=1);

namespace App\Services\Ml\Domains;

use App\Models\Journal;
use App\Models\MlModel;
use App\Models\User;
use App\Services\Ml\Algorithms\IsolationForestDetector;
use App\Services\Ml\FeatureStore;
use App\Services\Ml\MlArtifactStore;
use App\Services\Ml\MlConfiguration;
use Throwable;

/**
 * Phase 4: Read-only ML overlay for Analytics (feature importance, Isolation Forest anomalies,
 * K-Means++ clusters). Never duplicates existing GetJournalAnalytics or AdvancedAnalyticsEngine math.
 */
final readonly class AnalyticsMlService
{
    public function __construct(
        private MlConfiguration $config = new MlConfiguration(),
        private MlArtifactStore $artifactStore = new MlArtifactStore(),
        private FeatureStore $featureStore = new FeatureStore(),
        private IsolationForestDetector $isolationForest = new IsolationForestDetector(),
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function analyzeOverlay(Journal $journal, User $owner, int $recentDays = 60): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return [
                'enabled' => false,
                'feature_importances' => [],
                'anomalies' => [],
                'clusters' => null,
            ];
        }

        $models = MlModel::query()
            ->where('journal_id', $journal->id)
            ->where('status', 'active')
            ->with('activeVersion')
            ->get()
            ->keyBy('model_key');

        $importances = [];
        foreach (['mood_forecaster', 'energy_forecaster', 'sleep_regressor', 'low_energy_risk_classifier'] as $key) {
            $m = $models->get($key);
            if ($m?->activeVersion === null) {
                continue;
            }
            try {
                $artifact = $this->artifactStore->load($m->activeVersion);
                /** @var array<string, float> $weights */
                $weights = (array) ($artifact['weights'] ?? []);
                arsort($weights);
                $absSum = array_sum(array_map(static fn(float $v): float => abs($v), $weights));
                $normalized = [];
                foreach ($weights as $feat => $w) {
                    $normalized[$feat] = $absSum > 1e-9 ? round(abs($w) / $absSum, 4) : 0.0;
                }
                arsort($normalized);
                $importances[$key] = [
                    'version' => $m->activeVersion->version,
                    'top_features' => array_slice($normalized, 0, 6, true),
                    'signed_weights' => array_slice($weights, 0, 6, true),
                ];
            } catch (Throwable) {
                continue;
            }
        }

        $anomalies = [];
        $isoModel = $models->get('multivariate_anomaly_detector');
        if ($isoModel?->activeVersion !== null) {
            try {
                $artifact = $this->artifactStore->load($isoModel->activeVersion);
                $from = now()->subDays(max(7, $recentDays))->toDateString();
                $matrix = $this->featureStore->buildDailyMatrix($journal, $from, null, $this->config->allowSensitiveFeatures($journal));
                foreach ($matrix['rows'] as $row) {
                    $num = [];
                    foreach ($row as $k => $v) {
                        if ($k !== 'date') {
                            $num[$k] = is_numeric($v) ? (float) $v : null;
                        }
                    }
                    $scored = $this->isolationForest->score($artifact, $num);
                    if ($scored['is_anomaly']) {
                        $topDev = array_slice($scored['deviations'], 0, 3, true);
                        $maxAbsDev = $topDev !== [] ? max(array_map(static fn(float $d): float => abs($d), $topDev)) : 0.0;
                        $anomalies[] = [
                            'date' => (string) $row['date'],
                            'score' => $scored['score'],
                            'taxonomy' => $maxAbsDev >= 3.0 ? 'statistical_outlier' : 'behavioral',
                            'top_deviations' => $topDev,
                        ];
                    }
                }
                usort($anomalies, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
            } catch (Throwable) {
                $anomalies = [];
            }
        }

        $clusters = null;
        $clusterModel = $models->get('behavioral_day_clusters');
        if ($clusterModel?->activeVersion !== null) {
            try {
                $artifact = $this->artifactStore->load($clusterModel->activeVersion);
                $clusters = [
                    'version' => $clusterModel->activeVersion->version,
                    'k' => (int) ($artifact['k'] ?? 0),
                    'silhouette_score' => (float) ($artifact['silhouette_score'] ?? 0.0),
                    'centroids' => array_map(static fn(array $c): array => [
                        'cluster_id' => (int) ($c['cluster_id'] ?? 0),
                        'size' => (int) ($c['size'] ?? 0),
                        'profile' => $c['profile'] ?? [],
                    ], (array) ($artifact['centroids'] ?? [])),
                ];
            } catch (Throwable) {
                $clusters = null;
            }
        }

        return [
            'enabled' => true,
            'feature_importances' => $importances,
            'anomalies' => array_slice($anomalies, 0, 20),
            'clusters' => $clusters,
        ];
    }
}
