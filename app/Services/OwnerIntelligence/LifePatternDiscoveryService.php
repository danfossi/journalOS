<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\FinancialTransaction;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\OwnerIntelligenceModelRun;
use App\Models\OwnerIntelligencePattern;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Autonomous Life Patterns Discovery Engine.
 * Discovers recurring cross-domain, lagged sequence, temporal, habit, and financial
 * patterns directly from encrypted journal modules (decrypted strictly in PHP),
 * enforcing minimum sample/support thresholds, statistical lift/z-tests,
 * contradictory observation counts, alternative explanations, and lifecycle history.
 */
final class LifePatternDiscoveryService
{
    public const int MIN_SUPPORT = 5;

    public const int MIN_SAMPLE = 14;

    public const float MIN_LIFT = 1.15;

    public const int DORMANT_DAYS = 90;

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
     * Discover and evolve patterns for a journal.
     *
     * @return array{
     *   discovered_count: int,
     *   updated_count: int,
     *   dormant_count: int,
     *   sample_days: int,
     *   patterns: Collection<int, OwnerIntelligencePattern>
     * }
     */
    public function discover(Journal $journal, User $owner, ?OwnerIntelligenceModelRun $run = null): array
    {
        $matrix = $this->buildDailyFeatureMatrix($journal);
        $sampleDays = count($matrix);
        $discoveredCount = 0;
        $updatedCount = 0;
        $dormantCount = 0;
        $seenKeys = [];

        if ($sampleDays >= self::MIN_SAMPLE) {
            $candidates = array_merge(
                $this->discoverLaggedSequences($matrix),
                $this->discoverTemporalPatterns($matrix),
                $this->discoverHabitDynamics($matrix),
            );

            foreach ($candidates as $candidate) {
                $seenKeys[] = $candidate['pattern_key'];
                $result = $this->upsertWithLifecycle($journal, $owner, $run, $candidate);
                if ($result === 'created') {
                    $discoveredCount++;
                } elseif ($result === 'updated') {
                    $updatedCount++;
                }
            }
        }

        // Transition previously active patterns with no recent occurrences (>90d) to dormant
        $dormantCutoff = now()->subDays(self::DORMANT_DAYS)->toDateString();
        $activeRows = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->where('lifecycle_status', 'active')
            ->get();

        foreach ($activeRows as $row) {
            if ($row->last_seen_at !== null && $row->last_seen_at->toDateString() < $dormantCutoff && !in_array($row->pattern_key, $seenKeys, true)) {
                $row->update([
                    'lifecycle_status' => 'dormant',
                    'history' => $this->appendHistory($row, 'auto_marked_dormant'),
                    'version' => $row->version + 1,
                ]);
                $dormantCount++;
            }
        }

        $patterns = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('novelty_score')
            ->orderByDesc('occurrences_count')
            ->get();

        return [
            'discovered_count' => $discoveredCount,
            'updated_count' => $updatedCount,
            'dormant_count' => $dormantCount,
            'sample_days' => $sampleDays,
            'patterns' => $patterns,
        ];
    }

    /**
     * Transition a pattern's lifecycle status while preserving version history.
     */
    public function transitionLifecycle(
        OwnerIntelligencePattern $pattern,
        string $newStatus,
        ?string $note = null,
    ): OwnerIntelligencePattern {
        if (!in_array($newStatus, OwnerIntelligencePattern::LIFECYCLE_STATUSES, true)) {
            throw new InvalidArgumentException("Unsupported lifecycle status: {$newStatus}");
        }

        $verification = match ($newStatus) {
            'validated', 'active' => 'confirmed',
            'rejected' => 'rejected',
            default => $pattern->verification_status,
        };

        $pattern->update([
            'lifecycle_status' => $newStatus,
            'verification_status' => $verification,
            'reviewed_at' => now(),
            'user_note' => $note !== null && mb_trim($note) !== '' ? mb_trim($note) : $pattern->user_note,
            'history' => $this->appendHistory($pattern, 'lifecycle_' . $newStatus),
            'version' => $pattern->version + 1,
        ]);

        return $pattern->refresh();
    }

