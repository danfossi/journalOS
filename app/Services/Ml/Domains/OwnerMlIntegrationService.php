<?php

declare(strict_types=1);

namespace App\Services\Ml\Domains;

use App\Models\Journal;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Services\Ml\MlConfiguration;

/**
 * Phase 5: Bridges trained ML outputs into Owner Intelligence and the 20-section Self-Analysis Report.
 * Strictly tags ML-derived findings as hypotheses — never diagnoses or verified facts.
 */
final readonly class OwnerMlIntegrationService
{
    public function __construct(
        private MlConfiguration $config = new MlConfiguration(),
    ) {}

    /**
     * @return array{
     *   enabled: bool,
     *   active_models: int,
     *   behavioral_hypotheses: array<int, string>,
     *   predictive_hypotheses: array<int, string>,
     *   anomaly_hypotheses: array<int, string>
     * }
     */
    public function summarizeForSelfAnalysis(Journal $journal): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return [
                'enabled' => false,
                'active_models' => 0,
                'behavioral_hypotheses' => [],
                'predictive_hypotheses' => [],
                'anomaly_hypotheses' => [],
            ];
        }

        $activeModels = MlModel::query()
            ->where('journal_id', $journal->id)
            ->where('status', 'active')
            ->with('activeVersion')
            ->get();

        $behavioral = [];
        $predictive = [];
        $anomalies = [];

        $clusterModel = $activeModels->firstWhere('model_key', 'behavioral_day_clusters');
        if ($clusterModel?->activeVersion !== null) {
            $sil = $clusterModel->activeVersion->evaluation_metrics['silhouette_score'] ?? null;
            $k = $clusterModel->activeVersion->evaluation_metrics['k'] ?? null;
            $behavioral[] = sprintf(
                '[ML Hypothesis] Behavioral day clustering v%d identified k=%s observational day profiles (silhouette=%s). Not a clinical categorization.',
                $clusterModel->activeVersion->version,
                (string) ($k ?? '?'),
                $sil !== null ? number_format((float) $sil, 2) : 'n/a',
            );
        }

        $recentPreds = MlPrediction::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('predicted_at')
            ->limit(10)
            ->get();

        foreach ($recentPreds as $pred) {
            if ($pred->prediction_type === 'anomaly_detection' && $pred->predicted_label === 'anomaly') {
                $anomalies[] = sprintf(
                    '[ML Hypothesis] Multivariate anomaly flagged (%s, score=%.2f): %s',
                    $pred->target_date?->format('Y-m-d') ?? 'recent',
                    (float) ($pred->predicted_value ?? 0.0),
                    (string) ($pred->explanation_text ?? ''),
                );
            } elseif (in_array($pred->prediction_type, ['forecasting', 'regression', 'classification'], true)) {
                $predictive[] = sprintf(
                    '[ML Hypothesis] %s (%s): %s',
                    $pred->target_metric ?? $pred->domain,
                    $pred->target_date?->format('Y-m-d') ?? 'latest',
                    (string) ($pred->explanation_text ?? ''),
                );
            }
        }

        return [
            'enabled' => true,
            'active_models' => $activeModels->count(),
            'behavioral_hypotheses' => array_slice($behavioral, 0, 3),
            'predictive_hypotheses' => array_slice($predictive, 0, 5),
            'anomaly_hypotheses' => array_slice($anomalies, 0, 4),
        ];
    }
}
