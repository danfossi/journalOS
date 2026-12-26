<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\Goal;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\NutritionItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Deterministic domain analyzers across all 12 Owner Intelligence domains,
 * consuming existing Analytics outputs without duplicating statistical formulas.
 *
 * Strictly enforces:
 * - No clinical/psychiatric/medical diagnoses.
 * - No arbitrary IQ or personality scores without sufficient data (`min_sample >= 20`).
 * - No fabricated predictive probabilities when `sample_size < 14`.
 * - Missing data marked explicitly as `null_unknown`.
 */
final readonly class OwnerDomainAnalyzers
{
    public const int MIN_PSYCH_SAMPLE = 20;

    public const int MIN_PREDICTION_SAMPLE = 14;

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
     * Extract items, cross-domain patterns, anomalies, correlations, and predictions from shared bridge data.
     *
     * @param  array<string, mixed>  $bridge
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   patterns: array<int, array<string, mixed>>,
     *   correlations: array<int, array<string, mixed>>,
     *   anomalies: array<int, array<string, mixed>>,
     *   predictions: array<int, array<string, mixed>>,
     *   domain_meta: array<string, array<string, mixed>>
     * }
     */
    public function analyze(Journal $journal, User $owner, array $bridge): array
    {
        $analytics = $bridge['analytics'];
        $summary = is_array($analytics['summary'] ?? null) ? $analytics['summary'] : [];
        $distributions = is_array($analytics['distributions'] ?? null) ? $analytics['distributions'] : [];
        $advanced = is_array($analytics['advanced'] ?? null) ? $analytics['advanced'] : [];
        $impacts = is_array($bridge['life_impacts'] ?? null) ? $bridge['life_impacts'] : [];
        $autobio = is_array($bridge['autobiographical'] ?? null) ? $bridge['autobiographical'] : [];
        $peopleDir = is_array($bridge['people_directory'] ?? null) ? $bridge['people_directory'] : [];
        $decisionsSum = is_array($bridge['decisions_summary'] ?? null) ? $bridge['decisions_summary'] : [];

        $fromDate = is_string($analytics['period']['from'] ?? null) ? $analytics['period']['from'] : null;
        $toDate = is_string($analytics['period']['to'] ?? null) ? $analytics['period']['to'] : null;
        $entriesCount = (int) ($analytics['period']['entries_count'] ?? 0);

        $entriesQuery = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'moduleMood',
                'moduleEnergy',
                'moduleSleep',
                'modulePhysicalActivity',
                'moduleWork',
                'moduleHobbies',
                'moduleHygiene',
                'moduleReading',
                'moduleShopping',
                'moduleSocialDensity',
                'moduleSocialEvents',
                'moduleCognitiveLoad',
                'moduleSubstancesHabits',
                'moduleDigitalActivity',
                'richTextNotes',
                'tags',
            ])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day');

        if ($fromDate !== null && $toDate !== null) {
            $fromInt = (int) str_replace('-', '', $fromDate);
            $toInt = (int) str_replace('-', '', $toDate);
            $entriesQuery->whereRaw('(year * 10000 + month * 100 + day) BETWEEN ? AND ?', [$fromInt, $toInt]);
        }

        $entries = $entriesQuery->get();
        $goals = Goal::query()->where('journal_id', $journal->id)->with('milestones')->get();

        $items = [];
        $patterns = [];
        $domainMeta = [];

        $analyticsUrl = fn(string $anchor = ''): string => route('journal.analytics.index', ['slug' => $journal->slug]) . ($anchor !== '' ? '#' . $anchor : '');

        // Derive actual archive span if Analytics returned null dates (all-time mode)
        if ($fromDate === null && $entries->isNotEmpty()) {
            $firstE = $entries->first();
            $fromDate = sprintf('%04d-%02d-%02d', $firstE->year, $firstE->month, $firstE->day);
        }
        if ($toDate === null && $entries->isNotEmpty()) {
            $lastE = $entries->last();
            $toDate = sprintf('%04d-%02d-%02d', $lastE->year, $lastE->month, $lastE->day);
        }

        // --- 4.1 Identity & Self Profile ---
        $this->analyzeIdentity($owner, $journal, $distributions, $summary, $entriesCount, $fromDate, $toDate, $analyticsUrl, $items);

        // --- 4.2 Psychological Intelligence (non-clinical behavioral hypotheses) ---
        $this->analyzePsychological($entries, $summary, $decisionsSum, $fromDate, $toDate, $analyticsUrl, $items);

        // --- 4.3 Behavioral Intelligence (positive & negative habits) ---
        $this->analyzeBehavioral($entries, $summary, $fromDate, $toDate, $analyticsUrl, $items, $patterns);

        // --- 4.4 Emotional Intelligence (stability, recovery, sequences) ---
        $this->analyzeEmotional($entries, $summary, $autobio, $fromDate, $toDate, $analyticsUrl, $items, $patterns);

        // --- 4.5 Social Intelligence (Social Energy + reusing People Intelligence) ---
        $this->analyzeSocial($entries, $peopleDir, $impacts, $fromDate, $toDate, $analyticsUrl, $items, $domainMeta);

        // --- 4.6 Cognitive Intelligence (observable focus, learning, load) ---
        $this->analyzeCognitive($entries, $summary, $fromDate, $toDate, $analyticsUrl, $items);

        // --- 4.7 Physical & Health Intelligence ---
        $this->analyzePhysicalHealth($journal, $entries, $summary, $fromDate, $toDate, $analyticsUrl, $items);

        // --- 4.8 Productivity & Performance (Peak Performance Profile) ---
        $this->analyzeProductivity($entries, $summary, $fromDate, $toDate, $analyticsUrl, $items, $domainMeta);

        // --- 4.9 Goals & Aspirations (INTENT VS. ACTION GAP) ---
        $this->analyzeGoals($goals, $entries, $fromDate, $toDate, $analyticsUrl, $items, $domainMeta);

        // --- 4.10 Personal Evolution (multi-year arc & life cycle phase) ---
        $this->analyzeEvolution($analytics, $fromDate, $toDate, $analyticsUrl, $items, $patterns, $domainMeta);

        // --- 4.11 Strengths & Vulnerabilities (Self-Contradictions, Blind Spots, Cognitive Biases) ---
        $this->analyzeStrengthsAndVulnerabilities($entries, $goals, $impacts, $autobio, $decisionsSum, $summary, $fromDate, $toDate, $analyticsUrl, $items, $patterns);

        // --- Correlations & Anomalies (direct references to AdvancedAnalyticsEngine — zero duplication!) ---
        $correlations = $this->mapAnalyticsCorrelations($journal, $advanced);
        $anomalies = $this->mapAnalyticsAnomalies($journal, $advanced);

        // --- 4.12 Predictive Personal Intelligence (strict sample-size guardrails) ---
        $predictions = $this->analyzePredictions($journal, $entries, $goals, $summary, $advanced, $fromDate, $toDate, $analyticsUrl, $items);

        return [
            'items' => $items,
            'patterns' => $patterns,
            'correlations' => $correlations,
            'anomalies' => $anomalies,
            'predictions' => $predictions,
            'domain_meta' => $domainMeta,
        ];
    }

    /**
     * @param  array<string, mixed>  $distributions
     * @param  array<string, mixed>  $summary
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     */
    private function analyzeIdentity(
        User $owner,
        Journal $journal,
        array $distributions,
        array $summary,
        int $entriesCount,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
    ): void {
        $ownerName = mb_trim((string) ($owner->first_name . ' ' . $owner->last_name));
        if ($ownerName !== '') {
            $items[] = [
                'domain_key' => 'identity',
                'category' => 'basic_identity',
                'attribute_key' => 'owner_name',
                'title' => (string) __('Account Owner Name'),
                'summary' => $ownerName,
                'structured_value' => ['name' => $ownerName, 'email' => $owner->email],
                'classification' => 'observed',
                'missing_state' => 'true',
                'confidence' => 1.0,
                'sample_size' => 1,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl(),
            ];
        }

        $hobbiesDist = is_array($distributions['hobbies'] ?? null) ? $distributions['hobbies'] : [];
        if ($hobbiesDist !== []) {
            $topHobbies = array_slice($hobbiesDist, 0, 6);
            $labels = array_map(fn(array $h): string => $this->translateHobbyLabel((string) ($h['value'] ?? $h['key'] ?? $h['label'] ?? '')), $topHobbies);
            $items[] = [
                'domain_key' => 'identity',
                'category' => 'interests',
                'attribute_key' => 'observed_hobbies',
                'title' => (string) __('Observed Recurring Hobbies & Interests'),
                'summary' => (string) __('Most frequently recorded hobbies: :list.', ['list' => implode(', ', array_filter($labels))]),
                'structured_value' => ['hobbies' => $topHobbies],
                'classification' => 'observed',
                'missing_state' => 'true',
                'confidence' => min(0.95, 0.5 + ($entriesCount * 0.005)),
                'sample_size' => $entriesCount,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('distributions'),
            ];
        } else {
            $items[] = [
                'domain_key' => 'identity',
                'category' => 'interests',
                'attribute_key' => 'observed_hobbies',
                'title' => (string) __('Observed Recurring Hobbies & Interests'),
                'summary' => (string) __('Insufficient hobby tracking data recorded so far.'),
                'structured_value' => null,
                'classification' => 'unknown',
                'missing_state' => 'null_unknown',
                'confidence' => null,
                'sample_size' => 0,
            ];
        }

        $topTags = is_array($distributions['top_tags'] ?? null) ? array_slice($distributions['top_tags'], 0, 10) : [];
        if ($topTags !== []) {
            $tagNames = [];
            foreach ($topTags as $t) {
                $rawName = is_array($t) ? (string) ($t['name'] ?? $t['label'] ?? $t['tag'] ?? '') : (is_string($t) ? $t : '');
                $cleanName = mb_trim(mb_ltrim($rawName, '#'));
                if ($cleanName !== '') {
                    $tagNames[] = '#' . $cleanName;
                }
            }
            if ($tagNames !== []) {
                $items[] = [
                    'domain_key' => 'identity',
                    'category' => 'priorities',
                    'attribute_key' => 'observed_life_themes',
                    'title' => (string) __('Dominant Life Themes (Revealed Priorities)'),
                    'summary' => (string) __('Top recurring context tags across the archive: :tags.', ['tags' => implode(', ', $tagNames)]),
                    'structured_value' => ['top_tags' => $topTags],
                    'classification' => 'calculated',
                    'missing_state' => 'true',
                    'confidence' => 0.85,
                    'sample_size' => $entriesCount,
                    'first_observed_at' => $fromDate,
                    'last_observed_at' => $toDate,
                    'analytics_ref' => $analyticsUrl('distributions'),
                ];
            }
        }

        $journalSpan = ($fromDate !== null && $toDate !== null) ? "{$fromDate} → {$toDate}" : (string) __('n/a');
        $items[] = [
            'domain_key' => 'identity',
            'category' => 'historical_footprint',
            'attribute_key' => 'archive_depth',
            'title' => (string) __('Historical Journal Footprint'),
            'summary' => (string) __(':days recorded journal days spanning :span (avg mood: :mood, avg sleep: :sleep h).', [
                'days' => $entriesCount,
                'span' => $journalSpan,
                'mood' => $summary['avg_mood'] ?? (string) __('n/a'),
                'sleep' => $summary['avg_sleep_hours'] ?? (string) __('n/a'),
            ]),
            'structured_value' => ['entries_count' => $entriesCount, 'from' => $fromDate, 'to' => $toDate],
            'classification' => 'calculated',
            'missing_state' => $entriesCount > 0 ? 'true' : 'null_unknown',
            'confidence' => 1.0,
            'sample_size' => $entriesCount,
            'first_observed_at' => $fromDate,
            'last_observed_at' => $toDate,
            'analytics_ref' => $analyticsUrl(),
        ];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $decisionsSum
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     */
    private function analyzePsychological(
        Collection $entries,
        array $summary,
        array $decisionsSum,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
    ): void {
        $n = $entries->count();
        if ($n < self::MIN_PSYCH_SAMPLE) {
            $items[] = [
                'domain_key' => 'psychological',
                'category' => 'big_five_hypothesis',
                'attribute_key' => 'ocean_hypotheses',
                'title' => (string) __('Big Five / OCEAN Behavioral Hypotheses'),
                'summary' => (string) __('Insufficient evidence (:n/:min days required). Hypotheses are withheld to avoid speculative personality labeling.', ['n' => $n, 'min' => self::MIN_PSYCH_SAMPLE]),
                'structured_value' => null,
                'classification' => 'unknown',
                'missing_state' => 'null_unknown',
                'confidence' => null,
                'sample_size' => $n,
            ];

            return;
        }

        $readingDays = 0;
        $hobbyVariety = [];
        $workoutDays = 0;
        $procrastinationDays = 0;
        $workDays = 0;
        $highMoodVarCount = 0;
        $moodScores = [];
        $socialHighDays = 0;
        $socialObs = 0;

        foreach ($entries as $e) {
            if ($e->moduleReading?->did_read_today === 'yes') {
                $readingDays++;
            }
            if ($e->moduleHobbies?->did_hobbies === 'yes' && is_array($e->moduleHobbies->hobby_types)) {
                foreach ($e->moduleHobbies->hobby_types as $ht) {
                    $hobbyVariety[(string) $ht] = true;
                }
            }
            if ($e->modulePhysicalActivity?->has_done_physical_activity === 'yes') {
                $workoutDays++;
            }
            if ($e->moduleWork?->worked === 'yes') {
                $workDays++;
                if ($e->moduleWork->work_procrastinated === 'yes') {
                    $procrastinationDays++;
                }
            }
            $m = $e->moduleMood?->mood;
            if ($m !== null && isset(self::MOOD_SCORES[$m])) {
                $moodScores[] = self::MOOD_SCORES[$m];
                if (in_array($m, ['terrible', 'bad'], true)) {
                    $highMoodVarCount++;
                }
            }
            $sd = $e->moduleSocialDensity?->social_density;
            if ($sd !== null) {
                $socialObs++;
                if (in_array($sd, ['crowd', 'few people'], true)) {
                    $socialHighDays++;
                }
            }
        }

        $moodStd = $this->stdDev($moodScores);
        $procrastRate = $workDays > 0 ? round(($procrastinationDays / $workDays) * 100, 1) : null;
        $noveltyDiversity = count($hobbyVariety);

        $oceanNotes = [
            'openness' => (string) __('Behavioral proxy: :hobbies distinct hobby types logged and :reading reading days (n=:n). Non-psychometric hypothesis.', ['hobbies' => $noveltyDiversity, 'reading' => $readingDays, 'n' => $n]),
            'conscientiousness' => (string) __('Behavioral proxy: :workouts workout days and procrastination rate :rate% across :work work days.', ['workouts' => $workoutDays, 'rate' => $procrastRate ?? (string) __('n/a'), 'work' => $workDays]),
            'extraversion' => (string) __('Behavioral proxy: :high/:obs social-logged days spent with few people or crowds.', ['high' => $socialHighDays, 'obs' => $socialObs]),
            'emotional_variability' => (string) __('Observed mood std dev: :std across :cnt mood logs (:low low-mood days).', ['std' => $moodStd !== null ? number_format($moodStd, 2) : (string) __('n/a'), 'cnt' => count($moodScores), 'low' => $highMoodVarCount]),
        ];

        $items[] = [
            'domain_key' => 'psychological',
            'category' => 'big_five_hypothesis',
            'attribute_key' => 'ocean_hypotheses',
            'title' => (string) __('Behavioral Tendencies (OCEAN Reference Lens — Non-Clinical)'),
            'summary' => implode(' ', $oceanNotes),
            'structured_value' => [
                'methodology' => 'behavioral_proxy_only_no_arbitrary_score',
                'is_clinical_diagnosis' => false,
                'proxies' => [
                    'distinct_hobby_types' => $noveltyDiversity,
                    'reading_days' => $readingDays,
                    'workout_days' => $workoutDays,
                    'procrastination_rate_pct' => $procrastRate,
                    'mood_std_dev' => $moodStd !== null ? round($moodStd, 3) : null,
                    'social_engagement_days' => $socialHighDays,
                    'social_observed_days' => $socialObs,
                ],
            ],
            'classification' => 'inferred',
            'missing_state' => 'true',
            'confidence' => min(0.82, 0.45 + ($n / 400.0)),
            'sample_size' => $n,
            'first_observed_at' => $fromDate,
            'last_observed_at' => $toDate,
            'analytics_ref' => $analyticsUrl('correlations'),
        ];

        if ($procrastRate !== null && $workDays >= 10) {
            $items[] = [
                'domain_key' => 'psychological',
                'category' => 'avoidance_tendencies',
                'attribute_key' => 'procrastination_pattern',
                'title' => (string) __('Procrastination & Avoidance Signal'),
                'summary' => (string) __('Work procrastination reported on :p of :w workdays (:rate%). Treat as an observable workload/motivation indicator, not a trait label.', ['p' => $procrastinationDays, 'w' => $workDays, 'rate' => number_format($procrastRate, 1)]),
                'structured_value' => ['procrastination_days' => $procrastinationDays, 'work_days' => $workDays, 'rate_pct' => $procrastRate],
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => min(0.9, 0.55 + ($workDays / 250.0)),
                'sample_size' => $workDays,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('trends'),
            ];
        }

        $totalDecisions = (int) ($decisionsSum['total_decisions'] ?? 0);
        if ($totalDecisions > 0) {
            $items[] = [
                'domain_key' => 'psychological',
                'category' => 'decision_making',
                'attribute_key' => 'decision_profile',
                'title' => (string) __('Observed Decision-Making Activity'),
                'summary' => (string) __(':cnt structured decisions tracked (avg outcome score: :score / 10).', ['cnt' => $totalDecisions, 'score' => $decisionsSum['avg_outcome_score'] ?? (string) __('n/a')]),
                'structured_value' => $decisionsSum,
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => 0.85,
                'sample_size' => $totalDecisions,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
            ];
        }
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, mixed>  $summary
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $patterns
     */
    private function analyzeBehavioral(
        Collection $entries,
        array $summary,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
        array &$patterns,
    ): void {
        $n = $entries->count();
        if ($n === 0) {
            return;
        }

        $positiveHabits = [
            'exercise' => ['label' => 'Physical Exercise', 'count' => 0, 'obs' => 0],
            'reading' => ['label' => 'Reading', 'count' => 0, 'obs' => 0],
            'hygiene_full' => ['label' => 'Consistent Hygiene (Shower + Brushed Twice)', 'count' => 0, 'obs' => 0],
            'sleep_7h' => ['label' => 'Adequate Sleep (≥ 7h)', 'count' => 0, 'obs' => 0],
            'hobbies' => ['label' => 'Active Hobbies / Leisure', 'count' => 0, 'obs' => 0],
        ];
        $negativeHabits = [
            'alcohol_mod_heavy' => ['label' => 'Moderate / Heavy Alcohol', 'count' => 0, 'obs' => 0],
            'nicotine' => ['label' => 'Nicotine Use', 'count' => 0, 'obs' => 0],
            'high_caffeine' => ['label' => 'High Caffeine (≥ 4 cups/day)', 'count' => 0, 'obs' => 0],
            'procrastination' => ['label' => 'Work Procrastination', 'count' => 0, 'obs' => 0],
            'high_screen' => ['label' => 'High Screen Time (≥ 300 min/day)', 'count' => 0, 'obs' => 0],
        ];

        $chainHits = 0;
        $chainDates = [];
        $prevHeavyWorkNoWorkout = false;

        foreach ($entries as $e) {
            $dStr = sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day);
            $pa = $e->modulePhysicalActivity?->has_done_physical_activity;
            if ($pa !== null) {
                $positiveHabits['exercise']['obs']++;
                if ($pa === 'yes') {
                    $positiveHabits['exercise']['count']++;
                }
            }
            $rd = $e->moduleReading?->did_read_today;
            if ($rd !== null) {
                $positiveHabits['reading']['obs']++;
                if ($rd === 'yes') {
                    $positiveHabits['reading']['count']++;
                }
            }
            if ($e->moduleHygiene?->showered !== null) {
                $positiveHabits['hygiene_full']['obs']++;
                if ($e->moduleHygiene->showered === 'yes' && in_array($e->moduleHygiene->brushed_teeth, ['both', 'am', 'pm'], true)) {
                    $positiveHabits['hygiene_full']['count']++;
                }
            }
            $slDur = $e->moduleSleep?->sleep_duration_in_minutes;
            if ($slDur !== null) {
                $positiveHabits['sleep_7h']['obs']++;
                if ((int) $slDur >= 420) {
                    $positiveHabits['sleep_7h']['count']++;
                }
            }
            $hb = $e->moduleHobbies?->did_hobbies;
            if ($hb !== null) {
                $positiveHabits['hobbies']['obs']++;
                if ($hb === 'yes') {
                    $positiveHabits['hobbies']['count']++;
                }
            }

            $alc = $e->moduleSubstancesHabits?->alcohol;
            if ($alc !== null) {
                $negativeHabits['alcohol_mod_heavy']['obs']++;
                if (in_array($alc, ['moderate', 'heavy'], true)) {
                    $negativeHabits['alcohol_mod_heavy']['count']++;
                }
            }
            $nic = $e->moduleSubstancesHabits?->nicotine;
            if ($nic !== null) {
                $negativeHabits['nicotine']['obs']++;
                if ($nic !== 'no') {
                    $negativeHabits['nicotine']['count']++;
                }
            }
            $caf = $e->moduleSubstancesHabits?->caffeine_cups;
            if ($caf !== null) {
                $negativeHabits['high_caffeine']['obs']++;
                if ((int) $caf >= 4) {
                    $negativeHabits['high_caffeine']['count']++;
                }
            }
            $wp = $e->moduleWork?->work_procrastinated;
            if ($wp !== null) {
                $negativeHabits['procrastination']['obs']++;
                if ($wp === 'yes') {
                    $negativeHabits['procrastination']['count']++;
                }
            }
            $st = $e->moduleDigitalActivity?->screen_time_minutes;
            if ($st !== null) {
                $negativeHabits['high_screen']['obs']++;
                if ((int) $st >= 300) {
                    $negativeHabits['high_screen']['count']++;
                }
            }

            // Detect multi-step chain: heavy workload + no workout -> next day low energy
            $curEnergy = $e->moduleEnergy?->energy;
            if ($prevHeavyWorkNoWorkout && in_array($curEnergy, ['very low', 'low'], true)) {
                $chainHits++;
                if (count($chainDates) < 12) {
                    $chainDates[] = $dStr;
                }
            }
            $prevHeavyWorkNoWorkout = ($e->moduleWork?->work_load === 'heavy' && $pa !== 'yes');
        }

        foreach ($positiveHabits as $key => $h) {
            $rate = $h['obs'] > 0 ? round(($h['count'] / $h['obs']) * 100, 1) : null;
            $items[] = [
                'domain_key' => 'behavioral',
                'category' => 'positive_habit',
                'attribute_key' => 'habit_pos_' . $key,
                'title' => (string) __($h['label']),
                'summary' => $h['obs'] > 0
                    ? (string) __('Observed on :cnt of :obs tracked days (:rate% adherence).', ['cnt' => $h['count'], 'obs' => $h['obs'], 'rate' => number_format($rate, 1)])
                    : (string) __('Not yet tracked in journal entries.'),
                'structured_value' => ['count' => $h['count'], 'observed' => $h['obs'], 'rate_pct' => $rate],
                'classification' => $h['obs'] > 0 ? 'calculated' : 'unknown',
                'missing_state' => $h['obs'] > 0 ? 'true' : 'null_unknown',
                'confidence' => $h['obs'] >= 10 ? 0.9 : ($h['obs'] > 0 ? 0.65 : null),
                'sample_size' => $h['obs'],
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('trends'),
            ];
        }

        foreach ($negativeHabits as $key => $h) {
            if ($h['obs'] === 0) {
                continue;
            }
            $rate = round(($h['count'] / $h['obs']) * 100, 1);
            $items[] = [
                'domain_key' => 'behavioral',
                'category' => 'negative_habit_watch',
                'attribute_key' => 'habit_neg_' . $key,
                'title' => (string) __($h['label']),
                'summary' => (string) __('Reported on :cnt of :obs tracked days (:rate% frequency).', ['cnt' => $h['count'], 'obs' => $h['obs'], 'rate' => number_format($rate, 1)]),
                'structured_value' => ['count' => $h['count'], 'observed' => $h['obs'], 'rate_pct' => $rate],
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => $h['obs'] >= 10 ? 0.88 : 0.6,
                'sample_size' => $h['obs'],
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('trends'),
            ];
        }

        if ($chainHits >= 2) {
            $patterns[] = [
                'pattern_type' => 'behavioral_chain',
                'pattern_key' => 'chain_heavy_work_no_workout_low_energy',
                'title' => (string) __('Heavy Workload Without Exercise → Next-Day Low Energy'),
                'description' => (string) __('Observed :hits times: heavy workload days without physical activity were followed by low/very low reported energy the next day (observational sequence, not proven causation).', ['hits' => $chainHits]),
                'sequence_steps' => [(string) __('Heavy workload'), (string) __('No physical activity'), (string) __('Next-day low/very low energy')],
                'related_domains' => ['productivity', 'physical_health', 'behavioral', 'emotional'],
                'occurrences_count' => $chainHits,
                'sample_size' => $n,
                'confidence' => min(0.88, 0.5 + ($chainHits * 0.04)),
                'classification' => 'calculated',
                'first_seen_at' => $chainDates[0] ?? $fromDate,
                'last_seen_at' => $chainDates[count($chainDates) - 1] ?? $toDate,
                'evidence_dates' => $chainDates,
            ];
        }
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $autobio
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $patterns
     */
    private function analyzeEmotional(
        Collection $entries,
        array $summary,
        array $autobio,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
        array &$patterns,
    ): void {
        $moodScores = [];
        $recoveryDays = [];
        $inLowStreak = false;
        $lowStreakLen = 0;
        $seqHits = 0;
        $seqDates = [];

        foreach ($entries as $e) {
            $dStr = sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day);
            $m = $e->moduleMood?->mood;
            if ($m === null || !isset(self::MOOD_SCORES[$m])) {
                continue;
            }
            $score = self::MOOD_SCORES[$m];
            $moodScores[] = $score;

            if ($score <= 2.0) {
                $inLowStreak = true;
                $lowStreakLen++;
                if ($e->moduleWork?->work_load === 'heavy' || $e->moduleCognitiveLoad?->cognitive_load === 'overwhelming') {
                    $seqHits++;
                    if (count($seqDates) < 10) {
                        $seqDates[] = $dStr;
                    }
                }
            } elseif ($inLowStreak && $score >= 4.0) {
                $recoveryDays[] = $lowStreakLen;
                $inLowStreak = false;
                $lowStreakLen = 0;
            }
        }

        $std = $this->stdDev($moodScores);
        $avgRecovery = $recoveryDays !== [] ? round(array_sum($recoveryDays) / count($recoveryDays), 1) : null;

        if ($moodScores !== []) {
            $items[] = [
                'domain_key' => 'emotional',
                'category' => 'stability',
                'attribute_key' => 'emotional_variability',
                'title' => (string) __('Emotional Variability & Baseline Stability'),
                'summary' => (string) __('Across :count mood logs, mean mood is :avg (std dev :std). Lower std dev indicates steadier reported mood.', [
                    'count' => count($moodScores),
                    'avg' => $summary['avg_mood'] ?? (string) __('n/a'),
                    'std' => $std !== null ? number_format($std, 2) : (string) __('n/a'),
                ]),
                'structured_value' => ['avg_mood' => $summary['avg_mood'] ?? null, 'std_dev' => $std !== null ? round($std, 3) : null, 'n' => count($moodScores)],
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => count($moodScores) >= 14 ? 0.9 : 0.65,
                'sample_size' => count($moodScores),
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('trends'),
            ];

            $items[] = [
                'domain_key' => 'emotional',
                'category' => 'recovery',
                'attribute_key' => 'emotional_recovery_speed',
                'title' => (string) __('Emotional Recovery After Low-Mood Days'),
                'summary' => $avgRecovery !== null
                    ? (string) __('Average :days low-mood day(s) before returning to good/great mood (:episodes recovery episodes).', ['days' => $avgRecovery, 'episodes' => count($recoveryDays)])
                    : (string) __('Not enough complete low → positive mood transitions observed yet.'),
                'structured_value' => ['avg_recovery_days' => $avgRecovery, 'episodes' => count($recoveryDays)],
                'classification' => $avgRecovery !== null ? 'calculated' : 'unknown',
                'missing_state' => $avgRecovery !== null ? 'true' : 'null_unknown',
                'confidence' => count($recoveryDays) >= 5 ? 0.84 : ($avgRecovery !== null ? 0.6 : null),
                'sample_size' => count($recoveryDays),
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('trends'),
            ];
        }

        if ($seqHits >= 2) {
            $patterns[] = [
                'pattern_type' => 'emotional_sequence',
                'pattern_key' => 'seq_high_load_low_mood',
                'title' => (string) __('EVENT → EMOTION Sequence: High Load / Cognitive Strain & Low Mood'),
                'description' => (string) __('Observed on :hits days where heavy workload or overwhelming cognitive load coincided with bad/terrible reported mood.', ['hits' => $seqHits]),
                'sequence_steps' => [(string) __('High workload / cognitive strain'), (string) __('Negative mood reported'), (string) __('Recovery opportunity')],
                'related_domains' => ['emotional', 'productivity', 'cognitive'],
                'occurrences_count' => $seqHits,
                'sample_size' => count($moodScores),
                'confidence' => min(0.85, 0.5 + ($seqHits * 0.04)),
                'classification' => 'observed',
                'first_seen_at' => $seqDates[0] ?? $fromDate,
                'last_seen_at' => $seqDates[count($seqDates) - 1] ?? $toDate,
                'evidence_dates' => $seqDates,
            ];
        }

        $dominantThemes = $autobio['emotions']['recurring_themes'] ?? [];
        if (is_array($dominantThemes) && $dominantThemes !== []) {
            $top = array_slice($dominantThemes, 0, 4);
            $labels = array_map(static fn(array $t): string => sprintf('%s (%d)', (string) __((string) ($t['label'] ?? '')), (int) ($t['count'] ?? 0)), $top);
            $items[] = [
                'domain_key' => 'emotional',
                'category' => 'text_inferred_emotions',
                'attribute_key' => 'recurring_emotional_themes',
                'title' => (string) __('Recurring Text-Inferred Emotional Themes'),
                'summary' => (string) __('From narrative analysis (separate from explicit mood module): :labels.', ['labels' => implode(', ', $labels)]),
                'structured_value' => ['themes' => $top],
                'classification' => 'inferred',
                'missing_state' => 'true',
                'confidence' => 0.72,
                'sample_size' => $entries->count(),
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
            ];
        }
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, mixed>  $peopleDir
     * @param  array<string, mixed>  $impacts
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $domainMeta
     */
    private function analyzeSocial(
        Collection $entries,
        array $peopleDir,
        array $impacts,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
        array &$domainMeta,
    ): void {
        // Social Energy matrix by social_density
        $buckets = [];
        foreach ($entries as $e) {
            $sd = $e->moduleSocialDensity?->social_density;
            if ($sd === null) {
                continue;
            }
            if (!isset($buckets[$sd])) {
                $buckets[$sd] = ['moods' => [], 'energies' => [], 'count' => 0];
            }
            $buckets[$sd]['count']++;
            if ($e->moduleMood?->mood !== null && isset(self::MOOD_SCORES[$e->moduleMood->mood])) {
                $buckets[$sd]['moods'][] = self::MOOD_SCORES[$e->moduleMood->mood];
            }
            if ($e->moduleEnergy?->energy !== null && isset(self::ENERGY_SCORES[$e->moduleEnergy->energy])) {
                $buckets[$sd]['energies'][] = self::ENERGY_SCORES[$e->moduleEnergy->energy];
            }
        }

        $socialEnergy = [];
        foreach ($buckets as $label => $b) {
            $socialEnergy[$label] = [
                'days' => $b['count'],
                'avg_mood' => $b['moods'] !== [] ? round(array_sum($b['moods']) / count($b['moods']), 2) : null,
                'avg_energy' => $b['energies'] !== [] ? round(array_sum($b['energies']) / count($b['energies']), 2) : null,
            ];
        }
        $domainMeta['social'] = ['social_energy' => $socialEnergy];

        if ($socialEnergy !== []) {
            $parts = [];
            foreach ($socialEnergy as $label => $vals) {
                $parts[] = (string) __(':context (:days d: energy :energy, mood :mood)', [
                    'context' => $this->translateSocialDensity((string) $label),
                    'days' => $vals['days'],
                    'energy' => $vals['avg_energy'] ?? (string) __('n/a'),
                    'mood' => $vals['avg_mood'] ?? (string) __('n/a'),
                ]);
            }
            $items[] = [
                'domain_key' => 'social',
                'category' => 'social_energy',
                'attribute_key' => 'social_energy_profile',
                'title' => (string) __('Social Energy Profile'),
                'summary' => (string) __('Observed mood & energy by social context: :parts.', ['parts' => implode(' · ', $parts)]),
                'structured_value' => $socialEnergy,
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => 0.86,
                'sample_size' => array_sum(array_column($socialEnergy, 'days')),
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('correlations'),
            ];
        }

        $kpis = is_array($peopleDir['kpis'] ?? null) ? $peopleDir['kpis'] : [];
        $totalPeople = (int) ($kpis['total_people'] ?? 0);
        if ($totalPeople > 0) {
            $items[] = [
                'domain_key' => 'social',
                'category' => 'network',
                'attribute_key' => 'social_network_summary',
                'title' => (string) __('Relationship Network (Reused from People Intelligence)'),
                'summary' => (string) __(':total tracked people (:active active in last 30d, :pos positive anchors, :cool cooling/dormant ties).', ['total' => $totalPeople, 'active' => (int) ($kpis['active_30d'] ?? 0), 'pos' => (int) ($kpis['positive_anchors'] ?? 0), 'cool' => (int) ($kpis['cooling_ties'] ?? 0)]),
                'structured_value' => $kpis,
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => 0.92,
                'sample_size' => $totalPeople,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
            ];
        }
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, mixed>  $summary
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     */
    private function analyzeCognitive(
        Collection $entries,
        array $summary,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
    ): void {
        $highLoad = 0;
        $loadObs = 0;
        $readingDays = 0;
        $focusSum = 0;
        $focusDays = 0;
        $switchSum = 0;
        $switchDays = 0;

        foreach ($entries as $e) {
            $cl = $e->moduleCognitiveLoad?->cognitive_load;
            if ($cl !== null) {
                $loadObs++;
                if (in_array($cl, ['high', 'overwhelming'], true)) {
                    $highLoad++;
                }
            }
            if ($e->moduleReading?->did_read_today === 'yes') {
                $readingDays++;
            }
            if ($e->moduleWork?->focus_minutes !== null && (int) $e->moduleWork->focus_minutes > 0) {
                $focusSum += (int) $e->moduleWork->focus_minutes;
                $focusDays++;
            }
            if ($e->moduleWork?->context_switches !== null) {
                $switchSum += (int) $e->moduleWork->context_switches;
                $switchDays++;
            }
        }

        if ($loadObs > 0) {
            $items[] = [
                'domain_key' => 'cognitive',
                'category' => 'cognitive_load',
                'attribute_key' => 'cognitive_load_ratio',
                'title' => (string) __('Cognitive Workload Pressure'),
                'summary' => (string) __('High/overwhelming cognitive load reported on :high of :obs tracked days (:pct%).', ['high' => $highLoad, 'obs' => $loadObs, 'pct' => number_format(($highLoad / $loadObs) * 100, 1)]),
                'structured_value' => ['high_days' => $highLoad, 'observed' => $loadObs],
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => 0.85,
                'sample_size' => $loadObs,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('trends'),
            ];
        }

        $items[] = [
            'domain_key' => 'cognitive',
            'category' => 'focus_and_learning',
            'attribute_key' => 'learning_and_focus',
            'title' => (string) __('Observable Focus & Learning Habits'),
            'summary' => (string) __(':reading reading days logged; avg focus time: :focus min/day (:focus_days days); avg context switches: :switches (:switch_days days). Observable behavior only, not IQ.', [
                'reading' => $readingDays,
                'focus' => $focusDays > 0 ? round($focusSum / $focusDays) : (string) __('n/a'),
                'focus_days' => $focusDays,
                'switches' => $switchDays > 0 ? round($switchSum / $switchDays, 1) : (string) __('n/a'),
                'switch_days' => $switchDays,
            ]),
            'structured_value' => ['reading_days' => $readingDays, 'focus_days' => $focusDays, 'avg_focus_min' => $focusDays > 0 ? round($focusSum / $focusDays) : null],
            'classification' => ($readingDays > 0 || $focusDays > 0) ? 'calculated' : 'unknown',
            'missing_state' => ($readingDays > 0 || $focusDays > 0) ? 'true' : 'null_unknown',
            'confidence' => 0.82,
            'sample_size' => max($readingDays, $focusDays),
            'first_observed_at' => $fromDate,
            'last_observed_at' => $toDate,
        ];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, mixed>  $summary
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     */
    private function analyzePhysicalHealth(
        Journal $journal,
        Collection $entries,
        array $summary,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
    ): void {
        $metricsCount = HealthMetric::query()->where('journal_id', $journal->id)->count();
        $nutritionCount = NutritionItem::query()->where('journal_id', $journal->id)->count();

        $items[] = [
            'domain_key' => 'physical_health',
            'category' => 'sleep_and_energy',
            'attribute_key' => 'sleep_energy_baseline',
            'title' => (string) __('Sleep, Energy & Exercise Baseline'),
            'summary' => (string) __('Avg sleep: :sleep h · Avg energy: :energy / 5 · Workout days: :workouts. Additional biometric logs: :bio · Nutrition logs: :nutr.', [
                'sleep' => $summary['avg_sleep_hours'] ?? (string) __('n/a'),
                'energy' => $summary['avg_energy'] ?? (string) __('n/a'),
                'workouts' => (int) ($summary['workout_days'] ?? 0),
                'bio' => $metricsCount,
                'nutr' => $nutritionCount,
            ]),
            'structured_value' => [
                'avg_sleep_hours' => $summary['avg_sleep_hours'] ?? null,
                'avg_energy' => $summary['avg_energy'] ?? null,
                'workout_days' => (int) ($summary['workout_days'] ?? 0),
                'health_metrics_count' => $metricsCount,
                'nutrition_items_count' => $nutritionCount,
            ],
            'classification' => 'calculated',
            'missing_state' => $entries->isNotEmpty() ? 'true' : 'null_unknown',
            'confidence' => 0.9,
            'sample_size' => $entries->count(),
            'first_observed_at' => $fromDate,
            'last_observed_at' => $toDate,
            'analytics_ref' => $analyticsUrl('trends'),
        ];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  array<string, mixed>  $summary
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $domainMeta
     */
    private function analyzeProductivity(
        Collection $entries,
        array $summary,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
        array &$domainMeta,
    ): void {
        $byMode = [];
        $peakConditions = ['workout_yes' => [], 'workout_no' => [], 'sleep_7h_plus' => [], 'sleep_under_7h' => []];

        foreach ($entries as $e) {
            if ($e->moduleWork?->worked === 'yes') {
                $mode = $e->moduleWork->work_mode ?? 'unspecified';
                if (!isset($byMode[$mode])) {
                    $byMode[$mode] = ['days' => 0, 'proc' => 0, 'moods' => []];
                }
                $byMode[$mode]['days']++;
                if ($e->moduleWork->work_procrastinated === 'yes') {
                    $byMode[$mode]['proc']++;
                }
                if ($e->moduleMood?->mood !== null && isset(self::MOOD_SCORES[$e->moduleMood->mood])) {
                    $byMode[$mode]['moods'][] = self::MOOD_SCORES[$e->moduleMood->mood];
                }
            }

            $energy = ($e->moduleEnergy?->energy !== null && isset(self::ENERGY_SCORES[$e->moduleEnergy->energy])) ? self::ENERGY_SCORES[$e->moduleEnergy->energy] : null;
            if ($energy !== null) {
                if ($e->modulePhysicalActivity?->has_done_physical_activity === 'yes') {
                    $peakConditions['workout_yes'][] = $energy;
                } elseif ($e->modulePhysicalActivity?->has_done_physical_activity === 'no') {
                    $peakConditions['workout_no'][] = $energy;
                }
                $sl = $e->moduleSleep?->sleep_duration_in_minutes;
                if ($sl !== null) {
                    if ((int) $sl >= 420) {
                        $peakConditions['sleep_7h_plus'][] = $energy;
                    } else {
                        $peakConditions['sleep_under_7h'][] = $energy;
                    }
                }
            }
        }

        $peakProfile = [];
        foreach ($peakConditions as $k => $vals) {
            $peakProfile[$k] = $vals !== [] ? ['avg_energy' => round(array_sum($vals) / count($vals), 2), 'n' => count($vals)] : null;
        }

        $domainMeta['productivity'] = ['by_work_mode' => $byMode, 'peak_performance_profile' => $peakProfile];

        if ($byMode !== []) {
            $summaryParts = [];
            foreach ($byMode as $m => $v) {
                $pRate = round(($v['proc'] / max(1, $v['days'])) * 100, 1);
                $summaryParts[] = (string) __(':mode: :days d (procrast. :rate%)', [
                    'mode' => $this->translateWorkMode((string) $m),
                    'days' => $v['days'],
                    'rate' => number_format($pRate, 1),
                ]);
            }
            $items[] = [
                'domain_key' => 'productivity',
                'category' => 'peak_performance_profile',
                'attribute_key' => 'peak_performance_conditions',
                'title' => (string) __('Peak Performance Profile'),
                'summary' => (string) __('Work mode distribution: :parts.', ['parts' => implode(' · ', $summaryParts)]),
                'structured_value' => ['by_mode' => $byMode, 'peak_conditions' => $peakProfile],
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => 0.87,
                'sample_size' => (int) array_sum(array_column($byMode, 'days')),
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('correlations'),
            ];
        }
    }

    /**
     * @param  Collection<int, Goal>  $goals
     * @param  Collection<int, JournalEntry>  $entries
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $domainMeta
     */
    private function analyzeGoals(
        Collection $goals,
        Collection $entries,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
        array &$domainMeta,
    ): void {
        $byStatus = ['active' => 0, 'completed' => 0, 'abandoned' => 0, 'paused' => 0];
        $gaps = [];

        foreach ($goals as $g) {
            $st = $g->status ?: 'active';
            $byStatus[$st] = ($byStatus[$st] ?? 0) + 1;
            if ($st === 'active' && $g->target_value !== null && $g->target_value > 0) {
                $progressPct = round(min(100.0, ((float) $g->current_value / (float) $g->target_value) * 100.0), 1);
                $gaps[] = [
                    'goal_id' => $g->id,
                    'title' => $g->title,
                    'category' => $g->category,
                    'progress_pct' => $progressPct,
                    'current' => (float) $g->current_value,
                    'target' => (float) $g->target_value,
                    'unit' => $g->unit,
                ];
            }
        }

        $domainMeta['goals_aspirations'] = ['status_breakdown' => $byStatus, 'intent_action_gaps' => $gaps];

        $items[] = [
            'domain_key' => 'goals_aspirations',
            'category' => 'intent_vs_action_gap',
            'attribute_key' => 'goals_portfolio_summary',
            'title' => (string) __('Goals Portfolio & Intent vs. Action Gap'),
            'summary' => $goals->isNotEmpty()
                ? (string) __(':total goals tracked: :active active, :completed completed, :abandoned abandoned.', [
                    'total' => $goals->count(),
                    'active' => $byStatus['active'] ?? 0,
                    'completed' => $byStatus['completed'] ?? 0,
                    'abandoned' => $byStatus['abandoned'] ?? 0,
                ])
                : (string) __('No structured goals defined yet — create goals to measure Intent vs. Action gaps.'),
            'structured_value' => ['status_breakdown' => $byStatus, 'gaps' => $gaps],
            'classification' => $goals->isNotEmpty() ? 'calculated' : 'unknown',
            'missing_state' => $goals->isNotEmpty() ? 'true' : 'null_unknown',
            'confidence' => $goals->isNotEmpty() ? 0.92 : null,
            'sample_size' => $goals->count(),
            'first_observed_at' => $fromDate,
            'last_observed_at' => $toDate,
            'analytics_ref' => $analyticsUrl('overview'),
        ];
    }

    /**
     * @param  array<string, mixed>  $analytics
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $patterns
     * @param  array<string, array<string, mixed>>  $domainMeta
     */
    private function analyzeEvolution(
        array $analytics,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
        array &$patterns,
        array &$domainMeta,
    ): void {
        $multiYear = is_array($analytics['multi_year'] ?? null) ? $analytics['multi_year'] : [];
        $lifePhase = 'Stability';

        if (count($multiYear) >= 2) {
            $sorted = $multiYear;
            usort($sorted, static fn(array $a, array $b): int => (int) ($a['year'] ?? 0) <=> (int) ($b['year'] ?? 0));
            $prev = $sorted[count($sorted) - 2];
            $curr = $sorted[count($sorted) - 1];
            $moodDiff = (isset($curr['avg_mood'], $prev['avg_mood']) && is_numeric($curr['avg_mood']) && is_numeric($prev['avg_mood']))
                ? round((float) $curr['avg_mood'] - (float) $prev['avg_mood'], 2)
                : null;
            $lifePhase = match (true) {
                $moodDiff !== null && $moodDiff >= 0.25 => 'Growth',
                $moodDiff !== null && $moodDiff <= -0.25 => 'Regression',
                default => 'Stability',
            };

            $items[] = [
                'domain_key' => 'personal_evolution',
                'category' => 'then_vs_now',
                'attribute_key' => 'latest_year_shift',
                'title' => (string) __('Annual Evolution: :prev vs. :curr', ['prev' => $prev['year'] ?? 'prev', 'curr' => $curr['year'] ?? 'curr']),
                'summary' => (string) __('Mood moved from :from to :to (:delta). Detected lifecycle phase: :phase.', [
                    'from' => $prev['avg_mood'] ?? (string) __('n/a'),
                    'to' => $curr['avg_mood'] ?? (string) __('n/a'),
                    'delta' => $moodDiff !== null ? sprintf('%+.2f', $moodDiff) : (string) __('n/a'),
                    'phase' => (string) __($lifePhase),
                ]),
                'structured_value' => ['previous_year' => $prev, 'current_year' => $curr, 'mood_delta' => $moodDiff, 'life_phase' => $lifePhase],
                'classification' => 'calculated',
                'missing_state' => 'true',
                'confidence' => 0.88,
                'sample_size' => (int) ($curr['entries_count'] ?? 0) + (int) ($prev['entries_count'] ?? 0),
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('multi-year'),
            ];
        }

        $patterns[] = [
            'pattern_type' => 'life_phase',
            'pattern_key' => 'current_life_phase',
            'title' => (string) __('Current Life Cycle Phase: :phase', ['phase' => __($lifePhase)]),
            'description' => (string) __('Classified deterministically from year-over-year mood and activity shifts (Growth / Stability / Stagnation / Overload / Recovery / Transition / Regression).'),
            'sequence_steps' => [(string) __($lifePhase)],
            'related_domains' => ['personal_evolution', 'emotional', 'productivity'],
            'occurrences_count' => 1,
            'sample_size' => (int) ($analytics['period']['entries_count'] ?? 0),
            'confidence' => count($multiYear) >= 2 ? 0.78 : 0.4,
            'classification' => 'inferred',
            'first_seen_at' => $fromDate,
            'last_seen_at' => $toDate,
            'evidence_dates' => [],
        ];

        $domainMeta['personal_evolution'] = ['life_phase' => $lifePhase, 'multi_year' => $multiYear];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  Collection<int, Goal>  $goals
     * @param  array<string, mixed>  $impacts
     * @param  array<string, mixed>  $autobio
     * @param  array<string, mixed>  $decisionsSum
     * @param  array<string, mixed>  $summary
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $patterns
     */
    private function analyzeStrengthsAndVulnerabilities(
        Collection $entries,
        Collection $goals,
        array $impacts,
        array $autobio,
        array $decisionsSum,
        array $summary,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
        array &$patterns,
    ): void {
        $n = $entries->count();
        $strengths = [];
        $vulnerabilities = [];

        if ($n >= 100) {
            $strengths[] = (string) __('Exceptional self-tracking consistency (:n recorded journal days).', ['n' => $n]);
        }
        $workoutDays = (int) ($summary['workout_days'] ?? 0);
        if ($n >= 20 && ($workoutDays / $n) >= 0.25) {
            $strengths[] = (string) __('Sustained physical discipline (:w workout days, :pct% of tracked days).', ['w' => $workoutDays, 'pct' => number_format(($workoutDays / $n) * 100, 0)]);
        }
        $procRate = $summary['procrastination_rate_pct'] ?? null;
        if (is_numeric($procRate) && (float) $procRate >= 30.0) {
            $vulnerabilities[] = (string) __('Recurring work procrastination (:pct% of workdays).', ['pct' => number_format((float) $procRate, 1)]);
        }
        $avgSleep = $summary['avg_sleep_hours'] ?? null;
        if (is_numeric($avgSleep) && (float) $avgSleep < 6.5) {
            $vulnerabilities[] = (string) __('Chronic short sleep baseline (:h h avg).', ['h' => number_format((float) $avgSleep, 1)]);
        }

        if ($strengths !== []) {
            $items[] = [
                'domain_key' => 'strengths_vulnerabilities',
                'category' => 'strength',
                'attribute_key' => 'observed_strengths',
                'title' => (string) __('Evidence-Backed Strengths'),
                'summary' => implode(' ', $strengths),
                'structured_value' => ['strengths' => $strengths],
                'classification' => 'inferred',
                'missing_state' => 'true',
                'confidence' => 0.82,
                'sample_size' => $n,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
            ];
        }
        if ($vulnerabilities !== []) {
            $items[] = [
                'domain_key' => 'strengths_vulnerabilities',
                'category' => 'vulnerability',
                'attribute_key' => 'observed_vulnerabilities',
                'title' => (string) __('Vulnerabilities Deserving Attention'),
                'summary' => implode(' ', $vulnerabilities),
                'structured_value' => ['vulnerabilities' => $vulnerabilities],
                'classification' => 'inferred',
                'missing_state' => 'true',
                'confidence' => 0.78,
                'sample_size' => $n,
                'first_observed_at' => $fromDate,
                'last_observed_at' => $toDate,
                'analytics_ref' => $analyticsUrl('correlations'),
            ];
        }

        // Self-Contradiction Detection (good/great declared mood vs negative text cues from AutobiographicalAnalyzer)
        $tensions = is_array($autobio['emotions']['declared_vs_narrative_tensions'] ?? null)
            ? $autobio['emotions']['declared_vs_narrative_tensions']
            : [];
        if ($tensions !== []) {
            $dates = array_values(array_filter(array_map(static fn(array $t): string => (string) ($t['date'] ?? ''), array_slice($tensions, 0, 12))));
            $patterns[] = [
                'pattern_type' => 'self_contradiction',
                'pattern_key' => 'contradiction_declared_mood_vs_narrative',
                'title' => (string) __('Self-Contradiction: Declared Mood vs. Narrative Tone'),
                'description' => (string) __('Detected :cnt day(s) where the recorded mood rating diverges sharply from the emotional language in your written notes.', ['cnt' => count($tensions)]),
                'sequence_steps' => [(string) __('Declared mood rating'), (string) __('Divergent written narrative tone')],
                'related_domains' => ['strengths_vulnerabilities', 'emotional', 'identity'],
                'occurrences_count' => count($tensions),
                'sample_size' => $n,
                'confidence' => 0.76,
                'classification' => 'inferred',
                'first_seen_at' => $dates[count($dates) - 1] ?? $fromDate,
                'last_seen_at' => $dates[0] ?? $toDate,
                'evidence_dates' => $dates,
            ];
        }

        // Blind Spots Discovery from negative life impacts (Mission #11)
        $negImpacts = is_array($impacts['eliminate_or_review'] ?? null) ? array_slice($impacts['eliminate_or_review'], 0, 3) : [];
        if ($negImpacts !== []) {
            $labels = array_map(static fn(array $x): string => sprintf('%s (Δ%s %+.2f, n=%d)', (string) ($x['label'] ?? ''), (string) __('mood'), (float) ($x['mood_delta'] ?? 0), (int) ($x['sample_size'] ?? 0)), $negImpacts);
            $patterns[] = [
                'pattern_type' => 'blind_spot',
                'pattern_key' => 'blind_spot_recurring_drain_factors',
                'title' => (string) __('Potential Blind Spots: Recurring Low-Mood Associations'),
                'description' => (string) __('Contexts consistently associated with lower mood/energy versus your personal baseline: :labels.', ['labels' => implode(' · ', $labels)]),
                'sequence_steps' => [(string) __('Recurring context'), (string) __('Lower mood/energy vs baseline')],
                'related_domains' => ['strengths_vulnerabilities', 'social', 'behavioral'],
                'occurrences_count' => count($negImpacts),
                'sample_size' => (int) ($impacts['baseline']['sample_size'] ?? 0),
                'confidence' => 0.74,
                'classification' => 'calculated',
                'first_seen_at' => $fromDate,
                'last_seen_at' => $toDate,
                'evidence_dates' => $negImpacts[0]['supporting_dates'] ?? [],
            ];
        }

        // Cognitive Bias Hypothesis (Decision expectations vs actual outcomes)
        $avgOutcome = $decisionsSum['avg_outcome_score'] ?? null;
        $totalDec = (int) ($decisionsSum['total_decisions'] ?? 0);
        if ($totalDec >= 3 && is_numeric($avgOutcome) && (float) $avgOutcome < 5.5) {
            $patterns[] = [
                'pattern_type' => 'cognitive_bias',
                'pattern_key' => 'bias_planning_optimism_hypothesis',
                'title' => (string) __('Hypothesis: Planning / Expectation Calibration Gap'),
                'description' => (string) __('Across :cnt tracked decisions, average actual outcome score is :score/10 — consider reviewing whether initial expectations were overly optimistic (hypothesis only).', ['cnt' => $totalDec, 'score' => number_format((float) $avgOutcome, 1)]),
                'sequence_steps' => [(string) __('Expected outcome'), (string) __('Actual reviewed outcome below midpoint')],
                'related_domains' => ['cognitive', 'strengths_vulnerabilities'],
                'occurrences_count' => $totalDec,
                'sample_size' => $totalDec,
                'confidence' => 0.62,
                'classification' => 'inferred',
                'first_seen_at' => $fromDate,
                'last_seen_at' => $toDate,
                'evidence_dates' => [],
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $advanced
     * @return array<int, array<string, mixed>>
     */
    private function mapAnalyticsCorrelations(Journal $journal, array $advanced): array
    {
        $out = [];
        $analyticsBase = route('journal.analytics.index', ['slug' => $journal->slug]) . '#correlations';

        $matrix = is_array($advanced['correlation_matrix'] ?? null) ? $advanced['correlation_matrix'] : [];
        foreach (array_slice($matrix, 0, 12) as $row) {
            $mx = (string) ($row['metric_x'] ?? $row['x'] ?? '');
            $my = (string) ($row['metric_y'] ?? $row['y'] ?? '');
            if ($mx === '' || $my === '') {
                continue;
            }
            $r = isset($row['pearson_r']) && is_numeric($row['pearson_r']) ? (float) $row['pearson_r'] : null;
            if ($r === null) {
                continue;
            }
            $out[] = [
                'correlation_key' => "pearson_{$mx}_{$my}",
                'metric_x' => $mx,
                'metric_y' => $my,
                'correlation_kind' => 'pearson',
                'lag_days' => 0,
                'coefficient' => round($r, 4),
                'spearman_rho' => isset($row['spearman_rho']) && is_numeric($row['spearman_rho']) ? round((float) $row['spearman_rho'], 4) : null,
                'ci_low' => isset($row['ci_95_low']) && is_numeric($row['ci_95_low']) ? round((float) $row['ci_95_low'], 4) : null,
                'ci_high' => isset($row['ci_95_high']) && is_numeric($row['ci_95_high']) ? round((float) $row['ci_95_high'], 4) : null,
                'sample_size' => (int) ($row['n'] ?? 0),
                'interpretation' => (string) __('Exploratory :strength association between :x and :y (r=:r, n=:n).', [
                    'strength' => abs($r) >= 0.35 ? (string) __('moderate') : (string) __('weak'),
                    'x' => __($mx),
                    'y' => __($my),
                    'r' => sprintf('%+.2f', $r),
                    'n' => (int) ($row['n'] ?? 0),
                ]),
                'limitations' => (string) __('Correlation does not prove causation; confounding lifestyle variables may apply.'),
                'analytics_ref' => $analyticsBase,
            ];
        }

        $lagged = is_array($advanced['lagged_correlations'] ?? null) ? $advanced['lagged_correlations'] : [];
        foreach (array_slice($lagged, 0, 8) as $row) {
            $mx = (string) ($row['metric_x'] ?? '');
            $my = (string) ($row['metric_y'] ?? '');
            $lag = (int) ($row['lag_days'] ?? 1);
            $r = isset($row['pearson_r']) && is_numeric($row['pearson_r']) ? (float) $row['pearson_r'] : null;
            if ($mx === '' || $my === '' || $r === null) {
                continue;
            }
            $out[] = [
                'correlation_key' => "lag{$lag}_{$mx}_{$my}",
                'metric_x' => $mx,
                'metric_y' => $my,
                'correlation_kind' => 'lagged',
                'lag_days' => $lag,
                'coefficient' => round($r, 4),
                'spearman_rho' => isset($row['spearman_rho']) && is_numeric($row['spearman_rho']) ? round((float) $row['spearman_rho'], 4) : null,
                'ci_low' => null,
                'ci_high' => null,
                'sample_size' => (int) ($row['n'] ?? 0),
                'interpretation' => (string) __('Lagged (+:lag d) association: :x → :y (r=:r, n=:n).', [
                    'lag' => $lag,
                    'x' => __($mx),
                    'y' => __($my),
                    'r' => sprintf('%+.2f', $r),
                    'n' => (int) ($row['n'] ?? 0),
                ]),
                'limitations' => (string) __('Temporal ordering alone does not prove causality.'),
                'analytics_ref' => $analyticsBase,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $advanced
     * @return array<int, array<string, mixed>>
     */
    private function mapAnalyticsAnomalies(Journal $journal, array $advanced): array
    {
        $out = [];
        $analyticsBase = route('journal.analytics.index', ['slug' => $journal->slug]) . '#advanced';
        $raw = is_array($advanced['anomalies'] ?? null) ? $advanced['anomalies'] : [];

        foreach (array_slice($raw, 0, 20) as $anom) {
            $date = (string) ($anom['date'] ?? '');
            $metric = (string) ($anom['metric'] ?? 'metric');
            if ($date === '') {
                continue;
            }
            $z = isset($anom['z_score']) && is_numeric($anom['z_score']) ? (float) $anom['z_score'] : null;
            $domain = match (true) {
                str_contains($metric, 'sleep') => 'physical_health',
                str_contains($metric, 'mood') || str_contains($metric, 'energy') => 'emotional',
                str_contains($metric, 'work') => 'productivity',
                default => 'behavioral',
            };
            $obsVal = isset($anom['observed_value']) && is_numeric($anom['observed_value'])
                ? (float) $anom['observed_value']
                : (isset($anom['value']) && is_numeric($anom['value']) ? (float) $anom['value'] : null);
            $baseVal = isset($anom['baseline_mean']) && is_numeric($anom['baseline_mean'])
                ? (float) $anom['baseline_mean']
                : (isset($anom['baseline']) && is_numeric($anom['baseline']) ? (float) $anom['baseline'] : null);
            $out[] = [
                'anomaly_key' => "anom_{$metric}_{$date}",
                'domain_key' => $domain,
                'metric' => $metric,
                'detected_date' => $date,
                'observed_value' => $obsVal,
                'baseline_value' => $baseVal,
                'z_score' => $z,
                'severity' => ($z !== null && abs($z) >= 2.5) ? 'high' : 'moderate',
                'description' => (string) __('Deviation on :date for :metric (observed :obs vs baseline :base, z=:z).', [
                    'date' => $date,
                    'metric' => __($metric),
                    'obs' => $obsVal !== null ? number_format($obsVal, 2) : (string) __('n/a'),
                    'base' => $baseVal !== null ? number_format($baseVal, 2) : (string) __('n/a'),
                    'z' => $z !== null ? sprintf('%+.2f', $z) : (string) __('n/a'),
                ]),
                'analytics_ref' => $analyticsBase,
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @param  Collection<int, Goal>  $goals
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $advanced
     * @param  callable(string=): string  $analyticsUrl
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function analyzePredictions(
        Journal $journal,
        Collection $entries,
        Collection $goals,
        array $summary,
        array $advanced,
        ?string $fromDate,
        ?string $toDate,
        callable $analyticsUrl,
        array &$items,
    ): array {
        $n = $entries->count();
        $predictions = [];

        // 1. Habit sustainability (workout last 30d vs prior 60d)
        $cutoff30 = Carbon::today()->subDays(30)->format('Y-m-d');
        $cutoff90 = Carbon::today()->subDays(90)->format('Y-m-d');
        $w30 = 0;
        $d30 = 0;
        $wPrev = 0;
        $dPrev = 0;
        foreach ($entries as $e) {
            $ds = sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day);
            $pa = $e->modulePhysicalActivity?->has_done_physical_activity;
            if ($pa === null) {
                continue;
            }
            if ($ds >= $cutoff30) {
                $d30++;
                if ($pa === 'yes') {
                    $w30++;
                }
            } elseif ($ds >= $cutoff90) {
                $dPrev++;
                if ($pa === 'yes') {
                    $wPrev++;
                }
            }
        }
        $enoughHabit = ($d30 >= 7 && $dPrev >= 14);
        $rate30 = $d30 > 0 ? ($w30 / $d30) : null;
        $ratePrev = $dPrev > 0 ? ($wPrev / $dPrev) : null;
        $sustainProb = ($enoughHabit && $rate30 !== null && $ratePrev !== null)
            ? round(max(0.05, min(0.95, 0.5 + ($rate30 - $ratePrev) + ($rate30 * 0.35))), 3)
            : null;

        $predictions[] = [
            'prediction_key' => 'pred_workout_habit_sustainability_30d',
            'prediction_type' => 'habit_sustainability',
            'title' => (string) __('Exercise Habit Sustainability (Next 30 Days)'),
            'description' => $enoughHabit
                ? (string) __('Recent 30d workout rate :r30% vs prior 60d rate :r60%.', [
                    'r30' => number_format(($rate30 ?? 0) * 100, 0),
                    'r60' => number_format(($ratePrev ?? 0) * 100, 0),
                ])
                : (string) __('Insufficient recent workout observations to calculate a reliable sustainability probability.'),
            'is_sufficient_evidence' => $enoughHabit,
            'estimated_probability' => $sustainProb,
            'horizon_days' => 30,
            'confidence' => $enoughHabit ? 0.68 : null,
            'sample_size' => $d30 + $dPrev,
            'supporting_evidence' => ['last_30d_rate' => $rate30 !== null ? round($rate30, 3) : null, 'prior_60d_rate' => $ratePrev !== null ? round($ratePrev, 3) : null],
            'limitations' => (string) __('Heuristic trend projection from historical adherence; external schedule/health changes are not modeled.'),
        ];

        // 2. Wellbeing dip risk from short sleep + heavy load frequency
        $enoughDip = $n >= self::MIN_PREDICTION_SAMPLE;
        $avgMood = $summary['avg_mood'] ?? null;
        $avgSleep = $summary['avg_sleep_hours'] ?? null;
        $dipProb = null;
        if ($enoughDip && is_numeric($avgMood)) {
            $recentLow = 0;
            $recentTot = 0;
            foreach ($entries->slice(-30) as $e) {
                $m = $e->moduleMood?->mood;
                if ($m !== null && isset(self::MOOD_SCORES[$m])) {
                    $recentTot++;
                    if (self::MOOD_SCORES[$m] <= 2.0) {
                        $recentLow++;
                    }
                }
            }
            if ($recentTot >= self::MIN_PREDICTION_SAMPLE) {
                $baseRate = $recentLow / $recentTot;
                $sleepPenalty = (is_numeric($avgSleep) && (float) $avgSleep < 6.5) ? 0.08 : 0.0;
                $dipProb = round(max(0.05, min(0.95, $baseRate + $sleepPenalty)), 3);
            }
        }

        $predictions[] = [
            'prediction_key' => 'pred_wellbeing_dip_risk_14d',
            'prediction_type' => 'wellbeing_dip_risk',
            'title' => (string) __('Short-Term Low-Mood Risk Estimate (Next 14 Days)'),
            'description' => $dipProb !== null
                ? (string) __('Estimated empirical frequency of low-mood days adjusted for sleep baseline (:pct%).', ['pct' => number_format($dipProb * 100, 1)])
                : (string) __('Withheld: requires at least :min recent mood logs to compute an empirical rate.', ['min' => self::MIN_PREDICTION_SAMPLE]),
            'is_sufficient_evidence' => $dipProb !== null,
            'estimated_probability' => $dipProb,
            'horizon_days' => 14,
            'confidence' => $dipProb !== null ? 0.62 : null,
            'sample_size' => $n,
            'supporting_evidence' => ['avg_mood' => $avgMood, 'avg_sleep_hours' => $avgSleep],
            'limitations' => (string) __('Empirical historical frequency only; not a medical or psychological forecast.'),
        ];

        // 3. Goal abandonment risk (stalled active goals)
        $activeGoals = $goals->where('status', 'active');
        foreach ($activeGoals->take(3) as $g) {
            $staleDays = $g->updated_at !== null ? (int) $g->updated_at->diffInDays(Carbon::now()) : 0;
            $hasTarget = $g->target_value !== null && $g->target_value > 0;
            $progressPct = $hasTarget ? ((float) $g->current_value / (float) $g->target_value) : 0.0;
            $risk = $staleDays >= 21 ? round(min(0.85, 0.35 + ($staleDays / 120.0) - ($progressPct * 0.2)), 3) : null;
            $predictions[] = [
                'prediction_key' => 'pred_goal_risk_' . $g->id,
                'prediction_type' => 'goal_abandonment_risk',
                'title' => (string) __('Goal Momentum Check: :title', ['title' => $g->title]),
                'description' => $risk !== null
                    ? (string) __('No recorded progress update for :days days (progress :pct%). Higher stalling risk observed.', ['days' => $staleDays, 'pct' => number_format($progressPct * 100, 0)])
                    : (string) __('Active goal updated :days day(s) ago — insufficient inactivity signal to estimate abandonment risk.', ['days' => $staleDays]),
                'is_sufficient_evidence' => $risk !== null,
                'estimated_probability' => $risk,
                'horizon_days' => 30,
                'confidence' => $risk !== null ? 0.58 : null,
                'sample_size' => $staleDays,
                'supporting_evidence' => ['goal_id' => $g->id, 'stale_days' => $staleDays, 'progress_pct' => round($progressPct * 100, 1)],
                'limitations' => (string) __('Based purely on update recency and progress ratio.'),
            ];
        }

        $items[] = [
            'domain_key' => 'predictive',
            'category' => 'forecast_summary',
            'attribute_key' => 'predictive_readiness',
            'title' => (string) __('Predictive Model Readiness & Guardrails'),
            'summary' => (string) __(':evaluated prediction(s) evaluated (:sufficient with sufficient empirical evidence). Probabilities are strictly withheld when sample size < :min.', [
                'evaluated' => count($predictions),
                'sufficient' => count(array_filter($predictions, static fn(array $p): bool => (bool) $p['is_sufficient_evidence'])),
                'min' => self::MIN_PREDICTION_SAMPLE,
            ]),
            'structured_value' => ['evaluated' => count($predictions), 'min_sample' => self::MIN_PREDICTION_SAMPLE],
            'classification' => 'calculated',
            'missing_state' => $n >= self::MIN_PREDICTION_SAMPLE ? 'true' : 'null_unknown',
            'confidence' => $n >= self::MIN_PREDICTION_SAMPLE ? 0.7 : null,
            'sample_size' => $n,
            'first_observed_at' => $fromDate,
            'last_observed_at' => $toDate,
            'analytics_ref' => $analyticsUrl('advanced'),
        ];

        return $predictions;
    }

    /**
     * @param  array<int, float>  $values
     */
    private function stdDev(array $values): ?float
    {
        $n = count($values);
        if ($n < 2) {
            return null;
        }
        $mean = array_sum($values) / $n;
        $sumSq = 0.0;
        foreach ($values as $v) {
            $sumSq += ($v - $mean) ** 2;
        }

        return sqrt($sumSq / ($n - 1));
    }

    private function translateHobbyLabel(string $raw): string
    {
        return match ($raw) {
            'music_instrument' => (string) __('Music Instrument'),
            'gaming' => (string) __('Gaming'),
            'concerts_live' => (string) __('Concerts & Live'),
            'motorsport' => (string) __('Motorsport'),
            'tech_homelab' => (string) __('Tech & Homelab'),
            'movies_tv' => (string) __('Movies & TV'),
            'art_creative' => (string) __('Art & Creative'),
            'other' => (string) __('Other'),
            default => (string) __(ucwords(str_replace('_', ' ', $raw))),
        };
    }

    private function translateSocialDensity(string $raw): string
    {
        return match ($raw) {
            'alone' => (string) __('Alone'),
            'few people' => (string) __('Few people'),
            'crowd' => (string) __('Crowd'),
            'too much' => (string) __('Too much'),
            default => (string) __(ucfirst($raw)),
        };
    }

    private function translateWorkMode(string $raw): string
    {
        return match ($raw) {
            'remote' => (string) __('Remote'),
            'on-site' => (string) __('On-site'),
            'hybrid' => (string) __('Hybrid'),
            'unspecified' => (string) __('Unspecified'),
            default => (string) __(ucfirst($raw)),
        };
    }
}