    /**
     * Build chronological feature matrix entirely in PHP (safe for encrypted Eloquent columns).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildDailyFeatureMatrix(Journal $journal): array
    {
        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'moduleMood',
                'moduleEnergy',
                'moduleSleep',
                'moduleWork',
                'modulePhysicalActivity',
                'moduleHobbies',
                'moduleSocialDensity',
                'moduleSubstancesHabits',
                'moduleWeather',
            ])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->get();

        $txByDate = FinancialTransaction::query()
            ->where('journal_id', $journal->id)
            ->where('transaction_type', 'expense')
            ->where('transaction_status', 'confirmed')
            ->whereNotNull('transacted_at')
            ->get(['transacted_at', 'amount'])
            ->groupBy(static fn(FinancialTransaction $t): string => $t->transacted_at->toDateString())
            ->map(static fn(Collection $g): float => (float) $g->sum('amount'));

        $expenseValues = $txByDate->values()->all();
        $highExpenseThreshold = count($expenseValues) >= 7
            ? (array_sum($expenseValues) / count($expenseValues)) * 1.5
            : null;

        $rows = [];
        foreach ($entries as $entry) {
            $date = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $moodRaw = $entry->moduleMood?->mood;
            $energyRaw = $entry->moduleEnergy?->energy;
            $sleepMins = $entry->moduleSleep !== null ? (int) ($entry->moduleSleep->sleep_duration_in_minutes ?? 0) : null;
            $dailyExpense = (float) ($txByDate->get($date) ?? 0.0);

            $rows[] = [
                'date' => $date,
                'dow' => (int) Carbon::parse($date)->dayOfWeekIso,
                'mood' => is_string($moodRaw) && isset(self::MOOD_SCORES[$moodRaw]) ? self::MOOD_SCORES[$moodRaw] : null,
                'energy' => is_string($energyRaw) && isset(self::ENERGY_SCORES[$energyRaw]) ? self::ENERGY_SCORES[$energyRaw] : null,
                'sleep_hours' => $sleepMins !== null && $sleepMins > 0 ? round($sleepMins / 60.0, 2) : null,
                'heavy_work' => $entry->moduleWork?->work_load === 'heavy',
                'worked' => $entry->moduleWork?->worked === 'yes',
                'procrastinated' => $entry->moduleWork?->work_procrastinated === 'yes',
                'physical_activity' => $entry->modulePhysicalActivity?->has_done_physical_activity === 'yes',
                'did_hobbies' => $entry->moduleHobbies?->did_hobbies === 'yes',
                'is_alone' => $entry->moduleSocialDensity?->social_density === 'alone',
                'alcohol_mod_heavy' => in_array($entry->moduleSubstancesHabits?->alcohol, ['moderate', 'heavy'], true),
                'rainy' => in_array($entry->moduleWeather?->condition, ['rain', 'snow'], true),
                'high_expense' => $highExpenseThreshold !== null && $dailyExpense >= $highExpenseThreshold,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $matrix
     * @return array<int, array<string, mixed>>
     */
    private function discoverLaggedSequences(array $matrix): array
    {
        $rules = [
            [
                'pattern_key' => 'seq_heavy_work_short_sleep_low_energy',
                'pattern_category' => 'cross_domain',
                'pattern_type' => 'behavioral_chain',
                'title' => (string) __('Heavy workload followed by reduced energy next day'),
                'sequence_steps' => ['heavy_work (day t)', 'short_sleep (<7h) or strain', 'low_energy (day t+1)'],
                'related_domains' => ['productivity', 'physical_health', 'emotional'],
                'involved_metrics' => ['work_load', 'sleep_hours', 'energy'],
                'lag' => 1,
                'trigger_label' => 'heavy_work',
                'consequence_label' => 'low_energy (<=2.5)',
                'trigger' => static fn(array $d): bool => $d['heavy_work'] === true,
                'outcome_available' => static fn(array $dNext): bool => $dNext['energy'] !== null,
                'outcome' => static fn(array $dNext): bool => $dNext['energy'] !== null && $dNext['energy'] <= 2.5,
                'alternatives' => [
                    (string) __('Multi-day project deadlines may reduce both sleep and energy independently.'),
                    (string) __('Confounding illness, travel, or external stress may co-occur with heavy workdays.'),
                ],
            ],
            [
                'pattern_key' => 'seq_poor_sleep_procrastination',
                'pattern_category' => 'productivity',
                'pattern_type' => 'behavioral_chain',
                'title' => (string) __('Short sleep (<6.5h) followed by work procrastination'),
                'sequence_steps' => ['short_sleep (<6.5h, day t)', 'work_procrastinated (day t+1)'],
                'related_domains' => ['physical_health', 'productivity'],
                'involved_metrics' => ['sleep_hours', 'work_procrastinated'],
                'lag' => 1,
                'trigger_label' => 'sleep_hours < 6.5',
                'consequence_label' => 'work_procrastinated = yes',
                'trigger' => static fn(array $d): bool => $d['sleep_hours'] !== null && $d['sleep_hours'] < 6.5,
                'outcome_available' => static fn(array $dNext): bool => $dNext['worked'] === true,
                'outcome' => static fn(array $dNext): bool => $dNext['procrastinated'] === true,
                'alternatives' => [
                    (string) __('Late-night work stress can simultaneously shorten sleep and drive avoidance the next day.'),
                ],
            ],
            [
                'pattern_key' => 'seq_workout_next_day_energy',
                'pattern_category' => 'health_recovery',
                'pattern_type' => 'behavioral_chain',
                'title' => (string) __('Physical activity associated with higher energy next day'),
                'sequence_steps' => ['physical_activity (day t)', 'high_or_normal_energy (day t+1)'],
                'related_domains' => ['physical_health', 'emotional'],
                'involved_metrics' => ['physical_activity', 'energy'],
                'lag' => 1,
                'trigger_label' => 'physical_activity = yes',
                'consequence_label' => 'energy >= 3.5',
                'trigger' => static fn(array $d): bool => $d['physical_activity'] === true,
                'outcome_available' => static fn(array $dNext): bool => $dNext['energy'] !== null,
                'outcome' => static fn(array $dNext): bool => $dNext['energy'] !== null && $dNext['energy'] >= 3.5,
                'alternatives' => [
                    (string) __('Days with enough baseline energy are also the days when workouts are more likely to happen (reverse causation).'),
                ],
            ],
            [
                'pattern_key' => 'seq_isolation_lower_mood',
                'pattern_category' => 'social',
                'pattern_type' => 'emotional_sequence',
                'title' => (string) __('Solitary days followed by lower mood'),
                'sequence_steps' => ['social_density = alone (day t)', 'low_mood (<=2.5, day t+1)'],
                'related_domains' => ['social', 'emotional'],
                'involved_metrics' => ['social_density', 'mood'],
                'lag' => 1,
                'trigger_label' => 'social_density = alone',
                'consequence_label' => 'mood <= 2.5',
                'trigger' => static fn(array $d): bool => $d['is_alone'] === true,
                'outcome_available' => static fn(array $dNext): bool => $dNext['mood'] !== null,
                'outcome' => static fn(array $dNext): bool => $dNext['mood'] !== null && $dNext['mood'] <= 2.5,
                'alternatives' => [
                    (string) __('Low mood itself often prompts social withdrawal before the measured drop.'),
                ],
            ],
            [
                'pattern_key' => 'seq_alcohol_next_day_energy_dip',
                'pattern_category' => 'habit_dynamics',
                'pattern_type' => 'behavioral_chain',
                'title' => (string) __('Moderate/heavy alcohol associated with next-day energy dip'),
                'sequence_steps' => ['alcohol (moderate/heavy, day t)', 'low_energy (day t+1)'],
                'related_domains' => ['behavioral', 'physical_health'],
                'involved_metrics' => ['alcohol', 'energy'],
                'lag' => 1,
                'trigger_label' => 'alcohol in (moderate, heavy)',
                'consequence_label' => 'energy <= 2.5',
                'trigger' => static fn(array $d): bool => $d['alcohol_mod_heavy'] === true,
                'outcome_available' => static fn(array $dNext): bool => $dNext['energy'] !== null,
                'outcome' => static fn(array $dNext): bool => $dNext['energy'] !== null && $dNext['energy'] <= 2.5,
                'alternatives' => [
                    (string) __('Late nights or social exhaustion accompanying drinking events may explain part of the energy drop.'),
                ],
            ],
            [
                'pattern_key' => 'seq_rainy_weather_mood_dip',
                'pattern_category' => 'environmental',
                'pattern_type' => 'behavioral_chain',
                'title' => (string) __('Rainy/snowy weather associated with lower same-day mood'),
                'sequence_steps' => ['weather = rain/snow (day t)', 'low_mood (day t)'],
                'related_domains' => ['emotional'],
                'involved_metrics' => ['weather_condition', 'mood'],
                'lag' => 0,
                'trigger_label' => 'weather in (rain, snow)',
                'consequence_label' => 'mood <= 2.5',
                'trigger' => static fn(array $d): bool => $d['rainy'] === true,
                'outcome_available' => static fn(array $d): bool => $d['mood'] !== null,
                'outcome' => static fn(array $d): bool => $d['mood'] !== null && $d['mood'] <= 2.5,
                'alternatives' => [
                    (string) __('Seasonal daylight reduction or cancelled outdoor plans may mediate weather-mood links.'),
                ],
            ],
            [
                'pattern_key' => 'seq_high_expense_mood_drop',
                'pattern_category' => 'financial',
                'pattern_type' => 'behavioral_chain',
                'title' => (string) __('High daily spending associated with lower mood'),
                'sequence_steps' => ['confirmed_expense >= 1.5x avg (day t)', 'low_mood (day t+1)'],
                'related_domains' => ['emotional'],
                'involved_metrics' => ['daily_expense', 'mood'],
                'lag' => 1,
                'trigger_label' => 'high confirmed expense',
                'consequence_label' => 'mood <= 2.5',
                'trigger' => static fn(array $d): bool => $d['high_expense'] === true,
                'outcome_available' => static fn(array $dNext): bool => $dNext['mood'] !== null,
                'outcome' => static fn(array $dNext): bool => $dNext['mood'] !== null && $dNext['mood'] <= 2.5,
                'alternatives' => [
                    (string) __('One-off necessary expenses (repairs, bills, travel) may coincide with unrelated stressful days.'),
                ],
            ],
        ];

        $found = [];
        $n = count($matrix);

        foreach ($rules as $rule) {
            $lag = $rule['lag'];
            $trigYes = 0;
            $trigYesOutYes = 0;
            $trigNo = 0;
            $trigNoOutYes = 0;
            $hitDates = [];
            $contraDates = [];

            for ($i = 0; $i < $n - $lag; $i++) {
                $curr = $matrix[$i];
                $next = $matrix[$i + $lag];

                if (!$rule['outcome_available']($next)) {
                    continue;
                }

                $isTrig = $rule['trigger']($curr);
                $isOut = $rule['outcome']($next);

                if ($isTrig) {
                    $trigYes++;
                    if ($isOut) {
                        $trigYesOutYes++;
                        $hitDates[] = $next['date'];
                    } else {
                        $contraDates[] = $next['date'];
                    }
                } else {
                    $trigNo++;
                    if ($isOut) {
                        $trigNoOutYes++;
                    }
                }
            }

            $totalSample = $trigYes + $trigNo;
            if ($trigYesOutYes < self::MIN_SUPPORT || $totalSample < self::MIN_SAMPLE || $trigNo < 3) {
                continue;
            }

            $observedRate = $trigYesOutYes / max(1, $trigYes);
            $baselineRate = $trigNoOutYes / max(1, $trigNo);
            $lift = $baselineRate > 0.001 ? ($observedRate / $baselineRate) : ($observedRate > 0.0 ? 2.5 : 1.0);

            if ($lift < self::MIN_LIFT) {
                continue;
            }

            $zScore = $this->twoProportionZ($trigYesOutYes, $trigYes, $trigNoOutYes, $trigNo);
            $pApprox = $this->approxTwoSidedPValue($zScore);
            $confidence = round(min(0.95, max(0.35, 1.0 - $pApprox) * min(1.0, $trigYesOutYes / 15.0 + 0.35)), 3);

            $found[] = [
                'pattern_key' => $rule['pattern_key'],
                'pattern_type' => $rule['pattern_type'],
                'pattern_category' => $rule['pattern_category'],
                'title' => $rule['title'],
                'description' => (string) __(
                    'Observed in :hits/:total triggered instances (:obs_pct%) vs :base_pct% baseline (lift :liftx, z=:z). Correlation does not establish causation.',
                    [
                        'hits' => $trigYesOutYes,
                        'total' => $trigYes,
                        'obs_pct' => (string) round($observedRate * 100.0),
                        'base_pct' => (string) round($baselineRate * 100.0),
                        'lift' => sprintf('%.2f', $lift),
                        'z' => sprintf('%.2f', $zScore),
                    ],
                ),
                'sequence_steps' => $rule['sequence_steps'],
                'related_domains' => $rule['related_domains'],
                'involved_metrics' => $rule['involved_metrics'],
                'trigger_conditions' => ['label' => $rule['trigger_label'], 'lag_days' => $lag],
                'observed_consequences' => ['label' => $rule['consequence_label'], 'observed_rate' => round($observedRate, 3)],
                'occurrences_count' => $trigYesOutYes,
                'sample_size' => $totalSample,
                'confidence' => $confidence,
                'statistical_significance' => [
                    'observed_rate' => round($observedRate, 3),
                    'baseline_rate' => round($baselineRate, 3),
                    'lift' => round($lift, 2),
                    'z_score' => round($zScore, 2),
                    'p_value_approx' => round($pApprox, 4),
                    'effect_size' => round($observedRate - $baselineRate, 3),
                ],
                'alternative_explanations' => $rule['alternatives'],
                'contradictory_observations' => [
                    'count' => count($contraDates),
                    'rate' => round(count($contraDates) / max(1, $trigYes), 3),
                    'sample_dates' => array_slice($contraDates, -10),
                ],
                'first_seen_at' => $hitDates[0] ?? null,
                'last_seen_at' => $hitDates[count($hitDates) - 1] ?? null,
                'evidence_dates' => array_slice($hitDates, -20),
                'supporting_evidence' => array_map(
                    static fn(string $d): array => ['date' => $d, 'type' => 'journal_entry'],
                    array_slice($hitDates, -12),
                ),
                'classification' => 'inferred',
            ];
        }

        return $found;
    }

