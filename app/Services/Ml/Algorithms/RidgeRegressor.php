<?php

declare(strict_types=1);

namespace App\Services\Ml\Algorithms;

use RuntimeException;

/**
 * Pure PHP 8.4 closed-form L2-regularized Ridge Regression solved via Gaussian elimination
 * with partial pivoting on standardized features (training-fold means/stds only).
 * Provides exact additive linear feature contributions (linear SHAP).
 */
final class RidgeRegressor
{
    /**
     * @param  array<int, array<string, float|null>>  $rows
     * @param  array<int, string>  $features
     * @param  array<int, float>  $targets
     * @return array<string, mixed>
     */
    public function fit(array $rows, array $features, array $targets, float $alpha = 1.0): array
    {
        $n = count($rows);
        $p = count($features);
        if ($n < 3 || $p === 0 || count($targets) !== $n) {
            throw new RuntimeException('Insufficient data to fit RidgeRegressor.');
        }

        $means = [];
        $stds = [];
        foreach ($features as $f) {
            $vals = [];
            foreach ($rows as $r) {
                if (isset($r[$f]) && is_numeric($r[$f])) {
                    $vals[] = (float) $r[$f];
                }
            }
            $mean = $vals !== [] ? array_sum($vals) / count($vals) : 0.0;
            $var = 0.0;
            foreach ($vals as $v) {
                $d = $v - $mean;
                $var += $d * $d;
            }
            $std = count($vals) > 1 ? sqrt($var / count($vals)) : 1.0;
            $means[$f] = $mean;
            $stds[$f] = $std > 1e-9 ? $std : 1.0;
        }

        $yMean = array_sum($targets) / $n;
        $xStd = [];
        for ($i = 0; $i < $n; $i++) {
            $vec = [];
            foreach ($features as $j => $f) {
                $raw = $rows[$i][$f] ?? null;
                $val = is_numeric($raw) ? (float) $raw : $means[$f];
                $vec[$j] = ($val - $means[$f]) / $stds[$f];
            }
            $xStd[$i] = $vec;
        }

        // Normal equations: (X^T X + alpha * I) w = X^T (y - yMean)
        $a = array_fill(0, $p, array_fill(0, $p, 0.0));
        $b = array_fill(0, $p, 0.0);

        for ($i = 0; $i < $n; $i++) {
            $yc = $targets[$i] - $yMean;
            for ($j = 0; $j < $p; $j++) {
                $b[$j] += $xStd[$i][$j] * $yc;
                for ($k = $j; $k < $p; $k++) {
                    $a[$j][$k] += $xStd[$i][$j] * $xStd[$i][$k];
                }
            }
        }
        for ($j = 0; $j < $p; $j++) {
            $a[$j][$j] += max(1e-6, $alpha);
            for ($k = 0; $k < $j; $k++) {
                $a[$j][$k] = $a[$k][$j];
            }
        }

        $weights = $this->solveLinearSystem($a, $b, $p);
        $namedWeights = [];
        foreach ($features as $j => $f) {
            $namedWeights[$f] = round($weights[$j], 6);
        }

        return [
            'algorithm' => 'ridge_regression',
            'features' => array_values($features),
            'intercept' => round($yMean, 6),
            'weights' => $namedWeights,
            'means' => array_map(static fn(float $v): float => round($v, 6), $means),
            'stds' => array_map(static fn(float $v): float => round($v, 6), $stds),
            'alpha' => $alpha,
        ];
    }

    /**
     * @param  array<string, mixed>  $model
     * @param  array<string, float|null>  $row
     */
    public function predict(array $model, array $row): float
    {
        $pred = (float) ($model['intercept'] ?? 0.0);
        /** @var array<string, float> $weights */
        $weights = (array) ($model['weights'] ?? []);
        /** @var array<string, float> $means */
        $means = (array) ($model['means'] ?? []);
        /** @var array<string, float> $stds */
        $stds = (array) ($model['stds'] ?? []);

        foreach ($weights as $f => $w) {
            $raw = $row[$f] ?? null;
            $val = is_numeric($raw) ? (float) $raw : ($means[$f] ?? 0.0);
            $std = ($stds[$f] ?? 1.0) > 1e-9 ? (float) $stds[$f] : 1.0;
            $pred += $w * (($val - ($means[$f] ?? 0.0)) / $std);
        }

        return round($pred, 4);
    }

    /**
     * Returns exact additive linear contributions per feature sorted by absolute impact.
     *
     * @param  array<string, mixed>  $model
     * @param  array<string, float|null>  $row
     * @return array<string, float>
     */
    public function explain(array $model, array $row): array
    {
        $contributions = [];
        /** @var array<string, float> $weights */
        $weights = (array) ($model['weights'] ?? []);
        /** @var array<string, float> $means */
        $means = (array) ($model['means'] ?? []);
        /** @var array<string, float> $stds */
        $stds = (array) ($model['stds'] ?? []);

        foreach ($weights as $f => $w) {
            $raw = $row[$f] ?? null;
            $val = is_numeric($raw) ? (float) $raw : ($means[$f] ?? 0.0);
            $std = ($stds[$f] ?? 1.0) > 1e-9 ? (float) $stds[$f] : 1.0;
            $contributions[$f] = round($w * (($val - ($means[$f] ?? 0.0)) / $std), 4);
        }

        uasort($contributions, static fn(float $a, float $b): int => abs($b) <=> abs($a));

        return $contributions;
    }

    /**
     * @param  array<int, array<int, float>>  $a
     * @param  array<int, float>  $b
     * @return array<int, float>
     */
    private function solveLinearSystem(array $a, array $b, int $p): array
    {
        for ($i = 0; $i < $p; $i++) {
            $maxRow = $i;
            $maxVal = abs($a[$i][$i]);
            for ($k = $i + 1; $k < $p; $k++) {
                if (abs($a[$k][$i]) > $maxVal) {
                    $maxVal = abs($a[$k][$i]);
                    $maxRow = $k;
                }
            }
            if ($maxRow !== $i) {
                [$a[$i], $a[$maxRow]] = [$a[$maxRow], $a[$i]];
                [$b[$i], $b[$maxRow]] = [$b[$maxRow], $b[$i]];
            }
            $pivot = $a[$i][$i];
            if (abs($pivot) < 1e-12) {
                continue;
            }
            for ($k = $i + 1; $k < $p; $k++) {
                $factor = $a[$k][$i] / $pivot;
                for ($j = $i; $j < $p; $j++) {
                    $a[$k][$j] -= $factor * $a[$i][$j];
                }
                $b[$k] -= $factor * $b[$i];
            }
        }

        $x = array_fill(0, $p, 0.0);
        for ($i = $p - 1; $i >= 0; $i--) {
            $sum = $b[$i];
            for ($j = $i + 1; $j < $p; $j++) {
                $sum -= $a[$i][$j] * $x[$j];
            }
            $x[$i] = abs($a[$i][$i]) > 1e-12 ? ($sum / $a[$i][$i]) : 0.0;
        }

        return $x;
    }
}
