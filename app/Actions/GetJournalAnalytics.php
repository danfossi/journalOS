<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Journal;
use App\Models\JournalEntry;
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
            'moduleSleep',
            'modulePhysicalActivity',
            'moduleWork',
            'moduleHobbies',
            'moduleShopping',
            'moduleTravel',
            'moduleWeather',
            'moduleSocialDensity',
            'moduleSubstancesHabits',
            'people',
            'tags',
            'richTextNotes',
        ];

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
        $heatmapEntries = ($resolved['range'] === 'year' && $resolved['selected_year'] === $heatmapYear)
            ? $periodEntries
            : $this->fetchEntriesInRange(
                Date::create($heatmapYear, 1, 1)->startOfDay(),
                Date::create($heatmapYear, 12, 31)->endOfDay(),
                ['moduleMood', 'moduleEnergy', 'moduleHealth', 'modulePhysicalActivity', 'moduleSleep', 'moduleWork'],
            );

        $heatmap = $this->buildAnnualHeatmap($heatmapYear, $heatmapEntries);
        $trends = $this->buildTrends($periodEntries);
        $distributions = $this->buildDistributions($periodEntries, $resolved['from_date'], $resolved['to_date']);
        $streaks = $this->computeStreaks($periodEntries);
        $correlations = $this->computeCorrelations($periodEntries);
        $advanced = new AdvancedAnalyticsEngine()->compute(
            journal: $this->journal,
            entries: $periodEntries,
            fromDate: $resolved['from_date'],
            toDate: $resolved['to_date'],
        );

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
                ? sprintf('All-Time (%d–%d)', min($availableYears), max($availableYears))
                : 'All-Time',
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
     * Build 53-week GitHub-style annual heatmap switchable across 6 metrics.
     *
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, mixed>
     */
    private function buildAnnualHeatmap(int $year, Collection $entries): array
    {
        $byDate = [];
        foreach ($entries as $entry) {
            $key = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $byDate[$key] = $entry;
        }

        $jan1 = Date::create($year, 1, 1)->startOfDay();
        $dec31 = Date::create($year, 12, 31)->startOfDay();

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
                $dateKey = $cursor->format('Y-m-d');

                if ($inYear && !isset($seenMonths[$cursor->month])) {
                    $seenMonths[$cursor->month] = true;
                    $monthLabels[] = [
                        'week' => $weekIndex,
                        'label' => $cursor->format('M'),
                    ];
                }

                $entry = $inYear ? ($byDate[$dateKey] ?? null) : null;

                $weekDays[] = [
                    'date' => $dateKey,
                    'in_year' => $inYear,
                    'url' => $inYear ? route('journal.entry.show', [
                        'slug' => $this->journal->slug,
                        'year' => $cursor->year,
                        'month' => $cursor->month,
                        'day' => $cursor->day,
                    ]) : null,
                    'metrics' => $entry !== null ? $this->heatmapMetricsForEntry($entry) : null,
                ];

                $cursor->addDay();
            }

            $weeks[] = $weekDays;
            $weekIndex++;
        }

        return [
            'year' => $year,
            'weeks' => $weeks,
            'month_labels' => $monthLabels,
        ];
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
        ];
    }

    /**
     * Build time-series with 7-day and 30-day moving averages + monthly aggregates.
     *
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<string, mixed>
     */
    private function buildTrends(Collection $entries): array
    {
        $rawPoints = [];
        $monthlyBuckets = [];

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $monthKey = sprintf('%04d-%02d', $entry->year, $entry->month);

            $mood = $this->moodScore($entry);
            $energy = $this->energyScore($entry);
            $sleep = $this->sleepHours($entry);
            $sq = $entry->moduleSleep?->sleep_quality;
            $sleepQuality = ($sq !== null && isset(self::SLEEP_QUALITY_SCORES[$sq]))
                ? self::SLEEP_QUALITY_SCORES[$sq]
                : null;
            $pa = $entry->modulePhysicalActivity;
            $didWorkout = $pa !== null && ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== []);
            $workMode = $entry->moduleWork?->work_mode;
            $procrastinated = $entry->moduleWork?->work_procrastinated === 'yes';

            $rawPoints[] = [
                'date' => $dateStr,
                'mood' => $mood,
                'energy' => $energy,
                'sleep_hours' => $sleep,
                'sleep_quality' => $sleepQuality,
                'workout' => $didWorkout ? 1 : 0,
                'work_mode' => $workMode,
                'procrastinated' => $procrastinated ? 1 : 0,
            ];

            if (!isset($monthlyBuckets[$monthKey])) {
                $monthlyBuckets[$monthKey] = [
                    'month' => $monthKey,
                    'entries' => 0,
                    'moods' => [],
                    'energies' => [],
                    'sleeps' => [],
                    'workout_days' => 0,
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

        // Compute 7d and 30d rolling moving averages over logged values in sliding window
        $count = count($rawPoints);
        for ($i = 0; $i < $count; $i++) {
            $rawPoints[$i]['mood_ma7'] = $this->movingAverage($rawPoints, $i, 'mood', 7);
            $rawPoints[$i]['mood_ma30'] = $this->movingAverage($rawPoints, $i, 'mood', 30);
            $rawPoints[$i]['energy_ma7'] = $this->movingAverage($rawPoints, $i, 'energy', 7);
            $rawPoints[$i]['energy_ma30'] = $this->movingAverage($rawPoints, $i, 'energy', 30);
            $rawPoints[$i]['sleep_ma7'] = $this->movingAverage($rawPoints, $i, 'sleep_hours', 7);
            $rawPoints[$i]['sleep_ma30'] = $this->movingAverage($rawPoints, $i, 'sleep_hours', 30);
            $rawPoints[$i]['sleep_quality_ma7'] = $this->movingAverage($rawPoints, $i, 'sleep_quality', 7);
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
                'remote_days' => $bucket['remote_days'],
                'onsite_days' => $bucket['onsite_days'],
                'hybrid_days' => $bucket['hybrid_days'],
                'procrastinated_days' => $bucket['procrastinated_days'],
            ];
        }

        return [
            'points_count' => $count,
            'mood_chart' => $this->buildSvgChart($rawPoints, 'mood', 'mood_ma7', 'mood_ma30', 1.0, 5.0),
            'energy_chart' => $this->buildSvgChart($rawPoints, 'energy', 'energy_ma7', 'energy_ma30', 1.0, 5.0),
            'sleep_chart' => $this->buildSvgChart($rawPoints, 'sleep_hours', 'sleep_ma7', 'sleep_ma30', 3.0, 11.0),
            'sleep_quality_chart' => $this->buildSvgChart($rawPoints, 'sleep_quality', 'sleep_quality_ma7', null, 1.0, 5.0),
            'monthly' => $monthly,
        ];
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
     * Build lightweight SVG path coordinates (viewBox 0 0 600 180) with downsampling for multi-year series.
     *
     * @param  array<int, array<string, mixed>>  $points
     * @return array<string, mixed>
     */
    private function buildSvgChart(
        array $points,
        string $rawKey,
        string $ma7Key,
        ?string $ma30Key,
        float $minY,
        float $maxY,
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
                'start_date' => null,
                'end_date' => null,
                'min_y' => $minY,
                'max_y' => $maxY,
            ];
        }

        // Downsample smoothly if > 180 points to keep SVG crisp and lightweight
        $sampled = $filtered;
        if ($n > 180) {
            $step = (int) ceil($n / 180);
            $sampled = [];
            for ($i = 0; $i < $n; $i += $step) {
                $sampled[] = $filtered[$i];
            }
            if (end($sampled) !== $filtered[$n - 1]) {
                $sampled[] = $filtered[$n - 1];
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
                ? sprintf(', energy %+.2f', (float) $workout['energy_delta'])
                : '';
            $insights[] = [
                'title' => 'Workout impact',
                'detail' => sprintf(
                    'On workout days (n=%d) avg mood is %.2f vs %.2f on non-workout days (n=%d): %+.2f mood%s.',
                    $workout['workout']['n'],
                    $workout['workout']['avg_mood'],
                    $workout['rest']['avg_mood'],
                    $workout['rest']['n'],
                    $delta,
                    $energyPart,
                ),
                'tone' => $delta >= 0.15 ? 'positive' : ($delta <= -0.15 ? 'negative' : 'neutral'),
            ];
        }

        $bestSleep = $this->bestGroupByMood($sleepBuckets);
        $worstSleep = $this->worstGroupByMood($sleepBuckets);
        if ($bestSleep !== null && $worstSleep !== null && $bestSleep['label'] !== $worstSleep['label']) {
            $insights[] = [
                'title' => 'Sleep sweet spot',
                'detail' => sprintf(
                    'Highest mood with %s sleep (%.2f/5, n=%d) vs lowest with %s (%.2f/5, n=%d).',
                    $bestSleep['label'],
                    $bestSleep['avg_mood'],
                    $bestSleep['n'],
                    $worstSleep['label'],
                    $worstSleep['avg_mood'],
                    $worstSleep['n'],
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
            'title' => $title,
            'detail' => sprintf(
                '%s averages %.2f/5 mood (n=%d) vs %s at %.2f/5 (n=%d, %+.2f delta).',
                $best['label'],
                $best['avg_mood'],
                $best['n'],
                $worst['label'],
                $worst['avg_mood'],
                $worst['n'],
                $diff,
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

    private function sleepHours(JournalEntry $entry): ?float
    {
        $sleep = $entry->moduleSleep;
        if ($sleep === null) {
            return null;
        }

        if ($sleep->sleep_duration_in_minutes !== null && is_numeric($sleep->sleep_duration_in_minutes)) {
            $mins = (int) $sleep->sleep_duration_in_minutes;

            return $mins > 0 ? round($mins / 60, 2) : null;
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

            return round($diff / 60, 2);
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
