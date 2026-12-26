<?php

declare(strict_types=1);

namespace App\Services\Ml\Algorithms;

use RuntimeException;

/**
 * Pure PHP 8.4 deterministic K-Means++ clusterer on standardized features with Silhouette score
 * and interpretable centroid descriptions. Never labels clusters as psychological diagnoses.
 */
final class KMeansClusterer
{
    /**
     * @param  array<int, array<string, float|null>>  $rows
     * @param  array<int, string>  $features
     * @return array<string, mixed>
     */
    public function fit(array $rows, array $features, int $k = 3, int $seed = 42, int $maxIter = 40): array
    {
        $n = count($rows);
        $p = count($features);
        $k = max(2, min($k, max(2, $n - 1)));
        if ($n < 6 || $p === 0) {
            throw new RuntimeException('Insufficient data to fit KMeansClusterer.');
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

        // Deterministic seeded K-Means++ initialization
        $state = max(1, $seed);
        $firstIdx = $state % $n;
        $centroids = [$xStd[$firstIdx]];

        while (count($centroids) < $k) {
            $dists = [];
            $sumD = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $minD = INF;
                foreach ($centroids as $c) {
                    $d = $this->sqDist($xStd[$i], $c);
                    if ($d < $minD) {
                        $minD = $d;
                    }
                }
                $dists[$i] = $minD;
                $sumD += $minD;
            }
            $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
            $target = $sumD > 0 ? ($state / 2147483647.0) * $sumD : 0.0;
            $acc = 0.0;
            $picked = 0;
            for ($i = 0; $i < $n; $i++) {
                $acc += $dists[$i];
                if ($acc >= $target) {
                    $picked = $i;
                    break;
                }
            }
            $centroids[] = $xStd[$picked];
        }

        $assignments = array_fill(0, $n, 0);
        for ($it = 0; $it < $maxIter; $it++) {
            $changed = false;
            for ($i = 0; $i < $n; $i++) {
                $best = 0;
                $bestD = INF;
                for ($c = 0; $c < $k; $c++) {
                    $d = $this->sqDist($xStd[$i], $centroids[$c]);
                    if ($d < $bestD) {
                        $bestD = $d;
                        $best = $c;
                    }
                }
                if ($assignments[$i] !== $best) {
                    $assignments[$i] = $best;
                    $changed = true;
                }
            }

            $sums = array_fill(0, $k, array_fill(0, $p, 0.0));
            $counts = array_fill(0, $k, 0);
            for ($i = 0; $i < $n; $i++) {
                $c = $assignments[$i];
                $counts[$c]++;
                for ($j = 0; $j < $p; $j++) {
                    $sums[$c][$j] += $xStd[$i][$j];
                }
            }
            for ($c = 0; $c < $k; $c++) {
                if ($counts[$c] > 0) {
                    for ($j = 0; $j < $p; $j++) {
                        $centroids[$c][$j] = $sums[$c][$j] / $counts[$c];
                    }
                }
            }

            if (!$changed) {
                break;
            }
        }

        $namedCentroids = [];
        $clusterSizes = array_fill(0, $k, 0);
        foreach ($assignments as $a) {
            $clusterSizes[$a]++;
        }
        for ($c = 0; $c < $k; $c++) {
            $profile = [];
            foreach ($features as $j => $f) {
                $profile[$f] = round($means[$f] + ($centroids[$c][$j] * $stds[$f]), 3);
            }
            $namedCentroids[$c] = [
                'cluster_id' => $c,
                'size' => $clusterSizes[$c],
                'std_center' => array_map(static fn(float $v): float => round($v, 6), $centroids[$c]),
                'profile' => $profile,
            ];
        }

        return [
            'algorithm' => 'kmeans_pp',
            'features' => array_values($features),
            'k' => $k,
            'means' => array_map(static fn(float $v): float => round($v, 6), $means),
            'stds' => array_map(static fn(float $v): float => round($v, 6), $stds),
            'centroids' => $namedCentroids,
            'assignments' => $assignments,
            'silhouette_score' => $this->silhouetteScore($xStd, $assignments, $k),
        ];
    }

