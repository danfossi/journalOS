<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Models\OwnerIntelligencePattern;
use App\Models\RawEvidence;
use App\Models\User;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Ml\MlConfiguration;
use Illuminate\Support\Facades\Schema;

/**
 * Evidence-based Recommendations Hub (7d / 30d / 90d) powered by deterministic analytics,
 * discovered life patterns, ML Engine forecasts, raw evidence context, and optional Local AI synthesis.
 * Never invents facts or emits medical diagnoses.
 */
final class RecommendationsService
{
    /** @var array<string, float> */
    private const array MOOD_SCORES = [
        'terrible' => 1.0,
        'bad' => 2.0,
        'okay' => 3.0,
        'good' => 4.0,
        'great' => 5.0,
    ];

    /** @var array<string, float> */
    private const array ENERGY_SCORES = [
        'very low' => 1.0,
        'low' => 2.0,
        'normal' => 3.0,
        'high' => 4.0,
        'very high' => 5.0,
    ];

    public function __construct(
        private readonly MlConfiguration $mlConfig = new MlConfiguration(),
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function generate(
        Journal $journal,
        User $owner,
        int $horizonDays = 30,
        bool $withAi = false,
        ?AiProviderManager $ai = null,
    ): array {
        $safeHorizon = in_array($horizonDays, [7, 30, 90], true) ? $horizonDays : 30;
        $windowStart = now()->subDays(max(30, $safeHorizon));

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'moduleMood',
                'moduleEnergy',
                'moduleSleep',
                'modulePhysicalActivity',
                'moduleWork',
                'moduleHobbies',
                'moduleSubstancesHabits',
                'moduleSocialDensity',
                'people',
            ])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->get();

