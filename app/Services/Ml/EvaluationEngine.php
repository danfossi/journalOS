<?php

declare(strict_types=1);

namespace App\Services\Ml;

use RuntimeException;

/**
 * Temporal validation, leakage verification, classification/regression/forecasting metrics,
 * and baseline comparison engine.
 */
final class EvaluationEngine
{
    /**
     * Split chronologically ordered rows strictly into earlier train and later validation sets.
     *
     * @template T of array<string, mixed>
     *
     * @param  array<int, T>  $rows
     * @return array{train: array<int, T>, validation: array<int, T>}
     */
    public function temporalSplit(array $rows, float $validationRatio = 0.20): array
    {
        $n = count($rows);
        if ($n < 5) {
            throw new RuntimeException('Insufficient rows for temporal holdout split.');
        }

        $valCount = max(1, (int) round($n * max(0.10, min(0.40, $validationRatio))));
        $trainCount = $n - $valCount;
        if ($trainCount < 2) {
            throw new RuntimeException('Training split too small after temporal holdout.');
        }

        $train = array_slice($rows, 0, $trainCount);
        $validation = array_slice($rows, $trainCount);

        $lastTrainDate = $train[$trainCount - 1]['date'] ?? null;
        $firstValDate = $validation[0]['date'] ?? null;
        if (is_string($lastTrainDate) && is_string($firstValDate) && $lastTrainDate >= $firstValDate) {
            throw new RuntimeException('Temporal leakage detected: validation dates must strictly follow training dates.');
        }

        return [
            'train' => $train,
            'validation' => $validation,
        ];
    }

    /**
     * @param  array<int, float>  $actuals
     * @param  array<int, float>  $predictions
     * @return array{mae: float, rmse: float, r2: float, count: int}
     */
    public function regressionMetrics(array $actuals, array $predictions): array
    {
        $n = min(count($actuals), count($predictions));
        if ($n === 0) {
            return ['mae' => 0.0, 'rmse' => 0.0, 'r2' => 0.0, 'count' => 0];
        }

        $absSum = 0.0;
        $sqSum = 0.0;
        $meanY = array_sum(array_slice($actuals, 0, $n)) / $n;
        $ssTot = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $err = $actuals[$i] - $predictions[$i];
            $absSum += abs($err);
            $sqSum += $err * $err;
            $diff = $actuals[$i] - $meanY;
            $ssTot += $diff * $diff;
        }

        $r2 = $ssTot > 1e-12 ? (1.0 - ($sqSum / $ssTot)) : 0.0;

        return [
            'mae' => round($absSum / $n, 4),
            'rmse' => round(sqrt($sqSum / $n), 4),
            'r2' => round($r2, 4),
            'count' => $n,
        ];
    }

    /**
     * @param  array<int, int>  $actuals
     * @param  array<int, int>  $predictedLabels
     * @param  array<int, float>|null  $probabilities
     * @return array{accuracy: float, precision: float, recall: float, f1: float, brier: float|null, confusion: array{tp: int, fp: int, tn: int, fn: int}, count: int}
     */
    public function binaryClassificationMetrics(array $actuals, array $predictedLabels, ?array $probabilities = null): array
    {
        $n = min(count($actuals), count($predictedLabels));
        if ($n === 0) {
            return [
                'accuracy' => 0.0,
                'precision' => 0.0,
                'recall' => 0.0,
                'f1' => 0.0,
                'brier' => null,
                'confusion' => ['tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0],
                'count' => 0,
            ];
        }

        $tp = 0;
        $fp = 0;
        $tn = 0;
        $fn = 0;
        $brierSum = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $y = $actuals[$i] > 0 ? 1 : 0;
            $p = $predictedLabels[$i] > 0 ? 1 : 0;
            if ($y === 1 && $p === 1) {
                $tp++;
            } elseif ($y === 0 && $p === 1) {
                $fp++;
            } elseif ($y === 0 && $p === 0) {
                $tn++;
            } else {
                $fn++;
            }
            if ($probabilities !== null && isset($probabilities[$i])) {
                $d = $probabilities[$i] - $y;
                $brierSum += $d * $d;
            }
        }

        $acc = ($tp + $tn) / $n;
        $prec = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : 0.0;
        $rec = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : 0.0;
        $f1 = ($prec + $rec) > 0 ? (2.0 * $prec * $rec) / ($prec + $rec) : 0.0;

        return [
            'accuracy' => round($acc, 4),
            'precision' => round($prec, 4),
            'recall' => round($rec, 4),
            'f1' => round($f1, 4),
            'brier' => $probabilities !== null ? round($brierSum / $n, 4) : null,
            'confusion' => ['tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn],
            'count' => $n,
        ];
    }

    /**
     * @param  array<int, string>  $actuals
     * @param  array<int, string>  $predictions
     * @return array{accuracy: float, count: int}
     */
    public function multiclassAccuracy(array $actuals, array $predictions): array
    {
        $n = min(count($actuals), count($predictions));
        if ($n === 0) {
            return ['accuracy' => 0.0, 'count' => 0];
        }
        $correct = 0;
        for ($i = 0; $i < $n; $i++) {
            if ($actuals[$i] === $predictions[$i]) {
                $correct++;
            }
        }

        return [
            'accuracy' => round($correct / $n, 4),
            'count' => $n,
        ];
    }

    /**
     * @param  array<int, float>  $errors
     * @return array{p10: float, p90: float}
     */
    public function residualQuantiles(array $errors): array
    {
        if ($errors === []) {
            return ['p10' => -0.5, 'p90' => 0.5];
        }
        sort($errors);
        $n = count($errors);
        $i10 = max(0, min($n - 1, (int) floor(0.10 * ($n - 1))));
        $i90 = max(0, min($n - 1, (int) floor(0.90 * ($n - 1))));

        return [
            'p10' => round($errors[$i10], 4),
            'p90' => round($errors[$i90], 4),
        ];
    }
}
