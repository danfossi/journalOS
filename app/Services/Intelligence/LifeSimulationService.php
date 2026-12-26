<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\FinancialTransaction;
use App\Models\Journal;
use App\Models\JournalEntry;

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
            default => $this->simulateWorkoutOrHabit($journal, $params),
        };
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
}
