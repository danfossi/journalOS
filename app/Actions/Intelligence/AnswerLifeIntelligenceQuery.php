<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Actions\GetJournalAnalytics;
use App\Actions\SearchJournalEntries;
use App\Helpers\TextSanitizer;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Services\Intelligence\AutobiographicalAnalyzer;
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

    /**
     * Curated 5-year autobiographical reflection questions.
     *
     * @var array<int, string>
     */
    public const array AUTOBIOGRAPHICAL_QUESTIONS = [
        'Who was I five years ago?',
        'How have I changed?',
        'Which experiences have influenced me the most?',
        'Which mistakes do I keep repeating?',
        'Which people have played an important role in my life?',
        'Which dreams have I abandoned?',
        'What truly makes me feel satisfied?',
        'Which periods of my life have been the most significant?',
        'Which changes have I not yet recognized?',
        'What is the story of my life, based on everything I have written?',
    ];

    /**
     * 8 Qualitative & Autobiographical Analytical Lenses.
     *
     * @var array<int, array{key: string, title: string, subtitle: string, query: string}>
     */
    public const array QUALITATIVE_DIMENSIONS = [
        [
            'key' => 'emotions',
            'title' => 'Emotions & Inner World',
            'subtitle' => 'Recurring emotions, worries, satisfaction vs frustration, cycles, declared vs narrative gaps',
            'query' => 'Analyze my recurring emotions, emotional cycles, persistent worries, and differences between declared mood and my narrative notes.',
        ],
        [
            'key' => 'relationships',
            'title' => 'Relationships & Social Dynamics',
            'subtitle' => 'Key people, strengthening vs fading bonds, conflicts, support, relational shifts',
            'query' => 'Which people have played an important role in my life, how have relationships strengthened or faded, and what conflicts or support stand out?',
        ],
        [
            'key' => 'turning_points',
            'title' => 'Turning Points & Life Chapters',
            'subtitle' => 'Defining events, phases of stability, transition, crisis and renewal',
            'query' => 'Which experiences have influenced me the most and which turning points and life phases stand out?',
        ],
        [
            'key' => 'decisions',
            'title' => 'Decisions, Dilemmas & Repeating Loops',
            'subtitle' => 'Major choices, postponed decisions, dilemmas, repeating mistakes and problems',
            'query' => 'Which mistakes do I keep repeating, which decisions were taken or avoided, and what recurring dilemmas appear?',
        ],
        [
            'key' => 'goals_gap',
            'title' => 'Goals, Dreams & Intention–Action Gap',
            'subtitle' => 'Declared ambitions vs actual behaviors, abandoned dreams, neglected areas',
            'query' => 'Which dreams have I abandoned and where is the distance between my stated intentions and actual behaviors?',
        ],
        [
            'key' => 'values_identity',
            'title' => 'Values, Needs & Self-Perception',
            'subtitle' => 'Stated vs lived values, personal priorities, authentic interests, evolving self-image',
            'query' => 'Analyze my stated values vs lived behaviors, frequently expressed needs, and how my self-perception has evolved.',
        ],
        [
            'key' => 'time_routines',
            'title' => 'Time, Routines & Life Balance',
            'subtitle' => 'Work-life balance, consolidated vs broken routines, overload periods, desired vs real lifestyle',
            'query' => 'How is my time distributed, how have my routines and work-life balance changed, and when were my overload periods?',
        ],
        [
            'key' => 'memory_arc',
            'title' => 'Memory, Meaning & Autobiographical Arc',
            'subtitle' => 'Revisited memories, recurring life themes, nostalgia, regrets, shifting meaning over time',
            'query' => 'What recurring autobiographical themes, revisited memories, nostalgia, regrets, and shifts in meaning emerge across my writing?',
        ],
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
     *   limitations: array<int, string>,
     *   qualitative_sections: array<int, array{title: string, subtitle: string, bullets: array<int, string>, quotes: array<int, array{date: string, label: string, text: string}>}>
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
            'who_was_i_five_years_ago' => $this->answerWhoWasIFiveYearsAgo($cleanQuestion),
            'how_have_i_changed' => $this->answerHowHaveIChanged($cleanQuestion),
            'most_influential_experiences' => $this->answerTurningPointsAndExperiences($cleanQuestion, 'most_influential_experiences'),
            'repeating_mistakes' => $this->answerDecisionsAndRepeatingLoops($cleanQuestion, 'repeating_mistakes'),
            'important_people_life' => $this->answerRelationalDynamics($cleanQuestion, 'important_people_life'),
            'abandoned_dreams' => $this->answerGoalsAndAbandonedDreams($cleanQuestion, 'abandoned_dreams'),
            'true_satisfaction' => $this->answerTrueSatisfaction($cleanQuestion),
            'most_significant_periods' => $this->answerTurningPointsAndExperiences($cleanQuestion, 'most_significant_periods'),
            'unrecognized_changes' => $this->answerUnrecognizedChanges($cleanQuestion),
            'life_story' => $this->answerLifeStory($cleanQuestion),
            'emotions_inner_world' => $this->answerEmotionsInnerWorld($cleanQuestion),
            'values_identity' => $this->answerValuesAndIdentity($cleanQuestion),
            'time_routines_balance' => $this->answerTimeAndRoutines($cleanQuestion),
            'memory_meaning_arc' => $this->answerMemoryAndMeaning($cleanQuestion),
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
        // Deep autobiographical & qualitative intents (10 signature questions + 8 thematic lenses)
        if (preg_match('/(chi ero|who was i|cinque anni fa|5 anni fa|five years ago|5 years ago)/u', $lower) === 1) {
            return 'who_was_i_five_years_ago';
        }
        if (preg_match('/(temi autobiografici|autobiographical theme|revisited memor|ricordi frequentemente|nostalgia|rimpianti|regret|shifts in meaning)/u', $lower) === 1) {
            return 'memory_meaning_arc';
        }
        if (preg_match('/(storia della mia vita|story of my life|my life story|mia autobiografia|racconta la mia storia)/u', $lower) === 1) {
            return 'life_story';
        }
        if (preg_match('/(non ho ancora riconosciut|not yet recognized|unrecognized change|blind spot|non mi sono accort)/u', $lower) === 1) {
            return 'unrecognized_changes';
        }
        if (preg_match('/(come sono cambiat|how have i changed|how did i change)/u', $lower) === 1) {
            return 'how_have_i_changed';
        }
        if (preg_match('/(errori.*ripet|keep repeating|repeating mistake|same mistake|dilemmi|decisioni|decisions|recurring dilemma)/u', $lower) === 1) {
            return 'repeating_mistakes';
        }
        if (preg_match('/(sogni.*abbandonat|abandoned dream|intenzioni.*comportamenti|intentions.*behaviors|sogni dimenticati)/u', $lower) === 1) {
            return 'abandoned_dreams';
        }
        if (preg_match('/(realmente soddisfatt|truly.*satisf|makes me feel satisfied|fonti di soddisfazione)/u', $lower) === 1) {
            return 'true_satisfaction';
        }
        if (preg_match('/(esperienze.*influenzat|influenced me the most|momenti di svolta|turning point)/u', $lower) === 1) {
            return 'most_influential_experiences';
        }
        if (preg_match('/(periodi.*significativ|most significant|fasi della.*vita|life phase|capitoli)/u', $lower) === 1) {
            return 'most_significant_periods';
        }
        if (preg_match('/(ruolo importante|important role|relazioni.*rafforz|strengthened or faded|dinamiche.*relazional|conflicts or support)/u', $lower) === 1) {
            return 'important_people_life';
        }
        if (preg_match('/(emozioni ricorrenti|recurring emotion|stati emotivi|cicli emotivi|dichiara di sentire|declared mood|preoccupazioni persistenti|persistent worr)/u', $lower) === 1) {
            return 'emotions_inner_world';
        }
        if (preg_match('/(valori dichiarati|stated values|percezione di s[eé]|self-perception|immagine di s[eé]|expressed needs|bisogni frequentemente)/u', $lower) === 1) {
            return 'values_identity';
        }
        if (preg_match('/(distribuito il tempo|time distributed|equilibrio tra lavoro|work-life balance|routine consolidate|overload period|periodi di sovraccarico|stile di vita desiderato)/u', $lower) === 1) {
            return 'time_routines_balance';
        }

        // Quantitative & behavioral intents (preserved 100% backwards-compatible)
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
    private function runAutobiographical(): array
    {
        return new AutobiographicalAnalyzer()->analyze($this->journal, $this->from, $this->to);
    }

    /**
     * @return array<string, mixed>
     */
    private function answerWhoWasIFiveYearsAgo(string $question): array
    {
        $profile = $this->runAutobiographical();
        $chapters = $profile['turning_points_and_chapters']['chapters'];
        $meta = $profile['meta'];

        if ($chapters === []) {
            return $this->emptyAutobiographicalAnswer($question, 'who_was_i_five_years_ago');
        }

        $latestYear = (int) $meta['latest_year'];
        $targetYear = $latestYear - 5;
        $chosen = $chapters[0];
        $bestDiff = abs($chosen['year'] - $targetYear);
        foreach ($chapters as $ch) {
            $diff = abs($ch['year'] - $targetYear);
            if ($diff < $bestDiff) {
                $bestDiff = $diff;
                $chosen = $ch;
            }
        }

        $observed = [
            sprintf('Portrait year analyzed: %d (%d entries, %d with notes; phase: %s).', $chosen['year'], $chosen['entries_count'], $chosen['notes_count'], str_replace('_', ' ', $chosen['phase'])),
            sprintf('Wellbeing snapshot in %d: avg mood %s/5, avg energy %s/5, avg sleep %sh.', $chosen['year'], $chosen['avg_mood'] ?? 'n/a', $chosen['avg_energy'] ?? 'n/a', $chosen['avg_sleep_hours'] ?? 'n/a'),
            sprintf('Rhythm in %d: workouts on %.0f%% of logged days, hobbies %.0f%%, heavy workload %.0f%%.', $chosen['year'], $chosen['workout_rate_pct'], $chosen['hobbies_rate_pct'], $chosen['heavy_work_rate_pct']),
        ];
        if ($chosen['dominant_emotion'] !== null) {
            $observed[] = sprintf('Dominant emotional motif in notes (%d): %s.', $chosen['year'], $chosen['dominant_emotion']);
        }
        if ($chosen['top_people'] !== []) {
            $observed[] = sprintf('Key people around you in %d: %s.', $chosen['year'], implode(', ', $chosen['top_people']));
        }
        if ($chosen['top_tags'] !== []) {
            $observed[] = sprintf('Most recurring themes/tags in %d: #%s.', $chosen['year'], implode(', #', $chosen['top_tags']));
        }

        $supporting = [];
        foreach ($chosen['sample_excerpts'] as $ex) {
            $supporting[] = ['date' => $ex['date'], 'summary' => sprintf('(mood: %s) "%s"', $ex['mood'] ?? 'n/a', $ex['excerpt'])];
        }

        $sections = [[
            'title' => (string) __('Portrait of You in :year', ['year' => $chosen['year']]),
            'subtitle' => $chosen['year'] === $targetYear
                ? 'Exact 5-year historical mirror from your own writings'
                : sprintf('Closest available historical year to %d (%d–%d archive)', $targetYear, $meta['earliest_year'], $latestYear),
            'bullets' => $observed,
            'quotes' => array_map(static fn(array $ex): array => ['date' => $ex['date'], 'label' => $ex['mood'] ?? 'note', 'text' => $ex['excerpt']], $chosen['sample_excerpts']),
        ]];

        return $this->formatAnswer(
            question: $question,
            intent: 'who_was_i_five_years_ago',
            from: $chosen['year'] . '-01-01',
            to: $chosen['year'] . '-12-31',
            sampleSize: $chosen['entries_count'],
            summary: sprintf(
                'In %d (%d logged days, %d with notes), your life was characterized by %s, avg mood %s/5, and key anchors around %s.',
                $chosen['year'],
                $chosen['entries_count'],
                $chosen['notes_count'],
                str_replace('_', ' ', $chosen['phase']),
                $chosen['avg_mood'] ?? 'n/a',
                $chosen['top_people'] !== [] ? implode(', ', array_slice($chosen['top_people'], 0, 3)) : ($chosen['top_tags'] !== [] ? '#' . implode(', #', array_slice($chosen['top_tags'], 0, 3)) : 'daily routines'),
            ),
            observed: $observed,
            hypotheses: ['Compare this era with your current year ("How have I changed?") or enable Local LLM + Evidence mode for a deeper narrative essay grounded in these excerpts.'],
            supporting: $supporting,
            sources: [['type' => 'autobiographical_chapter', 'year' => $chosen['year'], 'entries' => $chosen['entries_count']]],
            metrics: ['portrait_year' => $chosen['year'], 'chapter' => $chosen],
            extraLimitations: [
                'Qualitative portrait reflects only what was recorded in that year; unlogged events or private reflections are outside the record.',
                $chosen['year'] !== $targetYear ? sprintf('No entries existed for exact year %d; showing closest recorded year %d.', $targetYear, $chosen['year']) : 'Exact 5-year window matched.',
            ],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerHowHaveIChanged(string $question): array
    {
        $profile = $this->runAutobiographical();
        $chapters = $profile['turning_points_and_chapters']['chapters'];
        $meta = $profile['meta'];
        $rel = $profile['relational_dynamics'];
        $rut = $profile['time_and_routines'];

        if (count($chapters) < 2) {
            return $this->formatAnswer(
                question: $question,
                intent: 'how_have_i_changed',
                from: $this->from,
                to: $this->to,
                sampleSize: (int) $meta['entries_analyzed'],
                summary: 'Multi-year longitudinal change requires entries spanning at least 2 distinct years.',
                observed: [],
                hypotheses: [],
                supporting: [],
                sources: [],
                metrics: ['years_covered' => $meta['years_covered']],
                extraLimitations: ['Log or import historical entries across multiple years to track personal evolution.'],
            );
        }

        $first = $chapters[0];
        $last = $chapters[count($chapters) - 1];

        $observed = [
            sprintf('Span compared: %d (%d entries) → %d (%d entries).', $first['year'], $first['entries_count'], $last['year'], $last['entries_count']),
            sprintf('Emotional tone & mood: %s/5 (%s) → %s/5 (%s).', $first['avg_mood'] ?? 'n/a', $first['dominant_emotion'] ?? 'n/a', $last['avg_mood'] ?? 'n/a', $last['dominant_emotion'] ?? 'n/a'),
            sprintf('Physical & leisure rhythm: workouts %.0f%% → %.0f%%; hobbies %.0f%% → %.0f%%; heavy workload %.0f%% → %.0f%%.', $first['workout_rate_pct'], $last['workout_rate_pct'], $first['hobbies_rate_pct'], $last['hobbies_rate_pct'], $first['heavy_work_rate_pct'], $last['heavy_work_rate_pct']),
            sprintf('Phase shift: %s (%d) → %s (%d).', str_replace('_', ' ', $first['phase']), $first['year'], str_replace('_', ' ', $last['phase']), $last['year']),
        ];

        if ($rel['strengthening'] !== []) {
            $observed[] = 'Strengthening relationships: ' . implode(', ', array_map(static fn(array $r): string => $r['name'], array_slice($rel['strengthening'], 0, 5))) . '.';
        }
        if ($rel['fading_or_ended'] !== []) {
            $observed[] = 'Relationships that faded or went dormant: ' . implode(', ', array_map(static fn(array $r): string => $r['name'], array_slice($rel['fading_or_ended'], 0, 5))) . '.';
        }
        if ($rut['growing_activities'] !== []) {
            $observed[] = 'Growing activities: ' . implode(', ', array_map(static fn(array $a): string => $a['name'], $rut['growing_activities'])) . '.';
        }
        if ($rut['fading_activities'] !== []) {
            $observed[] = 'Fading or abandoned activities: ' . implode(', ', array_map(static fn(array $a): string => $a['name'], $rut['fading_activities'])) . '.';
        }

        $selfQuotes = $profile['values_and_identity']['self_reflection_notes'];
        $supporting = array_map(
            static fn(array $ex): array => ['date' => $ex['date'], 'summary' => sprintf('[self-reflection] "%s"', $ex['excerpt'])],
            array_slice($selfQuotes, 0, 8),
        );

        $sections = [
            [
                'title' => (string) __('Then (:from) vs Now (:to)', ['from' => $first['year'], 'to' => $last['year']]),
                'subtitle' => (string) __('Observed shifts in emotional climate, lifestyle balance, and social orbit'),
                'bullets' => $observed,
                'quotes' => [],
            ],
            [
                'title' => (string) __('Self-Reflection & Identity Excerpts Across Time'),
                'subtitle' => (string) __('Moments where you explicitly reflected on changing, growing, or shifting priorities'),
                'bullets' => [],
                'quotes' => array_map(static fn(array $ex): array => ['date' => $ex['date'], 'label' => $ex['cue'], 'text' => $ex['excerpt']], array_slice($selfQuotes, 0, 6)),
            ],
        ];

        return $this->formatAnswer(
            question: $question,
            intent: 'how_have_i_changed',
            from: $first['year'] . '-01-01',
            to: $last['year'] . '-12-31',
            sampleSize: (int) $meta['entries_analyzed'],
            summary: sprintf(
                'Between %d and %d (%d entries), your dominant phase moved from %s to %s, with measurable shifts in mood (%s → %s), routines, and social circle.',
                $first['year'],
                $last['year'],
                $meta['entries_analyzed'],
                str_replace('_', ' ', $first['phase']),
                str_replace('_', ' ', $last['phase']),
                $first['avg_mood'] ?? 'n/a',
                $last['avg_mood'] ?? 'n/a',
            ),
            observed: $observed,
            hypotheses: ['Changes in mood and routine rates may reflect life circumstances (work, location, relationships) as much as internal shifts.'],
            supporting: $supporting,
            sources: [['type' => 'autobiographical_comparison', 'years' => [$first['year'], $last['year']]]],
            metrics: ['earliest_chapter' => $first, 'latest_chapter' => $last],
            extraLimitations: ['Comparison reflects logged days and written notes; changes in journaling consistency across years can affect proportions.'],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerEmotionsInnerWorld(string $question): array
    {
        $profile = $this->runAutobiographical();
        $em = $profile['emotional_landscape'];
        $meta = $profile['meta'];

        $observed = [];
        $supporting = [];
        $sections = [];

        foreach (array_slice($em['themes'], 0, 6) as $th) {
            $ctx = mb_trim(implode(' · ', array_filter([
                $th['peak_year'] !== null ? 'peak: ' . $th['peak_year'] : null,
                $th['top_tags'] !== [] ? 'tags: #' . implode(', #', array_slice($th['top_tags'], 0, 3)) : null,
                $th['top_people'] !== [] ? 'people: ' . implode(', ', array_slice($th['top_people'], 0, 3)) : null,
            ])));
            $observed[] = sprintf('%s: %d notes (%s).', $th['label'], $th['count'], $ctx ?: 'general context');
            foreach (array_slice($th['excerpts'], 0, 2) as $ex) {
                $supporting[] = ['date' => $ex['date'], 'summary' => sprintf('[%s] "%s"', $th['label'], $ex['excerpt'])];
            }
        }

        if ($em['themes'] !== []) {
            $sections[] = [
                'title' => (string) __('Recurring Emotional Motifs & Context'),
                'subtitle' => (string) __('Emotional tones extracted from your notes alongside peak periods, tags, and people'),
                'bullets' => $observed,
                'quotes' => array_map(
                    static fn(array $ex): array => ['date' => $ex['date'], 'label' => $ex['cue'], 'text' => $ex['excerpt']],
                    array_slice($em['themes'][0]['excerpts'] ?? [], 0, 4),
                ),
            ];
        }

        $gapBullets = [];
        $gapQuotes = [];
        foreach ($em['declared_vs_narrative_gaps'] as $g) {
            $gapBullets[] = sprintf('[%s] Declared mood "%s" vs narrative cues (%s).', $g['date'], $g['declared_mood'], $g['narrative_signal']);
            $gapQuotes[] = ['date' => $g['date'], 'label' => 'declared: ' . $g['declared_mood'], 'text' => $g['excerpt']];
        }
        if ($gapBullets !== []) {
            $sections[] = [
                'title' => (string) __('Declared Mood vs Narrative Tensions'),
                'subtitle' => (string) __('Days where the mood score logged differed markedly from the emotional language in your notes'),
                'bullets' => array_slice($gapBullets, 0, 6),
                'quotes' => array_slice($gapQuotes, 0, 5),
            ];
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'emotions_inner_world',
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: (int) $meta['notes_analyzed'],
            summary: $em['themes'] !== []
                ? sprintf(
                    'Across %d written notes, the most recurring emotional motif is "%s" (%d notes), alongside %d detected declared-mood vs narrative tension(s).',
                    $meta['notes_analyzed'],
                    $em['themes'][0]['label'],
                    $em['themes'][0]['count'],
                    count($em['declared_vs_narrative_gaps']),
                )
                : 'No explicit emotional cues were matched in the analyzed notes.',
            observed: $observed,
            hypotheses: $gapBullets !== []
                ? ['Declared-vs-narrative gaps can signal emotional masking, minimizing stress in quick ratings, or moments of resilience during hard days.']
                : [],
            supporting: array_slice($supporting, 0, 12),
            sources: [['type' => 'narrative_emotion_scan', 'notes_analyzed' => $meta['notes_analyzed']]],
            metrics: ['themes_detected' => count($em['themes']), 'narrative_gaps' => count($em['declared_vs_narrative_gaps'])],
            extraLimitations: ['Textual emotion detection relies on explicit Italian/English cues; irony, metaphor, or unwritten feelings are not captured.'],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerRelationalDynamics(string $question, string $intent): array
    {
        $profile = $this->runAutobiographical();
        $rel = $profile['relational_dynamics'];
        $meta = $profile['meta'];

        $observed = [];
        $supporting = [];
        foreach (array_slice($rel['core_people'], 0, 10) as $p) {
            $observed[] = (string) __(
                ':name: :days days (:from → :to), trajectory: :traj, avg mood :mood (:delta vs baseline), support=:sup, conflict=:conf.',
                [
                    'name' => $p['name'],
                    'days' => $p['total_days'],
                    'from' => $p['first_seen'],
                    'to' => $p['last_seen'],
                    'traj' => __(str_replace('_', ' ', $p['trajectory'])),
                    'mood' => $p['avg_mood'] ?? 'n/a',
                    'delta' => $p['mood_delta'] !== null ? sprintf('%+.2f', $p['mood_delta']) : 'n/a',
                    'sup' => $p['support_days'],
                    'conf' => $p['conflict_days'],
                ],
            );
            foreach (array_slice($p['key_episodes'], 0, 1) as $ep) {
                $supporting[] = ['date' => $ep['date'], 'summary' => sprintf('[%s · %s] "%s"', $p['name'], $ep['tone'], $ep['excerpt'])];
            }
        }

        $sections = [
            [
                'title' => (string) __('Core Relationships & Longitudinal Trajectories'),
                'subtitle' => (string) __('People who appear most consistently, plus who strengthened, faded, or recently entered your life'),
                'bullets' => $observed,
                'quotes' => [],
            ],
        ];

        if ($rel['support_excerpts'] !== [] || $rel['conflict_excerpts'] !== []) {
            $relQuotes = [];
            foreach (array_slice($rel['support_excerpts'], 0, 4) as $ex) {
                $relQuotes[] = ['date' => $ex['date'], 'label' => 'support · ' . implode(', ', $ex['people']), 'text' => $ex['excerpt']];
            }
            foreach (array_slice($rel['conflict_excerpts'], 0, 4) as $ex) {
                $relQuotes[] = ['date' => $ex['date'], 'label' => 'tension · ' . implode(', ', $ex['people']), 'text' => $ex['excerpt']];
            }
            $sections[] = [
                'title' => (string) __('Moments of Closeness, Support & Friction'),
                'subtitle' => (string) __('Dated excerpts where interpersonal trust, support, distance, or conflict were explicitly written down'),
                'bullets' => [
                    sprintf('Strengthening bonds: %s', $rel['strengthening'] !== [] ? implode(', ', array_map(static fn(array $r): string => $r['name'], array_slice($rel['strengthening'], 0, 6))) : 'none detected yet'),
                    sprintf('Fading / dormant bonds: %s', $rel['fading_or_ended'] !== [] ? implode(', ', array_map(static fn(array $r): string => $r['name'], array_slice($rel['fading_or_ended'], 0, 6))) : 'none detected yet'),
                    sprintf('New recent connections: %s', $rel['new_recent'] !== [] ? implode(', ', array_map(static fn(array $r): string => $r['name'], array_slice($rel['new_recent'], 0, 6))) : 'none detected yet'),
                ],
                'quotes' => $relQuotes,
            ];
        }

        return $this->formatAnswer(
            question: $question,
            intent: $intent,
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: count($rel['core_people']),
            summary: $rel['core_people'] !== []
                ? sprintf(
                    'Tracked %d key people across %d entries: %d strengthening, %d fading/dormant, %d new recent connections. Top presence: %s (%d days).',
                    count($rel['core_people']),
                    $meta['entries_analyzed'],
                    count($rel['strengthening']),
                    count($rel['fading_or_ended']),
                    count($rel['new_recent']),
                    $rel['core_people'][0]['name'],
                    $rel['core_people'][0]['total_days'],
                )
                : 'No people have been tagged yet in the selected period.',
            observed: $observed,
            hypotheses: ['Higher or lower average mood alongside a person reflects correlation, not necessarily the quality of the relationship itself (shared contexts like work or holidays can confound mood).'],
            supporting: array_slice($supporting, 0, 12),
            sources: [['type' => 'relational_trajectory_analysis', 'people_count' => count($rel['core_people'])]],
            metrics: [
                'strengthening' => count($rel['strengthening']),
                'fading_or_ended' => count($rel['fading_or_ended']),
                'new_recent' => count($rel['new_recent']),
            ],
            extraLimitations: ['Relies on explicitly tagged people and textual mentions; unlogged interactions or inconsistent spelling/aliases can split a person across entries.'],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerTurningPointsAndExperiences(string $question, string $intent): array
    {
        $profile = $this->runAutobiographical();
        $tp = $profile['turning_points_and_chapters'];
        $meta = $profile['meta'];

        $observed = [];
        $supporting = [];

        foreach ($tp['chapters'] as $ch) {
            $observed[] = sprintf(
                '%d [%s]: %d entries, mood %s/5, energy %s/5, heavy work %.0f%%, top themes: %s.',
                $ch['year'],
                str_replace('_', ' ', $ch['phase']),
                $ch['entries_count'],
                $ch['avg_mood'] ?? 'n/a',
                $ch['avg_energy'] ?? 'n/a',
                $ch['heavy_work_rate_pct'],
                $ch['top_tags'] !== [] ? '#' . implode(', #', array_slice($ch['top_tags'], 0, 4)) : 'none tagged',
            );
        }

        foreach (array_slice($tp['structured_milestones'], 0, 8) as $ev) {
            $supporting[] = ['date' => $ev['date'], 'summary' => sprintf('[%s] %s%s', $ev['type'], $ev['name'], $ev['description'] ? ' — ' . $ev['description'] : '')];
        }
        foreach (array_slice($tp['turning_point_notes'], 0, 8) as $tn) {
            $supporting[] = ['date' => $tn['date'], 'summary' => sprintf('[turning-point cue: %s] "%s"', $tn['cue'], $tn['excerpt'])];
        }

        $sections = [
            [
                'title' => (string) __('Chronological Life Chapters & Phases'),
                'subtitle' => (string) __('Year-by-year classification across stability, growth/vitality, transition, and overload'),
                'bullets' => $observed,
                'quotes' => [],
            ],
            [
                'title' => (string) __('Turning Points, Milestones & High-Salience Reflections'),
                'subtitle' => (string) __('Explicit milestones, achievements, difficulties, and turning-point notes'),
                'bullets' => array_map(static fn(array $ev): string => sprintf('[%s] (%s) %s', $ev['date'], $ev['type'], $ev['name']), array_slice($tp['structured_milestones'], 0, 8)),
                'quotes' => array_map(static fn(array $tn): array => ['date' => $tn['date'], 'label' => $tn['cue'], 'text' => $tn['excerpt']], array_slice($tp['turning_point_notes'], 0, 6)),
            ],
        ];

        return $this->formatAnswer(
            question: $question,
            intent: $intent,
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: (int) $meta['entries_analyzed'],
            summary: sprintf(
                'Identified %d chronological chapter(s), %d structured milestone/significant event(s), and %d turning-point note(s) across %d entries.',
                count($tp['chapters']),
                count($tp['structured_milestones']),
                count($tp['turning_point_notes']),
                $meta['entries_analyzed'],
            ),
            observed: $observed,
            hypotheses: ['Periods with abrupt changes in mood, workload, or top people often mark real-world transitions even when not explicitly labeled as turning points.'],
            supporting: array_slice($supporting, 0, 14),
            sources: [['type' => 'chapters_and_milestones', 'chapters' => count($tp['chapters']), 'milestones' => count($tp['structured_milestones'])]],
            metrics: ['chapters_count' => count($tp['chapters']), 'milestones_count' => count($tp['structured_milestones'])],
            extraLimitations: ['Phase classifications are deterministic summaries of recorded mood, workload, and notes; deeper narrative nuance benefits from Local LLM synthesis.'],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerDecisionsAndRepeatingLoops(string $question, string $intent): array
    {
        $profile = $this->runAutobiographical();
        $dl = $profile['decisions_and_loops'];
        $overload = $profile['time_and_routines']['overload_months'];
        $meta = $profile['meta'];

        $observed = [
            (string) __('Explicit decision moments recorded in notes: :count.', ['count' => count($dl['decisions_taken'])]),
            (string) __('Postponed decisions, hesitations, or recurring dilemmas recorded: :count.', ['count' => count($dl['decisions_avoided'])]),
            (string) __('Explicit repeating-problem / "again" cues in notes: :count.', ['count' => count($dl['repeating_problems'])]),
        ];

        foreach (array_slice($overload, 0, 4) as $om) {
            $observed[] = (string) __('Recurring overload cluster in :month: :work heavy-work days, :sleep short-sleep days, :mood low-mood days.', [
                'month' => $om['month'],
                'work' => $om['heavy_work_days'],
                'sleep' => $om['short_sleep_days'],
                'mood' => $om['low_mood_days'],
            ]);
        }

        $supporting = [];
        foreach (array_slice($dl['repeating_problems'], 0, 5) as $it) {
            $supporting[] = ['date' => $it['date'], 'summary' => sprintf('[repeating loop: %s] "%s"', $it['cue'], $it['excerpt'])];
        }
        foreach (array_slice($dl['decisions_avoided'], 0, 5) as $it) {
            $supporting[] = ['date' => $it['date'], 'summary' => sprintf('[dilemma/postponed: %s] "%s"', $it['cue'], $it['excerpt'])];
        }
        foreach (array_slice($dl['decisions_taken'], 0, 4) as $it) {
            $supporting[] = ['date' => $it['date'], 'summary' => sprintf('[decision: %s] "%s"', $it['cue'], $it['excerpt'])];
        }

        $sections = [
            [
                'title' => (string) __('Repeating Problems & Behavioral Loops'),
                'subtitle' => (string) __('Moments where you noted falling into the same pattern, plus recurring overload clusters'),
                'bullets' => $observed,
                'quotes' => array_map(static fn(array $it): array => ['date' => $it['date'], 'label' => $it['cue'], 'text' => $it['excerpt']], array_slice($dl['repeating_problems'], 0, 5)),
            ],
            [
                'title' => (string) __('Major Decisions Taken vs Avoided / Postponed'),
                'subtitle' => (string) __('Traceable choices and hesitations from your dated journal notes'),
                'bullets' => [],
                'quotes' => array_merge(
                    array_map(static fn(array $it): array => ['date' => $it['date'], 'label' => 'decision · ' . $it['cue'], 'text' => $it['excerpt']], array_slice($dl['decisions_taken'], 0, 4)),
                    array_map(static fn(array $it): array => ['date' => $it['date'], 'label' => 'dilemma · ' . $it['cue'], 'text' => $it['excerpt']], array_slice($dl['decisions_avoided'], 0, 4)),
                ),
            ],
        ];

        return $this->formatAnswer(
            question: $question,
            intent: $intent,
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: count($dl['decisions_taken']) + count($dl['decisions_avoided']) + count($dl['repeating_problems']),
            summary: sprintf(
                'Found %d repeating-problem cues, %d postponed decision/dilemma notes, %d explicit decision notes, and %d overload month cluster(s).',
                count($dl['repeating_problems']),
                count($dl['decisions_avoided']),
                count($dl['decisions_taken']),
                count($overload),
            ),
            observed: $observed,
            hypotheses: ['Recurring dilemmas often sit at the intersection of competing values (e.g., security vs autonomy) or chronic overload reducing decision bandwidth.'],
            supporting: array_slice($supporting, 0, 14),
            sources: [['type' => 'decisions_and_loops_scan', 'notes_analyzed' => $meta['notes_analyzed']]],
            metrics: [
                'decisions_taken' => count($dl['decisions_taken']),
                'decisions_avoided' => count($dl['decisions_avoided']),
                'repeating_problems' => count($dl['repeating_problems']),
            ],
            extraLimitations: ['Detects explicit decision/repetition phrasing and overload clusters; unarticulated cognitive biases require human or LLM reflection.'],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerGoalsAndAbandonedDreams(string $question, string $intent): array
    {
        $profile = $this->runAutobiographical();
        $gr = $profile['goals_and_reality_gap'];
        $ga = $gr['goals_audit'];
        $fading = $profile['time_and_routines']['fading_activities'];
        $meta = $profile['meta'];

        $observed = [
            sprintf('Tracked goals: %d total (%d completed, %d on track, %d stalled/neglected, %d abandoned/paused).', $ga['total'], count($ga['completed']), count($ga['active_on_track']), count($ga['neglected_or_stalled']), count($ga['abandoned'])),
            sprintf('Aspiration & dream statements extracted from notes: %d.', count($gr['aspirations_in_notes'])),
            sprintf('Desired-vs-actual lifestyle tension mentions: %d.', count($gr['desired_vs_real_notes'])),
        ];

        foreach ($ga['abandoned'] as $g) {
            $observed[] = sprintf('Abandoned/paused goal: "%s" (%s, %s%%).', $g['title'], $g['category'], $g['progress_pct'] ?? 0);
        }
        foreach ($ga['neglected_or_stalled'] as $g) {
            $observed[] = sprintf('Stalled goal needing attention: "%s" (%s, last update: %s).', $g['title'], $g['category'], $g['last_update'] ?? 'never');
        }
        foreach ($fading as $fa) {
            $observed[] = sprintf('Progressively abandoned hobby/activity: %s (%d earlier days → %d in latest year).', $fa['name'], $fa['earlier_total'], $fa['recent_count']);
        }

        $supporting = array_map(
            static fn(array $it): array => ['date' => $it['date'], 'summary' => sprintf('[aspiration: %s] "%s"', $it['cue'], $it['excerpt'])],
            array_slice($gr['aspirations_in_notes'], 0, 8),
        );

        $sections = [
            [
                'title' => (string) __('Declared Goals, Abandoned Dreams & Fading Interests'),
                'subtitle' => (string) __('Structured goals + aspirations written in your notes compared against lived activity'),
                'bullets' => $observed,
                'quotes' => array_map(static fn(array $it): array => ['date' => $it['date'], 'label' => $it['cue'], 'text' => $it['excerpt']], array_slice($gr['aspirations_in_notes'], 0, 6)),
            ],
        ];
        if ($gr['desired_vs_real_notes'] !== []) {
            $sections[] = [
                'title' => (string) __('Intention–Behavior & Time-Gap Tensions'),
                'subtitle' => (string) __('Notes expressing the gap between what you wished to prioritize and daily reality'),
                'bullets' => [],
                'quotes' => array_map(static fn(array $it): array => ['date' => $it['date'], 'label' => $it['cue'], 'text' => $it['excerpt']], array_slice($gr['desired_vs_real_notes'], 0, 5)),
            ];
        }

        return $this->formatAnswer(
            question: $question,
            intent: $intent,
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: $ga['total'] + count($gr['aspirations_in_notes']) + count($fading),
            summary: sprintf(
                'Found %d abandoned/stalled goal(s), %d fading hobby/activity stream(s), and %d dream/aspiration note(s) across your journal.',
                count($ga['abandoned']) + count($ga['neglected_or_stalled']),
                count($fading),
                count($gr['aspirations_in_notes']),
            ),
            observed: $observed,
            hypotheses: ['Abandoning an old dream is not always failure — sometimes it reflects evolving priorities; check whether the gap still feels painful in recent notes.'],
            supporting: $supporting,
            sources: [['type' => 'goals_and_aspirations_audit', 'goals' => $ga['total']]],
            metrics: ['goals_audit' => $ga, 'fading_activities_count' => count($fading)],
            extraLimitations: ['Dreams never written down or goals never updated in JournalOS cannot be observed automatically.'],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerTrueSatisfaction(string $question): array
    {
        $profile = $this->runAutobiographical();
        $stats = $this->runAnalytics();
        $em = $profile['emotional_landscape'];
        $rel = $profile['relational_dynamics'];
        $meta = $profile['meta'];

        $positiveThemes = array_values(array_filter($em['themes'], static fn(array $t): bool => $t['polarity'] === 'positive'));
        $observed = [];
        $quotes = [];

        foreach ($positiveThemes as $pt) {
            $observed[] = sprintf(
                '%s (%d notes): top tags [%s], top people [%s].',
                $pt['label'],
                $pt['count'],
                implode(', ', $pt['top_tags']) ?: 'n/a',
                implode(', ', $pt['top_people']) ?: 'n/a',
            );
            foreach (array_slice($pt['excerpts'], 0, 3) as $ex) {
                $quotes[] = ['date' => $ex['date'], 'label' => $ex['cue'], 'text' => $ex['excerpt']];
            }
        }

        foreach ($stats['correlations']['insights'] as $ins) {
            if ($ins['tone'] === 'positive') {
                $observed[] = sprintf('%s: %s', $ins['title'], $ins['detail']);
            }
        }
        foreach (array_slice($rel['positive_mood_links'], 0, 4) as $rp) {
            $observed[] = sprintf('Positive relational anchor: %s (avg mood %.2f, %+.2f vs baseline across %d days).', $rp['name'], $rp['avg_mood'], $rp['mood_delta'], $rp['total_days']);
        }

        $supporting = array_map(
            static fn(array $q): array => ['date' => $q['date'], 'summary' => sprintf('[%s] "%s"', $q['label'], $q['text'])],
            array_slice($quotes, 0, 10),
        );

        return $this->formatAnswer(
            question: $question,
            intent: 'true_satisfaction',
            from: $this->from ?? $stats['period']['from'],
            to: $this->to ?? $stats['period']['to'],
            sampleSize: (int) $meta['entries_analyzed'],
            summary: $observed !== []
                ? sprintf('Cross-referencing joyful/serene narrative entries with mood correlations surfaced %d concrete drivers of genuine satisfaction.', count($observed))
                : 'Not enough positive-mood entries or reflective notes yet to pinpoint satisfaction drivers.',
            observed: $observed,
            hypotheses: ['Consistent overlap between high-mood statistical drivers and joyful written excerpts is a much stronger signal of authentic fulfillment than isolated spikes.'],
            supporting: $supporting,
            sources: [['type' => 'satisfaction_synthesis', 'entries' => $meta['entries_analyzed']]],
            metrics: ['positive_themes_count' => count($positiveThemes)],
            extraLimitations: ['Observational associations cannot prove causation; short-term pleasure and long-term fulfillment may diverge.'],
            qualitativeSections: [[
                'title' => (string) __('Verified Sources of Satisfaction, Joy & Serenity'),
                'subtitle' => (string) __('Where your quantitative highs and authentic written gratitude converge'),
                'bullets' => $observed,
                'quotes' => array_slice($quotes, 0, 6),
            ]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerUnrecognizedChanges(string $question): array
    {
        $profile = $this->runAutobiographical();
        $stats = $this->runAnalytics();
        $adv = $stats['advanced'];
        $gaps = $profile['emotional_landscape']['declared_vs_narrative_gaps'];
        $fading = $profile['time_and_routines']['fading_activities'];
        $growing = $profile['time_and_routines']['growing_activities'];
        $rel = $profile['relational_dynamics'];
        $meta = $profile['meta'];

        $observed = [];
        foreach ($adv['change_points'] as $cp) {
            $observed[] = (string) __('Gradual baseline shift in :metric around :date: :before → :after (effect size d=:d).', [
                'metric' => __(str_replace('_', ' ', $cp['metric'])),
                'date' => $cp['change_date'],
                'before' => sprintf('%.2f', $cp['before_mean']),
                'after' => sprintf('%.2f', $cp['after_mean']),
                'd' => sprintf('%.2f', $cp['effect_size']),
            ]);
        }
        foreach ($gaps as $g) {
            $observed[] = (string) __('Silent tension [:date]: logged mood ":mood" while writing expressed :signal.', [
                'date' => $g['date'],
                'mood' => __($g['declared_mood']),
                'signal' => $g['narrative_signal'],
            ]);
        }
        foreach ($fading as $fa) {
            $observed[] = (string) __('Quietly dropped activity: :name (:days days earlier → 0 in latest year).', [
                'name' => $fa['name'],
                'days' => $fa['earlier_total'],
            ]);
        }
        foreach ($growing as $ga) {
            $observed[] = (string) __('Quietly growing habit: :name (:avg/yr earlier → :recent in latest year).', [
                'name' => $ga['name'],
                'avg' => sprintf('%.1f', $ga['earlier_avg']),
                'recent' => $ga['recent_count'],
            ]);
        }
        foreach (array_slice($rel['fading_or_ended'], 0, 4) as $fr) {
            $observed[] = (string) __('Gradual social drift: :name (last seen :last after :days days).', [
                'name' => $fr['name'],
                'last' => $fr['last_seen'],
                'days' => $fr['total_days'],
            ]);
        }

        $supporting = array_map(
            static fn(array $g): array => ['date' => $g['date'], 'summary' => sprintf('[declared %s vs %s] "%s"', $g['declared_mood'], $g['narrative_signal'], $g['excerpt'])],
            array_slice($gaps, 0, 8),
        );

        return $this->formatAnswer(
            question: $question,
            intent: 'unrecognized_changes',
            from: $this->from ?? $stats['period']['from'],
            to: $this->to ?? $stats['period']['to'],
            sampleSize: (int) $meta['entries_analyzed'],
            summary: $observed !== []
                ? (string) __('Surfaced :count subtle shift(s) across baseline change points, declared-vs-narrative gaps, quiet habit drift, and gradual relational changes.', ['count' => count($observed)])
                : (string) __('No statistically strong hidden shifts or narrative gaps detected yet.'),
            observed: array_slice($observed, 0, 12),
            hypotheses: ['Slow behavioral drifts (fading hobbies, shifting sleep/mood baselines, gradual distance from old friends) often happen below daily awareness until viewed over multi-year spans.'],
            supporting: $supporting,
            sources: [['type' => 'blind_spot_detector', 'change_points' => count($adv['change_points']), 'gaps' => count($gaps)]],
            metrics: ['change_points' => count($adv['change_points']), 'narrative_gaps' => count($gaps), 'fading_activities' => count($fading)],
            extraLimitations: ['Changes in how frequently you log specific modules can mimic behavioral drift.'],
            qualitativeSections: [[
                'title' => (string) __('Subtle Shifts, Blind Spots & Silent Drifts'),
                'subtitle' => (string) __('Statistical change points + declared-vs-narrative tensions + quietly fading habits & bonds'),
                'bullets' => array_slice($observed, 0, 10),
                'quotes' => array_map(static fn(array $g): array => ['date' => $g['date'], 'label' => 'declared: ' . $g['declared_mood'], 'text' => $g['excerpt']], array_slice($gaps, 0, 5)),
            ]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerValuesAndIdentity(string $question): array
    {
        $profile = $this->runAutobiographical();
        $vi = $profile['values_and_identity'];
        $chapters = $profile['turning_points_and_chapters']['chapters'];
        $meta = $profile['meta'];

        $observed = [
            sprintf('Explicit value/need statements found in notes: %d.', count($vi['values_and_needs_notes'])),
            sprintf('Self-perception & identity reflection excerpts: %d.', count($vi['self_reflection_notes'])),
            sprintf('Recorded persistent personal facts: %d.', count($vi['recorded_facts'])),
        ];

        $latest = $chapters !== [] ? $chapters[count($chapters) - 1] : null;
        if ($latest !== null) {
            $observed[] = sprintf('Revealed priorities in %d (by logged behavior): workouts %.0f%%, hobbies %.0f%%, heavy work %.0f%%, top themes: #%s.', $latest['year'], $latest['workout_rate_pct'], $latest['hobbies_rate_pct'], $latest['heavy_work_rate_pct'], implode(', #', array_slice($latest['top_tags'], 0, 4)));
        }

        $supporting = [];
        foreach (array_slice($vi['values_and_needs_notes'], 0, 6) as $vn) {
            $supporting[] = ['date' => $vn['date'], 'summary' => sprintf('[value/need: %s] "%s"', $vn['cue'], $vn['excerpt'])];
        }
        foreach (array_slice($vi['self_reflection_notes'], 0, 6) as $sr) {
            $supporting[] = ['date' => $sr['date'], 'summary' => sprintf('[identity: %s] "%s"', $sr['cue'], $sr['excerpt'])];
        }

        return $this->formatAnswer(
            question: $question,
            intent: 'values_identity',
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: count($vi['values_and_needs_notes']) + count($vi['self_reflection_notes']),
            summary: sprintf('Extracted %d value/need expressions and %d self-perception reflections to compare stated values with lived behaviors.', count($vi['values_and_needs_notes']), count($vi['self_reflection_notes'])),
            observed: $observed,
            hypotheses: ['Compare what you repeatedly say you need (freedom, rest, health, connection) with actual behavioral allocation to spot values–action friction.'],
            supporting: $supporting,
            sources: [['type' => 'values_identity_scan', 'notes' => $meta['notes_analyzed']]],
            metrics: ['values_mentions' => count($vi['values_and_needs_notes']), 'self_reflections' => count($vi['self_reflection_notes'])],
            extraLimitations: ['Values expressed implicitly through actions require interpretation; use Local LLM + Evidence mode for deeper synthesis.'],
            qualitativeSections: [[
                'title' => (string) __('Stated Values, Expressed Needs & Self-Image'),
                'subtitle' => (string) __('Direct quotes where you articulated what matters most and how you see yourself'),
                'bullets' => $observed,
                'quotes' => array_merge(
                    array_map(static fn(array $vn): array => ['date' => $vn['date'], 'label' => $vn['cue'], 'text' => $vn['excerpt']], array_slice($vi['values_and_needs_notes'], 0, 4)),
                    array_map(static fn(array $sr): array => ['date' => $sr['date'], 'label' => $sr['cue'], 'text' => $sr['excerpt']], array_slice($vi['self_reflection_notes'], 0, 4)),
                ),
            ]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerTimeAndRoutines(string $question): array
    {
        $profile = $this->runAutobiographical();
        $tr = $profile['time_and_routines'];
        $chapters = $profile['turning_points_and_chapters']['chapters'];
        $desiredVsReal = $profile['goals_and_reality_gap']['desired_vs_real_notes'];
        $meta = $profile['meta'];

        $observed = [];
        foreach ($chapters as $ch) {
            $observed[] = sprintf(
                '%d balance: workouts %.0f%%, hobbies %.0f%%, heavy work %.0f%%, procrastination %s%%, avg sleep %sh.',
                $ch['year'],
                $ch['workout_rate_pct'],
                $ch['hobbies_rate_pct'],
                $ch['heavy_work_rate_pct'],
                $ch['procrastination_rate_pct'] ?? 'n/a',
                $ch['avg_sleep_hours'] ?? 'n/a',
            );
        }
        foreach (array_slice($tr['overload_months'], 0, 5) as $om) {
            $observed[] = sprintf('Overload peak %s: %d heavy-work days, %d high-cognitive-load days, %d short-sleep days.', $om['month'], $om['heavy_work_days'], $om['high_cog_days'], $om['short_sleep_days']);
        }

        $supporting = array_map(
            static fn(array $it): array => ['date' => $it['date'], 'summary' => sprintf('[desired vs real: %s] "%s"', $it['cue'], $it['excerpt'])],
            array_slice($desiredVsReal, 0, 8),
        );

        return $this->formatAnswer(
            question: $question,
            intent: 'time_routines_balance',
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: (int) $meta['entries_analyzed'],
            summary: sprintf('Analyzed time & routine balance across %d year(s): %d overload month(s), %d growing activity stream(s), and %d fading routine(s).', count($chapters), count($tr['overload_months']), count($tr['growing_activities']), count($tr['fading_activities'])),
            observed: $observed,
            hypotheses: ['Months combining heavy workload with <6.5h sleep reliably precede dips in mood and hobby engagement.'],
            supporting: $supporting,
            sources: [['type' => 'routine_balance_scan', 'entries' => $meta['entries_analyzed']]],
            metrics: ['overload_months' => count($tr['overload_months']), 'growing' => count($tr['growing_activities']), 'fading' => count($tr['fading_activities'])],
            extraLimitations: ['Time allocation reflects logged daily modules; unlogged hours are not measured.'],
            qualitativeSections: [[
                'title' => (string) __('Time Distribution, Routine Shifts & Overload Periods'),
                'subtitle' => (string) __('Year-by-year rhythm across work, fitness, leisure, sleep, and overload peaks'),
                'bullets' => $observed,
                'quotes' => array_map(static fn(array $it): array => ['date' => $it['date'], 'label' => $it['cue'], 'text' => $it['excerpt']], array_slice($desiredVsReal, 0, 5)),
            ]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerMemoryAndMeaning(string $question): array
    {
        $profile = $this->runAutobiographical();
        $mem = $profile['memory_and_autobiographical_arc'];
        $meta = $profile['meta'];

        $observed = [];
        foreach (array_slice($mem['recurring_themes'], 0, 10) as $rt) {
            $observed[] = sprintf('Recurring theme #%s: present across %d year(s) (%d–%d, %d days).', $rt['tag'], $rt['years_count'], $rt['first_year'], $rt['last_year'], $rt['total_days']);
        }
        $observed[] = sprintf('Nostalgia, revisited-memory & regret notes identified: %d.', count($mem['nostalgia_and_regrets']));

        $supporting = array_map(
            static fn(array $ex): array => ['date' => $ex['date'], 'summary' => sprintf('[memory/regret: %s] "%s"', $ex['cue'], $ex['excerpt'])],
            array_slice($mem['nostalgia_and_regrets'], 0, 10),
        );

        return $this->formatAnswer(
            question: $question,
            intent: 'memory_meaning_arc',
            from: $this->from ?? ($meta['earliest_year'] !== null ? $meta['earliest_year'] . '-01-01' : null),
            to: $this->to ?? ($meta['latest_year'] !== null ? $meta['latest_year'] . '-12-31' : null),
            sampleSize: count($mem['recurring_themes']) + count($mem['nostalgia_and_regrets']),
            summary: sprintf('Identified %d recurring multi-year autobiographical theme(s) and %d nostalgia/regret/revisited-memory excerpt(s).', count($mem['recurring_themes']), count($mem['nostalgia_and_regrets'])),
            observed: $observed,
            hypotheses: ['Memories recalled repeatedly across different years often carry unresolved emotional weight or serve as personal identity anchors.'],
            supporting: $supporting,
            sources: [['type' => 'memory_meaning_scan', 'notes' => $meta['notes_analyzed']]],
            metrics: ['recurring_themes' => count($mem['recurring_themes']), 'nostalgia_notes' => count($mem['nostalgia_and_regrets'])],
            extraLimitations: ['Evolution of meaning attributed to a specific event across years is best synthesized with Local LLM + Evidence mode enabled.'],
            qualitativeSections: [[
                'title' => (string) __('Recurring Life Themes, Memories & Regrets'),
                'subtitle' => (string) __('Motifs echoing across multiple years and notes looking back on past chapters'),
                'bullets' => $observed,
                'quotes' => array_map(static fn(array $ex): array => ['date' => $ex['date'], 'label' => $ex['cue'], 'text' => $ex['excerpt']], array_slice($mem['nostalgia_and_regrets'], 0, 6)),
            ]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function answerLifeStory(string $question): array
    {
        $profile = $this->runAutobiographical();
        $meta = $profile['meta'];
        $chapters = $profile['turning_points_and_chapters']['chapters'];
        $rel = $profile['relational_dynamics'];
        $em = $profile['emotional_landscape'];
        $mem = $profile['memory_and_autobiographical_arc'];

        if ($chapters === []) {
            return $this->emptyAutobiographicalAnswer($question, 'life_story');
        }

        $chapterBullets = [];
        $supporting = [];
        foreach ($chapters as $ch) {
            $chapterBullets[] = (string) __(
                'Chapter :year (:phase): :entries entries · mood :mood/5 · :tone · key people: :people · themes: :tags.',
                [
                    'year' => $ch['year'],
                    'phase' => __(str_replace('_', ' ', $ch['phase'])),
                    'entries' => $ch['entries_count'],
                    'mood' => $ch['avg_mood'] ?? 'n/a',
                    'tone' => $ch['dominant_emotion'] ?? __('mixed tone'),
                    'people' => $ch['top_people'] !== [] ? implode(', ', array_slice($ch['top_people'], 0, 3)) : '—',
                    'tags' => $ch['top_tags'] !== [] ? '#' . implode(', #', array_slice($ch['top_tags'], 0, 3)) : '—',
                ],
            );
            foreach (array_slice($ch['sample_excerpts'], 0, 1) as $ex) {
                $supporting[] = ['date' => $ex['date'], 'summary' => sprintf('[%d] "%s"', $ch['year'], $ex['excerpt'])];
            }
        }

        $arcBullets = [
            sprintf('Archive span: %d–%d (%d entries, %d written notes, overall avg mood %s/5).', $meta['earliest_year'], $meta['latest_year'], $meta['entries_analyzed'], $meta['notes_analyzed'], $meta['baseline_mood'] ?? 'n/a'),
            sprintf('Central people in your story: %s.', $rel['core_people'] !== [] ? implode(', ', array_map(static fn(array $p): string => $p['name'] . ' (' . $p['total_days'] . 'd)', array_slice($rel['core_people'], 0, 6))) : 'none tagged yet'),
            sprintf('Dominant emotional threads: %s.', $em['themes'] !== [] ? implode('; ', array_map(static fn(array $t): string => $t['label'] . ' (' . $t['count'] . ')', array_slice($em['themes'], 0, 4))) : 'none extracted'),
            sprintf('Enduring life themes: %s.', $mem['recurring_themes'] !== [] ? '#' . implode(', #', array_map(static fn(array $r): string => $r['tag'], array_slice($mem['recurring_themes'], 0, 6))) : 'none tagged'),
        ];

        $sections = [
            [
                'title' => (string) __('Autobiographical Arc (:from–:to)', ['from' => $meta['earliest_year'], 'to' => $meta['latest_year']]),
                'subtitle' => (string) __('High-level synthesis grounded strictly in your recorded entries, people, and recurring themes'),
                'bullets' => $arcBullets,
                'quotes' => [],
            ],
            [
                'title' => (string) __('Chronological Chapters of Your Story'),
                'subtitle' => (string) __('Year-by-year progression reconstructed from your writings'),
                'bullets' => $chapterBullets,
                'quotes' => array_map(static fn(array $s): array => ['date' => $s['date'], 'label' => 'chapter excerpt', 'text' => $s['summary']], array_slice($supporting, 0, 6)),
            ],
        ];

        return $this->formatAnswer(
            question: $question,
            intent: 'life_story',
            from: $meta['earliest_year'] . '-01-01',
            to: $meta['latest_year'] . '-12-31',
            sampleSize: (int) $meta['entries_analyzed'],
            summary: sprintf(
                'Your documented story spans %d–%d across %d entries (%d written notes) and %d chronological chapters. Enable Local LLM + Evidence mode to turn this deterministic archive into a full narrative biography citing your own dated entries.',
                $meta['earliest_year'],
                $meta['latest_year'],
                $meta['entries_analyzed'],
                $meta['notes_analyzed'],
                count($chapters),
            ),
            observed: array_merge($arcBullets, $chapterBullets),
            hypotheses: ['An autobiography extracted from a journal is always a map of what mattered enough to write down; silences and gaps are part of the story too.'],
            supporting: array_slice($supporting, 0, 12),
            sources: [['type' => 'full_autobiographical_arc', 'entries' => $meta['entries_analyzed'], 'years' => $meta['years_covered']]],
            metrics: ['years_count' => count($chapters), 'entries' => $meta['entries_analyzed'], 'notes' => $meta['notes_analyzed']],
            extraLimitations: ['Strictly grounded in recorded entries; unrecorded years or private moments outside JournalOS are explicitly excluded.'],
            qualitativeSections: $sections,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyAutobiographicalAnswer(string $question, string $intent): array
    {
        return $this->formatAnswer(
            question: $question,
            intent: $intent,
            from: $this->from,
            to: $this->to,
            sampleSize: 0,
            summary: 'No recorded journal entries found in the selected range to build an autobiographical reflection. No facts were invented.',
            observed: [],
            hypotheses: [],
            supporting: [],
            sources: [],
            metrics: ['entries' => 0],
            extraLimitations: ['Record entries and rich notes over time to unlock longitudinal autobiographical insights.'],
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
     * @param  array<int, array{title: string, subtitle: string, bullets: array<int, string>, quotes: array<int, array{date: string, label: string, text: string}>}>  $qualitativeSections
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
     *   limitations: array<int, string>,
     *   qualitative_sections: array<int, array{title: string, subtitle: string, bullets: array<int, string>, quotes: array<int, array{date: string, label: string, text: string}>}>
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
        array $qualitativeSections = [],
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
            'qualitative_sections' => $qualitativeSections,
        ];
    }
}