        $recentStartStr = $windowStart->toDateString();
        $recentEntries = $entries->filter(static function (JournalEntry $e) use ($recentStartStr): bool {
            return sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day) >= $recentStartStr;
        })->values();

        // Compute deterministic baselines in PHP (all Module* columns are encrypted).
        $workoutMoods = [];
        $nonWorkoutMoods = [];
        $workoutDates = [];
        $goodSleepEnergy = [];
        $shortSleepEnergy = [];
        $shortSleepDates = [];
        $heavyWorkDates = [];
        $procrastinationDates = [];
        $hobbyMoods = [];
        $noHobbyMoods = [];
        $hobbyDates = [];
        $alcoholDates = [];
        $aloneDates = [];
        $socialMoods = [];
        $aloneMoods = [];
        $personStats = [];

        $recentWorkouts = 0;
        $recentHobbies = 0;
        $recentHeavyWork = 0;
        $recentProcrastination = 0;
        $recentShortSleep = 0;
        $recentAlcohol = 0;
        $recentAlone = 0;

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $isRecent = $dateStr >= $recentStartStr;

            $moodRaw = $entry->moduleMood?->mood;
            $mood = is_string($moodRaw) ? (self::MOOD_SCORES[$moodRaw] ?? null) : null;
            $energyRaw = $entry->moduleEnergy?->energy;
            $energy = is_string($energyRaw) ? (self::ENERGY_SCORES[$energyRaw] ?? null) : null;

            $didWorkout = $entry->modulePhysicalActivity?->has_done_physical_activity === 'yes';
            if ($entry->modulePhysicalActivity !== null && $mood !== null) {
                if ($didWorkout) {
                    $workoutMoods[] = $mood;
                } else {
                    $nonWorkoutMoods[] = $mood;
                }
            }
            if ($didWorkout) {
                $workoutDates[] = $dateStr;
                if ($isRecent) {
                    $recentWorkouts++;
                }
            }

            $sleepMins = $entry->moduleSleep !== null ? (int) ($entry->moduleSleep->sleep_duration_in_minutes ?? 0) : 0;
            if ($sleepMins > 0) {
                $sleepHours = $sleepMins / 60.0;
                if ($energy !== null) {
                    if ($sleepHours >= 7.0) {
                        $goodSleepEnergy[] = $energy;
                    } elseif ($sleepHours < 6.5) {
                        $shortSleepEnergy[] = $energy;
                    }
                }
                if ($sleepHours < 6.5) {
                    $shortSleepDates[] = $dateStr;
                    if ($isRecent) {
                        $recentShortSleep++;
                    }
                }
            }

            if ($entry->moduleWork?->work_load === 'heavy') {
                $heavyWorkDates[] = $dateStr;
                if ($isRecent) {
                    $recentHeavyWork++;
                }
            }
            if ($entry->moduleWork?->work_procrastinated === 'yes') {
                $procrastinationDates[] = $dateStr;
                if ($isRecent) {
                    $recentProcrastination++;
                }
            }

            $didHobby = $entry->moduleHobbies?->did_hobbies === 'yes';
            if ($entry->moduleHobbies !== null && $mood !== null) {
                if ($didHobby) {
                    $hobbyMoods[] = $mood;
                } else {
                    $noHobbyMoods[] = $mood;
                }
            }
            if ($didHobby) {
                $hobbyDates[] = $dateStr;
                if ($isRecent) {
                    $recentHobbies++;
                }
            }

            if (in_array($entry->moduleSubstancesHabits?->alcohol, ['moderate', 'heavy'], true)) {
                $alcoholDates[] = $dateStr;
                if ($isRecent) {
                    $recentAlcohol++;
                }
            }

            $social = $entry->moduleSocialDensity?->social_density;
            if ($social === 'alone') {
                $aloneDates[] = $dateStr;
                if ($isRecent) {
                    $recentAlone++;
                }
                if ($mood !== null) {
                    $aloneMoods[] = $mood;
                }
            } elseif (is_string($social) && $social !== '' && $mood !== null) {
                $socialMoods[] = $mood;
            }

            if ($mood !== null) {
                foreach ($entry->people as $person) {
                    $pid = $person->id;
                    if (!isset($personStats[$pid])) {
                        $personStats[$pid] = ['name' => $person->name, 'moods' => [], 'dates' => []];
                    }
                    $personStats[$pid]['moods'][] = $mood;
                    $personStats[$pid]['dates'][] = $dateStr;
                }
            }
        }

        $avg = static fn(array $vals): ?float => $vals !== [] ? round(array_sum($vals) / count($vals), 2) : null;
        $workoutAvg = $avg($workoutMoods);
        $nonWorkoutAvg = $avg($nonWorkoutMoods);
        $goodSleepAvg = $avg($goodSleepEnergy);
        $shortSleepAvg = $avg($shortSleepEnergy);
        $hobbyAvg = $avg($hobbyMoods);
        $noHobbyAvg = $avg($noHobbyMoods);
        $socialAvg = $avg($socialMoods);
        $aloneAvg = $avg($aloneMoods);

        $mlEnabled = $this->mlConfig->isEnabledForJournal($journal);
        $mlModelsActive = ($mlEnabled && Schema::hasTable('ml_models'))
            ? MlModel::query()->where('journal_id', $journal->id)->where('status', 'active')->count()
            : 0;
        $recentMlPredictions = ($mlEnabled && Schema::hasTable('ml_predictions'))
            ? MlPrediction::query()->where('journal_id', $journal->id)->orderByDesc('predicted_at')->limit(6)->get()
            : collect();

        $patterns = Schema::hasTable('owner_intelligence_patterns')
            ? OwnerIntelligencePattern::query()
                ->where('journal_id', $journal->id)
                ->whereIn('lifecycle_status', ['discovered', 'under_review', 'validated', 'active'])
                ->orderByDesc('confidence')
                ->limit(6)
                ->get()
            : collect();

        $rawEvidenceCount = Schema::hasTable('raw_evidence')
            ? RawEvidence::query()->where('journal_id', $journal->id)->count()
            : 0;

        $adopt = [];
        $reduce = [];
        $lifestyle = [];
        $socialEnv = [];

        // 1. Good habits to adopt / reinforce
        if ($workoutAvg !== null && $nonWorkoutAvg !== null && ($workoutAvg - $nonWorkoutAvg) >= 0.1) {
            $delta = round($workoutAvg - $nonWorkoutAvg, 2);
            $adopt[] = [
                'key' => 'reinforce_workouts',
                'bucket' => 'adopt_habits',
                'priority' => $delta >= 0.3 ? 'high' : 'medium',
                'title' => (string) __('Reinforce regular physical activity'),
                'rationale' => (string) __('Workout days average :w/5 mood vs :nw/5 on non-workout days (+:delta).', [
                    'w' => number_format($workoutAvg, 2),
                    'nw' => number_format($nonWorkoutAvg, 2),
                    'delta' => number_format($delta, 2),
                ]),
                'suggested_action' => (string) __('Schedule 3–4 workout sessions over the next :days days, especially ahead of high-load periods.', ['days' => min(30, $safeHorizon)]),
                'confidence' => min(0.92, round(0.45 + count($workoutMoods) / 250.0, 2)),
                'sample_size' => count($workoutMoods) + count($nonWorkoutMoods),
                'evidence_dates' => array_slice($workoutDates, -5),
                'sources' => ['analytics', 'modules'],
            ];
        } elseif ($recentWorkouts < 3) {
            $adopt[] = [
                'key' => 'baseline_movement',
                'bucket' => 'adopt_habits',
                'priority' => 'medium',
                'title' => (string) __('Build a light movement baseline'),
                'rationale' => (string) __('Only :count workout day(s) recorded in the recent window.', ['count' => $recentWorkouts]),
                'suggested_action' => (string) __('Start with 2 short walking, stretching, or gym sessions in the next 7 days and log them.'),
                'confidence' => 0.55,
                'sample_size' => $recentEntries->count(),
                'evidence_dates' => array_slice($workoutDates, -5),
                'sources' => ['analytics'],
            ];
        }

        if ($hobbyAvg !== null && $noHobbyAvg !== null && ($hobbyAvg - $noHobbyAvg) >= 0.1) {
            $delta = round($hobbyAvg - $noHobbyAvg, 2);
            $adopt[] = [
                'key' => 'protect_hobby_time',
                'bucket' => 'adopt_habits',
                'priority' => $delta >= 0.25 ? 'high' : 'medium',
                'title' => (string) __('Protect dedicated hobby & recharge time'),
                'rationale' => (string) __('Days with hobbies show :h/5 mood vs :nh/5 without (+:delta).', [
                    'h' => number_format($hobbyAvg, 2),
                    'nh' => number_format($noHobbyAvg, 2),
                    'delta' => number_format($delta, 2),
                ]),
                'suggested_action' => (string) __('Reserve at least 2 uninterrupted hobby blocks per week over the next :days days.', ['days' => $safeHorizon]),
                'confidence' => min(0.90, round(0.45 + count($hobbyMoods) / 200.0, 2)),
                'sample_size' => count($hobbyMoods) + count($noHobbyMoods),
                'evidence_dates' => array_slice($hobbyDates, -5),
                'sources' => ['analytics', 'modules'],
            ];
        }

        if ($goodSleepAvg !== null && $shortSleepAvg !== null && ($goodSleepAvg - $shortSleepAvg) >= 0.1) {
            $delta = round($goodSleepAvg - $shortSleepAvg, 2);
            $adopt[] = [
                'key' => 'sleep_7h_floor',
                'bucket' => 'adopt_habits',
                'priority' => 'high',
                'title' => (string) __('Maintain a 7h+ sleep floor'),
                'rationale' => (string) __('Nights with 7h+ sleep correlate with :g/5 energy vs :s/5 after <6.5h (+:delta).', [
                    'g' => number_format($goodSleepAvg, 2),
                    's' => number_format($shortSleepAvg, 2),
                    'delta' => number_format($delta, 2),
                ]),
                'suggested_action' => (string) __('Set a consistent bedtime reminder aiming for at least 7h on weeknights during the next :days days.', ['days' => $safeHorizon]),
                'confidence' => min(0.92, round(0.48 + count($shortSleepEnergy) / 180.0, 2)),
                'sample_size' => count($goodSleepEnergy) + count($shortSleepEnergy),
                'evidence_dates' => array_slice($shortSleepDates, -5),
                'sources' => ['analytics', 'modules'],
            ];
        }

        // 2. Habits / patterns to reduce or drop
        if ($recentHeavyWork >= 4 || $recentProcrastination >= 3) {
            $reduce[] = [
                'key' => 'cap_overload_procrastination',
                'bucket' => 'reduce_habits',
                'priority' => 'high',
                'title' => (string) __('Reduce consecutive heavy-work & procrastination spikes'),
                'rationale' => (string) __('Recent window includes :heavy heavy-work day(s) and :proc procrastinated day(s).', [
                    'heavy' => $recentHeavyWork,
                    'proc' => $recentProcrastination,
                ]),
                'suggested_action' => (string) __('Insert a lighter recovery block after any heavy workday and break high-friction tasks into 25-minute starts.'),
                'confidence' => min(0.88, round(0.50 + ($recentHeavyWork + $recentProcrastination) / 40.0, 2)),
                'sample_size' => count($heavyWorkDates) + count($procrastinationDates),
                'evidence_dates' => array_slice(array_values(array_unique(array_merge($heavyWorkDates, $procrastinationDates))), -5),
                'sources' => ['analytics', 'modules'],
            ];
        }

        if ($recentAlcohol >= 2 || count($alcoholDates) >= 5) {
            $reduce[] = [
                'key' => 'moderate_alcohol',
                'bucket' => 'reduce_habits',
                'priority' => $recentAlcohol >= 4 ? 'high' : 'medium',
                'title' => (string) __('Moderate/heavy alcohol intake check'),
                'rationale' => (string) __(':recent moderate/heavy alcohol day(s) logged recently (:total total in history).', [
                    'recent' => $recentAlcohol,
                    'total' => count($alcoholDates),
                ]),
                'suggested_action' => (string) __('Test alcohol-free weeknights for the next :days days and compare sleep quality and next-day energy.', ['days' => min(30, $safeHorizon)]),
                'confidence' => 0.72,
                'sample_size' => count($alcoholDates),
                'evidence_dates' => array_slice($alcoholDates, -5),
                'sources' => ['analytics', 'modules'],
            ];
        }

        if ($recentShortSleep >= 3) {
            $reduce[] = [
                'key' => 'cut_short_sleep_streaks',
                'bucket' => 'reduce_habits',
                'priority' => 'high',
                'title' => (string) __('Break short-sleep (<6.5h) streaks'),
                'rationale' => (string) __(':count night(s) below 6.5h recorded in the recent window.', ['count' => $recentShortSleep]),
                'suggested_action' => (string) __('Prioritize wind-down 45 minutes earlier whenever two short nights happen in a row.'),
                'confidence' => 0.78,
                'sample_size' => count($shortSleepDates),
                'evidence_dates' => array_slice($shortSleepDates, -5),
                'sources' => ['analytics', 'modules'],
            ];
        }

        // 3. Lifestyle adjustments from discovered patterns & ML predictions
        foreach ($patterns as $pat) {
            $evDates = is_array($pat->evidence_dates) ? array_slice($pat->evidence_dates, -5) : [];
            $lifestyle[] = [
                'key' => 'pattern_' . $pat->id,
                'bucket' => 'lifestyle_adjustments',
                'priority' => ($pat->confidence ?? 0) >= 0.75 ? 'high' : 'medium',
                'title' => __((string) $pat->title),
                'rationale' => __((string) $pat->description),
                'suggested_action' => (string) __('Monitor this pattern over the next :days days and validate whether adjusting the trigger improves your next-day baseline.', ['days' => $safeHorizon]),
                'confidence' => round((float) ($pat->confidence ?? 0.5), 2),
                'sample_size' => (int) $pat->sample_size,
                'evidence_dates' => $evDates,
                'sources' => ['patterns'],
            ];
        }

        foreach ($recentMlPredictions as $pred) {
            $lifestyle[] = [
                'key' => 'ml_pred_' . $pred->id,
                'bucket' => 'lifestyle_adjustments',
                'priority' => $pred->prediction_type === 'anomaly_detection' ? 'high' : 'low',
                'title' => (string) __('ML signal: :metric', ['metric' => __(str_replace('_', ' ', (string) ($pred->target_metric ?? $pred->domain)))]),
                'rationale' => (string) ($pred->explanation_text ?? ''),
                'suggested_action' => (string) __('Treat as an observational estimate — verify against your upcoming week and adjust pacing if energy drops.'),
                'confidence' => round((float) ($pred->confidence ?? 0.5), 2),
                'sample_size' => (int) ($pred->metadata['sample_size'] ?? 0),
                'evidence_dates' => $pred->target_date ? [$pred->target_date->toDateString()] : [],
                'sources' => ['ml'],
            ];
        }

        // 4. Social & environment recommendations (strictly observational, never diagnosing third parties)
        if ($socialAvg !== null && $aloneAvg !== null && ($socialAvg - $aloneAvg) >= 0.15) {
            $socialEnv[] = [
                'key' => 'balance_solitary_days',
                'bucket' => 'social_and_environment',
                'priority' => $recentAlone >= 5 ? 'high' : 'medium',
                'title' => (string) __('Balance solitary days with meaningful contact'),
                'rationale' => (string) __('Days with social contact average :s/5 mood vs :a/5 when alone (:recent solitary days recently).', [
                    's' => number_format($socialAvg, 2),
                    'a' => number_format($aloneAvg, 2),
                    'recent' => $recentAlone,
                ]),
                'suggested_action' => (string) __('Plan at least 2 low-pressure social check-ins or shared meals over the next :days days.', ['days' => min(30, $safeHorizon)]),
                'confidence' => min(0.85, round(0.45 + count($aloneMoods) / 180.0, 2)),
                'sample_size' => count($socialMoods) + count($aloneMoods),
                'evidence_dates' => array_slice($aloneDates, -5),
                'sources' => ['analytics', 'modules'],
            ];
        }

        $topPositivePeople = collect($personStats)
            ->filter(static fn(array $p): bool => count($p['moods']) >= 5)
            ->map(static fn(array $p): array => [
                'name' => $p['name'],
                'count' => count($p['moods']),
                'avg' => round(array_sum($p['moods']) / count($p['moods']), 2),
                'dates' => array_slice($p['dates'], -4),
            ])
            ->sortByDesc('avg')
            ->take(2);

        foreach ($topPositivePeople as $pp) {
            $socialEnv[] = [
                'key' => 'energizing_contact_' . md5($pp['name']),
                'bucket' => 'social_and_environment',
                'priority' => 'low',
                'title' => (string) __('Observed positive days around :name', ['name' => $pp['name']]),
                'rationale' => (string) __('Average mood on :count logged day(s) mentioning :name is :avg/5 (observational association only).', [
                    'count' => $pp['count'],
                    'name' => $pp['name'],
                    'avg' => number_format($pp['avg'], 2),
                ]),
                'suggested_action' => (string) __('Keep investing time in contexts and shared activities that historically coincide with your higher mood.'),
                'confidence' => min(0.80, round(0.40 + $pp['count'] / 100.0, 2)),
                'sample_size' => $pp['count'],
                'evidence_dates' => $pp['dates'],
                'sources' => ['people', 'analytics'],
            ];
        }

        $payload = [
            'horizon_days' => $safeHorizon,
            'generated_at' => now()->toIso8601String(),
            'context' => [
                'entries_total' => $entries->count(),
                'recent_entries_count' => $recentEntries->count(),
                'ml_enabled' => $mlEnabled,
                'ml_models_active' => $mlModelsActive,
                'ml_predictions_used' => $recentMlPredictions->count(),
                'patterns_used' => $patterns->count(),
                'raw_evidence_total' => $rawEvidenceCount,
            ],
            'buckets' => [
                'adopt_habits' => $adopt,
                'reduce_habits' => $reduce,
                'lifestyle_adjustments' => $lifestyle,
                'social_and_environment' => $socialEnv,
            ],
            'total_recommendations' => count($adopt) + count($reduce) + count($lifestyle) + count($socialEnv),
            'disclaimer' => (string) __('Recommendations are observational hypotheses grounded strictly in your recorded data — never causal proof, medical diagnoses, or judgments about other people.'),
            'ai_synthesis' => null,
        ];

        if ($withAi && $ai !== null) {
            $systemPrompt = 'You are JournalOS Recommendations Assistant. Use ONLY the provided JSON evidence (zero invention, zero medical diagnoses, zero psychological diagnoses of third parties). Respond concisely in the user language with prioritized concrete actions for the requested horizon, citing the supporting metrics and dates.';
            $userPrompt = 'Generate a practical ' . $safeHorizon . '-day action plan from this evidence JSON:\n' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $payload['ai_synthesis'] = $ai->generate(
                journal: $journal,
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                taskType: 'analytical_reasoning',
                containsFinancialData: false,
                userId: $owner->id,
            );
        }

        return $payload;
    }
}
