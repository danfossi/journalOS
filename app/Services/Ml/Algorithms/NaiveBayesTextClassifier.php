<?php

declare(strict_types=1);

namespace App\Services\Ml\Algorithms;

use RuntimeException;

/**
 * Pure PHP 8.4 Laplace-smoothed Multinomial Naive Bayes text classifier with bilingual IT/EN
 * stopword filtering and per-prediction token explanations.
 */
final class NaiveBayesTextClassifier
{
    private const array STOPWORDS = [
        'the', 'and', 'for', 'with', 'that', 'this', 'from', 'have', 'was', 'were', 'not', 'but', 'are', 'you',
        'che', 'per', 'con', 'una', 'uno', 'del', 'della', 'delle', 'degli', 'nel', 'nella', 'sono', 'stato',
        'stata', 'anche', 'come', 'piu', 'molto', 'oggi', 'ieri', 'dopo', 'prima', 'alle', 'alla', 'allo',
    ];

    /**
     * @param  array<int, string>  $texts
     * @param  array<int, string>  $labels
     * @return array<string, mixed>
     */
    public function fit(array $texts, array $labels, float $alpha = 1.0): array
    {
        $n = count($texts);
        if ($n < 3 || count($labels) !== $n) {
            throw new RuntimeException('Insufficient texts to fit NaiveBayesTextClassifier.');
        }

        $classDocs = [];
        $tokenCounts = [];
        $classTotals = [];
        $vocab = [];

        for ($i = 0; $i < $n; $i++) {
            $label = $labels[$i];
            $classDocs[$label] = ($classDocs[$label] ?? 0) + 1;
            $classTotals[$label] = $classTotals[$label] ?? 0;
            $tokenCounts[$label] = $tokenCounts[$label] ?? [];

            foreach ($this->tokenize($texts[$i]) as $tok) {
                $vocab[$tok] = true;
                $tokenCounts[$label][$tok] = ($tokenCounts[$label][$tok] ?? 0) + 1;
                $classTotals[$label]++;
            }
        }

        return [
            'algorithm' => 'multinomial_naive_bayes',
            'alpha' => $alpha,
            'total_docs' => $n,
            'vocab_size' => count($vocab),
            'class_docs' => $classDocs,
            'class_totals' => $classTotals,
            'token_counts' => $tokenCounts,
        ];
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array{label: string, probability: float, scores: array<string, float>, top_tokens: array<string, float>}
     */
    public function predict(array $model, string $text): array
    {
        $alpha = (float) ($model['alpha'] ?? 1.0);
        $totalDocs = max(1, (int) ($model['total_docs'] ?? 1));
        $vocabSize = max(1, (int) ($model['vocab_size'] ?? 1));
        /** @var array<string, int> $classDocs */
        $classDocs = (array) ($model['class_docs'] ?? []);
        /** @var array<string, int> $classTotals */
        $classTotals = (array) ($model['class_totals'] ?? []);
        /** @var array<string, array<string, int>> $tokenCounts */
        $tokenCounts = (array) ($model['token_counts'] ?? []);

        $tokens = $this->tokenize($text);
        $logScores = [];
        $tokenContributions = [];

        foreach ($classDocs as $label => $docCount) {
            $score = log($docCount / $totalDocs);
            $denom = ($classTotals[$label] ?? 0) + ($alpha * $vocabSize);
            $contribs = [];
            foreach ($tokens as $tok) {
                $cnt = $tokenCounts[$label][$tok] ?? 0;
                $ll = log(($cnt + $alpha) / $denom);
                $score += $ll;
                $contribs[$tok] = round(($contribs[$tok] ?? 0.0) + $ll, 4);
            }
            $logScores[$label] = $score;
            $tokenContributions[$label] = $contribs;
        }

        if ($logScores === []) {
            return ['label' => 'unknown', 'probability' => 0.0, 'scores' => [], 'top_tokens' => []];
        }

        arsort($logScores);
        $bestLabel = (string) array_key_first($logScores);
        $maxLog = $logScores[$bestLabel];
        $expSum = 0.0;
        $probs = [];
        foreach ($logScores as $label => $ls) {
            $e = exp(max(-30.0, $ls - $maxLog));
            $probs[$label] = $e;
            $expSum += $e;
        }
        foreach ($probs as $label => $e) {
            $probs[$label] = round($expSum > 0 ? $e / $expSum : 0.0, 4);
        }

        $topToks = $tokenContributions[$bestLabel] ?? [];
        arsort($topToks);

        return [
            'label' => $bestLabel,
            'probability' => $probs[$bestLabel] ?? 0.0,
            'scores' => $probs,
            'top_tokens' => array_slice($topToks, 0, 8, true),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $text): array
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $cleaned = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $lower);
        $parts = preg_split('/\s+/', mb_trim($cleaned)) ?: [];

        $out = [];
        foreach ($parts as $tok) {
            if (mb_strlen($tok) < 3) {
                continue;
            }
            if (in_array($tok, self::STOPWORDS, true)) {
                continue;
            }
            $out[] = $tok;
        }

        return $out;
    }
}