    /**
     * @param  array<string, mixed>  $model
     * @param  array<string, float|null>  $row
     * @return array{cluster_id: int, distance: float, profile: array<string, float>}
     */
    public function predict(array $model, array $row): array
    {
        /** @var array<int, string> $features */
        $features = (array) ($model['features'] ?? []);
        /** @var array<string, float> $means */
        $means = (array) ($model['means'] ?? []);
        /** @var array<string, float> $stds */
        $stds = (array) ($model['stds'] ?? []);
        /** @var array<int, array<string, mixed>> $centroids */
        $centroids = (array) ($model['centroids'] ?? []);

        $vec = [];
        foreach ($features as $j => $f) {
            $raw = $row[$f] ?? null;
            $val = is_numeric($raw) ? (float) $raw : ($means[$f] ?? 0.0);
            $std = ($stds[$f] ?? 1.0) > 1e-9 ? (float) $stds[$f] : 1.0;
            $vec[$j] = ($val - ($means[$f] ?? 0.0)) / $std;
        }

        $bestId = 0;
        $bestDist = INF;
        $bestProfile = [];
        foreach ($centroids as $c) {
            /** @var array<int, float> $center */
            $center = (array) ($c['std_center'] ?? []);
            $d = sqrt($this->sqDist($vec, $center));
            if ($d < $bestDist) {
                $bestDist = $d;
                $bestId = (int) ($c['cluster_id'] ?? 0);
                /** @var array<string, float> $prof */
                $prof = (array) ($c['profile'] ?? []);
                $bestProfile = $prof;
            }
        }

        return [
            'cluster_id' => $bestId,
            'distance' => round($bestDist, 4),
            'profile' => $bestProfile,
        ];
    }

    /**
     * @param  array<int, array<int, float>>  $xStd
     * @param  array<int, int>  $assignments
     */
    private function silhouetteScore(array $xStd, array $assignments, int $k): float
    {
        $n = count($xStd);
        if ($n < 4 || $k < 2) {
            return 0.0;
        }

        $limit = min($n, 250);
        $scores = [];
        for ($i = 0; $i < $limit; $i++) {
            $ci = $assignments[$i];
            $sameSum = 0.0;
            $sameCnt = 0;
            $otherSums = array_fill(0, $k, 0.0);
            $otherCnts = array_fill(0, $k, 0);

            for ($j = 0; $j < $limit; $j++) {
                if ($i === $j) {
                    continue;
                }
                $d = sqrt($this->sqDist($xStd[$i], $xStd[$j]));
                $cj = $assignments[$j];
                if ($cj === $ci) {
                    $sameSum += $d;
                    $sameCnt++;
                } else {
                    $otherSums[$cj] += $d;
                    $otherCnts[$cj]++;
                }
            }

            $a = $sameCnt > 0 ? $sameSum / $sameCnt : 0.0;
            $b = INF;
            for ($c = 0; $c < $k; $c++) {
                if ($c !== $ci && $otherCnts[$c] > 0) {
                    $avg = $otherSums[$c] / $otherCnts[$c];
                    if ($avg < $b) {
                        $b = $avg;
                    }
                }
            }
            if (!is_finite($b)) {
                continue;
            }
            $denom = max($a, $b);
            $scores[] = $denom > 1e-12 ? ($b - $a) / $denom : 0.0;
        }

        return $scores !== [] ? round(array_sum($scores) / count($scores), 4) : 0.0;
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    private function sqDist(array $a, array $b): float
    {
        $sum = 0.0;
        $len = count($a);
        for ($i = 0; $i < $len; $i++) {
            $d = $a[$i] - ($b[$i] ?? 0.0);
            $sum += $d * $d;
        }

        return $sum;
    }
}