    /**
     * @param  array<int, array<string, mixed>>  $matrix
     * @return array<int, array<string, mixed>>
     */
    private function discoverTemporalPatterns(array $matrix): array
    {
        $weekendMood = [];
        $weekdayMood = [];
        $weekendDates = [];

        foreach ($matrix as $row) {
            if ($row['mood'] === null) {
                continue;
            }
            if ($row['dow'] >= 6) {
                $weekendMood[] = (float) $row['mood'];
                $weekendDates[] = $row['date'];
            } else {
                $weekdayMood[] = (float) $row['mood'];
            }
        }

        if (count($weekendMood) < self::MIN_SUPPORT || count($weekdayMood) < self::MIN_SUPPORT) {
            return [];
        }

        $weMean = array_sum($weekendMood) / count($weekendMood);
        $wdMean = array_sum($weekdayMood) / count($weekdayMood);
        $diff = $weMean - $wdMean;

        if (abs($diff) < 0.35) {
            return [];
        }

        $higherWeekend = $diff > 0;

        return [[
            'pattern_key' => 'temporal_weekend_vs_weekday_mood',
            'pattern_type' => 'life_cycle',
            'pattern_category' => 'temporal',
            'title' => $higherWeekend
                ? (string) __('Weekend mood tends to be higher than weekday mood')
                : (string) __('Weekday mood tends to be higher than weekend mood'),
            'description' => sprintf(
                'Mean weekend mood %.2f (n=%d) vs weekday %.2f (n=%d), delta %+.2f points.',
                $weMean,
                count($weekendMood),
                $wdMean,
                count($weekdayMood),
                $diff,
            ),
            'sequence_steps' => ['day_of_week_cycle', $higherWeekend ? 'weekend_uplift' : 'weekday_uplift'],
            'related_domains' => ['emotional', 'productivity'],
            'involved_metrics' => ['day_of_week', 'mood'],
            'trigger_conditions' => ['label' => $higherWeekend ? 'Saturday–Sunday' : 'Monday–Friday'],
            'observed_consequences' => ['label' => sprintf('Mood delta %+.2f', $diff), 'observed_rate' => round(abs($diff) / 4.0, 3)],
            'occurrences_count' => count($weekendMood),
            'sample_size' => count($weekendMood) + count($weekdayMood),
            'confidence' => round(min(0.90, 0.45 + abs($diff) * 0.35), 3),
            'statistical_significance' => [
                'weekend_mean' => round($weMean, 2),
                'weekday_mean' => round($wdMean, 2),
                'effect_size' => round($diff, 2),
                'lift' => round($weMean / max(0.1, $wdMean), 2),
            ],
            'alternative_explanations' => [
                (string) __('Work obligations, social schedules, and sleep catch-up differ systematically between weekdays and weekends.'),
            ],
            'contradictory_observations' => [
                'count' => 0,
                'rate' => 0.0,
                'sample_dates' => [],
            ],
            'first_seen_at' => $weekendDates[0] ?? null,
            'last_seen_at' => $weekendDates[count($weekendDates) - 1] ?? null,
            'evidence_dates' => array_slice($weekendDates, -15),
            'supporting_evidence' => array_map(
                static fn(string $d): array => ['date' => $d, 'type' => 'journal_entry'],
                array_slice($weekendDates, -10),
            ),
            'classification' => 'calculated',
        ]];
    }

