<?php

declare(strict_types=1);

namespace App\Actions;

use App\Helpers\ModuleCatalog;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Layout;
use App\Models\LifeEvent;
use App\Models\ModuleCognitiveLoad;
use App\Models\ModuleSocialDensity;
use App\Models\ModuleSubstancesHabits;
use App\Models\ModuleWeather;
use App\Models\ModuleWork;
use App\Services\Analytics\AdvancedAnalyticsEngine;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class GetJournalAnalytics
{
    public const array RANGES = ['day', 'week', 'month', 'quarter', 'year', 'all', 'custom'];

    private const array MOOD_SCORES = [
        'terrible' => 1,
        'bad' => 2,
        'okay' => 3,
        'good' => 4,
        'great' => 5,
    ];

    private const array ENERGY_SCORES = [
        'very low' => 1,
        'low' => 2,
        'normal' => 3,
        'high' => 4,
        'very high' => 5,
    ];

    private const array HEALTH_SCORES = [
        'not great' => 1,
        'okay' => 2,
        'good' => 3,
    ];

    private const array SLEEP_QUALITY_SCORES = [
        'terrible' => 1,
        'poor' => 2,
        'fair' => 3,
        'good' => 4,
        'great' => 5,
    ];

    private const array SOCIAL_DENSITY_SCORES = [
        'alone' => 1,
        'few people' => 2,
        'crowd' => 3,
        'too much' => 4,
    ];

    private const array COGNITIVE_LOAD_SCORES = [
        'very low' => 1,
        'low' => 2,
        'high' => 3,
        'overwhelming' => 4,
    ];

    private const array READING_AMOUNT_SCORES = [
        'a few pages' => 1,
        'one solid session' => 2,
        'multiple sessions' => 3,
        'deep immersion' => 4,
    ];

    private const array ALCOHOL_SCORES = [
        'none' => 0,
        'light' => 1,
        'moderate' => 2,
        'heavy' => 3,
    ];

    private const array HOBBY_ENJOYMENT_SCORES = [
        'low' => 1,
        'medium' => 2,
        'high' => 3,
    ];

    public function __construct(
        private Journal $journal,
        private string $range = 'year',
        private ?string $date = null,
        private ?int $year = null,
        private ?int $month = null,
        private ?string $from = null,
        private ?string $to = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(): array
    {
        $availableYears = JournalEntry::query()
            ->where('journal_id', $this->journal->id)
            ->select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->map(static fn(mixed $y): int => (int) $y)
            ->values()
            ->all();

        $latestEntry = JournalEntry::query()
            ->where('journal_id', $this->journal->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('day')
            ->first(['year', 'month', 'day']);

        $anchorDate = $this->resolveAnchorDate($latestEntry);
        $resolved = $this->resolvePeriod($anchorDate, $availableYears);

        $allRelations = [
            'moduleMood',
            'moduleEnergy',
            'moduleHealth',
            'moduleDayType',
            'modulePrimaryObligation',
            'moduleSleep',
            'modulePhysicalActivity',
            'moduleWork',
            'moduleHobbies',
            'moduleShopping',
            'moduleTravel',
            'moduleWeather',
            'moduleWeatherInfluence',
            'moduleSocialDensity',
            'moduleSocialEvents',
            'moduleSubstancesHabits',
            'moduleSexualActivity',
            'moduleHygiene',
            'moduleCognitiveLoad',
            'moduleReading',
            'moduleMeals',
            'moduleKids',
            'moduleDigitalActivity',
            'lifeEvents',
            'people',
            'tags',
            'richTextNotes',
        ];

        $enabledModules = $this->resolveEnabledModules();

        $periodEntries = $this->fetchEntriesInRange($resolved['from_date'], $resolved['to_date'], $allRelations);
        $summary = $this->computeSummary($periodEntries);

        $previousPeriod = null;
        if ($resolved['range'] === 'week' && $resolved['from_date'] !== null && $resolved['to_date'] !== null) {
            $prevFrom = $resolved['from_date']->copy()->subDays(7);
            $prevTo = $resolved['to_date']->copy()->subDays(7);
            $prevEntries = $this->fetchEntriesInRange($prevFrom, $prevTo, $allRelations);
            $prevSummary = $this->computeSummary($prevEntries);

            $previousPeriod = [
                'from' => $prevFrom->format('Y-m-d'),
                'to' => $prevTo->format('Y-m-d'),
                'summary' => $prevSummary,
                'deltas' => [
                    'mood' => $this->diffNullable($summary['avg_mood'], $prevSummary['avg_mood']),
                    'energy' => $this->diffNullable($summary['avg_energy'], $prevSummary['avg_energy']),
                    'sleep_hours' => $this->diffNullable($summary['avg_sleep_hours'], $prevSummary['avg_sleep_hours']),
                    'workout_days' => $summary['workout_days'] - $prevSummary['workout_days'],
                    'hobbies_days' => $summary['hobbies_days'] - $prevSummary['hobbies_days'],
                    'procrastination_rate_pct' => $this->diffNullable(
                        $summary['procrastination_rate_pct'],
                        $prevSummary['procrastination_rate_pct'],
                    ),
                ],
            ];
        }

        $dayDetail = null;
        if ($resolved['range'] === 'day' && $resolved['from_date'] !== null) {
            $dayEntry = $periodEntries->first();
            $dayDetail = $this->buildDayDetail($dayEntry, $resolved['from_date']);
        }

        $heatmapYear = $resolved['heatmap_year'];
        $heatmapRelations = [
            'moduleMood',
            'moduleEnergy',
            'moduleHealth',
            'modulePhysicalActivity',
            'moduleSleep',
            'moduleWork',
            'moduleHobbies',
            'moduleSexualActivity',
            'moduleHygiene',
            'moduleSocialDensity',
            'moduleCognitiveLoad',
            'moduleReading',
            'moduleSubstancesHabits',
            'lifeEvents',
            'richTextNotes',
        ];

        $heatmaps = $this->buildHeatmapsForPeriod(
            resolved: $resolved,
            availableYears: $availableYears,
            periodEntries: $periodEntries,
            heatmapRelations: $heatmapRelations,
        );
        $heatmap = $heatmaps[0];

        $advanced = new AdvancedAnalyticsEngine()->compute(
            journal: $this->journal,
            entries: $periodEntries,
            fromDate: $resolved['from_date'],
            toDate: $resolved['to_date'],
        );

        $anomaliesByMetricDate = [];
        foreach ($advanced['anomalies'] as $an) {
            $m = (string) ($an['metric'] ?? '');
            $d = (string) ($an['date'] ?? '');
            if ($m !== '' && $d !== '') {
                $anomaliesByMetricDate[$m][$d] = (float) ($an['z_score'] ?? 0.0);
            }
        }

        $trends = $this->buildTrends($periodEntries, $anomaliesByMetricDate, $enabledModules);
        $distributions = $this->buildDistributions($periodEntries, $resolved['from_date'], $resolved['to_date']);
        $streaks = $this->computeStreaks($periodEntries);
        $correlations = $this->computeCorrelations($periodEntries);

        $multiYear = [];
        if ($resolved['range'] === 'all' || count($availableYears) > 1) {
            $allEntriesForMultiYear = $resolved['range'] === 'all'
                ? $periodEntries
                : $this->fetchEntriesInRange(null, null, [
                    'moduleMood',
                    'moduleEnergy',
                    'moduleSleep',
                    'modulePhysicalActivity',
                    'moduleWork',
                    'moduleHobbies',
                    'tags',
                ]);
            $multiYear = $this->buildMultiYearComparison($allEntriesForMultiYear);
        }

        $daysSpan = ($resolved['from_date'] !== null && $resolved['to_date'] !== null)
            ? (int) $resolved['from_date']->diffInDays($resolved['to_date']) + 1
            : $periodEntries->count();

        return [
            'enabled_modules' => $enabledModules,
            'period' => [
                'range' => $resolved['range'],
                'label' => $resolved['label'],
                'from' => $resolved['from_date']?->format('Y-m-d'),
                'to' => $resolved['to_date']?->format('Y-m-d'),
                'days_span' => $daysSpan,
                'entries_count' => $periodEntries->count(),
                'available_years' => $availableYears,
                'heatmap_year' => $heatmapYear,
                'selected_year' => $resolved['selected_year'],
                'selected_month' => $resolved['selected_month'],
                'selected_date' => $anchorDate->format('Y-m-d'),
            ],
            'summary' => $summary,
            'previous_period' => $previousPeriod,
            'day_detail' => $dayDetail,
            'heatmap' => $heatmap,
            'heatmaps' => $heatmaps,
            'trends' => $trends,
            'distributions' => $distributions,
            'streaks' => $streaks,
            'multi_year' => $multiYear,
            'correlations' => $correlations,
            'advanced' => $advanced,
        ];
    }

    /**
     * Format analytics payload into concise LLM-friendly Markdown.
     *
     * @param  array<string, mixed>  $stats
     */
    public static function toMarkdown(Journal $journal, array $stats): string
    {
        $period = $stats['period'];
        $summary = $stats['summary'];
        $streaks = $stats['streaks'];
        $correlations = $stats['correlations'];
        $distributions = $stats['distributions'];

        $lines = [];
        $lines[] = sprintf('# JournalOS Analytics — %s', $journal->name);
        $lines[] = sprintf(
            'Period: **%s** (%s to %s) — %d entries',
            $period['label'],
            $period['from'] ?? 'start',
            $period['to'] ?? 'present',
            $period['entries_count'],
        );
        $lines[] = '';
        $lines[] = '## Key Metrics';
        if ($summary['avg_mood'] !== null) {
            $lines[] = sprintf('- Average mood: %.2f / 5 (%d logged)', $summary['avg_mood'], $summary['mood_logged']);
        }
        if ($summary['avg_energy'] !== null) {
            $lines[] = sprintf('- Average energy: %.2f / 5 (%d logged)', $summary['avg_energy'], $summary['energy_logged']);
        }
        if ($summary['avg_health'] !== null) {
            $lines[] = sprintf('- Average health: %.2f / 3 (%d logged)', $summary['avg_health'], $summary['health_logged']);
        }
        if ($summary['avg_sleep_hours'] !== null) {
            $lines[] = sprintf('- Average sleep: %.2f h/night (%d logged)', $summary['avg_sleep_hours'], $summary['sleep_logged']);
        }
        if ($summary['avg_sleep_quality'] !== null) {
            $lines[] = sprintf('- Average sleep quality: %.2f / 5', $summary['avg_sleep_quality']);
        }
        $lines[] = sprintf('- Workouts: %d days (%.1f%% of entries, %d total min)', $summary['workout_days'], $summary['workout_rate_pct'], $summary['total_workout_minutes']);
        $lines[] = sprintf('- Hobbies: %d days (%.1f%%)', $summary['hobbies_days'], $summary['hobbies_rate_pct']);
        $lines[] = sprintf(
            '- Work modes: remote=%d, on-site=%d, hybrid=%d (procrastination: %d/%d = %.1f%%)',
            $summary['remote_days'],
            $summary['onsite_days'],
            $summary['hybrid_days'],
            $summary['procrastination_days'],
            $summary['work_days'],
            $summary['procrastination_rate_pct'] ?? 0.0,
        );

        $lines[] = '';
        $lines[] = '## Streaks & Records';
        $lines[] = sprintf('- Workout streak: current %dd | best %dd', $streaks['workout']['current'], $streaks['workout']['best']);
        $lines[] = sprintf('- Sleep >= 7h streak: current %dd | best %dd', $streaks['sleep_7h']['current'], $streaks['sleep_7h']['best']);
        $lines[] = sprintf('- Good/Great mood streak: current %dd | best %dd', $streaks['good_mood']['current'], $streaks['good_mood']['best']);
        $lines[] = sprintf('- Logging streak: current %dd | best %dd', $streaks['logging']['current'], $streaks['logging']['best']);

        if ($correlations['insights'] !== []) {
            $lines[] = '';
            $lines[] = '## Automatic Insights & Correlations';
            foreach ($correlations['insights'] as $insight) {
                $lines[] = sprintf('- **%s**: %s', $insight['title'], $insight['detail']);
            }
        }

        if ($distributions['top_people'] !== []) {
            $lines[] = '';
            $lines[] = '## Top People';
            foreach (array_slice($distributions['top_people'], 0, 10) as $row) {
                $lines[] = sprintf('- %s: %d days', $row['name'], $row['count']);
            }
        }

        if ($distributions['top_tags'] !== []) {
            $lines[] = '';
            $lines[] = '## Top Tags';
            foreach (array_slice($distributions['top_tags'], 0, 10) as $row) {
                $lines[] = sprintf('- #%s: %d days', $row['name'], $row['count']);
            }
        }

        if ($stats['multi_year'] !== []) {
            $lines[] = '';
            $lines[] = '## Multi-Year Comparison';
            $lines[] = '| Year | Entries | Avg Mood | Avg Energy | Avg Sleep (h) | Workouts | Remote / On-site / Hybrid |';
            $lines[] = '| --- | ---: | ---: | ---: | ---: | ---: | --- |';
            foreach ($stats['multi_year'] as $row) {
                $lines[] = sprintf(
                    '| %d | %d | %s | %s | %s | %d (%.0f%%) | %d / %d / %d |',
                    $row['year'],
                    $row['entries_count'],
                    $row['avg_mood'] !== null ? number_format((float) $row['avg_mood'], 2) : '—',
                    $row['avg_energy'] !== null ? number_format((float) $row['avg_energy'], 2) : '—',
                    $row['avg_sleep_hours'] !== null ? number_format((float) $row['avg_sleep_hours'], 2) : '—',
                    $row['workout_days'],
                    $row['workout_rate_pct'],
                    $row['remote_days'],
                    $row['onsite_days'],
                    $row['hybrid_days'],
                );
            }
        }

        if (isset($stats['advanced']) && is_array($stats['advanced'])) {
            $adv = $stats['advanced'];
            $cov = $adv['data_coverage'] ?? null;
            if (is_array($cov)) {
                $lines[] = '';
                $lines[] = '## Data Completeness & Coverage';
                $lines[] = sprintf(
                    '- Observed days: %d / %d (%.1f%% coverage, %d missing days)',
                    $cov['observed_days'],
                    $cov['days_in_period'],
                    $cov['coverage_pct'],
                    $cov['missing_days'],
                );
                $lines[] = '- _Note: ' . ($adv['causation_disclaimer'] ?? 'Correlation does not establish causation.') . '_';
            }

            $sigCorrs = array_values(array_filter(
                $adv['correlation_matrix'] ?? [],
                static fn(array $row): bool => ($row['sufficient_sample'] ?? false) === true && $row['pearson_r'] !== null,
            ));
            if ($sigCorrs !== []) {
                $lines[] = '';
                $lines[] = '## Cross-Module Correlation Matrix (Pearson / Spearman)';
                foreach ($sigCorrs as $row) {
                    $lines[] = sprintf(
                        '- %s vs %s: r=%.2f, rho=%.2f (n=%d, 95%% CI=[%s, %s])',
                        $row['metric_x'],
                        $row['metric_y'],
                        $row['pearson_r'],
                        $row['spearman_rho'] ?? 0.0,
                        $row['n'],
                        $row['ci_95_low'] !== null ? number_format((float) $row['ci_95_low'], 2) : 'n/a',
                        $row['ci_95_high'] !== null ? number_format((float) $row['ci_95_high'], 2) : 'n/a',
                    );
                }
            }

            if (!empty($adv['anomalies'])) {
                $lines[] = '';
                $lines[] = '## Detected Baseline Anomalies (|z| >= 2.0)';
                foreach (array_slice($adv['anomalies'], 0, 5) as $an) {
                    $lines[] = sprintf(
                        '- %s — %s: %.2f vs baseline %.2f (z=%.2f, n=%d)',
                        $an['date'],
                        $an['metric'],
                        $an['observed_value'],
                        $an['baseline_mean'],
                        $an['z_score'],
                        $an['sample_size'],
                    );
                }
            }
        }

        return mb_rtrim(implode("\n", $lines)) . "\n";
    }

    private function resolveAnchorDate(?JournalEntry $latestEntry): Carbon
    {
        if ($this->date !== null && mb_trim($this->date) !== '') {
            return $this->parseDateOrFail($this->date, 'date');
        }

        if ($latestEntry !== null) {
            return Date::create($latestEntry->year, $latestEntry->month, $latestEntry->day)->startOfDay();
        }

        return now()->startOfDay();
    }

    /**
     * @param  array<int, int>  $availableYears
     * @return array{
     *   range: string,
     *   label: string,
     *   from_date: Carbon|null,
     *   to_date: Carbon|null,
     *   selected_year: int,
     *   selected_month: int,
     *   heatmap_year: int
     * }
     */
    private function resolvePeriod(Carbon $anchorDate, array $availableYears): array
    {
        $effectiveRange = $this->range;
        if (($this->from !== null || $this->to !== null) && $this->range === 'year') {
            $effectiveRange = 'custom';
        }

        if (!in_array($effectiveRange, self::RANGES, true)) {
            throw ValidationException::withMessages([
                'range' => sprintf('Invalid range. Allowed values: %s.', implode(', ', self::RANGES)),
            ]);
        }

        $defaultYear = $this->year ?? ($availableYears[0] ?? $anchorDate->year);
        $selectedMonth = $this->month !== null ? max(1, min(12, $this->month)) : $anchorDate->month;

        if ($effectiveRange === 'day') {
            $from = $anchorDate->copy()->startOfDay();
            $to = $anchorDate->copy()->endOfDay();

            return [
                'range' => 'day',
                'label' => $anchorDate->format('F j, Y'),
                'from_date' => $from,
                'to_date' => $to,
                'selected_year' => $anchorDate->year,
                'selected_month' => $anchorDate->month,
                'heatmap_year' => $anchorDate->year,
            ];
        }

        if ($effectiveRange === 'week') {
            $to = $anchorDate->copy()->endOfDay();
            $from = $anchorDate->copy()->subDays(6)->startOfDay();

            return [
                'range' => 'week',
                'label' => sprintf('%s – %s', $from->format('M j'), $to->format('M j, Y')),
                'from_date' => $from,
                'to_date' => $to,
                'selected_year' => $anchorDate->year,
                'selected_month' => $anchorDate->month,
                'heatmap_year' => $anchorDate->year,
            ];
        }

        if ($effectiveRange === 'month') {
            $from = Date::create($defaultYear, $selectedMonth, 1)->startOfDay();
            $to = $from->copy()->endOfMonth();

            return [
                'range' => 'month',
                'label' => $from->format('F Y'),
                'from_date' => $from,
                'to_date' => $to,
                'selected_year' => $defaultYear,
                'selected_month' => $selectedMonth,
                'heatmap_year' => $defaultYear,
            ];
        }

        if ($effectiveRange === 'quarter') {
            $quarter = (int) ceil($selectedMonth / 3);
            $startMonth = (($quarter - 1) * 3) + 1;
            $from = Date::create($defaultYear, $startMonth, 1)->startOfDay();
            $to = $from->copy()->addMonths(2)->endOfMonth();

            return [
                'range' => 'quarter',
                'label' => sprintf('Q%d %d', $quarter, $defaultYear),
                'from_date' => $from,
                'to_date' => $to,
                'selected_year' => $defaultYear,
                'selected_month' => $startMonth,
                'heatmap_year' => $defaultYear,
            ];
        }

        if ($effectiveRange === 'year') {
            $from = Date::create($defaultYear, 1, 1)->startOfDay();
            $to = Date::create($defaultYear, 12, 31)->endOfDay();

            return [
                'range' => 'year',
                'label' => (string) $defaultYear,
                'from_date' => $from,
                'to_date' => $to,
                'selected_year' => $defaultYear,
                'selected_month' => $selectedMonth,
                'heatmap_year' => $defaultYear,
            ];
        }

        if ($effectiveRange === 'custom') {
            $from = $this->from !== null && mb_trim($this->from) !== ''
                ? $this->parseDateOrFail($this->from, 'from')->startOfDay()
                : $anchorDate->copy()->subDays(29)->startOfDay();
            $to = $this->to !== null && mb_trim($this->to) !== ''
                ? $this->parseDateOrFail($this->to, 'to')->endOfDay()
                : $anchorDate->copy()->endOfDay();

            if ($from->gt($to)) {
                throw ValidationException::withMessages([
                    'to' => 'End date must be on or after start date.',
                ]);
            }

            return [
                'range' => 'custom',
                'label' => sprintf('%s → %s', $from->format('Y-m-d'), $to->format('Y-m-d')),
                'from_date' => $from,
                'to_date' => $to,
                'selected_year' => $to->year,
                'selected_month' => $to->month,
                'heatmap_year' => $this->year ?? $to->year,
            ];
        }

        return [
            'range' => 'all',
            'label' => $availableYears !== []
                ? __('All-Time (:min–:max)', ['min' => min($availableYears), 'max' => max($availableYears)])
                : __('All-Time'),
            'from_date' => null,
            'to_date' => null,
            'selected_year' => $defaultYear,
            'selected_month' => $selectedMonth,
            'heatmap_year' => $defaultYear,
        ];
    }

    private function parseDateOrFail(string $raw, string $field): Carbon
    {
        $clean = mb_trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $clean, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw ValidationException::withMessages([
                $field => sprintf('The %s field must be a valid YYYY-MM-DD date.', $field),
            ]);
        }

        return Date::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
    }

    /**
     * @param  array<int, string>  $relations
     * @return Collection<int, JournalEntry>
     */
    private function fetchEntriesInRange(?Carbon $from, ?Carbon $to, array $relations): Collection
    {
        $query = JournalEntry::query()
            ->where('journal_id', $this->journal->id);

        if ($from !== null) {
            $fromInt = ($from->year * 10000) + ($from->month * 100) + $from->day;
            $query->whereRaw('(year * 10000 + month * 100 + day) >= ?', [$fromInt]);
        }

        if ($to !== null) {
            $toInt = ($to->year * 10000) + ($to->month * 100) + $to->day;
            $query->whereRaw('(year * 10000 + month * 100 + day) <= ?', [$toInt]);
        }

        return $query
            ->with($relations)
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->get();
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, mixed>
     */
    private function computeSummary(Collection $entries): array
    {
        $moodScores = [];
        $energyScores = [];
        $healthScores = [];
        $sleepHours = [];
        $sleepQualities = [];
        $caffeineCups = [];

        $daysWithNotes = 0;
        $workoutDays = 0;
        $totalWorkoutMinutes = 0;
        $hobbiesDays = 0;
        $workDays = 0;
        $procrastinationDays = 0;
        $remoteDays = 0;
        $onsiteDays = 0;
        $hybridDays = 0;

        foreach ($entries as $entry) {
            $rawNote = $entry->richTextNotes?->getRawOriginal('body');
            if (is_string($rawNote) && mb_trim(strip_tags($rawNote)) !== '') {
                $daysWithNotes++;
            }

            $mood = $this->moodScore($entry);
            if ($mood !== null) {
                $moodScores[] = $mood;
            }

            $energy = $this->energyScore($entry);
            if ($energy !== null) {
                $energyScores[] = $energy;
            }

            $health = $this->healthScore($entry);
            if ($health !== null) {
                $healthScores[] = $health;
            }

            $sleep = $this->sleepHours($entry);
            if ($sleep !== null) {
                $sleepHours[] = $sleep;
            }

            $sq = $entry->moduleSleep?->sleep_quality;
            if ($sq !== null && isset(self::SLEEP_QUALITY_SCORES[$sq])) {
                $sleepQualities[] = self::SLEEP_QUALITY_SCORES[$sq];
            }

            $pa = $entry->modulePhysicalActivity;
            if ($pa !== null && ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== [])) {
                $workoutDays++;
                $totalWorkoutMinutes += $pa->durationMinutesInt() ?? 0;
            }

            $hb = $entry->moduleHobbies;
            if ($hb !== null && ($hb->did_hobbies === 'yes' || (is_array($hb->hobby_types) && $hb->hobby_types !== []))) {
                $hobbiesDays++;
            }

            $work = $entry->moduleWork;
            if ($work !== null) {
                if ($work->worked === 'yes' || $work->work_mode !== null || $work->work_load !== null) {
                    $workDays++;
                }
                if ($work->work_procrastinated === 'yes') {
                    $procrastinationDays++;
                }
                match ($work->work_mode) {
                    'remote' => $remoteDays++,
                    'on-site' => $onsiteDays++,
                    'hybrid' => $hybridDays++,
                    default => null,
                };
            }

            $cups = $entry->moduleSubstancesHabits?->caffeineCupsInt();
            if ($cups !== null) {
                $caffeineCups[] = $cups;
            }
        }

        $totalEntries = $entries->count();

        return [
            'entries_count' => $totalEntries,
            'days_with_notes' => $daysWithNotes,
            'mood_logged' => count($moodScores),
            'avg_mood' => $this->average($moodScores),
            'energy_logged' => count($energyScores),
            'avg_energy' => $this->average($energyScores),
            'health_logged' => count($healthScores),
            'avg_health' => $this->average($healthScores),
            'sleep_logged' => count($sleepHours),
            'avg_sleep_hours' => $this->average($sleepHours),
            'avg_sleep_quality' => $this->average($sleepQualities),
            'workout_days' => $workoutDays,
            'workout_rate_pct' => $totalEntries > 0 ? round(($workoutDays / $totalEntries) * 100, 1) : 0.0,
            'total_workout_minutes' => $totalWorkoutMinutes,
            'hobbies_days' => $hobbiesDays,
            'hobbies_rate_pct' => $totalEntries > 0 ? round(($hobbiesDays / $totalEntries) * 100, 1) : 0.0,
            'work_days' => $workDays,
            'procrastination_days' => $procrastinationDays,
            'procrastination_rate_pct' => $workDays > 0 ? round(($procrastinationDays / $workDays) * 100, 1) : null,
            'remote_days' => $remoteDays,
            'onsite_days' => $onsiteDays,
            'hybrid_days' => $hybridDays,
            'avg_caffeine_cups' => $this->average($caffeineCups),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDayDetail(?JournalEntry $entry, Carbon $date): array
    {
        $url = route('journal.entry.show', [
            'slug' => $this->journal->slug,
            'year' => $date->year,
            'month' => $date->month,
            'day' => $date->day,
        ]);

        if ($entry === null) {
            return [
                'exists' => false,
                'date' => $date->format('Y-m-d'),
                'formatted_date' => $date->format('l, F j, Y'),
                'url' => $url,
            ];
        }

        $rawNote = $entry->richTextNotes?->getRawOriginal('body');
        $plainNote = is_string($rawNote) ? mb_trim(html_entity_decode(strip_tags($rawNote), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';

        return [
            'exists' => true,
            'date' => $date->format('Y-m-d'),
            'formatted_date' => $date->format('l, F j, Y'),
            'url' => $url,
            'mood' => $entry->moduleMood?->mood,
            'energy' => $entry->moduleEnergy?->energy,
            'health' => $entry->moduleHealth?->health,
            'day_type' => $entry->moduleDayType?->day_type,
            'sleep_hours' => $this->sleepHours($entry),
            'sleep_quality' => $entry->moduleSleep?->sleep_quality,
            'workout_types' => $entry->modulePhysicalActivity?->resolvedActivityTypes() ?? [],
            'workout_minutes' => $entry->modulePhysicalActivity?->durationMinutesInt(),
            'work_mode' => $entry->moduleWork?->work_mode,
            'work_load' => $entry->moduleWork?->work_load,
            'hobbies' => is_array($entry->moduleHobbies?->hobby_types) ? $entry->moduleHobbies->hobby_types : [],
            'weather' => $entry->moduleWeather?->condition,
            'alcohol' => $entry->moduleSubstancesHabits?->alcohol,
            'caffeine_cups' => $entry->moduleSubstancesHabits?->caffeineCupsInt(),
            'people' => $entry->people->pluck('name')->sort()->values()->all(),
            'tags' => $entry->tags->pluck('name')->sort()->values()->all(),
            'notes_excerpt' => $plainNote !== '' ? Str::limit($plainNote, 400) : null,
        ];
    }

    /**
     * Build one or multiple annual heatmaps spanning the selected period.
     * For custom ranges across multiple years or all-time, returns one heatmap per spanned year.
     *
     * @param  array{
     *   range: string,
     *   label: string,
     *   from_date: Carbon|null,
     *   to_date: Carbon|null,
     *   selected_year: int,
     *   selected_month: int,
     *   heatmap_year: int
     * }  $resolved
     * @param  array<int, int>  $availableYears
     * @param  Collection<int, JournalEntry>  $periodEntries
     * @param  array<int, string>  $heatmapRelations
     * @return array<int, array<string, mixed>>
     */
    private function buildHeatmapsForPeriod(
        array $resolved,
        array $availableYears,
        Collection $periodEntries,
        array $heatmapRelations,
    ): array {
        $fromDate = $resolved['from_date'];
        $toDate = $resolved['to_date'];

        if ($resolved['range'] === 'custom' && $fromDate !== null && $toDate !== null) {
            $years = [];
            for ($yr = $toDate->year; $yr >= $fromDate->year; $yr--) {
                $years[] = $yr;
            }
            $years = array_slice($years, 0, 12);

            $byYear = $periodEntries->groupBy('year');
            $heatmaps = [];
            foreach ($years as $yr) {
                /** @var Collection<int, JournalEntry> $yrEntries */
                $yrEntries = $byYear->get($yr, collect());
                $heatmaps[] = $this->buildAnnualHeatmap($yr, $yrEntries, $fromDate, $toDate);
            }

            return $heatmaps;
        }

        if ($resolved['range'] === 'all' && $availableYears !== []) {
            $years = array_slice($availableYears, 0, 10);
            $byYear = $periodEntries->groupBy('year');
            $heatmaps = [];
            foreach ($years as $yr) {
                /** @var Collection<int, JournalEntry> $yrEntries */
                $yrEntries = $byYear->get($yr, collect());
                $heatmaps[] = $this->buildAnnualHeatmap($yr, $yrEntries);
            }

            return $heatmaps;
        }

        $heatmapYear = $resolved['heatmap_year'];
        $heatmapEntries = ($resolved['range'] === 'year' && $resolved['selected_year'] === $heatmapYear)
            ? $periodEntries
            : $this->fetchEntriesInRange(
                Date::create($heatmapYear, 1, 1)->startOfDay(),
                Date::create($heatmapYear, 12, 31)->endOfDay(),
                $heatmapRelations,
            );

        return [$this->buildAnnualHeatmap($heatmapYear, $heatmapEntries)];
    }

    /**
     * Build 53-week GitHub-style annual heatmap switchable across 13 metrics.
     *
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, mixed>
     */
    private function buildAnnualHeatmap(int $year, Collection $entries, ?Carbon $clipFrom = null, ?Carbon $clipTo = null): array
    {
        $byDate = [];
        foreach ($entries as $entry) {
            $key = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $byDate[$key] = $entry;
        }

        $jan1 = Date::create($year, 1, 1)->startOfDay();
        $dec31 = Date::create($year, 12, 31)->startOfDay();
        $rangeStart = $clipFrom !== null ? $clipFrom->copy()->startOfDay() : $jan1;
        $rangeEnd = $clipTo !== null ? $clipTo->copy()->startOfDay() : $dec31;

        // Start grid on Monday of the week containing Jan 1
        $cursor = $jan1->copy()->startOfWeek(Carbon::MONDAY);
        $end = $dec31->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();

        $weeks = [];
        $monthLabels = [];
        $seenMonths = [];
        $weekIndex = 0;

        while ($cursor->lte($end)) {
            $weekDays = [];

            for ($dow = 0; $dow < 7; $dow++) {
                $inYear = $cursor->year === $year;
                $inRange = $inYear && $cursor->gte($rangeStart) && $cursor->lte($rangeEnd);
                $dateKey = $cursor->format('Y-m-d');

                if ($inYear && !isset($seenMonths[$cursor->month])) {
                    $seenMonths[$cursor->month] = true;
                    $monthLabels[] = [
                        'week' => $weekIndex,
                        'label' => $cursor->format('M'),
                    ];
                }

                $entry = $inRange ? ($byDate[$dateKey] ?? null) : null;

                $weekDays[] = [
                    'date' => $dateKey,
                    'in_year' => $inYear,
                    'in_range' => $inRange,
                    'url' => $inYear ? route('journal.entry.show', [
                        'slug' => $this->journal->slug,
                        'year' => $cursor->year,
                        'month' => $cursor->month,
                        'day' => $cursor->day,
                    ]) : null,
                    'metrics' => $entry !== null ? $this->heatmapMetricsForEntry($entry) : null,
                    'event_hint' => $entry !== null ? $this->entryEventHint($entry) : null,
                ];

                $cursor->addDay();
            }

            $weeks[] = $weekDays;
            $weekIndex++;
        }

        return [
            'year' => $year,
            'clipped' => $clipFrom !== null || $clipTo !== null,
            'from' => $rangeStart->max($jan1)->format('Y-m-d'),
            'to' => $rangeEnd->min($dec31)->format('Y-m-d'),
            'weeks' => $weeks,
            'month_labels' => $monthLabels,
        ];
    }

    private function entryEventHint(JournalEntry $entry): ?string
    {
        if ($entry->relationLoaded('lifeEvents') && $entry->lifeEvents->isNotEmpty()) {
            $names = $entry->lifeEvents
                ->whereNull('merged_into_event_id')
                ->pluck('name')
                ->take(2)
                ->all();
            if ($names !== []) {
                return implode(' · ', $names);
            }
        }

        if ($entry->relationLoaded('richTextNotes') && $entry->richTextNotes !== null) {
            $raw = $entry->richTextNotes->getRawOriginal('body');
            if (is_string($raw)) {
                $plain = mb_trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($plain !== '') {
                    return Str::limit($plain, 75);
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, array{level: int, label: string}>
     */
    private function heatmapMetricsForEntry(JournalEntry $entry): array
    {
        $moodScore = $this->moodScore($entry);
        $energyScore = $this->energyScore($entry);
        $healthScore = $this->healthScore($entry);
        $sleepHours = $this->sleepHours($entry);

        $pa = $entry->modulePhysicalActivity;
        $paLevel = 0;
        $paLabel = 'No workout';
        if ($pa !== null && ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== [])) {
            $paLevel = match ($pa->activity_intensity) {
                'light' => 2,
                'moderate' => 3,
                'intense' => 5,
                default => 3,
            };
            $types = $pa->resolvedActivityTypes();
            $paLabel = $types !== [] ? implode(', ', $types) : 'Workout';
            if ($pa->durationMinutesInt() !== null) {
                $paLabel .= ' (' . $pa->durationMinutesInt() . 'm)';
            }
        } elseif ($pa !== null && $pa->has_done_physical_activity === 'no') {
            $paLevel = 1;
            $paLabel = 'Rest day';
        }

        $sleepLevel = 0;
        $sleepLabel = 'No data';
        if ($sleepHours !== null) {
            $sleepLevel = match (true) {
                $sleepHours < 5.0 => 1,
                $sleepHours < 6.0 => 2,
                $sleepHours < 7.0 => 3,
                $sleepHours < 8.0 => 4,
                default => 5,
            };
            $sleepLabel = sprintf('%.1fh', $sleepHours);
        }

        $workLoad = $entry->moduleWork?->work_load;
        $workLevel = match ($workLoad) {
            'light' => 2,
            'medium' => 3,
            'heavy' => 5,
            default => 0,
        };

        $hb = $entry->moduleHobbies;
        $hobbiesLevel = 0;
        $hobbiesLabel = 'No data';
        if ($hb !== null) {
            $didHb = $hb->did_hobbies === 'yes' || (is_array($hb->hobby_types) && $hb->hobby_types !== []);
            if ($didHb) {
                $hobbiesLevel = match ($hb->enjoyment) {
                    'low' => 2,
                    'medium' => 4,
                    'high' => 5,
                    default => 3,
                };
                $hTypes = is_array($hb->hobby_types) && $hb->hobby_types !== [] ? implode(', ', $hb->hobby_types) : 'Hobbies';
                $hobbiesLabel = $hTypes . ($hb->durationMinutesInt() !== null ? ' (' . $hb->durationMinutesInt() . 'm)' : '');
            } elseif ($hb->did_hobbies === 'no') {
                $hobbiesLevel = 1;
                $hobbiesLabel = 'No hobbies';
            }
        }

        $sex = $entry->moduleSexualActivity;
        $sexLevel = 0;
        $sexLabel = 'No data';
        if ($sex !== null) {
            if ($sex->had_sexual_activity === 'yes') {
                $sexLevel = match ($sex->sexual_activity_type) {
                    'with-partner' => 5,
                    'intimate-contact' => 4,
                    'solo' => 3,
                    default => 4,
                };
                $sexLabel = $sex->sexual_activity_type !== null ? 'Yes (' . $sex->sexual_activity_type . ')' : 'Yes';
            } elseif ($sex->had_sexual_activity === 'no') {
                $sexLevel = 1;
                $sexLabel = 'No';
            }
        }

        $hygScore = $this->hygieneScore($entry);
        $hygLevel = $hygScore !== null ? match (true) {
            $hygScore <= 0.5 => 1,
            $hygScore < 1.5 => 2,
            $hygScore < 2.2 => 3,
            $hygScore < 2.8 => 4,
            default => 5,
        } : 0;
        $hygLabel = $hygScore !== null ? sprintf('%.1f / 3', $hygScore) : 'No data';

        $sdVal = $entry->moduleSocialDensity?->social_density;
        $sdScore = ($sdVal !== null && isset(self::SOCIAL_DENSITY_SCORES[$sdVal])) ? self::SOCIAL_DENSITY_SCORES[$sdVal] : null;
        $sdLevel = $sdScore !== null ? match ($sdScore) {
            1 => 2,
            2 => 4,
            3 => 5,
            default => 1,
        } : 0;

        $clVal = $entry->moduleCognitiveLoad?->cognitive_load;
        $clScore = ($clVal !== null && isset(self::COGNITIVE_LOAD_SCORES[$clVal])) ? self::COGNITIVE_LOAD_SCORES[$clVal] : null;
        $clLevel = $clScore !== null ? match ($clScore) {
            1 => 1,
            2 => 2,
            3 => 4,
            default => 5,
        } : 0;

        $rdScore = $this->readingScore($entry);
        $rdLevel = $rdScore !== null ? min(5, $rdScore + 1) : 0;
        $rdLabel = $entry->moduleReading !== null
            ? ($entry->moduleReading->did_read_today === 'yes' ? ($entry->moduleReading->reading_amount ?? 'Yes') : ($entry->moduleReading->did_read_today ?? 'No data'))
            : 'No data';

        $alcVal = $entry->moduleSubstancesHabits?->alcohol;
        $alcLevel = match ($alcVal) {
            'none' => 1,
            'light' => 2,
            'moderate' => 4,
            'heavy' => 5,
            default => 0,
        };

        $moodLabel = $entry->moduleMood !== null && $entry->moduleMood->mood !== null ? $entry->moduleMood->mood : 'No data';
        $energyLabel = $entry->moduleEnergy !== null && $entry->moduleEnergy->energy !== null ? $entry->moduleEnergy->energy : 'No data';
        $healthLabel = $entry->moduleHealth !== null && $entry->moduleHealth->health !== null ? $entry->moduleHealth->health : 'No data';

        return [
            'mood' => [
                'level' => $moodScore ?? 0,
                'label' => $moodLabel,
            ],
            'energy' => [
                'level' => $energyScore ?? 0,
                'label' => $energyLabel,
            ],
            'health' => [
                'level' => match ($healthScore) {
                    1 => 1,
                    2 => 3,
                    3 => 5,
                    default => 0,
                },
                'label' => $healthLabel,
            ],
            'physical_activity' => [
                'level' => $paLevel,
                'label' => $paLabel,
            ],
            'sleep_duration' => [
                'level' => $sleepLevel,
                'label' => $sleepLabel,
            ],
            'work_load' => [
                'level' => $workLevel,
                'label' => $workLoad ?? 'No data',
            ],
            'hobbies' => [
                'level' => $hobbiesLevel,
                'label' => $hobbiesLabel,
            ],
            'sexual_activity' => [
                'level' => $sexLevel,
                'label' => $sexLabel,
            ],
            'hygiene' => [
                'level' => $hygLevel,
                'label' => $hygLabel,
            ],
            'social_density' => [
                'level' => $sdLevel,
                'label' => $sdVal ?? 'No data',
            ],
            'cognitive_load' => [
                'level' => $clLevel,
                'label' => $clVal ?? 'No data',
            ],
            'reading' => [
                'level' => $rdLevel,
                'label' => $rdLabel,
            ],
            'alcohol' => [
                'level' => $alcLevel,
                'label' => $alcVal ?? 'No data',
            ],
        ];
    }

    /**
     * Resolve enabled module keys from the journal's active layout.
     * Falls back to all modules when the journal has no configured layout yet.
     *
     * @return array<int, string>
     */
    private function resolveEnabledModules(): array
    {
        /** @var Layout|null $layout */
        $layout = $this->journal->layouts()
            ->where('is_active', true)
            ->with('layoutModules')
            ->first();

        if ($layout === null) {
            /** @var Layout|null $layout */
            $layout = $this->journal->layouts()
                ->with('layoutModules')
                ->first();
        }

        if ($layout === null || $layout->layoutModules->isEmpty()) {
            return ModuleCatalog::moduleKeys();
        }

        return $layout->layoutModules
            ->pluck('module_key')
            ->filter(static fn(mixed $k): bool => is_string($k) && $k !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Build time-series with 7-day and 30-day moving averages + monthly aggregates + interactive hover points.
     *
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, array<string, float>>  $anomaliesByMetricDate
     * @param  array<int, string>  $enabledModules
     * @return array<string, mixed>
     */
    private function buildTrends(Collection $entries, array $anomaliesByMetricDate = [], array $enabledModules = []): array
    {
        $enabledSet = $enabledModules !== [] ? array_flip($enabledModules) : array_flip(ModuleCatalog::moduleKeys());
        $isEnabled = static fn(string $module): bool => isset($enabledSet[$module]);

        $rawPoints = [];
        $monthlyBuckets = [];

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $monthKey = sprintf('%04d-%02d', $entry->year, $entry->month);

            $mood = $this->moodScore($entry);
            $energy = $this->energyScore($entry);
            $healthScore = $this->healthScore($entry);
            $sleep = $this->sleepHours($entry);
            $sq = $entry->moduleSleep?->sleep_quality;
            $sleepQuality = ($sq !== null && isset(self::SLEEP_QUALITY_SCORES[$sq]))
                ? self::SLEEP_QUALITY_SCORES[$sq]
                : null;
            $pa = $entry->modulePhysicalActivity;
            $didWorkout = $pa !== null && ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== []);
            $paScore = null;
            $paLabel = null;
            if ($pa !== null) {
                if ($didWorkout) {
                    $paScore = match ($pa->activity_intensity) {
                        'light' => 1,
                        'moderate' => 2,
                        'intense' => 3,
                        default => 2,
                    };
                    $types = $pa->resolvedActivityTypes();
                    $paLabel = $types !== [] ? implode(', ', $types) : 'workout';
                    if ($pa->durationMinutesInt() !== null) {
                        $paLabel .= ' (' . $pa->durationMinutesInt() . 'm)';
                    }
                } elseif ($pa->has_done_physical_activity === 'no') {
                    $paScore = 0;
                    $paLabel = 'rest';
                }
            }

            $wk = $entry->moduleWork;
            $workMode = $wk?->work_mode;
            $procrastinated = $wk?->work_procrastinated === 'yes';
            $workLoadScore = null;
            $workLoadLabel = null;
            if ($wk !== null) {
                if ($wk->work_load !== null) {
                    $workLoadScore = match ($wk->work_load) {
                        'light' => 1,
                        'medium' => 2,
                        'heavy' => 3,
                        default => null,
                    };
                    $workLoadLabel = $wk->work_load . ($workMode !== null ? ' · ' . $workMode : '');
                } elseif ($wk->worked === 'no') {
                    $workLoadScore = 0;
                    $workLoadLabel = 'off';
                } elseif ($wk->worked === 'yes') {
                    $workLoadScore = 2;
                    $workLoadLabel = $workMode ?? 'worked';
                }
            }

            $dtVal = $entry->moduleDayType?->day_type;
            $dayTypeScore = match ($dtVal) {
                'sick day' => 1,
                'workday' => 2,
                'day off' => 3,
                'weekend' => 4,
                'vacation' => 5,
                default => null,
            };

            $poVal = $entry->modulePrimaryObligation?->primary_obligation;
            $primaryObligationScore = match ($poVal) {
                'work' => 1,
                'health' => 2,
                'family' => 3,
                'personal' => 4,
                'travel' => 5,
                'none' => 6,
                default => null,
            };

            // Additional modules
            $hb = $entry->moduleHobbies;
            $hobbiesScore = null;
            $hobbiesLabel = null;
            $didHobbies = false;
            if ($hb !== null) {
                $didHobbies = $hb->did_hobbies === 'yes' || (is_array($hb->hobby_types) && $hb->hobby_types !== []);
                if ($didHobbies) {
                    $hobbiesScore = ($hb->enjoyment !== null && isset(self::HOBBY_ENJOYMENT_SCORES[$hb->enjoyment]))
                        ? self::HOBBY_ENJOYMENT_SCORES[$hb->enjoyment]
                        : 2;
                    $hobbiesLabel = is_array($hb->hobby_types) && $hb->hobby_types !== []
                        ? implode(', ', $hb->hobby_types)
                        : ($hb->enjoyment ?? 'yes');
                } elseif ($hb->did_hobbies === 'no') {
                    $hobbiesScore = 0;
                    $hobbiesLabel = 'no';
                }
            }

            $sex = $entry->moduleSexualActivity;
            $sexualScore = null;
            $sexualLabel = null;
            if ($sex !== null && $sex->had_sexual_activity !== null) {
                $sexualScore = $sex->had_sexual_activity === 'yes' ? 1 : 0;
                $sexualLabel = $sex->had_sexual_activity === 'yes'
                    ? ($sex->sexual_activity_type ?? 'yes')
                    : 'no';
            }

            $hygieneScore = $this->hygieneScore($entry);
            $sdVal = $entry->moduleSocialDensity?->social_density;
            $socialDensityScore = ($sdVal !== null && isset(self::SOCIAL_DENSITY_SCORES[$sdVal]))
                ? self::SOCIAL_DENSITY_SCORES[$sdVal]
                : null;

            $se = $entry->moduleSocialEvents;
            $socialEventsScore = null;
            $socialEventsLabel = null;
            if ($se !== null && ($se->tone !== null || $se->event_type !== null)) {
                $socialEventsScore = match ($se->tone) {
                    'draining' => 1,
                    'neutral' => 2,
                    'positive' => 3,
                    default => 2,
                };
                $socialEventsLabel = mb_trim(($se->event_type ?? '') . ($se->tone !== null ? ' (' . $se->tone . ')' : ''));
            }

            $clVal = $entry->moduleCognitiveLoad?->cognitive_load;
            $cognitiveLoadScore = ($clVal !== null && isset(self::COGNITIVE_LOAD_SCORES[$clVal]))
                ? self::COGNITIVE_LOAD_SCORES[$clVal]
                : null;

            $readingScore = $this->readingScore($entry);
            $readingLabel = $entry->moduleReading !== null
                ? ($entry->moduleReading->did_read_today === 'yes' ? ($entry->moduleReading->reading_amount ?? 'yes') : $entry->moduleReading->did_read_today)
                : null;

            $caffeineCups = $entry->moduleSubstancesHabits?->caffeineCupsInt();
            $alcVal = $entry->moduleSubstancesHabits?->alcohol;
            $alcoholScore = ($alcVal !== null && isset(self::ALCOHOL_SCORES[$alcVal]))
                ? self::ALCOHOL_SCORES[$alcVal]
                : null;

            $wx = $entry->moduleWeather;
            $weatherScore = null;
            $weatherLabel = null;
            if ($wx !== null && ($wx->temperature_range !== null || $wx->condition !== null)) {
                $weatherScore = match ($wx->temperature_range) {
                    'very_cold' => 1,
                    'cold' => 2,
                    'mild' => 3,
                    'warm' => 4,
                    'hot' => 5,
                    default => match ($wx->condition) {
                        'snow' => 1,
                        'rain' => 2,
                        'cloudy' => 3,
                        'mixed' => 4,
                        'sunny' => 5,
                        default => null,
                    },
                };
                $weatherLabel = implode(' · ', array_filter([$wx->condition, $wx->temperature_range]));
            }

            $wi = $entry->moduleWeatherInfluence;
            $weatherInfluenceScore = $wi !== null ? match ($wi->mood_effect) {
                'negative' => 1,
                'none' => 2,
                'slight' => 3,
                'positive' => 4,
                default => null,
            } : null;

            $sh = $entry->moduleShopping;
            $shoppingScore = null;
            $shoppingLabel = null;
            if ($sh !== null && ($sh->has_shopped_today !== null || (is_array($sh->shopping_type) && $sh->shopping_type !== []))) {
                $didShop = $sh->has_shopped_today === 'yes' || (is_array($sh->shopping_type) && $sh->shopping_type !== []);
                $shoppingScore = $didShop ? 1 : 0;
                $shoppingLabel = $didShop && is_array($sh->shopping_type) && $sh->shopping_type !== []
                    ? implode(', ', $sh->shopping_type)
                    : ($didShop ? 'yes' : 'no');
            }

            $tr = $entry->moduleTravel;
            $travelScore = null;
            $travelLabel = null;
            if ($tr !== null && ($tr->has_traveled_today !== null || (is_array($tr->travel_mode) && $tr->travel_mode !== []))) {
                $didTravel = $tr->has_traveled_today === 'yes' || (is_array($tr->travel_mode) && $tr->travel_mode !== []);
                $travelScore = $didTravel ? 1 : 0;
                $travelLabel = $didTravel && is_array($tr->travel_mode) && $tr->travel_mode !== []
                    ? implode(', ', $tr->travel_mode)
                    : ($didTravel ? 'yes' : 'no');
            }

            $ml = $entry->moduleMeals;
            $mealsScore = null;
            $mealsLabel = null;
            if ($ml !== null && (is_array($ml->meal_presence) && $ml->meal_presence !== [] || $ml->meal_type !== null)) {
                $mealsScore = is_array($ml->meal_presence) && $ml->meal_presence !== [] ? count($ml->meal_presence) : 1;
                $mealsLabel = implode(', ', array_filter([
                    is_array($ml->meal_presence) ? implode('+', $ml->meal_presence) : null,
                    $ml->meal_type,
                ]));
            }

            $kd = $entry->moduleKids;
            $kidsScore = ($kd !== null && $kd->had_kids_today !== null)
                ? ($kd->had_kids_today === 'yes' ? 1 : 0)
                : null;

            $peopleList = $entry->relationLoaded('people') ? $entry->people->pluck('name')->values()->all() : [];
            $tagsList = $entry->relationLoaded('tags') ? $entry->tags->pluck('name')->values()->all() : [];
            $peopleTagsCount = ($peopleList !== [] || $tagsList !== []) ? (count($peopleList) + count($tagsList)) : null;

            $eventsOnDay = [];
            if ($entry->relationLoaded('lifeEvents') && $entry->lifeEvents->isNotEmpty()) {
                foreach ($entry->lifeEvents as $ev) {
                    /** @var LifeEvent $ev */
                    if ($ev->merged_into_event_id === null) {
                        $eventsOnDay[] = $ev->name;
                    }
                }
                $eventsOnDay = array_slice($eventsOnDay, 0, 3);
            }

            $noteExcerpt = null;
            if ($entry->relationLoaded('richTextNotes') && $entry->richTextNotes !== null) {
                $rawNote = $entry->richTextNotes->getRawOriginal('body');
                if (is_string($rawNote)) {
                    $plain = mb_trim(html_entity_decode(strip_tags($rawNote), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if ($plain !== '') {
                        $noteExcerpt = Str::limit($plain, 95);
                    }
                }
            }

            $entryUrl = route('journal.entry.show', [
                'slug' => $this->journal->slug,
                'year' => $entry->year,
                'month' => $entry->month,
                'day' => $entry->day,
            ]);

            $rawPoints[] = [
                'date' => $dateStr,
                'url' => $entryUrl,
                'events' => $eventsOnDay,
                'note' => $noteExcerpt,
                'people' => array_slice($peopleList, 0, 3),
                'tags' => array_slice($tagsList, 0, 3),
                'mood' => $mood,
                'mood_label' => $entry->moduleMood?->mood,
                'energy' => $energy,
                'energy_label' => $entry->moduleEnergy?->energy,
                'health' => $healthScore,
                'health_label' => $entry->moduleHealth?->health,
                'sleep_hours' => $sleep,
                'sleep_quality' => $sleepQuality,
                'sleep_quality_label' => $sq,
                'workout' => $didWorkout ? 1 : 0,
                'physical_activity' => $paScore,
                'physical_activity_label' => $paLabel,
                'work_load' => $workLoadScore,
                'work_load_label' => $workLoadLabel,
                'work_mode' => $workMode,
                'procrastinated' => $procrastinated ? 1 : 0,
                'day_type' => $dayTypeScore,
                'day_type_label' => $dtVal,
                'primary_obligation' => $primaryObligationScore,
                'primary_obligation_label' => $poVal,
                'hobbies' => $hobbiesScore,
                'hobbies_label' => $hobbiesLabel,
                'sexual_activity' => $sexualScore,
                'sexual_activity_label' => $sexualLabel,
                'hygiene' => $hygieneScore,
                'social_density' => $socialDensityScore,
                'social_density_label' => $sdVal,
                'social_events' => $socialEventsScore,
                'social_events_label' => $socialEventsLabel,
                'cognitive_load' => $cognitiveLoadScore,
                'cognitive_load_label' => $clVal,
                'reading' => $readingScore,
                'reading_label' => $readingLabel,
                'caffeine' => $caffeineCups,
                'alcohol' => $alcoholScore,
                'alcohol_label' => $alcVal,
                'weather' => $weatherScore,
                'weather_label' => $weatherLabel,
                'weather_influence' => $weatherInfluenceScore,
                'weather_influence_label' => $wi?->mood_effect,
                'shopping' => $shoppingScore,
                'shopping_label' => $shoppingLabel,
                'travel' => $travelScore,
                'travel_label' => $travelLabel,
                'meals' => $mealsScore,
                'meals_label' => $mealsLabel,
                'kids' => $kidsScore,
                'kids_label' => $kd?->had_kids_today,
                'people_tags' => $peopleTagsCount,
            ];

            if (!isset($monthlyBuckets[$monthKey])) {
                $monthlyBuckets[$monthKey] = [
                    'month' => $monthKey,
                    'entries' => 0,
                    'moods' => [],
                    'energies' => [],
                    'sleeps' => [],
                    'workout_days' => 0,
                    'hobbies_days' => 0,
                    'sexual_activity_days' => 0,
                    'reading_days' => 0,
                    'hygienes' => [],
                    'social_densities' => [],
                    'cognitive_loads' => [],
                    'remote_days' => 0,
                    'onsite_days' => 0,
                    'hybrid_days' => 0,
                    'procrastinated_days' => 0,
                ];
            }

            $monthlyBuckets[$monthKey]['entries']++;
            if ($mood !== null) {
                $monthlyBuckets[$monthKey]['moods'][] = $mood;
            }
            if ($energy !== null) {
                $monthlyBuckets[$monthKey]['energies'][] = $energy;
            }
            if ($sleep !== null) {
                $monthlyBuckets[$monthKey]['sleeps'][] = $sleep;
            }
            if ($didWorkout) {
                $monthlyBuckets[$monthKey]['workout_days']++;
            }
            if ($didHobbies) {
                $monthlyBuckets[$monthKey]['hobbies_days']++;
            }
            if ($sexualScore === 1) {
                $monthlyBuckets[$monthKey]['sexual_activity_days']++;
            }
            if ($readingScore !== null && $readingScore > 0) {
                $monthlyBuckets[$monthKey]['reading_days']++;
            }
            if ($hygieneScore !== null) {
                $monthlyBuckets[$monthKey]['hygienes'][] = $hygieneScore;
            }
            if ($socialDensityScore !== null) {
                $monthlyBuckets[$monthKey]['social_densities'][] = $socialDensityScore;
            }
            if ($cognitiveLoadScore !== null) {
                $monthlyBuckets[$monthKey]['cognitive_loads'][] = $cognitiveLoadScore;
            }
            if ($workMode === 'remote') {
                $monthlyBuckets[$monthKey]['remote_days']++;
            } elseif ($workMode === 'on-site') {
                $monthlyBuckets[$monthKey]['onsite_days']++;
            } elseif ($workMode === 'hybrid') {
                $monthlyBuckets[$monthKey]['hybrid_days']++;
            }
            if ($procrastinated) {
                $monthlyBuckets[$monthKey]['procrastinated_days']++;
            }
        }

        $chartDefs = [
            'mood_chart' => ['module' => 'mood', 'raw' => 'mood', 'min' => 1.0, 'max' => 5.0, 'label' => 'mood_label', 'anom' => 'mood'],
            'energy_chart' => ['module' => 'energy', 'raw' => 'energy', 'min' => 1.0, 'max' => 5.0, 'label' => 'energy_label', 'anom' => 'energy'],
            'health_chart' => ['module' => 'health', 'raw' => 'health', 'min' => 1.0, 'max' => 3.0, 'label' => 'health_label', 'anom' => null],
            'sleep_chart' => ['module' => 'sleep', 'raw' => 'sleep_hours', 'min' => 3.0, 'max' => 11.0, 'label' => null, 'anom' => 'sleep_hours'],
            'sleep_quality_chart' => ['module' => 'sleep', 'raw' => 'sleep_quality', 'min' => 1.0, 'max' => 5.0, 'label' => 'sleep_quality_label', 'anom' => null],
            'physical_activity_chart' => ['module' => 'physical_activity', 'raw' => 'physical_activity', 'min' => 0.0, 'max' => 3.0, 'label' => 'physical_activity_label', 'anom' => null],
            'work_load_chart' => ['module' => 'work', 'raw' => 'work_load', 'min' => 0.0, 'max' => 3.0, 'label' => 'work_load_label', 'anom' => null],
            'day_type_chart' => ['module' => 'day_type', 'raw' => 'day_type', 'min' => 1.0, 'max' => 5.0, 'label' => 'day_type_label', 'anom' => null],
            'primary_obligation_chart' => ['module' => 'primary_obligation', 'raw' => 'primary_obligation', 'min' => 1.0, 'max' => 6.0, 'label' => 'primary_obligation_label', 'anom' => null],
            'hobbies_chart' => ['module' => 'hobbies', 'raw' => 'hobbies', 'min' => 0.0, 'max' => 3.0, 'label' => 'hobbies_label', 'anom' => null],
            'sexual_activity_chart' => ['module' => 'sexual_activity', 'raw' => 'sexual_activity', 'min' => 0.0, 'max' => 1.0, 'label' => 'sexual_activity_label', 'anom' => null],
            'hygiene_chart' => ['module' => 'hygiene', 'raw' => 'hygiene', 'min' => 0.0, 'max' => 3.0, 'label' => null, 'anom' => null],
            'reading_chart' => ['module' => 'reading', 'raw' => 'reading', 'min' => 0.0, 'max' => 4.0, 'label' => 'reading_label', 'anom' => null],
            'social_density_chart' => ['module' => 'social_density', 'raw' => 'social_density', 'min' => 1.0, 'max' => 4.0, 'label' => 'social_density_label', 'anom' => null],
            'social_events_chart' => ['module' => 'social_events', 'raw' => 'social_events', 'min' => 1.0, 'max' => 3.0, 'label' => 'social_events_label', 'anom' => null],
            'cognitive_load_chart' => ['module' => 'cognitive_load', 'raw' => 'cognitive_load', 'min' => 1.0, 'max' => 4.0, 'label' => 'cognitive_load_label', 'anom' => null],
            'caffeine_chart' => ['module' => 'substances_habits', 'raw' => 'caffeine', 'min' => 0.0, 'max' => 8.0, 'label' => null, 'anom' => null],
            'alcohol_chart' => ['module' => 'substances_habits', 'raw' => 'alcohol', 'min' => 0.0, 'max' => 3.0, 'label' => 'alcohol_label', 'anom' => null],
            'weather_chart' => ['module' => 'weather', 'raw' => 'weather', 'min' => 1.0, 'max' => 5.0, 'label' => 'weather_label', 'anom' => null],
            'weather_influence_chart' => ['module' => 'weather_influence', 'raw' => 'weather_influence', 'min' => 1.0, 'max' => 4.0, 'label' => 'weather_influence_label', 'anom' => null],
            'shopping_chart' => ['module' => 'shopping', 'raw' => 'shopping', 'min' => 0.0, 'max' => 1.0, 'label' => 'shopping_label', 'anom' => null],
            'travel_chart' => ['module' => 'travel', 'raw' => 'travel', 'min' => 0.0, 'max' => 1.0, 'label' => 'travel_label', 'anom' => null],
            'meals_chart' => ['module' => 'meals', 'raw' => 'meals', 'min' => 0.0, 'max' => 4.0, 'label' => 'meals_label', 'anom' => null],
            'kids_chart' => ['module' => 'kids', 'raw' => 'kids', 'min' => 0.0, 'max' => 1.0, 'label' => 'kids_label', 'anom' => null],
            'people_tags_chart' => ['module' => 'people_tags', 'raw' => 'people_tags', 'min' => 0.0, 'max' => 10.0, 'label' => null, 'anom' => null],
        ];

        $count = count($rawPoints);
        $trendsOut = ['points_count' => $count];

        foreach ($chartDefs as $chartKey => $def) {
            if (!$isEnabled($def['module'])) {
                continue;
            }
            $rawKey = $def['raw'];
            $ma7Key = $rawKey . '_ma7';
            $ma30Key = $rawKey . '_ma30';
            for ($i = 0; $i < $count; $i++) {
                $rawPoints[$i][$ma7Key] = $this->movingAverage($rawPoints, $i, $rawKey, 7);
                $rawPoints[$i][$ma30Key] = $this->movingAverage($rawPoints, $i, $rawKey, 30);
            }
            $anomDates = $def['anom'] !== null ? ($anomaliesByMetricDate[$def['anom']] ?? []) : [];
            $trendsOut[$chartKey] = $this->buildSvgChart(
                $rawPoints,
                $rawKey,
                $ma7Key,
                $ma30Key,
                $def['min'],
                $def['max'],
                $def['label'],
                $anomDates,
            );
        }

        $monthly = [];
        foreach ($monthlyBuckets as $bucket) {
            $monthly[] = [
                'month' => $bucket['month'],
                'entries' => $bucket['entries'],
                'avg_mood' => $this->average($bucket['moods']),
                'avg_energy' => $this->average($bucket['energies']),
                'avg_sleep_hours' => $this->average($bucket['sleeps']),
                'workout_days' => $bucket['workout_days'],
                'hobbies_days' => $bucket['hobbies_days'],
                'sexual_activity_days' => $bucket['sexual_activity_days'],
                'reading_days' => $bucket['reading_days'],
                'avg_hygiene' => $this->average($bucket['hygienes']),
                'avg_social_density' => $this->average($bucket['social_densities']),
                'avg_cognitive_load' => $this->average($bucket['cognitive_loads']),
                'remote_days' => $bucket['remote_days'],
                'onsite_days' => $bucket['onsite_days'],
                'hybrid_days' => $bucket['hybrid_days'],
                'procrastinated_days' => $bucket['procrastinated_days'],
            ];
        }

        $trendsOut['monthly'] = $monthly;

        return $trendsOut;
    }

    /**
     * @param  array<int, array<string, mixed>>  $points
     */
    private function movingAverage(array $points, int $index, string $key, int $window): ?float
    {
        $start = max(0, $index - $window + 1);
        $values = [];
        for ($j = $start; $j <= $index; $j++) {
            $v = $points[$j][$key] ?? null;
            if (is_int($v) || is_float($v)) {
                $values[] = (float) $v;
            }
        }

        return $this->average($values);
    }

    /**
     * Build interactive SVG chart coordinates + hover point metadata (preserving anomaly spikes on downsampling).
     *
     * @param  array<int, array<string, mixed>>  $points
     * @param  array<string, float>  $anomalyDates
     * @return array<string, mixed>
     */
    private function buildSvgChart(
        array $points,
        string $rawKey,
        string $ma7Key,
        ?string $ma30Key,
        float $minY,
        float $maxY,
        ?string $labelKey = null,
        array $anomalyDates = [],
    ): array {
        $filtered = array_values(array_filter(
            $points,
            static fn(array $p): bool => ($p[$rawKey] ?? null) !== null,
        ));

        $n = count($filtered);
        if ($n === 0) {
            return [
                'has_data' => false,
                'count' => 0,
                'raw_path' => '',
                'area_path' => '',
                'ma7_path' => '',
                'ma30_path' => '',
                'points' => [],
                'start_date' => null,
                'end_date' => null,
                'min_y' => $minY,
                'max_y' => $maxY,
            ];
        }

        // Downsample smoothly if > 180 points, ALWAYS preserving anomalous spikes & endpoints!
        $sampled = $filtered;
        if ($n > 180) {
            $step = (int) ceil($n / 180);
            $sampled = [];
            for ($i = 0; $i < $n; $i++) {
                $isAnomaly = isset($anomalyDates[(string) $filtered[$i]['date']]);
                if ($i % $step === 0 || $i === $n - 1 || $isAnomaly) {
                    $sampled[] = $filtered[$i];
                }
            }
        }

        $width = 600.0;
        $height = 170.0;
        $padX = 8.0;
        $padY = 12.0;
        $plotW = $width - (2 * $padX);
        $plotH = $height - (2 * $padY);
        $spanY = max(0.01, $maxY - $minY);
        $m = count($sampled);

        $rawCoords = [];
        $ma7Coords = [];
        $ma30Coords = [];
        $interactivePoints = [];

        foreach ($sampled as $idx => $p) {
            $x = $m === 1 ? ($width / 2.0) : ($padX + ($idx / ($m - 1)) * $plotW);

            $rawVal = (float) $p[$rawKey];
            $clampedRaw = max($minY, min($maxY, $rawVal));
            $yRaw = $padY + (1.0 - (($clampedRaw - $minY) / $spanY)) * $plotH;
            $rawCoords[] = sprintf('%.1f,%.1f', $x, $yRaw);

            if (($p[$ma7Key] ?? null) !== null) {
                $v = max($minY, min($maxY, (float) $p[$ma7Key]));
                $y = $padY + (1.0 - (($v - $minY) / $spanY)) * $plotH;
                $ma7Coords[] = sprintf('%.1f,%.1f', $x, $y);
            }

            if ($ma30Key !== null && ($p[$ma30Key] ?? null) !== null) {
                $v = max($minY, min($maxY, (float) $p[$ma30Key]));
                $y = $padY + (1.0 - (($v - $minY) / $spanY)) * $plotH;
                $ma30Coords[] = sprintf('%.1f,%.1f', $x, $y);
            }

            $dateStr = (string) $p['date'];
            $zScore = $anomalyDates[$dateStr] ?? null;

            $interactivePoints[] = [
                'x' => round($x, 1),
                'y' => round($yRaw, 1),
                'date' => $dateStr,
                'val' => round($rawVal, 2),
                'label' => ($labelKey !== null && is_string($p[$labelKey] ?? null)) ? $p[$labelKey] : (string) round($rawVal, 2),
                'ma7' => $p[$ma7Key] !== null ? round((float) $p[$ma7Key], 2) : null,
                'ma30' => ($ma30Key !== null && ($p[$ma30Key] ?? null) !== null) ? round((float) $p[$ma30Key], 2) : null,
                'is_anomaly' => $zScore !== null,
                'z_score' => $zScore,
                'events' => $p['events'],
                'note' => $p['note'],
                'people' => $p['people'],
                'tags' => $p['tags'],
                'url' => $p['url'],
            ];
        }

        $rawPath = 'M ' . implode(' L ', $rawCoords);
        $firstX = explode(',', $rawCoords[0])[0];
        $lastX = explode(',', $rawCoords[count($rawCoords) - 1])[0];
        $bottomY = sprintf('%.1f', $height - $padY);
        $areaPath = sprintf('%s L %s,%s L %s,%s Z', $rawPath, $lastX, $bottomY, $firstX, $bottomY);

        return [
            'has_data' => true,
            'count' => $n,
            'raw_path' => $rawPath,
            'area_path' => $areaPath,
            'ma7_path' => $ma7Coords !== [] ? ('M ' . implode(' L ', $ma7Coords)) : '',
            'ma30_path' => $ma30Coords !== [] ? ('M ' . implode(' L ', $ma30Coords)) : '',
            'points' => $interactivePoints,
            'start_date' => $filtered[0]['date'],
            'end_date' => $filtered[$n - 1]['date'],
            'min_y' => $minY,
            'max_y' => $maxY,
        ];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, mixed>
     */
    private function buildDistributions(Collection $entries, ?Carbon $from, ?Carbon $to): array
    {
        $moodCounts = [];
        $dayTypeCounts = [];
        $hobbyCounts = [];
        $shoppingCounts = [];
        $travelCounts = [];
        $activityCounts = [];
        $workModeCounts = [];
        $alcoholCounts = [];
        $sexualCounts = [];
        $socialDensityCounts = [];
        $cognitiveLoadCounts = [];
        $readingCounts = [];

        foreach ($entries as $entry) {
            if ($entry->moduleMood?->mood !== null) {
                $v = $entry->moduleMood->mood;
                $moodCounts[$v] = ($moodCounts[$v] ?? 0) + 1;
            }
            if ($entry->moduleDayType?->day_type !== null) {
                $v = $entry->moduleDayType->day_type;
                $dayTypeCounts[$v] = ($dayTypeCounts[$v] ?? 0) + 1;
            }
            if (is_array($entry->moduleHobbies?->hobby_types)) {
                foreach ($entry->moduleHobbies->hobby_types as $h) {
                    $hobbyCounts[$h] = ($hobbyCounts[$h] ?? 0) + 1;
                }
            }
            if (is_array($entry->moduleShopping?->shopping_type)) {
                foreach ($entry->moduleShopping->shopping_type as $s) {
                    $shoppingCounts[$s] = ($shoppingCounts[$s] ?? 0) + 1;
                }
            }
            if (is_array($entry->moduleTravel?->travel_mode)) {
                foreach ($entry->moduleTravel->travel_mode as $t) {
                    $travelCounts[$t] = ($travelCounts[$t] ?? 0) + 1;
                }
            }
            if ($entry->modulePhysicalActivity !== null) {
                foreach ($entry->modulePhysicalActivity->resolvedActivityTypes() as $a) {
                    $activityCounts[$a] = ($activityCounts[$a] ?? 0) + 1;
                }
            }
            if ($entry->moduleWork?->work_mode !== null) {
                $v = $entry->moduleWork->work_mode;
                $workModeCounts[$v] = ($workModeCounts[$v] ?? 0) + 1;
            }
            if ($entry->moduleSubstancesHabits?->alcohol !== null) {
                $v = $entry->moduleSubstancesHabits->alcohol;
                $alcoholCounts[$v] = ($alcoholCounts[$v] ?? 0) + 1;
            }
            if ($entry->moduleSexualActivity !== null && $entry->moduleSexualActivity->had_sexual_activity !== null) {
                $v = $entry->moduleSexualActivity->had_sexual_activity === 'yes'
                    ? ($entry->moduleSexualActivity->sexual_activity_type ?? 'yes')
                    : 'no';
                $sexualCounts[$v] = ($sexualCounts[$v] ?? 0) + 1;
            }
            if ($entry->moduleSocialDensity?->social_density !== null) {
                $v = $entry->moduleSocialDensity->social_density;
                $socialDensityCounts[$v] = ($socialDensityCounts[$v] ?? 0) + 1;
            }
            if ($entry->moduleCognitiveLoad?->cognitive_load !== null) {
                $v = $entry->moduleCognitiveLoad->cognitive_load;
                $cognitiveLoadCounts[$v] = ($cognitiveLoadCounts[$v] ?? 0) + 1;
            }
            if ($entry->moduleReading !== null && $entry->moduleReading->did_read_today !== null) {
                $v = $entry->moduleReading->did_read_today === 'yes'
                    ? ($entry->moduleReading->reading_amount ?? 'yes')
                    : 'no';
                $readingCounts[$v] = ($readingCounts[$v] ?? 0) + 1;
            }
        }

        // Indexed SQL aggregation for top people & tags in period!
        $topPeopleQuery = DB::table('journal_entry_person')
            ->join('journal_people', 'journal_people.id', '=', 'journal_entry_person.journal_person_id')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_person.journal_entry_id')
            ->where('journal_entries.journal_id', $this->journal->id);

        $topTagsQuery = DB::table('journal_entry_tag')
            ->join('journal_tags', 'journal_tags.id', '=', 'journal_entry_tag.journal_tag_id')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_tag.journal_entry_id')
            ->where('journal_entries.journal_id', $this->journal->id);

        if ($from !== null) {
            $fromInt = ($from->year * 10000) + ($from->month * 100) + $from->day;
            $topPeopleQuery->whereRaw('(journal_entries.year * 10000 + journal_entries.month * 100 + journal_entries.day) >= ?', [$fromInt]);
            $topTagsQuery->whereRaw('(journal_entries.year * 10000 + journal_entries.month * 100 + journal_entries.day) >= ?', [$fromInt]);
        }

        if ($to !== null) {
            $toInt = ($to->year * 10000) + ($to->month * 100) + $to->day;
            $topPeopleQuery->whereRaw('(journal_entries.year * 10000 + journal_entries.month * 100 + journal_entries.day) <= ?', [$toInt]);
            $topTagsQuery->whereRaw('(journal_entries.year * 10000 + journal_entries.month * 100 + journal_entries.day) <= ?', [$toInt]);
        }

        $topPeople = $topPeopleQuery
            ->selectRaw('journal_people.name as name, COUNT(*) as count')
            ->groupBy('journal_people.id', 'journal_people.name')
            ->orderByDesc('count')
            ->orderBy('journal_people.name')
            ->limit(15)
            ->get()
            ->map(static fn(object $row): array => [
                'name' => (string) $row->name,
                'count' => (int) $row->count,
            ])
            ->all();

        $topTags = $topTagsQuery
            ->selectRaw('journal_tags.name as name, COUNT(*) as count')
            ->groupBy('journal_tags.id', 'journal_tags.name')
            ->orderByDesc('count')
            ->orderBy('journal_tags.name')
            ->limit(15)
            ->get()
            ->map(static fn(object $row): array => [
                'name' => (string) $row->name,
                'count' => (int) $row->count,
            ])
            ->all();

        return [
            'mood' => $this->formatDistribution($moodCounts),
            'day_type' => $this->formatDistribution($dayTypeCounts),
            'hobbies' => $this->formatDistribution($hobbyCounts),
            'shopping_types' => $this->formatDistribution($shoppingCounts),
            'travel_modes' => $this->formatDistribution($travelCounts),
            'physical_activity' => $this->formatDistribution($activityCounts),
            'work_mode' => $this->formatDistribution($workModeCounts),
            'alcohol' => $this->formatDistribution($alcoholCounts),
            'sexual_activity' => $this->formatDistribution($sexualCounts),
            'social_density' => $this->formatDistribution($socialDensityCounts),
            'cognitive_load' => $this->formatDistribution($cognitiveLoadCounts),
            'reading' => $this->formatDistribution($readingCounts),
            'top_people' => $topPeople,
            'top_tags' => $topTags,
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<int, array{value: string, label: string, count: int, pct: float}>
     */
    private function formatDistribution(array $counts): array
    {
        if ($counts === []) {
            return [];
        }

        arsort($counts);
        $total = array_sum($counts);
        $rows = [];

        foreach ($counts as $value => $count) {
            $rows[] = [
                'value' => $value,
                'label' => Str::headline($value),
                'count' => $count,
                'pct' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, array{current: int, best: int, best_from: string|null, best_to: string|null}>
     */
    private function computeStreaks(Collection $entries): array
    {
        $workoutDates = [];
        $sleep7hDates = [];
        $goodMoodDates = [];
        $loggingDates = [];

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $loggingDates[] = $dateStr;

            $pa = $entry->modulePhysicalActivity;
            if ($pa !== null && ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== [])) {
                $workoutDates[] = $dateStr;
            }

            $sleep = $this->sleepHours($entry);
            if ($sleep !== null && $sleep >= 7.0) {
                $sleep7hDates[] = $dateStr;
            }

            if (in_array($entry->moduleMood?->mood, ['good', 'great'], true)) {
                $goodMoodDates[] = $dateStr;
            }
        }

        return [
            'workout' => $this->calculateConsecutiveStreak($workoutDates),
            'sleep_7h' => $this->calculateConsecutiveStreak($sleep7hDates),
            'good_mood' => $this->calculateConsecutiveStreak($goodMoodDates),
            'logging' => $this->calculateConsecutiveStreak($loggingDates),
        ];
    }

    /**
     * @param  array<int, string>  $dates
     * @return array{current: int, best: int, best_from: string|null, best_to: string|null}
     */
    private function calculateConsecutiveStreak(array $dates): array
    {
        $unique = array_values(array_unique($dates));
        sort($unique);

        if ($unique === []) {
            return [
                'current' => 0,
                'best' => 0,
                'best_from' => null,
                'best_to' => null,
            ];
        }

        $best = 1;
        $bestFrom = $unique[0];
        $bestTo = $unique[0];

        $run = 1;
        $runFrom = $unique[0];
        $prevDate = Date::createFromFormat('Y-m-d', $unique[0])->startOfDay();

        $total = count($unique);
        for ($i = 1; $i < $total; $i++) {
            $curr = Date::createFromFormat('Y-m-d', $unique[$i])->startOfDay();

            if ((int) $prevDate->diffInDays($curr) === 1) {
                $run++;
            } else {
                $run = 1;
                $runFrom = $unique[$i];
            }

            if ($run > $best) {
                $best = $run;
                $bestFrom = $runFrom;
                $bestTo = $unique[$i];
            }

            $prevDate = $curr;
        }

        return [
            'current' => $run,
            'best' => $best,
            'best_from' => $bestFrom,
            'best_to' => $bestTo,
        ];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function buildMultiYearComparison(Collection $entries): array
    {
        $byYear = [];

        foreach ($entries as $entry) {
            $year = $entry->year;
            if (!isset($byYear[$year])) {
                $byYear[$year] = [
                    'year' => $year,
                    'entries_count' => 0,
                    'moods' => [],
                    'energies' => [],
                    'sleeps' => [],
                    'workout_days' => 0,
                    'hobbies_days' => 0,
                    'work_days' => 0,
                    'procrastinated_days' => 0,
                    'remote_days' => 0,
                    'onsite_days' => 0,
                    'hybrid_days' => 0,
                    'tags' => [],
                ];
            }

            $byYear[$year]['entries_count']++;
            $mood = $this->moodScore($entry);
            if ($mood !== null) {
                $byYear[$year]['moods'][] = $mood;
            }
            $energy = $this->energyScore($entry);
            if ($energy !== null) {
                $byYear[$year]['energies'][] = $energy;
            }
            $sleep = $this->sleepHours($entry);
            if ($sleep !== null) {
                $byYear[$year]['sleeps'][] = $sleep;
            }

            $pa = $entry->modulePhysicalActivity;
            if ($pa !== null && ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== [])) {
                $byYear[$year]['workout_days']++;
            }

            $hb = $entry->moduleHobbies;
            if ($hb !== null && ($hb->did_hobbies === 'yes' || (is_array($hb->hobby_types) && $hb->hobby_types !== []))) {
                $byYear[$year]['hobbies_days']++;
            }

            $work = $entry->moduleWork;
            if ($work !== null) {
                if ($work->worked === 'yes' || $work->work_mode !== null || $work->work_load !== null) {
                    $byYear[$year]['work_days']++;
                }
                if ($work->work_procrastinated === 'yes') {
                    $byYear[$year]['procrastinated_days']++;
                }
                if ($work->work_mode === 'remote') {
                    $byYear[$year]['remote_days']++;
                } elseif ($work->work_mode === 'on-site') {
                    $byYear[$year]['onsite_days']++;
                } elseif ($work->work_mode === 'hybrid') {
                    $byYear[$year]['hybrid_days']++;
                }
            }

            foreach ($entry->tags as $tag) {
                $byYear[$year]['tags'][$tag->name] = ($byYear[$year]['tags'][$tag->name] ?? 0) + 1;
            }
        }

        krsort($byYear);
        $rows = [];

        foreach ($byYear as $data) {
            $topTag = null;
            if ($data['tags'] !== []) {
                arsort($data['tags']);
                $topTag = (string) array_key_first($data['tags']);
            }

            $count = $data['entries_count'];
            $workDays = $data['work_days'];

            $rows[] = [
                'year' => $data['year'],
                'entries_count' => $count,
                'avg_mood' => $this->average($data['moods']),
                'avg_energy' => $this->average($data['energies']),
                'avg_sleep_hours' => $this->average($data['sleeps']),
                'workout_days' => $data['workout_days'],
                'workout_rate_pct' => round(($data['workout_days'] / $count) * 100, 1),
                'hobbies_days' => $data['hobbies_days'],
                'remote_days' => $data['remote_days'],
                'onsite_days' => $data['onsite_days'],
                'hybrid_days' => $data['hybrid_days'],
                'procrastination_rate_pct' => $workDays > 0 ? round(($data['procrastinated_days'] / $workDays) * 100, 1) : null,
                'top_tag' => $topTag,
            ];
        }

        return $rows;
    }

    /**
     * Compute automatic correlations & readable insights.
     *
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, mixed>
     */
    private function computeCorrelations(Collection $entries): array
    {
        $workoutGroups = ['workout' => ['moods' => [], 'energies' => []], 'rest' => ['moods' => [], 'energies' => []]];
        $sleepBuckets = [
            '<6h' => ['moods' => [], 'energies' => []],
            '6-7h' => ['moods' => [], 'energies' => []],
            '7-8h' => ['moods' => [], 'energies' => []],
            '>8h' => ['moods' => [], 'energies' => []],
        ];
        $workLoadGroups = $this->initGroupMap(ModuleWork::WORK_LOADS);
        $workModeGroups = $this->initGroupMap(ModuleWork::WORK_MODES);
        $weatherGroups = $this->initGroupMap(ModuleWeather::CONDITIONS);
        $socialGroups = $this->initGroupMap(ModuleSocialDensity::SOCIAL_DENSITY_VALUES);
        $alcoholGroups = $this->initGroupMap(ModuleSubstancesHabits::ALCOHOL_VALUES);
        $cognitiveLoadGroups = $this->initGroupMap(ModuleCognitiveLoad::COGNITIVE_LOAD_LEVELS);
        $hobbiesGroups = ['yes' => ['moods' => [], 'energies' => []], 'no' => ['moods' => [], 'energies' => []]];
        $sexualGroups = ['yes' => ['moods' => [], 'energies' => []], 'no' => ['moods' => [], 'energies' => []]];
        $readingGroups = ['yes' => ['moods' => [], 'energies' => []], 'no' => ['moods' => [], 'energies' => []]];

        foreach ($entries as $entry) {
            $mood = $this->moodScore($entry);
            $energy = $this->energyScore($entry);

            if ($mood === null && $energy === null) {
                continue;
            }

            $pa = $entry->modulePhysicalActivity;
            if ($pa !== null) {
                $didWorkout = $pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== [];
                $bucketKey = $didWorkout ? 'workout' : 'rest';
                $this->pushMoodEnergy($workoutGroups[$bucketKey], $mood, $energy);
            }

            $sleep = $this->sleepHours($entry);
            if ($sleep !== null) {
                $bucketKey = match (true) {
                    $sleep < 6.0 => '<6h',
                    $sleep < 7.0 => '6-7h',
                    $sleep <= 8.0 => '7-8h',
                    default => '>8h',
                };
                $this->pushMoodEnergy($sleepBuckets[$bucketKey], $mood, $energy);
            }

            $workLoad = $entry->moduleWork?->work_load;
            if ($workLoad !== null && isset($workLoadGroups[$workLoad])) {
                $this->pushMoodEnergy($workLoadGroups[$workLoad], $mood, $energy);
            }

            $workMode = $entry->moduleWork?->work_mode;
            if ($workMode !== null && isset($workModeGroups[$workMode])) {
                $this->pushMoodEnergy($workModeGroups[$workMode], $mood, $energy);
            }

            $weather = $entry->moduleWeather?->condition;
            if ($weather !== null && isset($weatherGroups[$weather])) {
                $this->pushMoodEnergy($weatherGroups[$weather], $mood, $energy);
            }

            $social = $entry->moduleSocialDensity?->social_density;
            if ($social !== null && isset($socialGroups[$social])) {
                $this->pushMoodEnergy($socialGroups[$social], $mood, $energy);
            }

            $alcohol = $entry->moduleSubstancesHabits?->alcohol;
            if ($alcohol !== null && isset($alcoholGroups[$alcohol])) {
                $this->pushMoodEnergy($alcoholGroups[$alcohol], $mood, $energy);
            }

            $cl = $entry->moduleCognitiveLoad?->cognitive_load;
            if ($cl !== null && isset($cognitiveLoadGroups[$cl])) {
                $this->pushMoodEnergy($cognitiveLoadGroups[$cl], $mood, $energy);
            }

            $hb = $entry->moduleHobbies;
            if ($hb !== null) {
                $didHb = $hb->did_hobbies === 'yes' || (is_array($hb->hobby_types) && $hb->hobby_types !== []);
                if ($didHb || $hb->did_hobbies === 'no') {
                    $this->pushMoodEnergy($hobbiesGroups[$didHb ? 'yes' : 'no'], $mood, $energy);
                }
            }

            $sx = $entry->moduleSexualActivity?->had_sexual_activity;
            if ($sx === 'yes' || $sx === 'no') {
                $this->pushMoodEnergy($sexualGroups[$sx], $mood, $energy);
            }

            $rd = $entry->moduleReading?->did_read_today;
            if ($rd === 'yes' || $rd === 'no') {
                $this->pushMoodEnergy($readingGroups[$rd], $mood, $energy);
            }
        }

        $workoutSummary = [
            'workout' => $this->summarizeGroup('Workout days', $workoutGroups['workout']),
            'rest' => $this->summarizeGroup('Rest / No workout days', $workoutGroups['rest']),
        ];
        $workoutSummary['mood_delta'] = $this->diffNullable($workoutSummary['workout']['avg_mood'], $workoutSummary['rest']['avg_mood']);
        $workoutSummary['energy_delta'] = $this->diffNullable($workoutSummary['workout']['avg_energy'], $workoutSummary['rest']['avg_energy']);

        $sleepSummary = [];
        foreach ($sleepBuckets as $label => $group) {
            $sleepSummary[] = $this->summarizeGroup($label, $group);
        }

        $workLoadSummary = $this->summarizeGroupMap($workLoadGroups);
        $workModeSummary = $this->summarizeGroupMap($workModeGroups);
        $weatherSummary = $this->summarizeGroupMap($weatherGroups);
        $socialSummary = $this->summarizeGroupMap($socialGroups);
        $alcoholSummary = $this->summarizeGroupMap($alcoholGroups);

        $insights = $this->generateInsights(
            workout: $workoutSummary,
            sleepBuckets: $sleepSummary,
            workLoad: $workLoadSummary,
            workMode: $workModeSummary,
            weather: $weatherSummary,
            social: $socialSummary,
            alcohol: $alcoholSummary,
        );

        return [
            'workout_vs_rest' => $workoutSummary,
            'sleep_buckets' => $sleepSummary,
            'work_load' => $workLoadSummary,
            'work_mode' => $workModeSummary,
            'weather' => $weatherSummary,
            'social_density' => $socialSummary,
            'alcohol' => $alcoholSummary,
            'cognitive_load' => $this->summarizeGroupMap($cognitiveLoadGroups),
            'hobbies' => $this->summarizeGroupMap($hobbiesGroups),
            'sexual_activity' => $this->summarizeGroupMap($sexualGroups),
            'reading' => $this->summarizeGroupMap($readingGroups),
            'insights' => $insights,
        ];
    }

    /**
     * @param  array<string, mixed>  $workout
     * @param  array<int, array<string, mixed>>  $sleepBuckets
     * @param  array<int, array<string, mixed>>  $workLoad
     * @param  array<int, array<string, mixed>>  $workMode
     * @param  array<int, array<string, mixed>>  $weather
     * @param  array<int, array<string, mixed>>  $social
     * @param  array<int, array<string, mixed>>  $alcohol
     * @return array<int, array{title: string, detail: string, tone: 'positive'|'negative'|'neutral'}>
     */
    private function generateInsights(
        array $workout,
        array $sleepBuckets,
        array $workLoad,
        array $workMode,
        array $weather,
        array $social,
        array $alcohol,
    ): array {
        $insights = [];

        if ($workout['workout']['n'] >= 2 && $workout['rest']['n'] >= 2 && $workout['mood_delta'] !== null) {
            $delta = (float) $workout['mood_delta'];
            $energyPart = $workout['energy_delta'] !== null
                ? sprintf(', %s %+.2f', __('energy'), (float) $workout['energy_delta'])
                : '';
            $insights[] = [
                'title' => (string) __('Workout impact'),
                'detail' => (string) __(
                    'On workout days (n=:wn) avg mood is :wm vs :rm on non-workout days (n=:rn): :delta mood:energy.',
                    [
                        'wn' => $workout['workout']['n'],
                        'wm' => number_format((float) $workout['workout']['avg_mood'], 2),
                        'rm' => number_format((float) $workout['rest']['avg_mood'], 2),
                        'rn' => $workout['rest']['n'],
                        'delta' => sprintf('%+.2f', $delta),
                        'energy' => $energyPart,
                    ],
                ),
                'tone' => $delta >= 0.15 ? 'positive' : ($delta <= -0.15 ? 'negative' : 'neutral'),
            ];
        }

        $bestSleep = $this->bestGroupByMood($sleepBuckets);
        $worstSleep = $this->worstGroupByMood($sleepBuckets);
        if ($bestSleep !== null && $worstSleep !== null && $bestSleep['label'] !== $worstSleep['label']) {
            $insights[] = [
                'title' => (string) __('Sleep sweet spot'),
                'detail' => (string) __(
                    'Highest mood with :best sleep (:bm/5, n=:bn) vs lowest with :worst (:wm/5, n=:wn).',
                    [
                        'best' => __($bestSleep['label']),
                        'bm' => number_format((float) $bestSleep['avg_mood'], 2),
                        'bn' => $bestSleep['n'],
                        'worst' => __($worstSleep['label']),
                        'wm' => number_format((float) $worstSleep['avg_mood'], 2),
                        'wn' => $worstSleep['n'],
                    ],
                ),
                'tone' => 'positive',
            ];
        }

        $this->appendBestWorstInsight($insights, 'Work mode', $workMode);
        $this->appendBestWorstInsight($insights, 'Work load', $workLoad);
        $this->appendBestWorstInsight($insights, 'Weather effect', $weather);
        $this->appendBestWorstInsight($insights, 'Social density', $social);
        $this->appendBestWorstInsight($insights, 'Alcohol impact', $alcohol);

        return $insights;
    }

    /**
     * @param  array<int, array{title: string, detail: string, tone: 'positive'|'negative'|'neutral'}>  $insights
     * @param  array<int, array<string, mixed>>  $groups
     */
    private function appendBestWorstInsight(array &$insights, string $title, array $groups): void
    {
        $best = $this->bestGroupByMood($groups);
        $worst = $this->worstGroupByMood($groups);

        if ($best === null || $worst === null || $best['label'] === $worst['label']) {
            return;
        }

        $diff = round((float) $best['avg_mood'] - (float) $worst['avg_mood'], 2);
        if (abs($diff) < 0.15) {
            return;
        }

        $insights[] = [
            'title' => (string) __($title),
            'detail' => (string) __(
                ':best averages :bm/5 mood (n=:bn) vs :worst at :wm/5 (n=:wn, :delta delta).',
                [
                    'best' => __($best['label']),
                    'bm' => number_format((float) $best['avg_mood'], 2),
                    'bn' => $best['n'],
                    'worst' => __($worst['label']),
                    'wm' => number_format((float) $worst['avg_mood'], 2),
                    'wn' => $worst['n'],
                    'delta' => sprintf('%+.2f', $diff),
                ],
            ),
            'tone' => $diff > 0 ? 'positive' : 'neutral',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<string, mixed>|null
     */
    private function bestGroupByMood(array $groups): ?array
    {
        $valid = array_values(array_filter($groups, static fn(array $g): bool => $g['n'] >= 2 && $g['avg_mood'] !== null));
        if ($valid === []) {
            return null;
        }

        usort($valid, static fn(array $a, array $b): int => $b['avg_mood'] <=> $a['avg_mood']);

        return $valid[0];
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<string, mixed>|null
     */
    private function worstGroupByMood(array $groups): ?array
    {
        $valid = array_values(array_filter($groups, static fn(array $g): bool => $g['n'] >= 2 && $g['avg_mood'] !== null));
        if ($valid === []) {
            return null;
        }

        usort($valid, static fn(array $a, array $b): int => $a['avg_mood'] <=> $b['avg_mood']);

        return $valid[0];
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, array{moods: array<int, int>, energies: array<int, int>}>
     */
    private function initGroupMap(array $keys): array
    {
        $map = [];
        foreach ($keys as $key) {
            $map[$key] = ['moods' => [], 'energies' => []];
        }

        return $map;
    }

    /**
     * @param  array{moods: array<int, int>, energies: array<int, int>}  $group
     */
    private function pushMoodEnergy(array &$group, ?int $mood, ?int $energy): void
    {
        if ($mood !== null) {
            $group['moods'][] = $mood;
        }
        if ($energy !== null) {
            $group['energies'][] = $energy;
        }
    }

    /**
     * @param  array{moods: array<int, int>, energies: array<int, int>}  $group
     * @return array{label: string, n: int, avg_mood: float|null, avg_energy: float|null}
     */
    private function summarizeGroup(string $label, array $group): array
    {
        return [
            'label' => $label,
            'n' => max(count($group['moods']), count($group['energies'])),
            'avg_mood' => $this->average($group['moods']),
            'avg_energy' => $this->average($group['energies']),
        ];
    }

    /**
     * @param  array<string, array{moods: array<int, int>, energies: array<int, int>}>  $groups
     * @return array<int, array{key: string, label: string, n: int, avg_mood: float|null, avg_energy: float|null}>
     */
    private function summarizeGroupMap(array $groups): array
    {
        $rows = [];
        foreach ($groups as $key => $group) {
            $summary = $this->summarizeGroup(Str::headline($key), $group);
            $rows[] = array_merge(['key' => $key], $summary);
        }

        return $rows;
    }

    private function moodScore(JournalEntry $entry): ?int
    {
        $mood = $entry->moduleMood?->mood;

        return ($mood !== null && isset(self::MOOD_SCORES[$mood])) ? self::MOOD_SCORES[$mood] : null;
    }

    private function energyScore(JournalEntry $entry): ?int
    {
        $energy = $entry->moduleEnergy?->energy;

        return ($energy !== null && isset(self::ENERGY_SCORES[$energy])) ? self::ENERGY_SCORES[$energy] : null;
    }

    private function healthScore(JournalEntry $entry): ?int
    {
        $health = $entry->moduleHealth?->health;

        return ($health !== null && isset(self::HEALTH_SCORES[$health])) ? self::HEALTH_SCORES[$health] : null;
    }

    private function hygieneScore(JournalEntry $entry): ?float
    {
        $h = $entry->moduleHygiene;
        if ($h === null) {
            return null;
        }
        if ($h->showered === null && $h->brushed_teeth === null && $h->skincare === null) {
            return null;
        }

        $score = 0.0;
        if ($h->showered === 'yes') {
            $score += 1.0;
        }
        $score += match ($h->brushed_teeth) {
            'both' => 1.0,
            'am', 'pm' => 0.5,
            default => 0.0,
        };
        if ($h->skincare === 'yes') {
            $score += 1.0;
        }

        return round($score, 2);
    }

    private function readingScore(JournalEntry $entry): ?int
    {
        $r = $entry->moduleReading;
        if ($r === null) {
            return null;
        }
        if ($r->did_read_today === 'no') {
            return 0;
        }
        if ($r->reading_amount !== null && isset(self::READING_AMOUNT_SCORES[$r->reading_amount])) {
            return self::READING_AMOUNT_SCORES[$r->reading_amount];
        }
        if ($r->did_read_today === 'yes') {
            return 1;
        }

        return null;
    }

    private function sleepHours(JournalEntry $entry): ?float
    {
        $sleep = $entry->moduleSleep;
        if ($sleep === null) {
            return null;
        }

        if ($sleep->sleep_duration_in_minutes !== null && is_numeric($sleep->sleep_duration_in_minutes)) {
            $mins = (int) $sleep->sleep_duration_in_minutes;

            return ($mins > 0 && $mins <= 960) ? round($mins / 60, 2) : null;
        }

        if (
            is_string($sleep->bedtime)
            && is_string($sleep->wake_up_time)
            && preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $sleep->bedtime, $bm) === 1
            && preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $sleep->wake_up_time, $wm) === 1
        ) {
            $bedMins = ((int) $bm[1] * 60) + (int) $bm[2];
            $wakeMins = ((int) $wm[1] * 60) + (int) $wm[2];
            $diff = $wakeMins - $bedMins;
            if ($diff <= 0) {
                $diff += 1440;
            }

            return ($diff >= 60 && $diff <= 960) ? round($diff / 60, 2) : null;
        }

        return null;
    }

    /**
     * @param  array<int, int|float>  $values
     */
    private function average(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        return round(array_sum($values) / count($values), 2);
    }

    private function diffNullable(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return round($current - $previous, 2);
    }
}
