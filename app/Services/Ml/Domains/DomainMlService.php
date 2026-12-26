<?php

declare(strict_types=1);

namespace App\Services\Ml\Domains;

use App\Models\Decision;
use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\NutritionItem;
use App\Models\SocialInteraction;
use App\Models\User;
use App\Services\Ml\FeatureStore;
use App\Services\Ml\MlConfiguration;
use App\Services\Ml\MlEngine;

/**
 * Phase 6: Domain-specific ML readiness gate and insights.
 * Explicitly abstains on sparse or restricted domains instead of fabricating probabilities.
 */
final readonly class DomainMlService
{
    private const int MIN_DOMAIN_SAMPLES = 30;

    public function __construct(
        private MlEngine $engine = new MlEngine(),
        private MlConfiguration $config = new MlConfiguration(),
        private FeatureStore $featureStore = new FeatureStore(),
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function domainReadinessAndInsights(Journal $journal, User $owner): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['enabled' => false, 'domains' => []];
        }

        $entriesCount = JournalEntry::query()->where('journal_id', $journal->id)->count();
        $socialCount = SocialInteraction::query()->where('journal_id', $journal->id)->count();
        $healthMetricsCount = HealthMetric::query()->where('journal_id', $journal->id)->count();
        $nutritionCount = NutritionItem::query()->where('journal_id', $journal->id)->count();
        $goalsCount = Goal::query()->where('journal_id', $journal->id)->count();
        $decisionsCount = Decision::query()->where('journal_id', $journal->id)->count();
        $financeCount = FinancialTransaction::query()->where('journal_id', $journal->id)->count();

        $matrix = $this->featureStore->buildDailyMatrix($journal, null, null, false, 90);
        $latestRow = $matrix['rows'] !== [] ? $matrix['rows'][count($matrix['rows']) - 1] : [];

        $domains = [
            'health_sleep' => $this->evaluateDomain('sleep_regressor', $entriesCount, $journal, $owner, $latestRow),
            'emotional_wellbeing' => $this->evaluateDomain('mood_forecaster', $entriesCount, $journal, $owner, $latestRow),
            'productivity_work' => $this->evaluateDomain('low_energy_risk_classifier', $entriesCount, $journal, $owner, $latestRow),
            'social' => $socialCount >= self::MIN_DOMAIN_SAMPLES
                ? ['status' => 'ready_for_patterns', 'sample_count' => $socialCount, 'disclaimer' => 'Frequency patterns only; never infers other people\'s mental states.']
                : $this->insufficient($socialCount),
            'habits_substances' => [
                'status' => $this->config->allowSensitiveFeatures($journal) ? 'insufficient_data' : 'restricted_privacy',
                'sample_count' => 0,
                'message' => $this->config->allowSensitiveFeatures($journal)
                    ? 'Insufficient historical data for reliable ML modeling.'
                    : 'Sensitive features excluded from ML by default (privacy setting).',
            ],
            'health_biometrics' => $healthMetricsCount >= self::MIN_DOMAIN_SAMPLES ? ['status' => 'ready', 'sample_count' => $healthMetricsCount] : $this->insufficient($healthMetricsCount),
            'nutrition' => $nutritionCount >= self::MIN_DOMAIN_SAMPLES ? ['status' => 'ready', 'sample_count' => $nutritionCount] : $this->insufficient($nutritionCount),
            'goals' => $goalsCount >= self::MIN_DOMAIN_SAMPLES ? ['status' => 'ready', 'sample_count' => $goalsCount] : $this->insufficient($goalsCount),
            'decisions' => $decisionsCount >= self::MIN_DOMAIN_SAMPLES ? ['status' => 'ready', 'sample_count' => $decisionsCount] : $this->insufficient($decisionsCount),
            'finance' => $financeCount >= self::MIN_DOMAIN_SAMPLES ? ['status' => 'ready', 'sample_count' => $financeCount] : $this->insufficient($financeCount),
        ];

        return ['enabled' => true, 'domains' => $domains];
    }

    /**
     * @param  array<string, float|string|null>  $latestRow
     * @return array<string, mixed>
     */
    private function evaluateDomain(string $modelKey, int $sampleCount, Journal $journal, User $owner, array $latestRow): array
    {
        if ($sampleCount < self::MIN_DOMAIN_SAMPLES) {
            return $this->insufficient($sampleCount);
        }

        $infer = $this->engine->infer($journal, $owner, $modelKey, $latestRow, null, false);
        if (!$infer['ok']) {
            return [
                'status' => 'model_not_trained',
                'sample_count' => $sampleCount,
                'model_key' => $modelKey,
                'message' => $infer['message'] ?? 'No active model version yet.',
            ];
        }

        return [
            'status' => 'active',
            'sample_count' => $sampleCount,
            'model_key' => $modelKey,
            'prediction' => $infer,
            'disclaimer' => 'Observational ML estimate only — not medical advice or guaranteed outcome.',
        ];
    }

    /**
     * @return array{status: string, sample_count: int, min_required: int, message: string}
     */
    private function insufficient(int $count): array
    {
        return [
            'status' => 'insufficient_data',
            'sample_count' => $count,
            'min_required' => self::MIN_DOMAIN_SAMPLES,
            'message' => 'Insufficient historical data for reliable ML modeling.',
        ];
    }
}
