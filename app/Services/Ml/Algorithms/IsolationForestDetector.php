<?php

declare(strict_types=1);

namespace App\Services\Ml\Algorithms;

use RuntimeException;

/**
 * Pure PHP 8.4 deterministic Isolation Forest anomaly detector with exact path-length scoring
 * s(x, n) = 2^(-E(h(x)) / c(n)) and per-feature deviation explanations.
 */
final class IsolationForestDetector
{
    /**
     * @param  array<int, array<string, float|null>>  $rows
     * @param  array<int, string>  $features
     * @return array<string, mixed>
     */
    public function fit(
        array $rows,
        array $features,
        int $numTrees = 60,
        int $sampleSize = 64,
        float $threshold = 0.62,
        int $seed = 42,
    ): array {
        $n = count($rows);
        $p = count($features);
        if ($n < 10 || $p === 0) {
            throw new RuntimeException('Insufficient data to fit IsolationForestDetector.');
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

        $matrix = [];
        for ($i = 0; $i < $n; $i++) {
            $vec = [];
            foreach ($features as $j => $f) {
                $raw = $rows[$i][$f] ?? null;
                $vec[$j] = is_numeric($raw) ? (float) $raw : $means[$f];
            }
            $matrix[$i] = $vec;
        }

        $effSample = min($sampleSize, $n);
        $maxDepth = (int) max(1, ceil(log($effSample, 2)));
        $state = max(1, $seed);
        $trees = [];

        for ($t = 0; $t < $numTrees; $t++) {
            $sample = [];
            for ($s = 0; $s < $effSample; $s++) {
                $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
                $sample[] = $matrix[$state % $n];
            }
            $trees[] = $this->buildTree($sample, $p, 0, $maxDepth, $state);
        }

        return [
            'algorithm' => 'isolation_forest',
            'features' => array_values($features),
            'num_trees' => $numTrees,
            'sample_size' => $effSample,
            'threshold' => $threshold,
            'c_norm' => round($this->cFactor($effSample), 6),
            'means' => array_map(static fn(float $v): float => round($v, 6), $means),
            'stds' => array_map(static fn(float $v): float => round($v, 6), $stds),
            'trees' => $trees,
        ];
    }

    /**
     * @param  array<string, mixed>  $model
     * @param  array<string, float|null>  $row
     * @return array{score: float, is_anomaly: bool, deviations: array<string, float>}
     */
    public function score(array $model, array $row): array
    {
        /** @var array<int, string> $features */
        $features = (array) ($model['features'] ?? []);
        /** @var array<string, float> $means */
        $means = (array) ($model['means'] ?? []);
        /** @var array<string, float> $stds */
        $stds = (array) ($model['stds'] ?? []);
        /** @var array<int, array<string, mixed>> $trees */
        $trees = (array) ($model['trees'] ?? []);
        $cNorm = max(1e-6, (float) ($model['c_norm'] ?? 1.0));
        $threshold = (float) ($model['threshold'] ?? 0.62);

        $vec = [];
        $deviations = [];
        foreach ($features as $j => $f) {
            $raw = $row[$f] ?? null;
            $val = is_numeric($raw) ? (float) $raw : ($means[$f] ?? 0.0);
            $vec[$j] = $val;
            $std = ($stds[$f] ?? 1.0) > 1e-9 ? (float) $stds[$f] : 1.0;
            $deviations[$f] = round(($val - ($means[$f] ?? 0.0)) / $std, 3);
        }
        uasort($deviations, static fn(float $a, float $b): int => abs($b) <=> abs($a));

        $depthSum = 0.0;
        foreach ($trees as $tree) {
            $depthSum += $this->pathLength($vec, $tree, 0);
        }
        $avgDepth = count($trees) > 0 ? ($depthSum / count($trees)) : 0.0;
        $score = round(2.0 ** (-$avgDepth / $cNorm), 4);

        return [
            'score' => $score,
            'is_anomaly' => $score >= $threshold,
            'deviations' => $deviations,
        ];
    }

    /**
     * @param  array<int, array<int, float>>  $sample
     * @return array<string, mixed>
     */
    private function buildTree(array $sample, int $p, int $depth, int $maxDepth, int &$state): array
    {
        $n = count($sample);
        if ($depth >= $maxDepth || $n <= 1) {
            return ['leaf' => true, 'size' => $n];
        }

        $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
        $feat = $state % $p;

        $minV = INF;
        $maxV = -INF;
        foreach ($sample as $row) {
            $v = $row[$feat];
            if ($v < $minV) {
                $minV = $v;
            }
            if ($v > $maxV) {
                $maxV = $v;
            }
        }
        if (abs($maxV - $minV) < 1e-9) {
            return ['leaf' => true, 'size' => $n];
        }

        $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
        $split = $minV + (($state / 2147483647.0) * ($maxV - $minV));

        $left = [];
        $right = [];
        foreach ($sample as $row) {
            if ($row[$feat] < $split) {
                $left[] = $row;
            } else {
                $right[] = $row;
            }
        }

        if ($left === [] || $right === []) {
            return ['leaf' => true, 'size' => $n];
        }

        return [
            'leaf' => false,
            'f' => $feat,
            's' => round($split, 6),
            'l' => $this->buildTree($left, $p, $depth + 1, $maxDepth, $state),
            'r' => $this->buildTree($right, $p, $depth + 1, $maxDepth, $state),
        ];
    }

    /**
     * @param  array<int, float>  $vec
     * @param  array<string, mixed>  $node
     */
    private function pathLength(array $vec, array $node, int $depth): float
    {
        if (!empty($node['leaf'])) {
            return $depth + $this->cFactor((int) ($node['size'] ?? 1));
        }

        $feat = (int) ($node['f'] ?? 0);
        $split = (float) ($node['s'] ?? 0.0);
        /** @var array<string, mixed> $child */
        $child = ($vec[$feat] ?? 0.0) < $split ? (array) $node['l'] : (array) $node['r'];

        return $this->pathLength($vec, $child, $depth + 1);
    }

    private function cFactor(int $n): float
    {
        if ($n <= 1) {
            return 0.0;
        }
        if ($n === 2) {
            return 1.0;
        }

        return (2.0 * (log($n - 1) + 0.5772156649)) - ((2.0 * ($n - 1)) / $n);
    }
}
