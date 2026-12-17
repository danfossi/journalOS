<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Actions\GetJournalAnalytics;
use App\Actions\SearchJournalEntries;
use App\Helpers\TextSanitizer;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

/**
 * Evidence-backed cross-module Life Intelligence query layer (Phase 9).
 *
 * Strictly uses deterministic database queries and GetJournalAnalytics / AdvancedAnalyticsEngine
 * as authoritative sources. Never invents numerical results or historical facts.
 * Always distinguishes observed patterns from exploratory hypotheses and exposes sample size,
 * date range, supporting observations, source references, evidence quality, and limitations.
 */
final readonly class AnswerLifeIntelligenceQuery
{
    public const array PRESET_QUESTIONS = [
        'What patterns precede my best days?',
        'Which activities are associated with higher energy?',
        'How has my lifestyle changed over six months?',
        'Which activities have I progressively abandoned?',
        'Which people appear most frequently in this period?',
        'Which goals are receiving insufficient attention?',
        'What changes have occurred in the last 30 days?',
        'Which factors are associated with poor sleep?',
        'How does workload relate to recovery?',
        'How has my behavior changed between two different years?',
    ];

    public function __construct(
        private Journal $journal,
        private string $question,
        private ?string $from = null,
        private ?string $to = null,
    ) {}

    /**
     * @return array{
     *   question: string,
     *   intent: string,
     *   date_range: array{from: string|null, to: string|null},
     *   sample_size: int,
     *   evidence_quality: 'high'|'moderate'|'low'|'insufficient',
     *   answer_summary: string,
     *   observed_patterns: array<int, string>,
     *   hypotheses: array<int, string>,
     *   supporting_observations: array<int, array<string, mixed>>,
     *   source_references: array<int, array<string, mixed>>,
     *   deterministic_metrics: array<string, mixed>,
     *   limitations: array<int, string>
     * }
     */
    public function execute(): array
    {
        $cleanQuestion = TextSanitizer::nullablePlainText($this->question);
        if ($cleanQuestion === null || mb_strlen($cleanQuestion) > 500) {
            throw ValidationException::withMessages([
                'question' => 'Question must be a non-empty string up to 500 characters.',
            ]);
        }

        $lower = mb_strtolower($cleanQuestion);
        $intent = $this->classifyIntent($lower);

        return match ($intent) {
            'best_days_patterns' => $this->answerBestDayPatterns($cleanQuestion),
            'high_energy_activities' => $this->answerHighEnergyActivities($cleanQuestion),
            'six_month_change' => $this->answerWindowChange($cleanQuestion, 180, 'six_month_change'),
            'last_30_days_change' => $this->answerWindowChange($cleanQuestion, 30, 'last_30_days_change'),
            'abandoned_activities' => $this->answerAbandonedActivities($cleanQuestion),
            'top_people' => $this->answerTopPeople($cleanQuestion),
            'neglected_goals' => $this->answerNeglectedGoals($cleanQuestion),
            'poor_sleep_factors' => $this->answerPoorSleepFactors($cleanQuestion),
            'workload_recovery' => $this->answerWorkloadRecovery($cleanQuestion),
            'year_comparison' => $this->answerYearComparison($cleanQuestion, $lower),
            'historical_week' => $this->answerHistoricalWeek($cleanQuestion, $lower),
            default => $this->answerGeneralEvidenceQuery($cleanQuestion),
        };
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public static function toMarkdown(Journal $journal, array $response): string
    {
        $lines = [
            sprintf('# Life Intelligence — %s', $journal->name),
            sprintf('**Question:** %s', $response['question']),
            sprintf(
                '**Intent:** `%s` | **Date range:** %s to %s | **Sample size:** %d | **Evidence quality:** `%s`',
                $response['intent'],
                $response['date_range']['from'] ?? 'start',
                $response['date_range']['to'] ?? 'present',
                $response['sample_size'],
                $response['evidence_quality'],
            ),
            '',
            '## Summary',
            $response['answer_summary'],
        ];

        if (!empty($response['observed_patterns'])) {
            $lines[] = '';
            $lines[] = '## Observed Patterns (Deterministic)';
            foreach ($response['observed_patterns'] as $obs) {
                $lines[] = '- ' . $obs;
            }
        }

        if (!empty($response['hypotheses'])) {
            $lines[] = '';
            $lines[] = '## Exploratory Hypotheses (Not Proven Causation)';
            foreach ($response['hypotheses'] as $hyp) {
                $lines[] = '- ' . $hyp;
            }
        }

        if (!empty($response['supporting_observations'])) {
            $lines[] = '';
            $lines[] = '## Supporting Observations';
            foreach (array_slice($response['supporting_observations'], 0, 10) as $item) {
                $lines[] = sprintf('- [%s] %s', $item['date'] ?? 'n/a', $item['summary'] ?? '');
            }
        }

        if (!empty($response['limitations'])) {
            $lines[] = '';
            $lines[] = '## Limitations & Data Gaps';
            foreach ($response['limitations'] as $lim) {
                $lines[] = '- ' . $lim;
            }
        }

        return implode("\n", $lines) . "\n";
    }

    private function classifyIntent(string $lower): string
    {
        if (preg_match('/(best day|giorni migliori|precede|precedono)/u', $lower) === 1) {
            return 'best_days_patterns';
        }
        if (preg_match('/(higher energy|energia|energy)/u', $lower) === 1 && preg_match('/(activit|attivit|factor|fattor)/u', $lower) === 1) {
            return 'high_energy_activities';
        }
        if (preg_match('/(abandoned|abbandonat|stopped doing|smesso)/u', $lower) === 1) {
            return 'abandoned_activities';
        }
        if (preg_match('/(goal|obiettiv|insufficient attention|trascurat)/u', $lower) === 1) {
            return 'neglected_goals';
        }
        if (preg_match('/(poor sleep|sonno|sleep)/u', $lower) === 1) {
            return 'poor_sleep_factors';
        }
        if (preg_match('/(workload|recovery|recuper|carico)/u', $lower) === 1) {
            return 'workload_recovery';
        }
        if (preg_match('/(last 30|ultimi 30|30 days|30 giorni)/u', $lower) === 1) {
            return 'last_30_days_change';
        }
        if (preg_match('/(six months|6 months|sei mesi|6 mesi)/u', $lower) === 1) {
            return 'six_month_change';
        }
        if (preg_match('/(people|persone|most frequently|più spesso)/u', $lower) === 1) {
            return 'top_people';
        }
        if (preg_match('/(two.*year|between.*20\d\d|20\d\d.*vs.*20\d\d|confront.*anni|tra due anni)/u', $lower) === 1) {
            return 'year_comparison';
        }
        if (preg_match('/(week|settimana|happened during|successo)/u', $lower) === 1) {
            return 'historical_week';
        }

        return 'general_evidence_query';
    }

    /**
     * @return array<string, mixed>
     */
    private function answerBestDayPatterns(string $question): array
    {
        $stats = $this->runAnalytics();
        $adv = $stats['advanced'];
        $n = (int) $stats['summary']['mood_logged'];

        $observed = [];
        foreach ($adv['patterns'] as $pat) {
            $observed[] = sprintf(
                '%s: %.1f%% good/great mood vs %.1f%% baseline (n=%d, lift=%.2fx).',
                $pat['label'],
                $pat['high_mood_rate_pct'],
                $pat['baseline_rate_pct'],
                $pat['sample_size'],
                $pat['lift'] ?? 1.0,
            );
        }

        foreach ($stats['correlations']['insights'] as $ins) {
            $observed[] = sprintf('%s — %s', $ins['title'], $ins['detail']);
        }

        $topDays = JournalEntry::query()
            ->where('journal_id', $this->journal->id)
            ->whereHas('moduleMood')
            ->with(['moduleMood', 'moduleSleep', 'modulePhysicalActivity', 'moduleHobbies'])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('day')
            ->limit(150)
            ->get()
            ->filter(static fn(JournalEntry $e): bool => in_array($e->moduleMood?->mood, ['great', 'good'], true))
            ->take(8);

        $supporting = [];
        $sources = [];
        foreach ($topDays as $e) {
            $d = sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day);
            $supporting[] = [
                'date' => $d,
                'summary' => sprintf(
                    'Mood=%s, Sleep=%s, Workout=%s, Hobbies=%s',
                    $e->moduleMood !== null && $e->moduleMood->mood !== null ? $e->moduleMood->mood : 'n/a',
                    $e->moduleSleep !== null && $e->moduleSleep->sleep_duration_in_minutes !== null ? round(((int) $e->moduleSleep->sleep_duration_in_minutes) / 60, 1) . 'h' : 'n/a',
                    $e->modulePhysicalActivity !== null && $e->modulePhysicalActivity->has_done_physical_activity !== null ? $e->modulePhysicalActivity->has_done_physical_activity : 'n/a',
                    $e->moduleHobbies !== null && $e->moduleHobbies->did_hobbies !== null ? $e->moduleHobbies->did_hobbies : 'n/a',
                ),
            ];
            $sources[] = ['type' => 'journal_entry', 'id' => $e->id, 'date' => $d];
        }

        $summary = $observed !== []
            ? sprintf('Across %d mood-logged days (%s to %s), %d deterministic pattern(s) were observed preceding or co-occurring with good/great mood days.', $n, $stats['period']['from'] ?? 'start', $stats['period']['to'] ?? 'present', count($observed))
            : sprintf('Insufficient paired observations (%d mood-logged days) to establish reliable best-day patterns.', $n);

        return $this->formatAnswer(
            question: $question,
            intent: 'best_days_patterns',
            from: $stats['period']['from'],
            to: $stats['period']['to'],
            sampleSize: $n,
            summary: $summary,
            observed: $observed,
            hypotheses: $observed !== [] ? ['Combining adequate sleep (>=7h) with physical activity or leisure appears associated with higher mood, though confounders (day type, health, workload) may contribute.'] : [],
            supporting: $supporting,
            sources: $sources,
            metrics: [
                'patterns' => $adv['patterns'],
                'avg_mood' => $stats['summary']['avg_mood'],
                'coverage_pct' => $adv['data_coverage']['coverage_pct'],
            ],
            extraLimitations: $this->coverageLimitations($adv['data_coverage'], $n),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerHighEnergyActivities(string $question): array
    {
        $stats = $this->runAnalytics();
        $adv = $stats['advanced'];
        $n = (int) $stats['summary']['energy_logged'];

        $observed = [];
        foreach ($adv['correlation_matrix'] as $row) {
            if ($row['metric_y'] === 'energy' && $row['sufficient_sample'] && $row['pearson_r'] !== null) {
                $observed[] = sprintf(
                    '%s vs energy: Pearson r=%.2f, Spearman rho=%.2f (n=%d).',
                    str_replace('_', ' ', $row['metric_x']),
                    $row['pearson_r'],
                    $row['spearman_rho'] ?? 0.0,
                    $row['n'],
                );
            }
        }

        foreach ($stats['correlations']['workout'] ?? [] as $row) {
            if ($row['n'] > 0 && $row['avg_energy'] !== null) {
                $observed[] = sprintf('%s: avg energy %.2f/5 (n=%d).', $row['label'], $row['avg_energy'], $row['n']);
            }
        }

        $summary = $n >= 5
            ? sprintf('Analyzed %d energy-logged days (%s to %s). Deterministic activity and sleep associations with energy are listed below.', $n, $stats['period']['from'] ?? 'start', $stats['period']['to'] ?? 'present')
            : sprintf('Only %d energy-logged day(s) available; minimum sample size (5) not met for reliable activity associations.', $n);

        return $this->formatAnswer(
            question: $question,
            intent: 'high_energy_activities',
            from: $stats['period']['from'],
            to: $stats['period']['to'],
            sampleSize: $n,
            summary: $summary,
            observed: $observed,
            hypotheses: $n >= 5 ? ['Higher energy on workout or well-slept days may also reflect reverse causality (feeling energetic increases likelihood of exercising).'] : [],
            supporting: [],
            sources: [['type' => 'analytics_aggregation', 'entries' => $stats['period']['entries_count']]],
            metrics: [
                'workout_groups' => $stats['correlations']['workout'] ?? [],
                'energy_correlations' => array_values(array_filter($adv['correlation_matrix'], static fn(array $r): bool => $r['metric_y'] === 'energy')),
            ],
            extraLimitations: $this->coverageLimitations($adv['data_coverage'], $n),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerWindowChange(string $question, int $windowDays, string $intent): array
    {
        $latest = $this->latestEntryDate() ?? now()->startOfDay();
        $currEnd = $this->to !== null ? Date::parse($this->to)->endOfDay() : $latest->copy()->endOfDay();
        $currStart = $currEnd->copy()->subDays($windowDays - 1)->startOfDay();
        $prevEnd = $currStart->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays($windowDays - 1)->startOfDay();

        $curr = new GetJournalAnalytics($this->journal, 'custom', null, null, null, $currStart->format('Y-m-d'), $currEnd->format('Y-m-d'))->execute();
        $prev = new GetJournalAnalytics($this->journal, 'custom', null, null, null, $prevStart->format('Y-m-d'), $prevEnd->format('Y-m-d'))->execute();

        $n = $curr['period']['entries_count'] + $prev['period']['entries_count'];
        $observed = [];

        $compareMetric = static function (string $label, ?float $a, ?float $b, string $unit = '') use (&$observed): void {
            if ($a !== null && $b !== null) {
                $delta = round($a - $b, 2);
                $sign = $delta >= 0 ? '+' : '';
                $observed[] = sprintf('%s changed from %.2f%s to %.2f%s (%s%.2f%s).', $label, $b, $unit, $a, $unit, $sign, $delta, $unit);
            }
        };

        $compareMetric('Average mood', $curr['summary']['avg_mood'], $prev['summary']['avg_mood'], '/5');
        $compareMetric('Average energy', $curr['summary']['avg_energy'], $prev['summary']['avg_energy'], '/5');
        $compareMetric('Average sleep', $curr['summary']['avg_sleep_hours'], $prev['summary']['avg_sleep_hours'], 'h');
        $compareMetric('Workout rate', $curr['summary']['workout_rate_pct'], $prev['summary']['workout_rate_pct'], '%');
        $compareMetric('Hobbies rate', $curr['summary']['hobbies_rate_pct'], $prev['summary']['hobbies_rate_pct'], '%');

        foreach ($curr['advanced']['change_points'] as $cp) {
            $observed[] = sprintf('Detected shift in %s around %s (%.2f -> %.2f, effect size %.2f).', str_replace('_', ' ', $cp['metric']), $cp['change_date'], $cp['before_mean'], $cp['after_mean'], $cp['effect_size']);
        }

        $summary = sprintf(
            'Compared %s..%s (%d entries) against prior %d-day window %s..%s (%d entries).',
            $currStart->format('Y-m-d'),
            $currEnd->format('Y-m-d'),
            $curr['period']['entries_count'],
            $windowDays,
            $prevStart->format('Y-m-d'),
            $prevEnd->format('Y-m-d'),
            $prev['period']['entries_count'],
        );

        return $this->formatAnswer(
            question: $question,
            intent: $intent,
            from: $prevStart->format('Y-m-d'),
            to: $currEnd->format('Y-m-d'),
            sampleSize: $n,
            summary: $summary,
            observed: $observed,
            hypotheses: ['Observed differences between windows may reflect seasonality, workload cycles, or logging completeness changes.'],
            supporting: [],
            sources: [['type' => 'window_comparison', 'current_entries' => $curr['period']['entries_count'], 'previous_entries' => $prev['period']['entries_count']]],
            metrics: [
                'current_window' => ['from' => $currStart->format('Y-m-d'), 'to' => $currEnd->format('Y-m-d'), 'summary' => $curr['summary']],
                'previous_window' => ['from' => $prevStart->format('Y-m-d'), 'to' => $prevEnd->format('Y-m-d'), 'summary' => $prev['summary']],
            ],
            extraLimitations: $this->coverageLimitations($curr['advanced']['data_coverage'], $n),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerAbandonedActivities(string $question): array
    {
        $entries = JournalEntry::query()
            ->where('journal_id', $this->journal->id)
            ->with(['modulePhysicalActivity', 'moduleHobbies'])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->get();

        $total = $entries->count();
        if ($total < 6) {
            return $this->formatAnswer(
                question: $question,
                intent: 'abandoned_activities',
                from: null,
                to: null,
                sampleSize: $total,
                summary: sprintf('Insufficient longitudinal history (%d entries) to detect abandoned activities.', $total),
                observed: [],
                hypotheses: [],
                supporting: [],
                sources: [],
                metrics: [],
                extraLimitations: ['At least 6 entries across historical and recent periods are needed to compare activity drop-off.'],
            );
        }

        $splitIdx = intdiv($total, 2);
        $earlier = $entries->slice(0, $splitIdx);
        $recent = $entries->slice($splitIdx);

        $countActivities = static function ($slice): array {
            $counts = [];
            foreach ($slice as $entry) {
                if ($entry->modulePhysicalActivity !== null) {
                    foreach ($entry->modulePhysicalActivity->resolvedActivityTypes() as $t) {
                        $key = 'workout:' . $t;
                        $counts[$key] = ($counts[$key] ?? 0) + 1;
                    }
                }
                if ($entry->moduleHobbies !== null && is_array($entry->moduleHobbies->hobby_types)) {
                    foreach ($entry->moduleHobbies->hobby_types as $h) {
                        $key = 'hobby:' . $h;
                        $counts[$key] = ($counts[$key] ?? 0) + 1;
                    }
                }
            }

            return $counts;
        };

        $earlyCounts = $countActivities($earlier);
        $recentCounts = $countActivities($recent);

        $abandoned = [];
        $observed = [];
        foreach ($earlyCounts as $act => $earlyN) {
            $recentN = $recentCounts[$act] ?? 0;
            if ($earlyN >= 2 && $recentN < $earlyN * 0.5) {
                $abandoned[] = [
                    'activity' => $act,
                    'earlier_count' => $earlyN,
                    'recent_count' => $recentN,
                    'drop_pct' => round((1 - ($recentN / $earlyN)) * 100, 1),
                ];
                $observed[] = sprintf('%s declined from %d occurrences in the earlier half to %d in the recent half.', $act, $earlyN, $recentN);
            }
        }

        $first = $entries->first();
        $last = $entries->last();
        $fromStr = $first !== null ? sprintf('%04d-%02d-%02d', $first->year, $first->month, $first->day) : null;
        $toStr = $last !== null ? sprintf('%04d-%02d-%02d', $last->year, $last->month, $last->day) : null;

        return $this->formatAnswer(
            question: $question,
            intent: 'abandoned_activities',
            from: $fromStr,
            to: $toStr,
            sampleSize: $total,
            summary: $abandoned !== []
                ? sprintf('Identified %d activity/hobby category(ies) with >=50%% decline between the earlier half (%d entries) and recent half (%d entries).', count($abandoned), $earlier->count(), $recent->count())
                : sprintf('No physical activity or hobby category dropped by >=50%% across %d analyzed entries.', $total),
            observed: $observed,
            hypotheses: $abandoned !== [] ? ['Lower logged frequency may reflect actual abandonment, seasonal variation, or reduced tracking consistency for that module.'] : [],
            supporting: [],
            sources: [['type' => 'journal_entries_split', 'total_entries' => $total]],
            metrics: ['declining_activities' => $abandoned],
            extraLimitations: ['Unlogged days cannot distinguish between stopping an activity and forgetting to log it.'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerTopPeople(string $question): array
    {
        $stats = $this->runAnalytics();
        $topPeople = $stats['distributions']['top_people'] ?? [];
        $n = (int) $stats['period']['entries_count'];

        $observed = [];
        foreach (array_slice($topPeople, 0, 10) as $p) {
            $observed[] = sprintf('%s appeared in %d logged day(s).', $p['name'], $p['count']);
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'top_people',
            from: $stats['period']['from'],
            to: $stats['period']['to'],
            sampleSize: $n,
            summary: $topPeople !== []
                ? sprintf('Most frequently recorded person in %s..%s is %s (%d days), out of %d people recorded.', $stats['period']['from'] ?? 'start', $stats['period']['to'] ?? 'present', $topPeople[0]['name'], $topPeople[0]['count'], count($topPeople))
                : 'No people were tagged or recorded in the selected date range.',
            observed: $observed,
            hypotheses: [],
            supporting: [],
            sources: [['type' => 'people_index', 'entries_scanned' => $n]],
            metrics: ['top_people' => $topPeople],
            extraLimitations: ['Counts reflect explicitly tagged people and resolved entities; untagged interactions in free-text notes are not automatically counted unless resolved.'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerNeglectedGoals(string $question): array
    {
        $goals = Goal::query()
            ->where('journal_id', $this->journal->id)
            ->with(['milestones', 'progressLogs'])
            ->get();

        $active = $goals->where('status', 'active');
        $observed = [];
        $neglected = [];

        foreach ($active as $goal) {
            $last = $goal->progressLogs->first();
            $daysSince = $last !== null ? (int) $last->recorded_date->diffInDays(now()) : null;
            if ($daysSince === null || $daysSince >= 14) {
                $neglected[] = [
                    'goal_id' => $goal->id,
                    'title' => $goal->title,
                    'category' => $goal->category,
                    'progress_percent' => $goal->progressPercent(),
                    'days_since_last_update' => $daysSince,
                ];
                $observed[] = sprintf(
                    'Active goal "%s" (%s) has %s progress and %s.',
                    $goal->title,
                    $goal->category,
                    $goal->progressPercent() !== null ? $goal->progressPercent() . '%' : 'no numeric target',
                    $daysSince === null ? 'zero recorded progress updates' : $daysSince . ' days since last update',
                );
            }
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'neglected_goals',
            from: null,
            to: now()->format('Y-m-d'),
            sampleSize: $goals->count(),
            summary: $neglected !== []
                ? sprintf('%d of %d active goal(s) have had no recorded progress for 14+ days (or never updated).', count($neglected), $active->count())
                : sprintf('All %d active goal(s) have received progress updates within the last 14 days (total goals: %d).', $active->count(), $goals->count()),
            observed: $observed,
            hypotheses: [],
            supporting: array_map(static fn(array $g): array => ['date' => now()->format('Y-m-d'), 'summary' => $g['title'] . ' (' . $g['category'] . ')'], $neglected),
            sources: [['type' => 'goals_table', 'count' => $goals->count()]],
            metrics: ['neglected_goals' => $neglected, 'active_goals' => $active->count(), 'total_goals' => $goals->count()],
            extraLimitations: ['Offline progress not logged in goal_progress_logs is invisible to this check.'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerPoorSleepFactors(string $question): array
    {
        $stats = $this->runAnalytics();
        $adv = $stats['advanced'];
        $n = (int) $stats['summary']['sleep_logged'];

        $observed = [];
        foreach ($adv['correlation_matrix'] as $row) {
            if (($row['metric_x'] === 'sleep_hours' || $row['metric_y'] === 'sleep_hours') && $row['sufficient_sample'] && $row['pearson_r'] !== null) {
                $observed[] = sprintf(
                    '%s vs %s: r=%.2f, rho=%.2f (n=%d).',
                    str_replace('_', ' ', $row['metric_x']),
                    str_replace('_', ' ', $row['metric_y']),
                    $row['pearson_r'],
                    $row['spearman_rho'] ?? 0.0,
                    $row['n'],
                );
            }
        }
        foreach ($stats['correlations']['sleep_buckets'] ?? [] as $bucket) {
            if ($bucket['n'] > 0) {
                $observed[] = sprintf('Sleep %s (n=%d): avg mood %s, avg energy %s.', $bucket['label'], $bucket['n'], $bucket['avg_mood'] ?? 'n/a', $bucket['avg_energy'] ?? 'n/a');
            }
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'poor_sleep_factors',
            from: $stats['period']['from'],
            to: $stats['period']['to'],
            sampleSize: $n,
            summary: $n >= 5
                ? sprintf('Analyzed %d sleep-logged days (%s to %s); average sleep %.2fh/night.', $n, $stats['period']['from'] ?? 'start', $stats['period']['to'] ?? 'present', $stats['summary']['avg_sleep_hours'] ?? 0.0)
                : sprintf('Only %d sleep-logged day(s); insufficient sample to reliably characterize poor sleep factors.', $n),
            observed: $observed,
            hypotheses: $n >= 5 ? ['Caffeine intake, screen time, late workload, and alcohol may correlate with shorter sleep, but timing and stress confounders must be considered.'] : [],
            supporting: [],
            sources: [['type' => 'sleep_analytics', 'n' => $n]],
            metrics: [
                'sleep_buckets' => $stats['correlations']['sleep_buckets'] ?? [],
                'sleep_descriptive' => $adv['descriptive_stats']['sleep_hours'] ?? null,
            ],
            extraLimitations: $this->coverageLimitations($adv['data_coverage'], $n),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerWorkloadRecovery(string $question): array
    {
        $stats = $this->runAnalytics();
        $rec = $stats['advanced']['recovery_analysis']['after_heavy_work'];
        $n = (int) $rec['trigger_days_count'];

        $observed = [];
        foreach ($rec['trajectory'] as $offset => $row) {
            if ($row['n'] > 0) {
                $observed[] = sprintf('%s after heavy workload (n=%d): avg mood=%s, avg energy=%s, avg sleep=%sh.', $offset, $row['n'], $row['avg_mood'] ?? 'n/a', $row['avg_energy'] ?? 'n/a', $row['avg_sleep_hours'] ?? 'n/a');
            }
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'workload_recovery',
            from: $stats['period']['from'],
            to: $stats['period']['to'],
            sampleSize: $n,
            summary: $rec['sufficient_sample']
                ? sprintf('Evaluated recovery trajectories across %d heavy-workload day(s) (+0d to +3d).', $n)
                : sprintf('Only %d heavy-workload day(s) recorded (minimum 5 recommended for reliable recovery estimates).', $n),
            observed: $observed,
            hypotheses: $n > 0 ? ['Post-heavy-workload dips in next-day energy or mood are observational estimates and depend on weekend rest and sleep duration.'] : [],
            supporting: [],
            sources: [['type' => 'recovery_analysis', 'heavy_work_days' => $n]],
            metrics: ['recovery_analysis' => $stats['advanced']['recovery_analysis']],
            extraLimitations: $this->coverageLimitations($stats['advanced']['data_coverage'], $n),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerYearComparison(string $question, string $lower): array
    {
        $stats = new GetJournalAnalytics($this->journal, 'all')->execute();
        $years = $stats['multi_year'];

        preg_match_all('/\b(20\d{2})\b/', $lower, $matches);
        $requestedYears = array_map(intval(...), array_unique($matches[1]));

        $selected = $requestedYears !== []
            ? array_values(array_filter($years, static fn(array $r): bool => in_array((int) $r['year'], $requestedYears, true)))
            : array_slice($years, 0, 2);

        $observed = [];
        $n = 0;
        foreach ($selected as $row) {
            $n += (int) $row['entries_count'];
            $observed[] = sprintf(
                '%d (%d entries): avg mood=%s, avg energy=%s, avg sleep=%sh, workouts=%d (%.1f%%).',
                $row['year'],
                $row['entries_count'],
                $row['avg_mood'] ?? 'n/a',
                $row['avg_energy'] ?? 'n/a',
                $row['avg_sleep_hours'] ?? 'n/a',
                $row['workout_days'],
                $row['workout_rate_pct'],
            );
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'year_comparison',
            from: $stats['period']['from'],
            to: $stats['period']['to'],
            sampleSize: $n,
            summary: count($selected) >= 2
                ? sprintf('Compared %d years (%s) deterministically across %d total entries.', count($selected), implode(' vs ', array_column($selected, 'year')), $n)
                : sprintf('Found %d year(s) with recorded data; at least two distinct years are needed for year-over-year comparison.', count($selected)),
            observed: $observed,
            hypotheses: [],
            supporting: [],
            sources: [['type' => 'multi_year_aggregation', 'years' => array_column($selected, 'year')]],
            metrics: ['compared_years' => $selected],
            extraLimitations: ['Years with partial coverage (e.g., an in-progress year) are not directly equivalent to full 365-day years.'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerHistoricalWeek(string $question, string $lower): array
    {
        $anchor = $this->from;
        if ($anchor === null && preg_match('/\b(20\d{2}-\d{2}-\d{2})\b/', $lower, $m) === 1) {
            $anchor = $m[1];
        }

        $timeline = new GetUnifiedLifeTimeline(
            journal: $this->journal,
            horizon: 'week',
            anchorDate: $anchor,
            groupBy: 'day',
            sort: 'oldest',
        )->execute();

        $observed = [];
        $supporting = [];
        $sources = [];
        foreach ($timeline['items'] as $item) {
            $observed[] = sprintf('[%s] %s (%s, %s)', $item['date'], $item['title'], $item['event_type'], $item['inference_level']);
            $supporting[] = ['date' => $item['date'], 'summary' => $item['title'] . ($item['description'] ? ' — ' . $item['description'] : '')];
            foreach ($item['sources'] as $s) {
                $sources[] = ['type' => $s['source_type'], 'identifier' => $s['source_identifier']];
            }
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'historical_week',
            from: $timeline['from'],
            to: $timeline['to'],
            sampleSize: $timeline['total_items'],
            summary: sprintf('Reconstructed week %s to %s: found %d chronological item(s) (%d structured events, %d module records).', $timeline['from'], $timeline['to'], $timeline['total_items'], $timeline['structured_event_count'], $timeline['module_item_count']),
            observed: array_slice($observed, 0, 25),
            hypotheses: [],
            supporting: array_slice($supporting, 0, 25),
            sources: array_slice($sources, 0, 25),
            metrics: [
                'structured_event_count' => $timeline['structured_event_count'],
                'module_item_count' => $timeline['module_item_count'],
                'uncertain_event_count' => $timeline['uncertain_event_count'],
            ],
            extraLimitations: ['Only recorded events and journal modules in this 7-day window are included; unrecorded days are not fabricated.'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerGeneralEvidenceQuery(string $question): array
    {
        $keywords = $this->extractKeywords($question);
        $search = new SearchJournalEntries(
            journal: $this->journal,
            query: $keywords !== '' ? $keywords : null,
            from: $this->from,
            to: $this->to,
            perPage: 15,
        )->execute();

        $timeline = new GetUnifiedLifeTimeline(
            journal: $this->journal,
            horizon: ($this->from !== null || $this->to !== null) ? 'custom' : 'all',
            from: $this->from,
            to: $this->to,
            query: $keywords !== '' ? $keywords : null,
            limit: 15,
        )->execute();

        $supporting = [];
        $sources = [];
        $observed = [];

        foreach ($timeline['items'] as $item) {
            $supporting[] = ['date' => $item['date'], 'summary' => $item['title']];
            $observed[] = sprintf('Event [%s]: %s (%s)', $item['date'], $item['title'], $item['inference_level']);
            $sources[] = ['type' => $item['kind'], 'uid' => $item['uid'], 'date' => $item['date']];
        }

        foreach ($search['results'] as $res) {
            $supporting[] = ['date' => $res['date'], 'summary' => (string) ($res['snippet'] ?? 'Journal entry')];
            $sources[] = ['type' => 'journal_entry', 'date' => $res['date']];
        }

        $sampleSize = $search['total'] + $timeline['total_items'];

        return $this->formatAnswer(
            question: $question,
            intent: 'general_evidence_query',
            from: $this->from ?? $timeline['from'],
            to: $this->to ?? $timeline['to'],
            sampleSize: $sampleSize,
            summary: $sampleSize > 0
                ? sprintf('Found %d matching journal entry(ies) and %d timeline item(s) for query "%s".', $search['total'], $timeline['total_items'], $keywords !== '' ? $keywords : $question)
                : sprintf('No matching historical observations found for "%s". No facts were inferred or fabricated.', $question),
            observed: array_slice($observed, 0, 15),
            hypotheses: [],
            supporting: array_slice($supporting, 0, 15),
            sources: array_slice($sources, 0, 20),
            metrics: ['search_matches' => $search['total'], 'timeline_matches' => $timeline['total_items']],
            extraLimitations: ['Keyword search matches explicitly recorded notes and events; synonyms or unrecorded context may not appear.'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function runAnalytics(): array
    {
        if ($this->from !== null || $this->to !== null) {
            return new GetJournalAnalytics($this->journal, 'custom', null, null, null, $this->from, $this->to)->execute();
        }

        return new GetJournalAnalytics($this->journal, 'all')->execute();
    }

    private function latestEntryDate(): ?Carbon
    {
        $latest = JournalEntry::query()
            ->where('journal_id', $this->journal->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('day')
            ->first(['year', 'month', 'day']);

        return $latest !== null ? Date::create($latest->year, $latest->month, $latest->day)->startOfDay() : null;
    }

    private function extractKeywords(string $question): string
    {
        $stop = ['what', 'which', 'when', 'where', 'how', 'has', 'have', 'had', 'the', 'my', 'for', 'with', 'about', 'during', 'from', 'into', 'that', 'this', 'cosa', 'come', 'quale', 'quali', 'quando', 'dove', 'sono', 'stato', 'stata', 'degli', 'delle', 'della', 'nella', 'nel'];
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [];
        $kept = array_values(array_filter($tokens, static fn(string $t): bool => mb_strlen($t) >= 3 && !in_array($t, $stop, true)));

        return implode(' ', array_slice($kept, 0, 5));
    }

    /**
     * @param  array<string, mixed>  $coverage
     * @return array<int, string>
     */
    private function coverageLimitations(array $coverage, int $sampleSize): array
    {
        $lims = ['Observational associations cannot prove causation; confounders may be unmeasured.'];
        if ($sampleSize < 5) {
            $lims[] = sprintf('Sample size (n=%d) is below the minimum statistical threshold (5).', $sampleSize);
        }
        if (($coverage['missing_days'] ?? 0) > 0) {
            $lims[] = sprintf('%d day(s) in the period have no recorded entries (coverage: %.1f%%). Missing data is never treated as zero/negative.', $coverage['missing_days'], $coverage['coverage_pct'] ?? 0.0);
        }

        return $lims;
    }

    /**
     * @param  array<int, string>  $observed
     * @param  array<int, string>  $hypotheses
     * @param  array<int, array<string, mixed>>  $supporting
     * @param  array<int, array<string, mixed>>  $sources
     * @param  array<string, mixed>  $metrics
     * @param  array<int, string>  $extraLimitations
     * @return array{
     *   question: string,
     *   intent: string,
     *   date_range: array{from: string|null, to: string|null},
     *   sample_size: int,
     *   evidence_quality: 'high'|'moderate'|'low'|'insufficient',
     *   answer_summary: string,
     *   observed_patterns: array<int, string>,
     *   hypotheses: array<int, string>,
     *   supporting_observations: array<int, array<string, mixed>>,
     *   source_references: array<int, array<string, mixed>>,
     *   deterministic_metrics: array<string, mixed>,
     *   limitations: array<int, string>
     * }
     */
    private function formatAnswer(
        string $question,
        string $intent,
        ?string $from,
        ?string $to,
        int $sampleSize,
        string $summary,
        array $observed,
        array $hypotheses,
        array $supporting,
        array $sources,
        array $metrics,
        array $extraLimitations,
    ): array {
        $quality = match (true) {
            $sampleSize === 0 => 'insufficient',
            $sampleSize < 5 => 'low',
            $sampleSize < 20 => 'moderate',
            default => 'high',
        };

        return [
            'question' => $question,
            'intent' => $intent,
            'date_range' => ['from' => $from, 'to' => $to],
            'sample_size' => $sampleSize,
            'evidence_quality' => $quality,
            'answer_summary' => $summary,
            'observed_patterns' => $observed,
            'hypotheses' => $hypotheses,
            'supporting_observations' => $supporting,
            'source_references' => $sources,
            'deterministic_metrics' => $metrics,
            'limitations' => $extraLimitations,
        ];
    }
}
