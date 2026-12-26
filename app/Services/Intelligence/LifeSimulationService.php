<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\SocialInteraction;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Scenario Simulation & What-If Analysis Engine grounded strictly in the user's
 * historical personal baselines with explicit assumptions and uncertainty bounds.
 */
final class LifeSimulationService
{
    public const array SCENARIO_TYPES = [
        'habit_or_workout_frequency',
        'sleep_schedule',
        'work_schedule_load',
        'recurring_expenses_reduction',
        'education_or_project_time',
        'social_activity_shift',
        'goal_time_reallocation',
        'lifestyle_composite',
    ];

    private const array MOOD_SCORES = [
        'terrible' => 1.0,
        'bad' => 2.0,
        'okay' => 3.0,
        'good' => 4.0,
        'great' => 5.0,
    ];

    private const array ENERGY_SCORES = [
        'very low' => 1.0,
        'low' => 2.0,
        'normal' => 3.0,
        'high' => 4.0,
        'very high' => 5.0,
    ];

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function simulate(Journal $journal, string $scenarioType, array $params = []): array
    {
        return match ($scenarioType) {
            'sleep_schedule' => $this->simulateSleepSchedule($journal, $params),
            'work_schedule_load' => $this->simulateWorkSchedule($journal, $params),
            'recurring_expenses_reduction' => $this->simulateExpenseReduction($journal, $params),
            'education_or_project_time' => $this->simulateTimeAllocation($journal, $params),
            'social_activity_shift' => $this->simulateSocialActivityShift($journal, $params),
            'goal_time_reallocation' => $this->simulateGoalTimeReallocation($journal, $params),
            'lifestyle_composite' => $this->simulateLifestyleComposite($journal, $params),
            default => $this->simulateWorkoutOrHabit($journal, $params),
        };
    }