    /**
     * @param  array<int, array<string, mixed>>  $matrix
     * @return array<int, array<string, mixed>>
     */
    private function discoverHabitDynamics(array $matrix): array
    {
        $heavyTotal = 0;
        $heavyNoWorkout = 0;
        $normalTotal = 0;
        $normalNoWorkout = 0;
        $hitDates = [];
        $contraDates = [];

        foreach ($matrix as $row) {
            if ($row['heavy_work']) {
                $heavyTotal++;
                if (!$row['physical_activity']) {
                    $heavyNoWorkout++;
                    $hitDates[] = $row['date'];
                } else {
                    $contraDates[] = $row['date'];
                }
            } elseif ($row['worked']) {
                $normalTotal++;
                if (!$row['physical_activity']) {
                    $normalNoWorkout++;
                }
            }
        }

        if ($heavyNoWorkout < self::MIN_SUPPORT || ($heavyTotal + $normalTotal) < self::MIN_SAMPLE || $normalTotal < 3) {
            return [];
        }

        $obsRate = $heavyNoWorkout / max(1, $heavyTotal);
        $baseRate = $normalNoWorkout / max(1, $normalTotal);
        $lift = $baseRate > 0.001 ? ($obsRate / $baseRate) : 1.0;

        if ($lift < 1.12) {
            return [];
        }

        $z = $this->twoProportionZ($heavyNoWorkout, $heavyTotal, $normalNoWorkout, $normalTotal);

        return [[
            'pattern_key' => 'habit_heavy_work_workout_disruption',
            'pattern_type' => 'behavioral_chain',
            'pattern_category' => 'habit_dynamics',
            'title' => (string) __('Heavy workdays coincide with skipped workouts'),
            'description' => sprintf(
                'No workout recorded on %d/%d heavy workdays (%.0f%%) vs %.0f%% on regular workdays (lift %.2fx).',
                $heavyNoWorkout,
                $heavyTotal,
                $obsRate * 100.0,
                $baseRate * 100.0,
                $lift,
            ),
            'sequence_steps' => ['heavy_work', 'workout_skipped'],
            'related_domains' => ['productivity', 'physical_health', 'behavioral'],
            'involved_metrics' => ['work_load', 'physical_activity'],
            'trigger_conditions' => ['label' => 'heavy_work'],
            'observed_consequences' => ['label' => 'workout_skipped', 'observed_rate' => round($obsRate, 3)],
            'occurrences_count' => $heavyNoWorkout,
            'sample_size' => $heavyTotal + $normalTotal,
            'confidence' => round(min(0.90, max(0.35, (1.0 - $this->approxTwoSidedPValue($z)) * 0.85)), 3),
            'statistical_significance' => [
                'observed_rate' => round($obsRate, 3),
                'baseline_rate' => round($baseRate, 3),
                'lift' => round($lift, 2),
                'z_score' => round($z, 2),
                'effect_size' => round($obsRate - $baseRate, 3),
            ],
            'alternative_explanations' => [
                (string) __('Planned rest days may occasionally coincide with peak workdays.'),
            ],
            'contradictory_observations' => [
                'count' => count($contraDates),
                'rate' => round(count($contraDates) / max(1, $heavyTotal), 3),
                'sample_dates' => array_slice($contraDates, -10),
            ],
            'first_seen_at' => $hitDates[0] ?? null,
            'last_seen_at' => $hitDates[count($hitDates) - 1] ?? null,
            'evidence_dates' => array_slice($hitDates, -20),
            'supporting_evidence' => array_map(
                static fn(string $d): array => ['date' => $d, 'type' => 'journal_entry'],
                array_slice($hitDates, -12),
            ),
            'classification' => 'inferred',
        ]];
    }

