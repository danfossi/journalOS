<?php

declare(strict_types=1);

namespace App\Services\Ml\Algorithms;

/**
 * Lightweight local semantic similarity combining sparse TF-IDF/bag-of-words cosine similarity,
 * token Jaccard overlap, and normalized edit similarity for duplicate event detection and entity resolution.
 */
final class SemanticSimilarityService
{
    private const array STOPWORDS = [
        'the', 'and', 'for', 'with', 'that', 'this', 'from', 'con', 'per', 'una', 'uno', 'del', 'della',
        'delle', 'degli', 'nel', 'nella', 'alle', 'alla', 'allo',
    ];

    /**
     * @return array{score: float, cosine: float, jaccard: float, string_similarity: float}
     */
    public function compare(string $textA, string $textB): array
    {
        $aNorm = mb_strtolower(mb_trim($textA), 'UTF-8');
        $bNorm = mb_strtolower(mb_trim($textB), 'UTF-8');

        if ($aNorm === '' || $bNorm === '') {
            return ['score' => 0.0, 'cosine' => 0.0, 'jaccard' => 0.0, 'string_similarity' => 0.0];
        }

        $tokA = $this->termCounts($aNorm);
        $tokB = $this->termCounts($bNorm);

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        foreach ($tokA as $t => $cnt) {
            $normA += $cnt * $cnt;
            if (isset($tokB[$t])) {
                $dot += $cnt * $tokB[$t];
            }
        }
        foreach ($tokB as $cnt) {
            $normB += $cnt * $cnt;
        }
        $cosine = ($normA > 0 && $normB > 0) ? $dot / (sqrt($normA) * sqrt($normB)) : 0.0;

        $keysA = array_keys($tokA);
        $keysB = array_keys($tokB);
        $unionCount = count(array_unique(array_merge($keysA, $keysB)));
        $intersectCount = count(array_intersect($keysA, $keysB));
        $jaccard = $unionCount > 0 ? $intersectCount / $unionCount : 0.0;

        $pct = 0.0;
        similar_text(mb_substr($aNorm, 0, 200), mb_substr($bNorm, 0, 200), $pct);
        $strSim = $pct / 100.0;

        $score = (0.50 * $cosine) + (0.25 * $jaccard) + (0.25 * $strSim);

        return [
            'score' => round($score, 4),
            'cosine' => round($cosine, 4),
            'jaccard' => round($jaccard, 4),
            'string_similarity' => round($strSim, 4),
        ];
    }

    /**
     * @param  array<int, array{id: int|string, text: string}>  $candidates
     * @return array<int, array{id: int|string, text: string, score: float}>
     */
    public function findSimilar(string $query, array $candidates, float $minScore = 0.45, int $limit = 10): array
    {
        $matches = [];
        foreach ($candidates as $cand) {
            $res = $this->compare($query, $cand['text']);
            if ($res['score'] >= $minScore) {
                $matches[] = [
                    'id' => $cand['id'],
                    'text' => $cand['text'],
                    'score' => $res['score'],
                ];
            }
        }

        usort($matches, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($matches, 0, max(1, $limit));
    }

    /**
     * @return array<string, int>
     */
    private function termCounts(string $normalized): array
    {
        $cleaned = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized);
        $parts = preg_split('/\s+/', mb_trim($cleaned)) ?: [];
        $counts = [];
        foreach ($parts as $tok) {
            if (mb_strlen($tok) < 2 || in_array($tok, self::STOPWORDS, true)) {
                continue;
            }
            $counts[$tok] = ($counts[$tok] ?? 0) + 1;
        }

        return $counts;
    }
}