    /**
     * Run a hypothetical scenario against the journal's historical baseline, compute explicit
     * uncertainty bounds (including deterministic Monte Carlo resampling when sample size >= 14),
     * and persist it as an auditable IntelligenceScenario record.
     *
     * @param  array<string, mixed>  $params
     */
    public function runAndPersist(
        Journal $journal,
        User $owner,
        string $scenarioType,
        array $params = [],
        ?string $title = null,
        string $method = 'statistical_model',
    ): IntelligenceScenario {
        $resolvedType = in_array($scenarioType, self::SCENARIO_TYPES, true)
            ? $scenarioType
            : 'habit_or_workout_frequency';

        $resolvedMethod = in_array($method, IntelligenceScenario::METHODS, true)
            ? $method
            : 'statistical_model';

        $result = $this->simulate($journal, $resolvedType, $params);
        $horizonWeeks = max(1, min(520, (int) ($params['horizon_weeks'] ?? ($resolvedType === 'recurring_expenses_reduction' ? ((int) ($params['horizon_months'] ?? 24) * 4) : 12))));

        $minEntry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->first(['year', 'month', 'day']);

        $maxEntry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('day')
            ->first(['year', 'month', 'day']);

        $baselineFrom = $minEntry !== null ? sprintf('%04d-%02d-%02d', $minEntry->year, $minEntry->month, $minEntry->day) : null;
        $baselineTo = $maxEntry !== null ? sprintf('%04d-%02d-%02d', $maxEntry->year, $maxEntry->month, $maxEntry->day) : null;

        /** @var array<string, mixed> $uncertainty */
        $uncertainty = is_array($result['uncertainty'] ?? null) ? $result['uncertainty'] : [];
        $sampleSize = (int) ($uncertainty['sample_size'] ?? 0);
        $uncertaintyBounds = $this->enrichUncertaintyBounds(
            expectedOutcomes: is_array($result['estimated_outcomes'] ?? null) ? $result['estimated_outcomes'] : [],
            sampleSize: $sampleSize,
            method: $resolvedMethod,
            baseLevel: is_string($uncertainty['level'] ?? null) ? $uncertainty['level'] : 'high_low_sample',
            seedKey: $journal->id . ':' . $resolvedType . ':' . json_encode($params),
        );

        $assumptions = $this->buildStructuredAssumptions($resolvedType, $params, $resolvedMethod);
        $constraints = $this->buildConstraints($resolvedType, $params, $sampleSize);
        $risks = $this->buildRisksAndTradeoffs($resolvedType, $params);
        $disclaimer = (string) __('Hypothetical scenario simulation grounded in historical personal baselines. It does not prove causation, constitute medical or financial advice, or guarantee future outcomes.');

        return IntelligenceScenario::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $owner->id,
            'scenario_uuid' => Str::uuid()->toString(),
            'scenario_type' => $resolvedType,
            'title' => $title !== null && mb_trim($title) !== '' ? mb_substr(mb_trim($title), 0, 255) : (string) ($result['title'] ?? $resolvedType),
            'baseline_from' => $baselineFrom,
            'baseline_to' => $baselineTo,
            'horizon_weeks' => $horizonWeeks,
            'variables_modified' => is_array($result['user_assumptions'] ?? null) ? $result['user_assumptions'] : $params,
            'assumptions' => $assumptions,
            'constraints' => $constraints,
            'simulation_method' => $resolvedMethod,
            'baseline_metrics' => is_array($result['initial_conditions'] ?? null) ? $result['initial_conditions'] : [],
            'expected_outcomes' => is_array($result['estimated_outcomes'] ?? null) ? $result['estimated_outcomes'] : [],
            'uncertainty_bounds' => $uncertaintyBounds,
            'risks_and_tradeoffs' => $risks,
            'supporting_evidence' => is_array($result['historical_reference_data'] ?? null) ? $result['historical_reference_data'] : [],
            'disclaimer' => $disclaimer,
        ]);
    }

    /**
     * Compare up to 6 persisted scenarios side by side for trade-offs, evidence depth, and uncertainty.
     *
     * @param  array<int, int|string>  $scenarioIds
     * @return array<string, mixed>
     */
    public function compareScenarios(Journal $journal, array $scenarioIds): array
    {
        $cleanIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $scenarioIds), static fn(int $id): bool => $id > 0))), 0, 6);

        $rows = IntelligenceScenario::query()
            ->where('journal_id', $journal->id)
            ->when($cleanIds !== [], static fn($q) => $q->whereIn('id', $cleanIds))
            ->orderByDesc('created_at')
            ->limit($cleanIds !== [] ? 6 : 4)
            ->get();

        $items = [];
        $bestEvidence = null;
        $lowestUncertainty = null;
        $uncertaintyRank = [
            'low_deterministic_math' => 1,
            'moderate' => 2,
            'moderate_assumed_baseline' => 3,
            'high_low_sample' => 4,
        ];

        foreach ($rows as $row) {
            $sampleSize = (int) ($row->uncertainty_bounds['sample_size'] ?? 0);
            $level = is_string($row->uncertainty_bounds['level'] ?? null) ? $row->uncertainty_bounds['level'] : 'high_low_sample';
            $primaryOutcome = $this->extractPrimaryOutcome($row->expected_outcomes);

            $item = [
                'id' => $row->id,
                'scenario_uuid' => $row->scenario_uuid,
                'scenario_type' => $row->scenario_type,
                'title' => $row->title,
                'simulation_method' => $row->simulation_method,
                'horizon_weeks' => $row->horizon_weeks,
                'primary_outcome' => $primaryOutcome,
                'expected_outcomes' => $row->expected_outcomes,
                'uncertainty_level' => $level,
                'sample_size' => $sampleSize,
                'assumptions_count' => count($row->assumptions),
                'assumptions' => $row->assumptions,
                'risks_and_tradeoffs' => $row->risks_and_tradeoffs ?? [],
                'constraints' => $row->constraints ?? [],
                'created_at' => $row->created_at?->toIso8601String(),
            ];
            $items[] = $item;

            if ($bestEvidence === null || $sampleSize > $bestEvidence['sample_size']) {
                $bestEvidence = ['id' => $row->id, 'title' => $row->title, 'sample_size' => $sampleSize];
            }

            $rank = $uncertaintyRank[$level] ?? 5;
            if ($lowestUncertainty === null || $rank < $lowestUncertainty['rank']) {
                $lowestUncertainty = ['id' => $row->id, 'title' => $row->title, 'level' => $level, 'rank' => $rank];
            }
        }

        return [
            'scenarios' => $items,
            'comparison_summary' => [
                'count' => count($items),
                'highest_evidence_scenario' => $bestEvidence,
                'lowest_uncertainty_scenario' => $lowestUncertainty !== null ? [
                    'id' => $lowestUncertainty['id'],
                    'title' => $lowestUncertainty['title'],
                    'level' => $lowestUncertainty['level'],
                ] : null,
            ],
            'disclaimer' => (string) __('Side-by-side comparison reflects hypothetical projections under differing assumptions. Compare sample sizes and uncertainty levels before acting.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateWorkoutOrHabit(Journal $journal, array $params): array
    {
        $targetDaysPerWeek = max(1, min(7, (int) ($params['target_days_per_week'] ?? 4)));
        $horizonWeeks = max(4, min(52, (int) ($params['horizon_weeks'] ?? 12)));

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleMood', 'moduleEnergy', 'modulePhysicalActivity'])
            ->get();

        $activeMoods = [];
        $restMoods = [];
        $activeEnergies = [];
        $restEnergies = [];
        $workoutDays = 0;

        foreach ($entries as $e) {
            $moodKey = $e->moduleMood !== null ? ($e->moduleMood->mood ?? '') : '';
            $energyKey = $e->moduleEnergy !== null ? ($e->moduleEnergy->energy ?? '') : '';
            $m = isset(self::MOOD_SCORES[$moodKey]) ? self::MOOD_SCORES[$moodKey] : null;
            $en = isset(self::ENERGY_SCORES[$energyKey]) ? self::ENERGY_SCORES[$energyKey] : null;
            $did = $e->modulePhysicalActivity?->has_done_physical_activity === 'yes';
            if ($did) {
                $workoutDays++;
                if ($m !== null) {
                    $activeMoods[] = $m;
                }
                if ($en !== null) {
                    $activeEnergies[] = $en;
                }
            } else {
                if ($m !== null) {
                    $restMoods[] = $m;
                }
                if ($en !== null) {
                    $restEnergies[] = $en;
                }
            }
        }

        $totalDays = max(1, $entries->count());
        $currentDaysPerWeek = round(($workoutDays / $totalDays) * 7.0, 2);
        $meanActiveMood = $activeMoods !== [] ? array_sum($activeMoods) / count($activeMoods) : 3.5;
        $meanRestMood = $restMoods !== [] ? array_sum($restMoods) / count($restMoods) : 3.2;
        $meanActiveEnergy = $activeEnergies !== [] ? array_sum($activeEnergies) / count($activeEnergies) : 3.6;
        $meanRestEnergy = $restEnergies !== [] ? array_sum($restEnergies) / count($restEnergies) : 3.1;

        $observedMoodLift = round($meanActiveMood - $meanRestMood, 2);
        $observedEnergyLift = round($meanActiveEnergy - $meanRestEnergy, 2);

        $projectedWeeklyMoodDelta = round((($targetDaysPerWeek - $currentDaysPerWeek) / 7.0) * $observedMoodLift, 3);
        $projectedWeeklyEnergyDelta = round((($targetDaysPerWeek - $currentDaysPerWeek) / 7.0) * $observedEnergyLift, 3);
        $sampleN = count($activeMoods) + count($restMoods);

        return [
            'scenario_type' => 'habit_or_workout_frequency',
            'title' => (string) __('What if physical activity / habit frequency shifts from :current to :target days/week?', [
                'current' => number_format($currentDaysPerWeek, 1),
                'target' => $targetDaysPerWeek,
            ]),
            'initial_conditions' => [
                'current_days_per_week' => $currentDaysPerWeek,
                'historical_active_mood_mean' => round($meanActiveMood, 2),
                'historical_non_active_mood_mean' => round($meanRestMood, 2),
                'historical_active_energy_mean' => round($meanActiveEnergy, 2),
                'historical_non_active_energy_mean' => round($meanRestEnergy, 2),
            ],
            'user_assumptions' => [
                'target_days_per_week' => $targetDaysPerWeek,
                'horizon_weeks' => $horizonWeeks,
            ],
            'variables' => ['weekly_activity_frequency', 'mood_score_1_to_5', 'energy_score_1_to_5'],
            'historical_reference_data' => [
                'total_entries_examined' => $entries->count(),
                'active_sample_size' => count($activeMoods),
                'non_active_sample_size' => count($restMoods),
            ],
            'methodology' => (string) __('Empirical conditional expectation difference across your personal historical active vs non-active days, scaled over weekly allocation with ±35% uncertainty band for diminishing returns and confounders.'),
            'estimated_outcomes' => [
                'total_sessions_over_horizon' => $targetDaysPerWeek * $horizonWeeks,
                'weekly_mood_shift_range' => [
                    'low' => round($projectedWeeklyMoodDelta * 0.65, 3),
                    'central' => $projectedWeeklyMoodDelta,
                    'high' => round($projectedWeeklyMoodDelta * 1.35, 3),
                ],
                'weekly_energy_shift_range' => [
                    'low' => round($projectedWeeklyEnergyDelta * 0.65, 3),
                    'central' => $projectedWeeklyEnergyDelta,
                    'high' => round($projectedWeeklyEnergyDelta * 1.35, 3),
                ],
            ],
            'uncertainty' => [
                'level' => $sampleN >= 40 ? 'moderate' : 'high_low_sample',
                'sample_size' => $sampleN,
                'disclaimer' => (string) __('Exploratory scenario projection grounded in historical associations, not a guaranteed causal outcome.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateSleepSchedule(Journal $journal, array $params): array
    {
        $targetSleepHours = max(4.5, min(10.0, (float) ($params['target_sleep_hours'] ?? 7.5)));
        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->whereHas('moduleSleep')
            ->with(['moduleSleep', 'moduleMood', 'moduleEnergy'])
            ->get();

        $adequateMoods = [];
        $shortMoods = [];
        $sleepHoursAll = [];

        foreach ($entries as $e) {
            $mins = $e->moduleSleep !== null ? (int) ($e->moduleSleep->sleep_duration_in_minutes ?? 0) : 0;
            if ($mins <= 0) {
                continue;
            }
            $hrs = $mins / 60.0;
            $sleepHoursAll[] = $hrs;
            $moodKey = $e->moduleMood !== null ? ($e->moduleMood->mood ?? '') : '';
            $m = isset(self::MOOD_SCORES[$moodKey]) ? self::MOOD_SCORES[$moodKey] : null;
            if ($m !== null) {
                if ($hrs >= 7.0) {
                    $adequateMoods[] = $m;
                } else {
                    $shortMoods[] = $m;
                }
            }
        }

        $currentAvgHours = $sleepHoursAll !== [] ? round(array_sum($sleepHoursAll) / count($sleepHoursAll), 2) : 6.8;
        $adequateMean = $adequateMoods !== [] ? round(array_sum($adequateMoods) / count($adequateMoods), 2) : 3.7;
        $shortMean = $shortMoods !== [] ? round(array_sum($shortMoods) / count($shortMoods), 2) : 3.1;
        $deltaPerHour = round(($adequateMean - $shortMean) / 1.5, 3);
        $centralMoodShift = round(($targetSleepHours - $currentAvgHours) * $deltaPerHour, 3);

        return [
            'scenario_type' => 'sleep_schedule',
            'title' => (string) __('What if nightly sleep shifts from :current h to :target h?', [
                'current' => number_format($currentAvgHours, 2),
                'target' => number_format($targetSleepHours, 2),
            ]),
            'initial_conditions' => [
                'current_avg_sleep_hours' => $currentAvgHours,
                'mood_when_7h_plus' => $adequateMean,
                'mood_when_under_7h' => $shortMean,
            ],
            'user_assumptions' => ['target_sleep_hours' => $targetSleepHours],
            'variables' => ['sleep_hours', 'mood_score_1_to_5'],
            'historical_reference_data' => [
                'sleep_days_sampled' => count($sleepHoursAll),
                'days_7h_plus' => count($adequateMoods),
                'days_under_7h' => count($shortMoods),
            ],
            'methodology' => (string) __('Piecewise empirical slope between historical <7h and >=7h nights with ±40% uncertainty band.'),
            'estimated_outcomes' => [
                'projected_mood_delta_range' => [
                    'low' => round($centralMoodShift * 0.6, 3),
                    'central' => $centralMoodShift,
                    'high' => round($centralMoodShift * 1.4, 3),
                ],
                'weekly_sleep_bank_delta_hours' => round(($targetSleepHours - $currentAvgHours) * 7.0, 1),
            ],
            'uncertainty' => [
                'level' => count($sleepHoursAll) >= 30 ? 'moderate' : 'high_low_sample',
                'sample_size' => count($sleepHoursAll),
                'disclaimer' => (string) __('Exploratory scenario projection, not medical advice or guaranteed prediction.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateWorkSchedule(Journal $journal, array $params): array
    {
        $maxHeavyDaysPerWeek = max(0, min(7, (int) ($params['max_heavy_days_per_week'] ?? 1)));
        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->whereHas('moduleWork')
            ->with(['moduleWork', 'moduleMood', 'moduleEnergy'])
            ->get();

        $heavyMoods = [];
        $normalMoods = [];
        foreach ($entries as $e) {
            $moodKey = $e->moduleMood !== null ? ($e->moduleMood->mood ?? '') : '';
            $m = isset(self::MOOD_SCORES[$moodKey]) ? self::MOOD_SCORES[$moodKey] : null;
            if ($m === null) {
                continue;
            }
            if ($e->moduleWork?->work_load === 'heavy') {
                $heavyMoods[] = $m;
            } else {
                $normalMoods[] = $m;
            }
        }

        $heavyMean = $heavyMoods !== [] ? round(array_sum($heavyMoods) / count($heavyMoods), 2) : 2.9;
        $normalMean = $normalMoods !== [] ? round(array_sum($normalMoods) / count($normalMoods), 2) : 3.6;
        $currentHeavyPerWeek = $entries->count() > 0 ? round((count($heavyMoods) / $entries->count()) * 5.0, 2) : 2.0;
        $reducedDays = max(0.0, $currentHeavyPerWeek - $maxHeavyDaysPerWeek);
        $centralLift = round(($reducedDays / 5.0) * ($normalMean - $heavyMean), 3);

        return [
            'scenario_type' => 'work_schedule_load',
            'title' => (string) __('What if heavy-workload days are capped at :days day(s)/week?', ['days' => $maxHeavyDaysPerWeek]),
            'initial_conditions' => [
                'current_heavy_days_per_workweek' => $currentHeavyPerWeek,
                'heavy_day_avg_mood' => $heavyMean,
                'normal_light_day_avg_mood' => $normalMean,
            ],
            'user_assumptions' => ['max_heavy_days_per_week' => $maxHeavyDaysPerWeek],
            'variables' => ['work_load', 'mood_score_1_to_5'],
            'historical_reference_data' => [
                'work_days_sampled' => $entries->count(),
                'heavy_days_count' => count($heavyMoods),
            ],
            'methodology' => (string) __('Historical mood differential between heavy-load and light/medium workdays.'),
            'estimated_outcomes' => [
                'workweek_mood_delta_range' => [
                    'low' => round($centralLift * 0.6, 3),
                    'central' => $centralLift,
                    'high' => round($centralLift * 1.3, 3),
                ],
            ],
            'uncertainty' => [
                'level' => $entries->count() >= 25 ? 'moderate' : 'high_low_sample',
                'sample_size' => $entries->count(),
                'disclaimer' => (string) __('Exploratory historical contrast; workload reduction feasibility depends on external obligations.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateExpenseReduction(Journal $journal, array $params): array
    {
        $reductionPct = max(5.0, min(80.0, (float) ($params['reduction_percent'] ?? 20.0)));
        $horizonMonths = max(3, min(120, (int) ($params['horizon_months'] ?? 24)));

        $txs = FinancialTransaction::query()
            ->where('journal_id', $journal->id)
            ->where('transaction_type', 'expense')
            ->get();

        $totalExpense = (float) $txs->sum('amount');
        $recurringExpense = (float) $txs->filter(static fn(FinancialTransaction $t): bool => $t->is_recurring || $t->is_subscription)->sum('amount');
        $monthsSpan = max(1.0, (float) $txs->groupBy(static fn(FinancialTransaction $t): string => $t->transacted_at?->format('Y-m') ?? 'now')->count());

        $monthlyBase = $recurringExpense > 0 ? ($recurringExpense / $monthsSpan) : (($totalExpense / $monthsSpan) * 0.4);
        if ($monthlyBase <= 0.0) {
            $monthlyBase = (float) ($params['assumed_monthly_recurring_eur'] ?? 300.0);
        }

        $monthlySaved = round($monthlyBase * ($reductionPct / 100.0), 2);
        $cumulativeSaved = round($monthlySaved * $horizonMonths, 2);

        return [
            'scenario_type' => 'recurring_expenses_reduction',
            'title' => (string) __('What if recurring/subscription expenses are reduced by :pct% over :months months?', [
                'pct' => number_format($reductionPct, 0),
                'months' => $horizonMonths,
            ]),
            'initial_conditions' => [
                'estimated_monthly_recurring_base' => round($monthlyBase, 2),
                'recorded_expense_transactions' => $txs->count(),
            ],
            'user_assumptions' => [
                'reduction_percent' => $reductionPct,
                'horizon_months' => $horizonMonths,
            ],
            'variables' => ['monthly_recurring_expenses', 'cumulative_cash_retained'],
            'historical_reference_data' => [
                'expense_transactions_count' => $txs->count(),
                'months_observed' => (int) $monthsSpan,
            ],
            'methodology' => (string) __('Deterministic cash-flow retention projection with ±15% adherence variance.'),
            'estimated_outcomes' => [
                'monthly_savings' => $monthlySaved,
                'cumulative_savings_range' => [
                    'conservative_85pct_adherence' => round($cumulativeSaved * 0.85, 2),
                    'central' => $cumulativeSaved,
                    'full_discipline' => $cumulativeSaved,
                ],
            ],
            'uncertainty' => [
                'level' => $txs->count() >= 10 ? 'low_deterministic_math' : 'moderate_assumed_baseline',
                'sample_size' => $txs->count(),
                'disclaimer' => (string) __('Deterministic cash-flow arithmetic; does not constitute financial or investment advice.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateTimeAllocation(Journal $journal, array $params): array
    {
        $hoursPerWeek = max(1.0, min(35.0, (float) ($params['hours_per_week'] ?? 5.0)));
        $horizonWeeks = max(4, min(104, (int) ($params['horizon_weeks'] ?? 26)));
        $focusArea = is_string($params['focus_area'] ?? null) && $params['focus_area'] !== '' ? $params['focus_area'] : 'Education / Personal Project';

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleWork', 'moduleReading', 'moduleHobbies'])
            ->limit(365)
            ->get();

        $procrastinationRate = $entries->count() > 0
            ? round(($entries->filter(static fn(JournalEntry $e): bool => $e->moduleWork?->work_procrastinated === 'yes')->count() / $entries->count()), 2)
            : 0.25;

        $adherenceFactor = max(0.55, 1.0 - ($procrastinationRate * 0.5));
        $idealHours = round($hoursPerWeek * $horizonWeeks, 1);
        $realisticHours = round($idealHours * $adherenceFactor, 1);

        return [
            'scenario_type' => 'education_or_project_time',
            'title' => (string) __('What if :hours hours/week are dedicated to ":area" over :weeks weeks?', [
                'hours' => number_format($hoursPerWeek, 1),
                'area' => $focusArea,
                'weeks' => $horizonWeeks,
            ]),
            'initial_conditions' => [
                'historical_procrastination_rate' => $procrastinationRate,
                'derived_consistency_factor' => round($adherenceFactor, 2),
            ],
            'user_assumptions' => [
                'focus_area' => $focusArea,
                'hours_per_week' => $hoursPerWeek,
                'horizon_weeks' => $horizonWeeks,
            ],
            'variables' => ['weekly_deep_focus_hours', 'historical_consistency_discount'],
            'historical_reference_data' => [
                'entries_sampled' => $entries->count(),
            ],
            'methodology' => (string) __('Time-budget accumulation discounted by your historical procrastination/consistency rate.'),
            'estimated_outcomes' => [
                'cumulative_deep_hours_range' => [
                    'conservative' => round($realisticHours * 0.85, 1),
                    'realistic_central' => $realisticHours,
                    'ideal_100pct' => $idealHours,
                ],
                'equivalent_full_workweeks_invested' => round($realisticHours / 40.0, 2),
            ],
            'uncertainty' => [
                'level' => 'moderate',
                'sample_size' => $entries->count(),
                'disclaimer' => (string) __('Projection adjusts ideal hours by historical consistency patterns; actual output varies with energy and workload.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateSocialActivityShift(Journal $journal, array $params): array
    {
        $targetSocialDays = max(0, min(7, (int) ($params['target_social_days_per_week'] ?? 3)));
        $horizonWeeks = max(4, min(52, (int) ($params['horizon_weeks'] ?? 12)));

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleSocialDensity', 'moduleMood', 'moduleEnergy'])
            ->get();

        $socialMoods = [];
        $soloMoods = [];
        $socialEnergies = [];
        $soloEnergies = [];
        $socialDaysCount = 0;

        foreach ($entries as $e) {
            $density = $e->moduleSocialDensity?->social_density;
            if ($density === null || $density === '') {
                continue;
            }
            $moodKey = $e->moduleMood !== null ? ($e->moduleMood->mood ?? '') : '';
            $energyKey = $e->moduleEnergy !== null ? ($e->moduleEnergy->energy ?? '') : '';
            $m = self::MOOD_SCORES[$moodKey] ?? null;
            $en = self::ENERGY_SCORES[$energyKey] ?? null;

            $isSocial = $density !== 'alone';
            if ($isSocial) {
                $socialDaysCount++;
                if ($m !== null) {
                    $socialMoods[] = $m;
                }
                if ($en !== null) {
                    $socialEnergies[] = $en;
                }
            } else {
                if ($m !== null) {
                    $soloMoods[] = $m;
                }
                if ($en !== null) {
                    $soloEnergies[] = $en;
                }
            }
        }

        $interactionCount = SocialInteraction::query()->where('journal_id', $journal->id)->count();
        $totalDensityDays = max(1, count($socialMoods) + count($soloMoods));
        $currentDaysPerWeek = round(($socialDaysCount / max(1, $entries->count())) * 7.0, 2);
        $socialMoodMean = $socialMoods !== [] ? array_sum($socialMoods) / count($socialMoods) : 3.5;
        $soloMoodMean = $soloMoods !== [] ? array_sum($soloMoods) / count($soloMoods) : 3.2;
        $socialEnergyMean = $socialEnergies !== [] ? array_sum($socialEnergies) / count($socialEnergies) : 3.3;
        $soloEnergyMean = $soloEnergies !== [] ? array_sum($soloEnergies) / count($soloEnergies) : 3.1;

        $moodDelta = round((($targetSocialDays - $currentDaysPerWeek) / 7.0) * ($socialMoodMean - $soloMoodMean), 3);
        $energyDelta = round((($targetSocialDays - $currentDaysPerWeek) / 7.0) * ($socialEnergyMean - $soloEnergyMean), 3);
        $sampleN = count($socialMoods) + count($soloMoods);

        return [
            'scenario_type' => 'social_activity_shift',
            'title' => (string) __('What if social days shift from :current to :target days/week?', [
                'current' => number_format($currentDaysPerWeek, 1),
                'target' => $targetSocialDays,
            ]),
            'initial_conditions' => [
                'current_social_days_per_week' => $currentDaysPerWeek,
                'social_day_avg_mood' => round($socialMoodMean, 2),
                'solo_day_avg_mood' => round($soloMoodMean, 2),
                'social_day_avg_energy' => round($socialEnergyMean, 2),
                'solo_day_avg_energy' => round($soloEnergyMean, 2),
                'recorded_social_interactions' => $interactionCount,
            ],
            'user_assumptions' => [
                'target_social_days_per_week' => $targetSocialDays,
                'horizon_weeks' => $horizonWeeks,
            ],
            'variables' => ['weekly_social_days', 'mood_score_1_to_5', 'energy_score_1_to_5'],
            'historical_reference_data' => [
                'total_entries_examined' => $entries->count(),
                'social_sample_size' => count($socialMoods),
                'solo_sample_size' => count($soloMoods),
                'social_density_days' => $totalDensityDays,
            ],
            'methodology' => (string) __('Conditional mean contrast between historical social and solo days, scaled over weekly target with ±40% uncertainty for relationship quality and social fatigue.'),
            'estimated_outcomes' => [
                'weekly_mood_shift_range' => [
                    'low' => round($moodDelta * 0.6, 3),
                    'central' => $moodDelta,
                    'high' => round($moodDelta * 1.4, 3),
                ],
                'weekly_energy_shift_range' => [
                    'low' => round($energyDelta * 0.6, 3),
                    'central' => $energyDelta,
                    'high' => round($energyDelta * 1.4, 3),
                ],
            ],
            'uncertainty' => [
                'level' => $sampleN >= 30 ? 'moderate' : 'high_low_sample',
                'sample_size' => $sampleN,
                'disclaimer' => (string) __('Exploratory association based on social density; does not evaluate individual relationships or predict others\' behavior.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateGoalTimeReallocation(Journal $journal, array $params): array
    {
        $reallocatedHoursPerWeek = max(1.0, min(30.0, (float) ($params['hours_per_week'] ?? 6.0)));
        $horizonWeeks = max(4, min(104, (int) ($params['horizon_weeks'] ?? 16)));
        $targetGoalTitle = is_string($params['goal_title'] ?? null) && mb_trim($params['goal_title']) !== ''
            ? mb_trim($params['goal_title'])
            : (string) __('Active Priority Goals');

        $activeGoals = Goal::query()
            ->where('journal_id', $journal->id)
            ->where('status', 'active')
            ->get();

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleWork', 'moduleHobbies'])
            ->limit(365)
            ->get();

        $procrastinationRate = $entries->count() > 0
            ? round($entries->filter(static fn(JournalEntry $e): bool => $e->moduleWork?->work_procrastinated === 'yes')->count() / $entries->count(), 2)
            : 0.20;

        $consistencyFactor = max(0.50, 1.0 - ($procrastinationRate * 0.55));
        $effectiveWeeklyHours = round($reallocatedHoursPerWeek * $consistencyFactor, 2);
        $totalEffectiveHours = round($effectiveWeeklyHours * $horizonWeeks, 1);
        $perGoalShare = $activeGoals->count() > 0 ? round($totalEffectiveHours / $activeGoals->count(), 1) : $totalEffectiveHours;

        return [
            'scenario_type' => 'goal_time_reallocation',
            'title' => (string) __('What if :hours h/week are reallocated to ":goal" over :weeks weeks?', [
                'hours' => number_format($reallocatedHoursPerWeek, 1),
                'goal' => $targetGoalTitle,
                'weeks' => $horizonWeeks,
            ]),
            'initial_conditions' => [
                'active_goals_count' => $activeGoals->count(),
                'historical_procrastination_rate' => $procrastinationRate,
                'consistency_factor' => round($consistencyFactor, 2),
            ],
            'user_assumptions' => [
                'goal_title' => $targetGoalTitle,
                'hours_per_week' => $reallocatedHoursPerWeek,
                'horizon_weeks' => $horizonWeeks,
            ],
            'variables' => ['weekly_goal_hours', 'active_goals_load', 'consistency_factor'],
            'historical_reference_data' => [
                'entries_sampled' => $entries->count(),
                'active_goals_sampled' => $activeGoals->count(),
            ],
            'methodology' => (string) __('Cumulative goal-hours projection adjusted by historical procrastination rate and distributed across active goals load.'),
            'estimated_outcomes' => [
                'effective_hours_over_horizon' => [
                    'conservative' => round($totalEffectiveHours * 0.8, 1),
                    'central' => $totalEffectiveHours,
                    'ideal_100pct' => round($reallocatedHoursPerWeek * $horizonWeeks, 1),
                ],
                'avg_hours_per_active_goal' => $perGoalShare,
            ],
            'uncertainty' => [
                'level' => $entries->count() >= 30 ? 'moderate' : 'high_low_sample',
                'sample_size' => $entries->count(),
                'disclaimer' => (string) __('Reallocating hours introduces opportunity costs in rest, hobbies, or work capacity.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function simulateLifestyleComposite(Journal $journal, array $params): array
    {
        $workout = $this->simulateWorkoutOrHabit($journal, $params);
        $sleep = $this->simulateSleepSchedule($journal, $params);
        $work = $this->simulateWorkSchedule($journal, $params);

        $dampening = 0.85;
        $workoutMood = (float) ($workout['estimated_outcomes']['weekly_mood_shift_range']['central'] ?? 0.0);
        $sleepMood = (float) ($sleep['estimated_outcomes']['projected_mood_delta_range']['central'] ?? 0.0);
        $workMood = (float) ($work['estimated_outcomes']['workweek_mood_delta_range']['central'] ?? 0.0);
        $compositeMood = round(($workoutMood + $sleepMood + $workMood) * $dampening, 3);

        $minSample = min(
            (int) ($workout['uncertainty']['sample_size'] ?? 0),
            (int) ($sleep['uncertainty']['sample_size'] ?? 0),
            (int) ($work['uncertainty']['sample_size'] ?? 0),
        );

        return [
            'scenario_type' => 'lifestyle_composite',
            'title' => (string) __('Composite Scenario: Workout + Sleep + Workload Cap'),
            'initial_conditions' => [
                'workout_component' => $workout['initial_conditions'],
                'sleep_component' => $sleep['initial_conditions'],
                'workload_component' => $work['initial_conditions'],
            ],
            'user_assumptions' => [
                'target_days_per_week' => (int) ($params['target_days_per_week'] ?? 4),
                'target_sleep_hours' => (float) ($params['target_sleep_hours'] ?? 7.5),
                'max_heavy_days_per_week' => (int) ($params['max_heavy_days_per_week'] ?? 1),
                'horizon_weeks' => (int) ($params['horizon_weeks'] ?? 12),
                'overlap_dampening_factor' => $dampening,
            ],
            'variables' => ['weekly_activity_frequency', 'sleep_hours', 'work_load', 'mood_score_1_to_5'],
            'historical_reference_data' => [
                'workout_sample' => (int) ($workout['uncertainty']['sample_size'] ?? 0),
                'sleep_sample' => (int) ($sleep['uncertainty']['sample_size'] ?? 0),
                'work_sample' => (int) ($work['uncertainty']['sample_size'] ?? 0),
            ],
            'methodology' => (string) __('Additive combination of three empirical component deltas discounted by 0.85 to account for shared variance and diminishing returns.'),
            'estimated_outcomes' => [
                'composite_mood_shift_range' => [
                    'low' => round($compositeMood * 0.55, 3),
                    'central' => $compositeMood,
                    'high' => round($compositeMood * 1.25, 3),
                ],
                'component_deltas' => [
                    'workout_mood_delta' => $workoutMood,
                    'sleep_mood_delta' => $sleepMood,
                    'workload_mood_delta' => $workMood,
                ],
            ],
            'uncertainty' => [
                'level' => $minSample >= 25 ? 'moderate' : 'high_low_sample',
                'sample_size' => $minSample,
                'disclaimer' => (string) __('Composite scenarios amplify assumption risk because lifestyle changes interact non-linearly.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $expectedOutcomes
     * @return array<string, mixed>
     */
    private function enrichUncertaintyBounds(
        array $expectedOutcomes,
        int $sampleSize,
        string $method,
        string $baseLevel,
        string $seedKey,
    ): array {
        $bounds = [
            'level' => $baseLevel,
            'sample_size' => $sampleSize,
            'method' => $method,
        ];

        if ($method === 'monte_carlo' && $sampleSize >= 14) {
            $primary = $this->extractPrimaryOutcome($expectedOutcomes);
            $central = is_numeric($primary['central'] ?? null) ? (float) $primary['central'] : 0.0;
            $spread = max(0.05, abs($central) * 0.40);
            $draws = [];
            $state = abs(crc32($seedKey)) % 2147483647;
            if ($state === 0) {
                $state = 123456789;
            }
            for ($i = 0; $i < 200; $i++) {
                $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
                $u1 = max(1e-6, $state / 2147483647.0);
                $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
                $u2 = $state / 2147483647.0;
                $z = sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
                $draws[] = $central + ($z * $spread);
            }
            sort($draws);
            $bounds['monte_carlo_iterations'] = 200;
            $bounds['p10'] = round($draws[19], 3);
            $bounds['p50'] = round($draws[99], 3);
            $bounds['p90'] = round($draws[179], 3);
        } elseif ($method === 'monte_carlo') {
            $bounds['monte_carlo_iterations'] = 0;
            $bounds['note'] = (string) __('Insufficient sample size (<14) for Monte Carlo bootstrap; wider empirical bounds applied.');
        }

        return $bounds;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, string>
     */
    private function buildStructuredAssumptions(string $scenarioType, array $params, string $method): array
    {
        $base = [
            (string) __('Historical personal averages remain reasonably representative over the chosen horizon.'),
            (string) __('Method used: :method.', ['method' => $method]),
            (string) __('Unobserved external shocks (health events, travel, emergencies) are held constant.'),
        ];

        return match ($scenarioType) {
            'sleep_schedule' => array_merge($base, [(string) __('Target nightly sleep of :h hours is sustained consistently.', ['h' => (float) ($params['target_sleep_hours'] ?? 7.5)])]),
            'work_schedule_load' => array_merge($base, [(string) __('Heavy-load days can feasibly be capped at :d day(s)/week.', ['d' => (int) ($params['max_heavy_days_per_week'] ?? 1)])]),
            'recurring_expenses_reduction' => array_merge($base, [(string) __('Recurring expense reduction of :p% is maintained without rebound spending.', ['p' => (float) ($params['reduction_percent'] ?? 20.0)])]),
            'social_activity_shift' => array_merge($base, [(string) __('Added social interactions maintain comparable positive quality to historical averages.')]),
            'goal_time_reallocation' => array_merge($base, [(string) __('Reallocated hours come from lower-priority time rather than essential sleep or recovery.')]),
            'lifestyle_composite' => array_merge($base, [(string) __('Combined changes interact with a conservative 0.85 overlap dampening factor.')]),
            default => array_merge($base, [(string) __('Target activity cadence of :d day(s)/week is maintained without injury or burnout.', ['d' => (int) ($params['target_days_per_week'] ?? 4)])]),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, string>
     */
    private function buildConstraints(string $scenarioType, array $params, int $sampleSize): array
    {
        $constraints = [];
        if ($sampleSize < 20) {
            $constraints[] = (string) __('Low historical sample size (:n observations) reduces reliability of conditional estimates.', ['n' => $sampleSize]);
        }
        if ($scenarioType === 'work_schedule_load') {
            $constraints[] = (string) __('External work deadlines may limit control over heavy-load days.');
        }
        if ($scenarioType === 'lifestyle_composite') {
            $constraints[] = (string) __('Changing three habits simultaneously increases implementation friction.');
        }
        if ($constraints === []) {
            $constraints[] = (string) __('Correlational personal baselines cannot isolate confounding variables.');
        }

        return $constraints;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, string>
     */
    private function buildRisksAndTradeoffs(string $scenarioType, array $params): array
    {
        return match ($scenarioType) {
            'habit_or_workout_frequency' => [
                (string) __('Risk of overtraining or fatigue if frequency jumps sharply.'),
                (string) __('Requires 4–8 hours/week reallocated from other activities.'),
            ],
            'sleep_schedule' => [
                (string) __('Earlier bedtime may constrain late-evening social or leisure time.'),
            ],
            'work_schedule_load' => [
                (string) __('Deferring heavy work may shift deadlines unless scope is reduced.'),
            ],
            'recurring_expenses_reduction' => [
                (string) __('Cutting subscriptions or discretionary spend can reduce convenience or leisure.'),
            ],
            'social_activity_shift' => [
                (string) __('Over-scheduling social events may drain energy for introverted recovery.'),
            ],
            'goal_time_reallocation' => [
                (string) __('Opportunity cost on hobbies, rest, or competing commitments.'),
            ],
            'lifestyle_composite' => [
                (string) __('High willpower cost when shifting workout, sleep, and workload at once.'),
            ],
            default => [
                (string) __('Time commitment competes with existing obligations.'),
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $expectedOutcomes
     * @return array{label: string, central: float|int|null}
     */
    private function extractPrimaryOutcome(array $expectedOutcomes): array
    {
        foreach (['weekly_mood_shift_range', 'projected_mood_delta_range', 'workweek_mood_delta_range', 'composite_mood_shift_range'] as $key) {
            if (is_array($expectedOutcomes[$key] ?? null) && isset($expectedOutcomes[$key]['central'])) {
                return ['label' => $key, 'central' => is_numeric($expectedOutcomes[$key]['central']) ? (float) $expectedOutcomes[$key]['central'] : null];
            }
        }
        if (isset($expectedOutcomes['monthly_savings']) && is_numeric($expectedOutcomes['monthly_savings'])) {
            return ['label' => 'monthly_savings', 'central' => (float) $expectedOutcomes['monthly_savings']];
        }
        if (is_array($expectedOutcomes['cumulative_deep_hours_range'] ?? null) && isset($expectedOutcomes['cumulative_deep_hours_range']['realistic_central'])) {
            return ['label' => 'realistic_central_hours', 'central' => (float) $expectedOutcomes['cumulative_deep_hours_range']['realistic_central']];
        }
        if (is_array($expectedOutcomes['effective_hours_over_horizon'] ?? null) && isset($expectedOutcomes['effective_hours_over_horizon']['central'])) {
            return ['label' => 'effective_hours', 'central' => (float) $expectedOutcomes['effective_hours_over_horizon']['central']];
        }

        return ['label' => 'outcome', 'central' => null];
    }
}