    /**
     * @param  array<string, mixed>  $candidate
     */
    private function upsertWithLifecycle(
        Journal $journal,
        User $owner,
        ?OwnerIntelligenceModelRun $run,
        array $candidate,
    ): string {
        $existing = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->where('pattern_key', $candidate['pattern_key'])
            ->first();

        if ($existing === null) {
            OwnerIntelligencePattern::query()->create(array_merge($candidate, [
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'verification_status' => 'unverified',
                'lifecycle_status' => 'discovered',
                'novelty_score' => 0.900,
                'version' => 1,
                'history' => [],
            ]));

            return 'created';
        }

        // Preserve user lifecycle decisions (never silently reset validated/rejected)
        $preservedStatus = in_array($existing->lifecycle_status, ['validated', 'rejected', 'active'], true)
            ? $existing->lifecycle_status
            : ($existing->lifecycle_status === 'dormant' ? 'discovered' : $existing->lifecycle_status);

        $novelty = abs((int) $candidate['occurrences_count'] - $existing->occurrences_count) >= 2 ? 0.650 : 0.250;

        $existing->update(array_merge($candidate, [
            'model_run_id' => $run?->id,
            'lifecycle_status' => $preservedStatus,
            'verification_status' => $existing->verification_status,
            'novelty_score' => $novelty,
            'history' => $this->appendHistory($existing, 'rediscovered_update'),
            'version' => $existing->version + 1,
        ]));

        return 'updated';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function appendHistory(OwnerIntelligencePattern $pattern, string $reason): array
    {
        /** @var array<int, array<string, mixed>> $history */
        $history = is_array($pattern->history) ? $pattern->history : [];
        $history[] = [
            'version' => $pattern->version,
            'lifecycle_status' => $pattern->lifecycle_status,
            'occurrences_count' => $pattern->occurrences_count,
            'confidence' => $pattern->confidence,
            'reason' => $reason,
            'at' => now()->toIso8601String(),
        ];

        return array_slice($history, -15);
    }

    private function twoProportionZ(int $x1, int $n1, int $x2, int $n2): float
    {
        if ($n1 <= 0 || $n2 <= 0) {
            return 0.0;
        }
        $p1 = $x1 / $n1;
        $p2 = $x2 / $n2;
        $pPool = ($x1 + $x2) / ($n1 + $n2);
        $denom = sqrt($pPool * (1.0 - $pPool) * ((1.0 / $n1) + (1.0 / $n2)));

        return $denom > 1e-9 ? ($p1 - $p2) / $denom : 0.0;
    }

    private function approxTwoSidedPValue(float $z): float
    {
        $absZ = abs($z);
        $t = 1.0 / (1.0 + 0.2316419 * $absZ);
        $poly = $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));
        $pdf = (1.0 / sqrt(2.0 * M_PI)) * exp(-0.5 * $absZ * $absZ);
        $cdfTail = max(0.0, min(0.5, $pdf * $poly));

        return min(1.0, 2.0 * $cdfTail);
    }
}
