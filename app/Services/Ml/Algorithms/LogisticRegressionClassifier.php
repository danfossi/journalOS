<?php

declare(strict_types=1);

namespace App\Services\Ml\Algorithms;

use RuntimeException;

/**
 * Pure PHP 8.4 L2-regularized binary Logistic Regression trained with deterministic batch
 * gradient descent on standardized training-fold features.
 */
final class LogisticRegressionClassifier
{
    /**
     * @param  array<int, array<string, float|null>>  $rows
     * @param  array<int, string>  $features
     * @param  array<int, int>  $labels
     * @return array<string, mixed>
     */
    public function fit(
        array $rows,
        array $features,
        array $labels,
        float $l2 = 1.0,
        float $learningRate = 0.25,
        int $epochs = 250,
    ): array {
        $n = count($rows);
        $p = count($features);
        if ($n < 6 || $p === 0 || count($labels) !== $n) {
            throw new RuntimeException('Insufficient data to fit LogisticRegressionClassifier.');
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

        $w = array_fill(0, $p, 0.0);
        $b = 0.0;

        for ($ep = 0; $ep < $epochs; $ep++) {
            $gradW = array_fill(0, $p, 0.0);
            $gradB = 0.0;

            for ($i = 0; $i < $n; $i++) {
                $z = $b;
                for ($j = 0; $j < $p; $j++) {
                    $z += $w[$j] * $xStd[$i][$j];
                }
                $prob = $this->sigmoid($z);
                $err = $prob - ($labels[$i] > 0 ? 1.0 : 0.0);
                $gradB += $err;
                for ($j = 0; $j < $p; $j++) {
                    $gradW[$j] += $err * $xStd[$i][$j];
                }
            }

            $b -= $learningRate * ($gradB / $n);
            for ($j = 0; $j < $p; $j++) {
                $w[$j] -= $learningRate * (($gradW[$j] / $n) + ($l2 * $w[$j] / $n));
            }
        }

        $namedWeights = [];
        foreach ($features as $j => $f) {
            $namedWeights[$f] = round($w[$j], 6);
        }

        return [
            'algorithm' => 'logistic_regression',
            'features' => array_values($features),
            'intercept' => round($b, 6),
            'weights' => $namedWeights,
            'means' => array_map(static fn(float $v): float => round($v, 6), $means),
            'stds' => array_map(static fn(float $v): float => round($v, 6), $stds),
            'l2' => $l2,
        ];
    }

    /**
     * @param  array<string, mixed>  $model
     * @param  array<string, float|null>  $row
     */
    public function predictProba(array $model, array $row): float
    {
        $z = (float) ($model['intercept'] ?? 0.0);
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
            $z += $w * (($val - ($means[$f] ?? 0.0)) / $std);
        }

        return round($this->sigmoid($z), 4);
    }

    /**
     * @param  array<string, mixed>  $model
     * @param  array<string, float|null>  $row
     * @return array<string, float>
     */
    public function explain(array $model, array $row): array
    {
        $contrib = [];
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
            $contrib[$f] = round($w * (($val - ($means[$f] ?? 0.0)) / $std), 4);
        }

        uasort($contrib, static fn(float $a, float $b): int => abs($b) <=> abs($a));

        return $contrib;
    }

    private function sigmoid(float $z): float
    {
        $clamped = max(-30.0, min(30.0, $z));

        return 1.0 / (1.0 + exp(-$clamped));
    }
}
