<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\GoalProgressLog;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\NutritionItem;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/**
 * Deterministic Statistical & Temporal Analytics Engine (Phase 8).
 *
 * Guarantees:
 * - Never treats missing observations (null) as negative/zero observations.
 * - Exposes sample size, missing count, completeness %, source coverage, and measured vs estimated counts.
 * - Enforces minimum sample thresholds before claiming statistical associations.
 * - Explicitly distinguishes correlation from causation.
 */
final readonly class AdvancedAnalyticsEngine
{
    public const string METHODOLOGY_VERSION = '2.0.0';

    public const int MIN_CORRELATION_SAMPLE = 5;

    public const int MIN_ANOMALY_SAMPLE = 7;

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

    private const array HEALTH_SCORES = [
        'not great' => 1.0,
        'okay' => 2.0,
        'good' => 3.0,
    ];

    private const array SLEEP_QUALITY_SCORES = [
        'terrible' => 1.0,
        'poor' => 2.0,
        'fair' => 3.0,
        'good' => 4.0,
        'great' => 5.0,
    ];

    private const array WORK_LOAD_SCORES = [
        'light' => 1.0,
        'medium' => 2.0,
        'heavy' => 3.0,
    ];

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, mixed>
     */
    public function compute(
        Journal $journal,
        Collection $entries,
        ?Carbon $fromDate,
        ?Carbon $toDate,
    ): array {
        if ($entries instanceof \Illuminate\Database\Eloquent\Collection) {
            $entries->loadMissing([
                'moduleMood',
                'moduleEnergy',
                'moduleHealth',
                'moduleSleep',
                'modulePhysicalActivity',
                'moduleWork',
                'moduleHobbies',
                'moduleSubstancesHabits',
                'moduleMeals',
                'moduleDigitalActivity',
            ]);
        }

        $rangeStart = $fromDate?->copy()->startOfDay();
        $rangeEnd = $toDate?->copy()->endOfDay();

        $daysSpan = ($rangeStart !== null && $rangeEnd !== null)
            ? max(1, (int) $rangeStart->diffInDays($rangeEnd) + 1)
            : max(1, $entries->count());

        $healthMetrics = $this->fetchHealthMetrics($journal, $rangeStart, $rangeEnd);
        $nutritionItems = $this->fetchNutritionItems($journal, $rangeStart, $rangeEnd);
        $transactions = $this->fetchTransactions($journal, $rangeStart, $rangeEnd);
        $sourceCounts = $this->fetchSourceCoverage($journal, $rangeStart, $rangeEnd);

        $dailySeries = $this->buildDailyFeatureSeries($entries, $healthMetrics, $nutritionItems, $transactions);

        $descriptive = $this->computeDescriptiveStats($dailySeries, $daysSpan, $rangeStart, $rangeEnd);
        $quarterly = $this->computeQuarterlySummaries($dailySeries);
        $correlationMatrix = $this->computeCorrelationMatrix($dailySeries);
        $laggedCorrelations = $this->computeLaggedCorrelations($dailySeries);
        $partialCorrelations = $this->computePartialCorrelations($dailySeries);
        $baselines = $this->computePersonalBaselines($dailySeries);
        $anomalies = $this->detectAnomalies($dailySeries);
        $patterns = $this->detectPatterns($dailySeries);
        $seasonality = $this->computeSeasonality($dailySeries);
        $changePoints = $this->detectChangePoints($dailySeries);
        $recovery = $this->computeRecoveryAnalysis($dailySeries);
        $goalOutcomes = $this->computeGoalOutcomeAnalysis($journal, $dailySeries, $rangeStart, $rangeEnd);

        $loggedDays = count($dailySeries);
        $missingDays = max(0, $daysSpan - $loggedDays);

        return [
            'methodology_version' => self::METHODOLOGY_VERSION,
            'min_correlation_sample' => self::MIN_CORRELATION_SAMPLE,
            'causation_disclaimer' => __('Statistical associations, lagged correlations, and patterns are exploratory and do not establish causation.'),
            'data_coverage' => [
                'date_from' => $rangeStart?->format('Y-m-d'),
                'date_to' => $rangeEnd?->format('Y-m-d'),
                'days_in_period' => $daysSpan,
                'observed_days' => $loggedDays,
                'missing_days' => $missingDays,
                'coverage_pct' => round(($loggedDays / $daysSpan) * 100.0, 1),
                'sources_by_type' => $sourceCounts,
                'health_metrics_count' => $healthMetrics->count(),
                'nutrition_items_count' => $nutritionItems->count(),
                'transactions_count' => $transactions->count(),
            ],
            'descriptive_stats' => $descriptive,
            'quarterly_summaries' => $quarterly,
            'correlation_matrix' => $correlationMatrix,
            'lagged_correlations' => $laggedCorrelations,
            'partial_correlations' => $partialCorrelations,
            'personal_baselines' => $baselines,
            'anomalies' => $anomalies,
            'patterns' => $patterns,
            'seasonality' => $seasonality,
            'change_points' => $changePoints,
            'recovery_analysis' => $recovery,
            'goal_outcome_analysis' => $goalOutcomes,
        ];
    }

    /**
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     * @return array{
     *   n: int,
     *   sufficient_sample: bool,
     *   pearson_r: float|null,
     *   spearman_rho: float|null,
     *   ci_95_low: float|null,
     *   ci_95_high: float|null
     * }
     */
    public static function correlatePairs(array $x, array $y, int $minSample = self::MIN_CORRELATION_SAMPLE): array
    {
        $n = min(count($x), count($y));
        if ($n < $minSample) {
            return [
                'n' => $n,
                'sufficient_sample' => false,
                'pearson_r' => null,
                'spearman_rho' => null,
                'ci_95_low' => null,
                'ci_95_high' => null,
            ];
        }

        $xSlice = array_slice(array_values($x), 0, $n);
        $ySlice = array_slice(array_values($y), 0, $n);

        $r = self::pearson($xSlice, $ySlice);
        $rho = self::spearman($xSlice, $ySlice);

        [$ciLow, $ciHigh] = self::fisherConfidenceInterval($r, $n);

        return [
            'n' => $n,
            'sufficient_sample' => true,
            'pearson_r' => $r !== null ? round($r, 4) : null,
            'spearman_rho' => $rho !== null ? round($rho, 4) : null,
            'ci_95_low' => $ciLow !== null ? round($ciLow, 4) : null,
            'ci_95_high' => $ciHigh !== null ? round($ciHigh, 4) : null,
        ];
    }

    /**
     * First-order partial Pearson correlation r_{xy.z}.
     *
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     * @param  array<int, float>  $z
     */
    public static function partialPearson(array $x, array $y, array $z, int $minSample = 6): ?float
    {
        $n = min(count($x), count($y), count($z));
        if ($n < $minSample) {
            return null;
        }

        $rxy = self::pearson(array_slice($x, 0, $n), array_slice($y, 0, $n));
        $rxz = self::pearson(array_slice($x, 0, $n), array_slice($z, 0, $n));
        $ryz = self::pearson(array_slice($y, 0, $n), array_slice($z, 0, $n));

        if ($rxy === null || $rxz === null || $ryz === null) {
            return null;
        }

        $denom = sqrt(max(0.0, (1.0 - $rxz * $rxz) * (1.0 - $ryz * $ryz)));
        if ($denom < 1e-12) {
            return null;
        }

        $partial = ($rxy - ($rxz * $ryz)) / $denom;

        return round(max(-1.0, min(1.0, $partial)), 4);
    }

    /**
     * @param  array<int, float>  $values
     * @return array{
     *   count: int,
     *   sum: float|null,
     *   mean: float|null,
     *   median: float|null,
     *   min: float|null,
     *   max: float|null,
     *   std_dev: float|null,
     *   p25: float|null,
     *   p75: float|null,
     *   p90: float|null
     * }
     */
    public static function summarizeNumericSeries(array $values): array
    {
        $n = count($values);
        if ($n === 0) {
            return [
                'count' => 0,
                'sum' => null,
                'mean' => null,
                'median' => null,
                'min' => null,
                'max' => null,
                'std_dev' => null,
                'p25' => null,
                'p75' => null,
                'p90' => null,
            ];
        }

        sort($values, SORT_NUMERIC);
        $sum = array_sum($values);
        $mean = $sum / $n;

        $variance = 0.0;
        if ($n > 1) {
            foreach ($values as $v) {
                $variance += ($v - $mean) ** 2;
            }
            $variance /= ($n - 1);
        }

        return [
            'count' => $n,
            'sum' => round($sum, 2),
            'mean' => round($mean, 3),
            'median' => round(self::percentile($values, 50.0), 3),
            'min' => round($values[0], 3),
            'max' => round($values[$n - 1], 3),
            'std_dev' => $n > 1 ? round(sqrt($variance), 3) : 0.0,
            'p25' => round(self::percentile($values, 25.0), 3),
            'p75' => round(self::percentile($values, 75.0), 3),
            'p90' => round(self::percentile($values, 90.0), 3),
        ];
    }

    /**
     * @param  array<int, float>  $sorted
     */
    private static function percentile(array $sorted, float $pct): float
    {
        $n = count($sorted);
        if ($n === 1) {
            return $sorted[0];
        }

        $pos = ($pct / 100.0) * ($n - 1);
        $low = (int) floor($pos);
        $high = (int) ceil($pos);
        if ($low === $high) {
            return $sorted[$low];
        }

        $weight = $pos - $low;

        return $sorted[$low] * (1.0 - $weight) + $sorted[$high] * $weight;
    }

    /**
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     */
    private static function pearson(array $x, array $y): ?float
    {
        $n = count($x);
        if ($n < 2) {
            return null;
        }

        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;

        $num = 0.0;
        $dx2 = 0.0;
        $dy2 = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $dx = $x[$i] - $mx;
            $dy = $y[$i] - $my;
            $num += $dx * $dy;
            $dx2 += $dx * $dx;
            $dy2 += $dy * $dy;
        }

        $denom = sqrt($dx2 * $dy2);
        if ($denom < 1e-12) {
            return null;
        }

        return max(-1.0, min(1.0, $num / $denom));
    }

    /**
     * @param  array<int, float>  $x
     * @param  array<int, float>  $y
     */
    private static function spearman(array $x, array $y): ?float
    {
        return self::pearson(self::averageRanks($x), self::averageRanks($y));
    }

    /**
     * @param  array<int, float>  $values
     * @return array<int, float>
     */
    private static function averageRanks(array $values): array
    {
        $indexed = [];
        foreach ($values as $idx => $val) {
            $indexed[] = ['idx' => $idx, 'val' => $val];
        }
        usort($indexed, static fn(array $a, array $b): int => $a['val'] <=> $b['val']);

        $ranks = array_fill(0, count($values), 0.0);
        $n = count($indexed);
        $i = 0;
        while ($i < $n) {
            $j = $i;
            while ($j + 1 < $n && $indexed[$j + 1]['val'] === $indexed[$i]['val']) {
                $j++;
            }
            $avgRank = (($i + 1) + ($j + 1)) / 2.0;
            for ($k = $i; $k <= $j; $k++) {
                $ranks[$indexed[$k]['idx']] = $avgRank;
            }
            $i = $j + 1;
        }

        return $ranks;
    }

    /**
     * @return array{0: float|null, 1: float|null}
     */
    private static function fisherConfidenceInterval(?float $r, int $n): array
    {
        if ($r === null || $n < 4 || abs($r) >= 0.999999) {
            return [null, null];
        }

        $z = 0.5 * log((1.0 + $r) / (1.0 - $r));
        $se = 1.0 / sqrt($n - 3);
        $lowZ = $z - (1.96 * $se);
        $highZ = $z + (1.96 * $se);

        return [tanh($lowZ), tanh($highZ)];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  Collection<int, HealthMetric>  $healthMetrics
     * @param  Collection<int, NutritionItem>  $nutritionItems
     * @param  Collection<int, FinancialTransaction>  $transactions
     * @return array<string, array<string, mixed>>
     */
    private function buildDailyFeatureSeries(
        Collection $entries,
        Collection $healthMetrics,
        Collection $nutritionItems,
        Collection $transactions,
    ): array {
        $series = [];

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);

            $mood = $entry->moduleMood?->mood;
            $energy = $entry->moduleEnergy?->energy;
            $health = $entry->moduleHealth?->health;
            $sq = $entry->moduleSleep?->sleep_quality;
            $wl = $entry->moduleWork?->work_load;

            $sleepHours = null;
            if ($entry->moduleSleep !== null && is_numeric($entry->moduleSleep->sleep_duration_in_minutes)) {
                $mins = (int) $entry->moduleSleep->sleep_duration_in_minutes;
                if ($mins >= 60 && $mins <= 960) {
                    $sleepHours = round($mins / 60.0, 2);
                }
            }

            $pa = $entry->modulePhysicalActivity;
            $didWorkout = null;
            $workoutMinutes = null;
            $isHighIntensityWorkout = false;
            if ($pa !== null) {
                if ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== []) {
                    $didWorkout = true;
                    $workoutMinutes = $pa->durationMinutesInt() !== null ? (float) $pa->durationMinutesInt() : null;
                    $isHighIntensityWorkout = $pa->activity_intensity === 'intense';
                } elseif ($pa->has_done_physical_activity === 'no') {
                    $didWorkout = false;
                    $workoutMinutes = 0.0;
                }
            }

            $series[$dateStr] = [
                'date' => $dateStr,
                'mood' => ($mood !== null && isset(self::MOOD_SCORES[$mood])) ? self::MOOD_SCORES[$mood] : null,
                'energy' => ($energy !== null && isset(self::ENERGY_SCORES[$energy])) ? self::ENERGY_SCORES[$energy] : null,
                'health' => ($health !== null && isset(self::HEALTH_SCORES[$health])) ? self::HEALTH_SCORES[$health] : null,
                'sleep_hours' => $sleepHours,
                'sleep_quality' => ($sq !== null && isset(self::SLEEP_QUALITY_SCORES[$sq])) ? self::SLEEP_QUALITY_SCORES[$sq] : null,
                'did_workout' => $didWorkout,
                'workout_minutes' => $workoutMinutes,
                'is_high_intensity_workout' => $isHighIntensityWorkout,
                'work_load_score' => ($wl !== null && isset(self::WORK_LOAD_SCORES[$wl])) ? self::WORK_LOAD_SCORES[$wl] : null,
                'is_heavy_work' => $wl === 'heavy',
                'focus_minutes' => $entry->moduleWork?->focusMinutesInt() !== null ? (float) $entry->moduleWork->focusMinutesInt() : null,
                'caffeine_cups' => $entry->moduleSubstancesHabits?->caffeineCupsInt() !== null ? (float) $entry->moduleSubstancesHabits->caffeineCupsInt() : null,
                'alcohol_any' => $entry->moduleSubstancesHabits?->alcohol !== null
                    ? ($entry->moduleSubstancesHabits->alcohol !== 'none')
                    : null,
                'did_hobbies' => $entry->moduleHobbies?->did_hobbies !== null
                    ? ($entry->moduleHobbies->did_hobbies === 'yes')
                    : null,
                'screen_time_minutes' => $entry->moduleDigitalActivity?->screen_time_minutes !== null
                    ? (float) $entry->moduleDigitalActivity->screen_time_minutes
                    : null,
                'resting_heart_rate' => null,
                'hrv' => null,
                'body_weight' => null,
                'daily_calories' => $entry->moduleMeals?->totalCaloriesFloat(),
                'daily_calories_kind' => $entry->moduleMeals?->measurement_kind,
                'daily_expense' => null,
                'health_metric_measured' => 0,
                'health_metric_estimated' => 0,
            ];
        }

        // Overlay granular health metrics
        foreach ($healthMetrics as $hm) {
            $d = $hm->measured_at?->format('Y-m-d');
            if ($d === null) {
                continue;
            }
            $this->ensureDaySlot($series, $d);
            if (in_array($hm->metric_type, ['resting_heart_rate', 'hrv', 'body_weight'], true)) {
                $series[$d][$hm->metric_type] = $hm->value;
            }
            if ($hm->measurement_kind === 'measured') {
                $series[$d]['health_metric_measured']++;
            } else {
                $series[$d]['health_metric_estimated']++;
            }
        }

        // Overlay nutrition item calories if module_meals didn't already set daily total
        $calByDay = [];
        foreach ($nutritionItems as $ni) {
            $d = $ni->eaten_at?->format('Y-m-d');
            if ($d === null || $ni->calories === null) {
                continue;
            }
            $calByDay[$d]['sum'] = ($calByDay[$d]['sum'] ?? 0.0) + $ni->calories;
            $calByDay[$d]['kind'] = $ni->measurement_kind;
        }
        foreach ($calByDay as $d => $info) {
            $this->ensureDaySlot($series, $d);
            if ($series[$d]['daily_calories'] === null) {
                $series[$d]['daily_calories'] = round($info['sum'], 1);
                $series[$d]['daily_calories_kind'] = $info['kind'];
            }
        }

        // Overlay confirmed/pending expenses (never speculative unverified by default in expense totals)
        foreach ($transactions as $tx) {
            if ($tx->transaction_type !== 'expense' || $tx->transaction_status === 'unverified') {
                continue;
            }
            $d = $tx->transacted_at?->format('Y-m-d');
            if ($d === null) {
                continue;
            }
            $this->ensureDaySlot($series, $d);
            $series[$d]['daily_expense'] = round(($series[$d]['daily_expense'] ?? 0.0) + $tx->amount, 2);
        }

        ksort($series);

        return $series;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     */
    private function ensureDaySlot(array &$series, string $dateStr): void
    {
        if (isset($series[$dateStr])) {
            return;
        }

        $series[$dateStr] = [
            'date' => $dateStr,
            'mood' => null,
            'energy' => null,
            'health' => null,
            'sleep_hours' => null,
            'sleep_quality' => null,
            'did_workout' => null,
            'workout_minutes' => null,
            'is_high_intensity_workout' => false,
            'work_load_score' => null,
            'is_heavy_work' => false,
            'focus_minutes' => null,
            'caffeine_cups' => null,
            'alcohol_any' => null,
            'did_hobbies' => null,
            'screen_time_minutes' => null,
            'resting_heart_rate' => null,
            'hrv' => null,
            'body_weight' => null,
            'daily_calories' => null,
            'daily_calories_kind' => null,
            'daily_expense' => null,
            'health_metric_measured' => 0,
            'health_metric_estimated' => 0,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<string, array<string, mixed>>
     */
    private function computeDescriptiveStats(array $series, int $daysSpan, ?Carbon $from, ?Carbon $to): array
    {
        $metrics = [
            'mood' => ['label' => __('Mood (1–5)'), 'method' => 'ordinal_score_1_5', 'default_kind' => 'observed'],
            'energy' => ['label' => __('Energy (1–5)'), 'method' => 'ordinal_score_1_5', 'default_kind' => 'observed'],
            'health' => ['label' => __('Health (1–3)'), 'method' => 'ordinal_score_1_3', 'default_kind' => 'observed'],
            'sleep_hours' => ['label' => __('Sleep duration (h)'), 'method' => 'minutes_divided_by_60', 'default_kind' => 'observed'],
            'sleep_quality' => ['label' => __('Sleep quality (1–5)'), 'method' => 'ordinal_score_1_5', 'default_kind' => 'observed'],
            'workout_minutes' => ['label' => __('Workout duration (min)'), 'method' => 'explicit_duration_only', 'default_kind' => 'observed'],
            'focus_minutes' => ['label' => __('Deep focus (min)'), 'method' => 'logged_focus_minutes', 'default_kind' => 'observed'],
            'caffeine_cups' => ['label' => __('Caffeine (cups)'), 'method' => 'explicit_count', 'default_kind' => 'observed'],
            'screen_time_minutes' => ['label' => __('Screen time (min)'), 'method' => 'measured_usage_minutes', 'default_kind' => 'measured'],
            'resting_heart_rate' => ['label' => __('Resting HR (bpm)'), 'method' => 'wearable_or_manual_metric', 'default_kind' => 'measured'],
            'hrv' => ['label' => __('HRV (ms)'), 'method' => 'wearable_or_manual_metric', 'default_kind' => 'measured'],
            'body_weight' => ['label' => __('Body weight'), 'method' => 'scale_or_manual_metric', 'default_kind' => 'measured'],
            'daily_calories' => ['label' => __('Daily calories (kcal)'), 'method' => 'daily_sum_or_module_total', 'default_kind' => 'estimated'],
            'daily_expense' => ['label' => __('Confirmed daily expenses'), 'method' => 'sum_confirmed_pending_tx', 'default_kind' => 'measured'],
        ];

        $out = [];
        foreach ($metrics as $key => $meta) {
            $values = [];
            $measured = 0;
            $estimated = 0;

            foreach ($series as $row) {
                $val = $row[$key];
                if ($val === null) {
                    continue;
                }
                $values[] = (float) $val;
                if ($key === 'daily_calories') {
                    if ($row['daily_calories_kind'] === 'measured') {
                        $measured++;
                    } else {
                        $estimated++;
                    }
                } elseif ($meta['default_kind'] === 'estimated') {
                    $estimated++;
                } else {
                    $measured++;
                }
            }

            $stats = self::summarizeNumericSeries($values);
            $obsCount = $stats['count'];
            $missingCount = max(0, $daysSpan - $obsCount);

            $out[$key] = array_merge($stats, [
                'label' => $meta['label'],
                'calculation_method' => $meta['method'],
                'missing_count' => $missingCount,
                'completeness_pct' => round(($obsCount / max(1, $daysSpan)) * 100.0, 1),
                'measured_count' => $measured,
                'estimated_count' => $estimated,
                'date_range' => [
                    'from' => $from?->format('Y-m-d'),
                    'to' => $to?->format('Y-m-d'),
                ],
            ]);
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<int, array<string, mixed>>
     */
    private function computeQuarterlySummaries(array $series): array
    {
        $buckets = [];
        foreach ($series as $dateStr => $row) {
            $d = Date::parse($dateStr);
            $qKey = sprintf('%04d-Q%d', $d->year, $d->quarter);
            if (!isset($buckets[$qKey])) {
                $buckets[$qKey] = [
                    'quarter' => $qKey,
                    'days_logged' => 0,
                    'moods' => [],
                    'energies' => [],
                    'sleeps' => [],
                    'workout_days' => 0,
                    'focus_minutes_sum' => 0.0,
                    'expense_sum' => 0.0,
                ];
            }
            $buckets[$qKey]['days_logged']++;
            if ($row['mood'] !== null) {
                $buckets[$qKey]['moods'][] = (float) $row['mood'];
            }
            if ($row['energy'] !== null) {
                $buckets[$qKey]['energies'][] = (float) $row['energy'];
            }
            if ($row['sleep_hours'] !== null) {
                $buckets[$qKey]['sleeps'][] = (float) $row['sleep_hours'];
            }
            if ($row['did_workout'] === true) {
                $buckets[$qKey]['workout_days']++;
            }
            if ($row['focus_minutes'] !== null) {
                $buckets[$qKey]['focus_minutes_sum'] += (float) $row['focus_minutes'];
            }
            if ($row['daily_expense'] !== null) {
                $buckets[$qKey]['expense_sum'] += (float) $row['daily_expense'];
            }
        }

        ksort($buckets);
        $out = [];
        foreach ($buckets as $b) {
            $out[] = [
                'quarter' => $b['quarter'],
                'days_logged' => $b['days_logged'],
                'avg_mood' => $b['moods'] !== [] ? round(array_sum($b['moods']) / count($b['moods']), 2) : null,
                'avg_energy' => $b['energies'] !== [] ? round(array_sum($b['energies']) / count($b['energies']), 2) : null,
                'avg_sleep_hours' => $b['sleeps'] !== [] ? round(array_sum($b['sleeps']) / count($b['sleeps']), 2) : null,
                'workout_days' => $b['workout_days'],
                'focus_hours' => round($b['focus_minutes_sum'] / 60.0, 1),
                'confirmed_expenses' => round($b['expense_sum'], 2),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<int, array<string, mixed>>
     */
    private function computeCorrelationMatrix(array $series): array
    {
        $pairs = [
            ['sleep_hours', 'mood', ['work_load', 'health', 'day_type']],
            ['sleep_hours', 'energy', ['work_load', 'caffeine', 'health']],
            ['sleep_quality', 'mood', ['sleep_hours', 'work_load']],
            ['workout_minutes', 'mood', ['sleep_hours', 'energy']],
            ['workout_minutes', 'energy', ['sleep_hours', 'work_load']],
            ['caffeine_cups', 'sleep_hours', ['work_load', 'timing']],
            ['work_load_score', 'mood', ['sleep_hours', 'social_density']],
            ['work_load_score', 'energy', ['sleep_hours', 'workout']],
            ['focus_minutes', 'mood', ['work_load', 'sleep_hours']],
            ['screen_time_minutes', 'sleep_hours', ['day_type', 'work_load']],
            ['hrv', 'energy', ['sleep_hours', 'alcohol', 'workout_intensity']],
            ['resting_heart_rate', 'energy', ['sleep_hours', 'illness']],
        ];

        $totalDays = count($series);
        $matrix = [];

        foreach ($pairs as [$varA, $varB, $confounders]) {
            $xs = [];
            $ys = [];
            foreach ($series as $row) {
                if ($row[$varA] !== null && $row[$varB] !== null) {
                    $xs[] = (float) $row[$varA];
                    $ys[] = (float) $row[$varB];
                }
            }

            $corr = self::correlatePairs($xs, $ys);
            $matrix[] = array_merge($corr, [
                'metric_x' => $varA,
                'metric_y' => $varB,
                'missing_pairs' => max(0, $totalDays - $corr['n']),
                'potential_confounders' => $confounders,
            ]);
        }

        return $matrix;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<int, array<string, mixed>>
     */
    private function computeLaggedCorrelations(array $series): array
    {
        $lagSpecs = [
            ['sleep_hours', 'mood'],
            ['sleep_hours', 'energy'],
            ['workout_minutes', 'mood'],
            ['workout_minutes', 'energy'],
            ['work_load_score', 'energy'],
            ['caffeine_cups', 'sleep_hours'],
        ];

        $lags = [0, 1, 2, 3];
        $results = [];

        foreach ($lagSpecs as [$predictor, $outcome]) {
            $byLag = [];
            foreach ($lags as $lagDays) {
                $xs = [];
                $ys = [];
                foreach ($series as $dateStr => $row) {
                    if ($row[$predictor] === null) {
                        continue;
                    }
                    $targetDate = $lagDays === 0
                        ? $dateStr
                        : Date::parse($dateStr)->addDays($lagDays)->format('Y-m-d');
                    if (isset($series[$targetDate]) && $series[$targetDate][$outcome] !== null) {
                        $xs[] = (float) $row[$predictor];
                        $ys[] = (float) $series[$targetDate][$outcome];
                    }
                }
                $byLag['+' . ($lagDays * 24) . 'h'] = self::correlatePairs($xs, $ys);
            }

            $results[] = [
                'predictor' => $predictor,
                'outcome' => $outcome,
                'windows' => $byLag,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<int, array<string, mixed>>
     */
    private function computePartialCorrelations(array $series): array
    {
        $specs = [
            ['workout_minutes', 'mood', 'sleep_hours'],
            ['workout_minutes', 'energy', 'sleep_hours'],
            ['work_load_score', 'mood', 'sleep_hours'],
            ['focus_minutes', 'mood', 'work_load_score'],
        ];

        $out = [];
        foreach ($specs as [$xKey, $yKey, $zKey]) {
            $xs = [];
            $ys = [];
            $zs = [];
            foreach ($series as $row) {
                if ($row[$xKey] !== null && $row[$yKey] !== null && $row[$zKey] !== null) {
                    $xs[] = (float) $row[$xKey];
                    $ys[] = (float) $row[$yKey];
                    $zs[] = (float) $row[$zKey];
                }
            }

            $n = count($xs);
            $partial = self::partialPearson($xs, $ys, $zs);

            $out[] = [
                'metric_x' => $xKey,
                'metric_y' => $yKey,
                'controlled_for' => $zKey,
                'n' => $n,
                'sufficient_sample' => $n >= 6,
                'partial_r' => $partial,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<string, array<string, mixed>>
     */
    private function computePersonalBaselines(array $series): array
    {
        if ($series === []) {
            return [];
        }

        $dates = array_keys($series);
        $latestDate = Date::parse($dates[count($dates) - 1]);
        $windows = ['7d' => 7, '30d' => 30, '90d' => 90, '365d' => 365];
        $metrics = ['mood', 'energy', 'sleep_hours', 'resting_heart_rate', 'hrv'];

        $baselines = [];
        foreach ($metrics as $metric) {
            $rowOut = [];
            foreach ($windows as $label => $days) {
                $cutoff = $latestDate->copy()->subDays($days - 1)->format('Y-m-d');
                $vals = [];
                foreach ($series as $d => $row) {
                    if ($d >= $cutoff && $row[$metric] !== null) {
                        $vals[] = (float) $row[$metric];
                    }
                }
                $summary = self::summarizeNumericSeries($vals);
                $rowOut[$label] = [
                    'n' => $summary['count'],
                    'mean' => $summary['mean'],
                    'median' => $summary['median'],
                    'std_dev' => $summary['std_dev'],
                ];
            }
            $baselines[$metric] = $rowOut;
        }

        return $baselines;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<int, array<string, mixed>>
     */
    private function detectAnomalies(array $series): array
    {
        $metrics = ['mood', 'energy', 'sleep_hours', 'resting_heart_rate', 'hrv'];
        $anomalies = [];

        foreach ($metrics as $metric) {
            $vals = [];
            foreach ($series as $d => $row) {
                if ($row[$metric] !== null) {
                    $vals[$d] = (float) $row[$metric];
                }
            }

            if (count($vals) < self::MIN_ANOMALY_SAMPLE) {
                continue;
            }

            $stats = self::summarizeNumericSeries(array_values($vals));
            $mean = $stats['mean'];
            $std = $stats['std_dev'];

            if ($mean === null || $std === null || $std < 1e-6) {
                continue;
            }

            foreach ($vals as $d => $v) {
                $z = ($v - $mean) / $std;
                if (abs($z) >= 2.0) {
                    $anomalies[] = [
                        'date' => $d,
                        'metric' => $metric,
                        'observed_value' => round($v, 2),
                        'baseline_mean' => $mean,
                        'baseline_std' => $std,
                        'z_score' => round($z, 2),
                        'direction' => $z > 0 ? 'above_baseline' : 'below_baseline',
                        'sample_size' => count($vals),
                    ];
                }
            }
        }

        usort($anomalies, static fn(array $a, array $b): int => abs((float) $b['z_score']) <=> abs((float) $a['z_score']));

        return array_slice($anomalies, 0, 25);
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<int, array<string, mixed>>
     */
    private function detectPatterns(array $series): array
    {
        $moodDays = array_filter($series, static fn(array $r): bool => $r['mood'] !== null);
        $totalMood = count($moodDays);
        if ($totalMood < self::MIN_CORRELATION_SAMPLE) {
            return [];
        }

        $highMoodTotal = count(array_filter($moodDays, static fn(array $r): bool => (float) $r['mood'] >= 4.0));
        $baseHighRate = $highMoodTotal / $totalMood;

        $candidates = [
            'workout_and_good_sleep' => [
                'label' => 'Workout + Sleep >= 7h -> Good/Great Mood',
                'match' => static fn(array $r): bool => $r['did_workout'] === true && $r['sleep_hours'] !== null && (float) $r['sleep_hours'] >= 7.0,
            ],
            'hobbies_and_no_heavy_work' => [
                'label' => 'Hobbies + Non-Heavy Work -> Good/Great Mood',
                'match' => static fn(array $r): bool => $r['did_hobbies'] === true && $r['is_heavy_work'] === false,
            ],
            'short_sleep_and_heavy_work' => [
                'label' => 'Short Sleep (<6.5h) + Heavy Work -> Good/Great Mood',
                'match' => static fn(array $r): bool => $r['sleep_hours'] !== null && (float) $r['sleep_hours'] < 6.5 && $r['is_heavy_work'] === true,
            ],
            'alcohol_and_short_sleep' => [
                'label' => 'Alcohol + Short Sleep (<7h) -> Good/Great Mood',
                'match' => static fn(array $r): bool => $r['alcohol_any'] === true && $r['sleep_hours'] !== null && (float) $r['sleep_hours'] < 7.0,
            ],
        ];

        $patterns = [];
        foreach ($candidates as $key => $cfg) {
            $matching = array_filter($moodDays, $cfg['match']);
            $n = count($matching);
            if ($n < self::MIN_CORRELATION_SAMPLE) {
                continue;
            }
            $hits = count(array_filter($matching, static fn(array $r): bool => (float) $r['mood'] >= 4.0));
            $rate = $hits / $n;
            $lift = $baseHighRate > 0.0 ? round($rate / $baseHighRate, 2) : null;

            $patterns[] = [
                'key' => $key,
                'label' => $cfg['label'],
                'sample_size' => $n,
                'high_mood_rate_pct' => round($rate * 100.0, 1),
                'baseline_rate_pct' => round($baseHighRate * 100.0, 1),
                'lift' => $lift,
            ];
        }

        return $patterns;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array{weekdays: array<int, array<string, mixed>>, seasons: array<int, array<string, mixed>>}
     */
    private function computeSeasonality(array $series): array
    {
        $weekdayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        $wdBuckets = [];
        $seasonBuckets = [];

        foreach ($series as $dateStr => $row) {
            $d = Date::parse($dateStr);
            $isoDow = $d->dayOfWeekIso;
            $season = match (true) {
                in_array($d->month, [12, 1, 2], true) => 'Winter',
                in_array($d->month, [3, 4, 5], true) => 'Spring',
                in_array($d->month, [6, 7, 8], true) => 'Summer',
                default => 'Autumn',
            };

            $wdBuckets[$isoDow]['n'] = ($wdBuckets[$isoDow]['n'] ?? 0) + 1;
            $seasonBuckets[$season]['n'] = ($seasonBuckets[$season]['n'] ?? 0) + 1;

            if ($row['mood'] !== null) {
                $wdBuckets[$isoDow]['mood'][] = (float) $row['mood'];
                $seasonBuckets[$season]['mood'][] = (float) $row['mood'];
            }
            if ($row['energy'] !== null) {
                $wdBuckets[$isoDow]['energy'][] = (float) $row['energy'];
                $seasonBuckets[$season]['energy'][] = (float) $row['energy'];
            }
            if ($row['sleep_hours'] !== null) {
                $wdBuckets[$isoDow]['sleep'][] = (float) $row['sleep_hours'];
                $seasonBuckets[$season]['sleep'][] = (float) $row['sleep_hours'];
            }
        }

        $weekdays = [];
        foreach ($weekdayNames as $dow => $name) {
            $b = $wdBuckets[$dow] ?? ['n' => 0, 'mood' => [], 'energy' => [], 'sleep' => []];
            $weekdays[] = [
                'day' => $name,
                'n' => $b['n'],
                'avg_mood' => !empty($b['mood']) ? round(array_sum($b['mood']) / count($b['mood']), 2) : null,
                'avg_energy' => !empty($b['energy']) ? round(array_sum($b['energy']) / count($b['energy']), 2) : null,
                'avg_sleep_hours' => !empty($b['sleep']) ? round(array_sum($b['sleep']) / count($b['sleep']), 2) : null,
            ];
        }

        $seasons = [];
        foreach (['Winter', 'Spring', 'Summer', 'Autumn'] as $seasonName) {
            $b = $seasonBuckets[$seasonName] ?? ['n' => 0, 'mood' => [], 'energy' => [], 'sleep' => []];
            $seasons[] = [
                'season' => $seasonName,
                'n' => $b['n'],
                'avg_mood' => !empty($b['mood']) ? round(array_sum($b['mood']) / count($b['mood']), 2) : null,
                'avg_energy' => !empty($b['energy']) ? round(array_sum($b['energy']) / count($b['energy']), 2) : null,
                'avg_sleep_hours' => !empty($b['sleep']) ? round(array_sum($b['sleep']) / count($b['sleep']), 2) : null,
            ];
        }

        return ['weekdays' => $weekdays, 'seasons' => $seasons];
    }

    /**
     * Split-window mean-shift change point detection across ordered observations.
     *
     * @param  array<string, array<string, mixed>>  $series
     * @return array<int, array<string, mixed>>
     */
    private function detectChangePoints(array $series): array
    {
        $metrics = ['mood', 'energy', 'sleep_hours'];
        $changePoints = [];

        foreach ($metrics as $metric) {
            $ordered = [];
            foreach ($series as $d => $row) {
                if ($row[$metric] !== null) {
                    $ordered[] = ['date' => $d, 'value' => (float) $row[$metric]];
                }
            }

            $n = count($ordered);
            if ($n < 14) {
                continue;
            }

            $window = min(30, intdiv($n, 2));
            $bestShift = null;

            for ($i = $window; $i <= $n - $window; $i++) {
                $before = array_column(array_slice($ordered, $i - $window, $window), 'value');
                $after = array_column(array_slice($ordered, $i, $window), 'value');

                $s1 = self::summarizeNumericSeries($before);
                $s2 = self::summarizeNumericSeries($after);
                if ($s1['mean'] === null || $s2['mean'] === null) {
                    continue;
                }

                $delta = $s2['mean'] - $s1['mean'];
                $pooledStd = sqrt((($s1['std_dev'] ?? 0.0) ** 2 + ($s2['std_dev'] ?? 0.0) ** 2) / 2.0);
                if ($pooledStd < 1e-6) {
                    continue;
                }

                $effectSize = abs($delta) / $pooledStd;
                if ($effectSize >= 0.75 && ($bestShift === null || $effectSize > $bestShift['effect_size'])) {
                    $bestShift = [
                        'metric' => $metric,
                        'change_date' => $ordered[$i]['date'],
                        'before_mean' => $s1['mean'],
                        'after_mean' => $s2['mean'],
                        'delta' => round($delta, 2),
                        'effect_size' => round($effectSize, 2),
                        'window_n_each_side' => $window,
                        'direction' => $delta > 0 ? 'increase' : 'decrease',
                    ];
                }
            }

            if ($bestShift !== null) {
                $changePoints[] = $bestShift;
            }
        }

        return $changePoints;
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<string, mixed>
     */
    private function computeRecoveryAnalysis(array $series): array
    {
        return [
            'after_heavy_work' => $this->recoveryTrajectory($series, static fn(array $r): bool => $r['is_heavy_work'] === true),
            'after_intense_workout' => $this->recoveryTrajectory($series, static fn(array $r): bool => $r['is_high_intensity_workout'] === true),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @param  callable(array<string, mixed>): bool  $trigger
     * @return array<string, mixed>
     */
    private function recoveryTrajectory(array $series, callable $trigger): array
    {
        $triggerDates = [];
        foreach ($series as $d => $row) {
            if ($trigger($row)) {
                $triggerDates[] = $d;
            }
        }

        $offsets = [0, 1, 2, 3];
        $trajectory = [];
        foreach ($offsets as $offset) {
            $moods = [];
            $energies = [];
            $sleeps = [];
            foreach ($triggerDates as $d) {
                $target = $offset === 0 ? $d : Date::parse($d)->addDays($offset)->format('Y-m-d');
                if (!isset($series[$target])) {
                    continue;
                }
                if ($series[$target]['mood'] !== null) {
                    $moods[] = (float) $series[$target]['mood'];
                }
                if ($series[$target]['energy'] !== null) {
                    $energies[] = (float) $series[$target]['energy'];
                }
                if ($series[$target]['sleep_hours'] !== null) {
                    $sleeps[] = (float) $series[$target]['sleep_hours'];
                }
            }

            $trajectory['day_+' . $offset] = [
                'n' => max(count($moods), count($energies)),
                'avg_mood' => $moods !== [] ? round(array_sum($moods) / count($moods), 2) : null,
                'avg_energy' => $energies !== [] ? round(array_sum($energies) / count($energies), 2) : null,
                'avg_sleep_hours' => $sleeps !== [] ? round(array_sum($sleeps) / count($sleeps), 2) : null,
            ];
        }

        return [
            'trigger_days_count' => count($triggerDates),
            'sufficient_sample' => count($triggerDates) >= self::MIN_CORRELATION_SAMPLE,
            'trajectory' => $trajectory,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $series
     * @return array<string, mixed>
     */
    private function computeGoalOutcomeAnalysis(Journal $journal, array $series, ?Carbon $from, ?Carbon $to): array
    {
        $goals = Goal::query()
            ->where('journal_id', $journal->id)
            ->with(['milestones', 'progressLogs'])
            ->get();

        if ($goals->isEmpty()) {
            return [
                'total_goals' => 0,
                'active_goals' => 0,
                'completed_goals' => 0,
                'goals' => [],
            ];
        }

        $logQuery = GoalProgressLog::query()->whereIn('goal_id', $goals->pluck('id'));
        if ($from !== null) {
            $logQuery->where('recorded_date', '>=', $from->format('Y-m-d'));
        }
        if ($to !== null) {
            $logQuery->where('recorded_date', '<=', $to->format('Y-m-d'));
        }
        $periodLogs = $logQuery->get();
        $progressDates = [];
        foreach ($periodLogs as $log) {
            $progressDates[$log->recorded_date->format('Y-m-d')] = true;
        }

        $progMoods = [];
        $otherMoods = [];
        foreach ($series as $d => $row) {
            if ($row['mood'] === null) {
                continue;
            }
            if (isset($progressDates[$d])) {
                $progMoods[] = (float) $row['mood'];
            } else {
                $otherMoods[] = (float) $row['mood'];
            }
        }

        $goalSummaries = [];
        foreach ($goals as $goal) {
            $goalLogs = $periodLogs->where('goal_id', $goal->id);
            $lastLogDate = $goal->progressLogs->first()?->recorded_date->format('Y-m-d');
            $daysSinceLastLog = $lastLogDate !== null ? (int) Date::parse($lastLogDate)->diffInDays(now()) : null;

            $goalSummaries[] = [
                'id' => $goal->id,
                'title' => $goal->title,
                'category' => $goal->category,
                'status' => $goal->status,
                'progress_percent' => $goal->progressPercent(),
                'period_updates_count' => $goalLogs->count(),
                'last_progress_date' => $lastLogDate,
                'days_since_last_update' => $daysSinceLastLog,
                'needs_attention' => $goal->status === 'active' && ($daysSinceLastLog === null || $daysSinceLastLog >= 14),
            ];
        }

        return [
            'total_goals' => $goals->count(),
            'active_goals' => $goals->where('status', 'active')->count(),
            'completed_goals' => $goals->where('status', 'completed')->count(),
            'progress_days_count' => count($progressDates),
            'avg_mood_on_progress_days' => $progMoods !== [] ? round(array_sum($progMoods) / count($progMoods), 2) : null,
            'avg_mood_on_other_days' => $otherMoods !== [] ? round(array_sum($otherMoods) / count($otherMoods), 2) : null,
            'goals' => $goalSummaries,
        ];
    }

    /**
     * @return Collection<int, HealthMetric>
     */
    private function fetchHealthMetrics(Journal $journal, ?Carbon $from, ?Carbon $to): Collection
    {
        $q = HealthMetric::query()->where('journal_id', $journal->id);
        if ($from !== null) {
            $q->where('measured_at', '>=', $from);
        }
        if ($to !== null) {
            $q->where('measured_at', '<=', $to);
        }

        return $q->get();
    }

    /**
     * @return Collection<int, NutritionItem>
     */
    private function fetchNutritionItems(Journal $journal, ?Carbon $from, ?Carbon $to): Collection
    {
        $q = NutritionItem::query()->where('journal_id', $journal->id);
        if ($from !== null) {
            $q->where('eaten_at', '>=', $from);
        }
        if ($to !== null) {
            $q->where('eaten_at', '<=', $to);
        }

        return $q->get();
    }

    /**
     * @return Collection<int, FinancialTransaction>
     */
    private function fetchTransactions(Journal $journal, ?Carbon $from, ?Carbon $to): Collection
    {
        $q = FinancialTransaction::query()->where('journal_id', $journal->id);
        if ($from !== null) {
            $q->where('transacted_at', '>=', $from);
        }
        if ($to !== null) {
            $q->where('transacted_at', '<=', $to);
        }

        return $q->get();
    }

    /**
     * @return array<string, int>
     */
    private function fetchSourceCoverage(Journal $journal, ?Carbon $from, ?Carbon $to): array
    {
        $q = SourceRecord::query()
            ->where('journal_id', $journal->id)
            ->where('is_deleted', false);
        if ($from !== null) {
            $q->where(static function ($sub) use ($from): void {
                $sub->where('source_timestamp', '>=', $from)
                    ->orWhere(static function ($s2) use ($from): void {
                        $s2->whereNull('source_timestamp')->where('recorded_at', '>=', $from);
                    });
            });
        }
        if ($to !== null) {
            $q->where(static function ($sub) use ($to): void {
                $sub->where('source_timestamp', '<=', $to)
                    ->orWhere(static function ($s2) use ($to): void {
                        $s2->whereNull('source_timestamp')->where('recorded_at', '<=', $to);
                    });
            });
        }

        $counts = [];
        foreach ($q->get(['source_type']) as $row) {
            $counts[$row->source_type] = ($counts[$row->source_type] ?? 0) + 1;
        }
        arsort($counts);

        return $counts;
    }
}
