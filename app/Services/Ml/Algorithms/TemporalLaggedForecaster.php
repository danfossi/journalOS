<?php

declare(strict_types=1);

namespace App\Services\Ml\Algorithms;

use App\Services\Ml\EvaluationEngine;

/**
 * Temporal lagged forecaster built on RidgeRegressor with strict temporal holdout evaluation
 * against Naive Persistence and Training-Mean baselines plus empirical residual intervals.
 */
final readonly class TemporalLaggedForecaster
{
    public function __construct(
        private RidgeRegressor $ridge = new RidgeRegressor(),
        private EvaluationEngine $evaluator = new EvaluationEngine(),
    ) {}

    /**
     * @param  array<int, array<string, float|string|null>>  $rows
     * @param  array<int, string>  $features
     * @return array{
     *   artifact: array<string, mixed>,
     *   metrics: array<string, mixed>,
     *   baseline_metrics: array<string, mixed>,
     *   beats_baseline: bool,
     *   train_count: int,
     *   validation_count: int
     * }
     */
    public function fitAndEvaluate(
        array $rows,
        array $features,
        string $targetKey,
        float $alpha = 1.5,
        float $valRatio = 0.20,
    ): array {
        $usable = [];
        foreach ($rows as $row) {
            $y = $row[$targetKey] ?? null;
            if (!is_numeric($y)) {
                continue;
            }
            $usable[] = $row;
        }

        $split = $this->evaluator->temporalSplit($usable, $valRatio);
        $trainRows = $split['train'];
        $valRows = $split['validation'];

        $yTrain = array_map(static fn(array $r): float => (float) $r[$targetKey], $trainRows);
        $yVal = array_map(static fn(array $r): float => (float) $r[$targetKey], $valRows);
        $trainMean = array_sum($yTrain) / max(1, count($yTrain));

        /** @var array<int, array<string, float|null>> $xTrain */
        $xTrain = array_map(static function (array $r) use ($features): array {
            $out = [];
            foreach ($features as $f) {
                $out[$f] = isset($r[$f]) && is_numeric($r[$f]) ? (float) $r[$f] : null;
            }

            return $out;
        }, $trainRows);

        $fitted = $this->ridge->fit($xTrain, $features, $yTrain, $alpha);

        $preds = [];
        $naivePreds = [];
        $errors = [];
        $lastTrainY = $yTrain[count($yTrain) - 1];

        foreach ($valRows as $idx => $vr) {
            $in = [];
            foreach ($features as $f) {
                $in[$f] = isset($vr[$f]) && is_numeric($vr[$f]) ? (float) $vr[$f] : null;
            }
            $p = $this->ridge->predict($fitted, $in);
            $preds[] = $p;
            $errors[] = $yVal[$idx] - $p;
            $naivePreds[] = $idx === 0 ? $lastTrainY : $yVal[$idx - 1];
        }

        $meanBaselinePreds = array_fill(0, count($yVal), $trainMean);
        $metrics = $this->evaluator->regressionMetrics($yVal, $preds);
        $naiveMetrics = $this->evaluator->regressionMetrics($yVal, $naivePreds);
        $meanMetrics = $this->evaluator->regressionMetrics($yVal, $meanBaselinePreds);
        $quantiles = $this->evaluator->residualQuantiles($errors);

        $bestBaselineMae = min($naiveMetrics['mae'], $meanMetrics['mae']);
        $beatsBaseline = $metrics['mae'] <= $bestBaselineMae * 1.02;

        $fitted['residual_quantiles'] = $quantiles;
        $fitted['target'] = $targetKey;

        return [
            'artifact' => $fitted,
            'metrics' => array_merge($metrics, ['interval_p10' => $quantiles['p10'], 'interval_p90' => $quantiles['p90']]),
            'baseline_metrics' => [
                'naive_persistence' => $naiveMetrics,
                'training_mean' => $meanMetrics,
                'best_baseline_mae' => $bestBaselineMae,
            ],
            'beats_baseline' => $beatsBaseline,
            'train_count' => count($trainRows),
            'validation_count' => count($valRows),
        ];
    }
}
