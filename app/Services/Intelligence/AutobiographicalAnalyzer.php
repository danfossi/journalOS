<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\DataAssertion;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * Qualitative & Autobiographical Longitudinal Analyzer.
 *
 * Extracts verifiable, dated textual and behavioral evidence across years of journal
 * entries across 8 reflective life dimensions:
 * 1. Emotional landscape & declared-vs-narrative tensions
 * 2. Relational trajectories, support & conflict dynamics
 * 3. Turning points & chronological life chapters
 * 4. Decisions, dilemmas & repeating loops
 * 5. Goals, ambitions & intention-action gaps
 * 6. Values, needs, identity & self-perception evolution
 * 7. Time allocation, routines & lifestyle balance
 * 8. Memory, nostalgia, meaning & multi-era autobiographical arc
 *
 * Strictly grounded in recorded entries, notes, events, and goals — never invents facts.
 */
final readonly class AutobiographicalAnalyzer
{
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
     * Bilingual (IT + EN) high-signal lexicons for transparent qualitative theme extraction.
     *
     * @var array<string, array{label: string, polarity: string, patterns: array<int, string>}>
     */
    private const array EMOTION_THEMES = [
        'enthusiasm_joy' => [
            'label' => 'Enthusiasm, joy & satisfaction',
            'polarity' => 'positive',
            'patterns' => [
                'felice', 'felicità', 'entusias', 'soddisfatt', 'soddisfazione', 'orgoglios', 'bellissim',
                'fantastico', 'fantastica', 'emozionat', 'contento', 'contenta', 'carico', 'carica', 'grato',
                'gratitudine', 'appagat', 'meraviglios', 'eufori', 'gioia', 'pieno di energia', 'gran giornata',
                'happy', 'excited', 'proud', 'fulfilled', 'grateful', 'joy', 'thrilled', 'amazing day', 'satisfied',
            ],
        ],
        'serenity_clarity' => [
            'label' => 'Serenity, calm & balance',
            'polarity' => 'positive',
            'patterns' => [
                'sereno', 'serena', 'serenità', 'tranquill', 'pace', 'rilassat', 'equilibri', 'calmo', 'calma',
                'lucido', 'lucida', 'in sintonia', 'leggero', 'leggera', 'finalmente bene', 'riposato',
                'calm', 'peaceful', 'serene', 'relaxed', 'grounded', 'balanced', 'clarity', 'at peace',
            ],
        ],
        'anxiety_worry' => [
            'label' => 'Anxiety, stress & persistent worries',
            'polarity' => 'negative',
            'patterns' => [
                'ansia', 'ansios', 'preoccupat', 'preoccupazion', 'stress', 'stressat', 'agitato', 'agitata',
                'paura', 'timore', 'angosci', 'panico', 'tensione', 'nervos', 'sotto pressione', 'non riesco a dormire',
                'pensieri fissi', 'in bilico', 'incertezza', 'overthink',
                'anxious', 'anxiety', 'worried', 'worry', 'stressed', 'overwhelmed', 'panic', 'fear', 'tense', 'uncertain',
            ],
        ],
        'frustration_anger' => [
            'label' => 'Frustration, irritation & conflict',
            'polarity' => 'negative',
            'patterns' => [
                'frustrat', 'frustrazion', 'arrabbiat', 'rabbia', 'incazzat', 'infastidit', 'stufo', 'stufa',
                'esasperat', 'delus', 'delusion', 'ingiust', 'litigat', 'litigio', 'discussione', 'scontro',
                'nervi a fior di pelle', 'non ne posso più', 'che palle', 'fastidio', 'irritat',
                'frustrated', 'frustration', 'angry', 'annoyed', 'fed up', 'disappointed', 'argument', 'conflict', 'furious',
            ],
        ],
        'demotivation_burnout' => [
            'label' => 'Demotivation, fatigue & burnout',
            'polarity' => 'negative',
            'patterns' => [
                'demotivat', 'svogliat', 'apatico', 'apatia', 'stanco morto', 'esausto', 'esausta', 'burnout',
                'svuotat', 'senza voglia', 'non ho voglia', 'bloccato', 'bloccata', 'stallo', 'sfiduciat',
                'spento', 'spenta', 'scarico', 'scarica', 'sopraffatt', 'a pezzi', 'sfinit', 'procrastin',
                'unmotivated', 'burned out', 'burnout', 'exhausted', 'drained', 'stuck', 'numb', 'hopeless', 'procrastinat',
            ],
        ],
        'sadness_loneliness' => [
            'label' => 'Sadness, emptiness & loneliness',
            'polarity' => 'negative',
            'patterns' => [
                'triste', 'tristezza', 'malincon', 'giù di morale', 'solo', 'sola', 'solitudine', 'vuoto dentro',
                'pianto', 'piangere', 'abbattut', 'sconforto', 'depress', 'mi manca', 'mi mancano', 'senso di vuoto',
                'sad', 'sadness', 'lonely', 'loneliness', 'empty', 'crying', 'down', 'heartbroken', 'miss them',
            ],
        ],
        'nostalgia_regret' => [
            'label' => 'Nostalgia, memories & regrets',
            'polarity' => 'reflective',
            'patterns' => [
                'nostalgi', 'rimpiant', 'rimorso', 'avrei dovuto', 'se solo avessi', 'mi ricordo quando',
                'ricordo ancora', 'ripensando a', 'anni fa', 'un tempo', 'come una volta', 'errore', 'sbagliato',
                'col senno di poi', 'pentit', 'mi pento', 'peccato che',
                'nostalgia', 'regret', 'wish i had', 'should have', 'years ago', 'remember when', 'looking back', 'mistake',
            ],
        ],
        'self_reflection_identity' => [
            'label' => 'Self-perception, identity & inner growth',
            'polarity' => 'reflective',
            'patterns' => [
                'mi sento divers', 'sono cambiat', 'sto cambiando', 'capito che', 'realizzato che', 'mi rendo conto',
                'chi sono', 'voglio diventare', 'non sono più', 'cresciut', 'maturat', 'consapevolezz',
                'autostima', 'insicur', 'fiducia in me', 'identità', 'valori', 'priorità', 'senso della vita',
                'changed', 'who i am', 'realized', 'self-esteem', 'confidence', 'identity', 'values', 'priorities', 'growth',
            ],
        ],
    ];

    /**
     * @var array<string, array<int, string>>
     */
    private const array QUALITATIVE_CUES = [
        'decisions_taken' => [
            'ho deciso', 'abbiamo deciso', 'decisione', 'scelto di', 'scelta', 'voltare pagina',
            'chiudo con', 'cambio strada', 'accettato', 'rifiutato', 'dimissioni', 'firmato',
            'decided', 'decision', 'chose to', 'turning the page', 'quit', 'accepted', 'signed',
        ],
        'decisions_avoided' => [
            'rimandat', 'rimando', 'evitato', 'evito di', 'non riesco a decidere', 'indecis',
            'dilemma', 'dubbio', 'non so se', 'da una parte', 'procrastinat', 'poi ci penso',
            'postponed', 'avoided', 'indecisive', 'dilemma', 'torn between', 'cannot decide', 'hesitating',
        ],
        'turning_points' => [
            'svolta', 'cambiato tutto', 'nuovo inizio', 'nuova fase', 'fine di un', 'inizio di un',
            'trasloco', 'nuovo lavoro', 'licenziat', 'promozion', 'rottura', 'ci siamo lasciati',
            'convivenza', 'matrimonio', 'nascita', 'lutto', 'ricovero', 'intervento', 'laurea',
            'turning point', 'changed everything', 'new chapter', 'moved to', 'new job', 'breakup', 'graduation', 'milestone',
        ],
        'repeating_problems' => [
            'di nuovo', 'ancora una volta', 'sempre lo stesso', 'solito errore', 'solito problema',
            'ci ricasco', 'ricadut', 'non imparo mai', 'stesso schema', 'ennessima volta', 'ennesima volta',
            'again and again', 'same mistake', 'same problem', 'back to square one', 'keep repeating', 'old habits',
        ],
        'aspirations_dreams' => [
            'vorrei', 'sogno', 'sognavo', 'obiettivo', 'mi piacerebbe', 'un giorno', 'progetto di',
            'ambizion', 'desidero', 'vorrei riuscire', 'piano per', 'punto a',
            'i want to', 'dream of', 'goal', 'ambition', 'someday', 'hope to', 'plan to', 'aspire',
        ],
        'values_needs' => [
            'per me conta', 'importante per me', 'ho bisogno di', 'mi serve', 'libertà', 'autonomia',
            'autenticit', 'rispetto', 'coerenza', 'famiglia', 'salute prima di tutto', 'tempo per me',
            'what matters', 'i need', 'freedom', 'autonomy', 'integrity', 'respect', 'balance', 'matters most',
        ],
        'relational_support' => [
            'mi ha aiutato', 'mi ha ascoltato', 'supporto', 'vicinanza', 'fiducia', 'bellissima serata con',
            'grazie a', 'ci siamo riavvicinati', 'splendida chiacchierata', 'mi capisce',
            'supported me', 'listened to me', 'trust', 'grateful for', 'great evening with', 'close to',
        ],
        'relational_conflict' => [
            'litigat', 'litigio', 'discussione con', 'deluso da', 'delusa da', 'distanza', 'freddezza',
            'incomprension', 'mi ha ferito', 'silenzio', 'chiuso i rapporti', 'allontanat', 'rottura',
            'argued with', 'fight with', 'disappointed in', 'drifted apart', 'hurt me', 'conflict with', 'stopped talking',
        ],
        'desired_vs_real' => [
            'vorrei avere più tempo', 'non ho mai tempo', 'sempre di corsa', 'troppo lavoro',
            'trascurato', 'trascurando', 'dovrei dedicare', 'non riesco a trovare tempo', 'vita che vorrei',
            'no time', 'always rushing', 'too much work', 'neglecting', 'wish i had more time', 'life i want',
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public function analyze(Journal $journal, ?string $from = null, ?string $to = null): array
    {
        $query = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'richTextNotes',
                'moduleMood',
                'moduleEnergy',
                'moduleHealth',
                'moduleSleep',
                'modulePhysicalActivity',
                'moduleWork',
                'moduleHobbies',
                'moduleSocialDensity',
                'moduleSocialEvents',
                'moduleCognitiveLoad',
                'moduleReading',
                'moduleSubstancesHabits',
                'people',
                'tags',
                'lifeEvents',
            ])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day');

        if ($from !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $from, $fm) === 1) {
            $query->whereRaw('(year * 10000 + month * 100 + day) >= ?', [((int) $fm[1] * 10000) + ((int) $fm[2] * 100) + (int) $fm[3]]);
        }
        if ($to !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $to, $tm) === 1) {
            $query->whereRaw('(year * 10000 + month * 100 + day) <= ?', [((int) $tm[1] * 10000) + ((int) $tm[2] * 100) + (int) $tm[3]]);
        }

        /** @var Collection<int, JournalEntry> $entries */
        $entries = $query->get();

        $goals = Goal::query()
            ->where('journal_id', $journal->id)
            ->with(['milestones', 'progressLogs'])
            ->get();

        $facts = DataAssertion::query()
            ->where('journal_id', $journal->id)
            ->where('assertion_kind', 'fact')
            ->whereNull('superseded_by_assertion_id')
            ->orderByDesc('observed_at')
            ->limit(60)
            ->get();

        $totalEntries = $entries->count();
        $notesCount = 0;
        $yearsSeen = [];
        $allMoodScores = [];

        $emotionStats = [];
        foreach (self::EMOTION_THEMES as $eKey => $eCfg) {
            $emotionStats[$eKey] = [
                'key' => $eKey,
                'label' => $eCfg['label'],
                'polarity' => $eCfg['polarity'],
                'count' => 0,
                'by_year' => [],
                'tags' => [],
                'people' => [],
                'excerpts' => [],
            ];
        }

        $cueMatches = [];
        foreach (array_keys(self::QUALITATIVE_CUES) as $cKey) {
            $cueMatches[$cKey] = [];
        }

        $declaredVsNarrativeGaps = [];
        $peopleMap = [];
        $yearChapters = [];
        $monthLoadMap = [];
        $tagByYear = [];
        $hobbyByYear = [];
        $turningPointEvents = [];
        $turningPointNotes = [];
        $noteTimelineIndex = [];

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $year = $entry->year;
            $monthKey = sprintf('%04d-%02d', $entry->year, $entry->month);
            $yearsSeen[$year] = true;

            $moodStr = $entry->moduleMood?->mood;
            $moodScore = ($moodStr !== null && isset(self::MOOD_SCORES[$moodStr])) ? self::MOOD_SCORES[$moodStr] : null;
            if ($moodScore !== null) {
                $allMoodScores[] = $moodScore;
            }

            $energyStr = $entry->moduleEnergy?->energy;
            $energyScore = ($energyStr !== null && isset(self::ENERGY_SCORES[$energyStr])) ? self::ENERGY_SCORES[$energyStr] : null;

            $sleepHours = null;
            if ($entry->moduleSleep !== null && is_numeric($entry->moduleSleep->sleep_duration_in_minutes)) {
                $mins = (int) $entry->moduleSleep->sleep_duration_in_minutes;
                if ($mins > 0) {
                    $sleepHours = round($mins / 60.0, 2);
                }
            }

            $pa = $entry->modulePhysicalActivity;
            $didWorkout = $pa !== null && ($pa->has_done_physical_activity === 'yes' || $pa->resolvedActivityTypes() !== []);
            $hb = $entry->moduleHobbies;
            $didHobbies = $hb !== null && ($hb->did_hobbies === 'yes' || (is_array($hb->hobby_types) && $hb->hobby_types !== []));
            $wk = $entry->moduleWork;
            $isHeavyWork = $wk?->work_load === 'heavy';
            $procrastinated = $wk?->work_procrastinated === 'yes';
            $isOverwhelmingCog = in_array($entry->moduleCognitiveLoad?->cognitive_load, ['high', 'overwhelming'], true);
            $didRead = $entry->moduleReading?->did_read_today === 'yes';

            $entryPeople = $entry->people->pluck('name')->values()->all();
            $entryTags = $entry->tags->pluck('name')->values()->all();

            $rawNote = $entry->richTextNotes?->getRawOriginal('body');
            $plainNote = is_string($rawNote)
                ? mb_trim(html_entity_decode(strip_tags($rawNote), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                : '';
            $lowerNote = $plainNote !== '' ? mb_strtolower($plainNote) : '';

            if ($plainNote !== '') {
                $notesCount++;
            }

            // Year chapter aggregation
            if (!isset($yearChapters[$year])) {
                $yearChapters[$year] = [
                    'year' => $year,
                    'entries_count' => 0,
                    'notes_count' => 0,
                    'moods' => [],
                    'energies' => [],
                    'sleeps' => [],
                    'workout_days' => 0,
                    'hobbies_days' => 0,
                    'reading_days' => 0,
                    'work_days' => 0,
                    'heavy_work_days' => 0,
                    'procrastinated_days' => 0,
                    'remote_days' => 0,
                    'onsite_days' => 0,
                    'alone_days' => 0,
                    'social_days' => 0,
                    'emotions' => [],
                    'people' => [],
                    'tags' => [],
                    'hobbies' => [],
                    'sample_excerpts' => [],
                ];
            }

            $yearChapters[$year]['entries_count']++;
            if ($plainNote !== '') {
                $yearChapters[$year]['notes_count']++;
            }
            if ($moodScore !== null) {
                $yearChapters[$year]['moods'][] = $moodScore;
            }
            if ($energyScore !== null) {
                $yearChapters[$year]['energies'][] = $energyScore;
            }
            if ($sleepHours !== null) {
                $yearChapters[$year]['sleeps'][] = $sleepHours;
            }
            if ($didWorkout) {
                $yearChapters[$year]['workout_days']++;
            }
            if ($didHobbies) {
                $yearChapters[$year]['hobbies_days']++;
                if (is_array($hb->hobby_types)) {
                    foreach ($hb->hobby_types as $ht) {
                        $yearChapters[$year]['hobbies'][$ht] = ($yearChapters[$year]['hobbies'][$ht] ?? 0) + 1;
                        $hobbyByYear[$ht][$year] = ($hobbyByYear[$ht][$year] ?? 0) + 1;
                    }
                }
            }
            if ($didRead) {
                $yearChapters[$year]['reading_days']++;
            }
            if ($wk !== null && ($wk->worked === 'yes' || $wk->work_load !== null || $wk->work_mode !== null)) {
                $yearChapters[$year]['work_days']++;
                if ($isHeavyWork) {
                    $yearChapters[$year]['heavy_work_days']++;
                }
                if ($procrastinated) {
                    $yearChapters[$year]['procrastinated_days']++;
                }
                if ($wk->work_mode === 'remote') {
                    $yearChapters[$year]['remote_days']++;
                } elseif ($wk->work_mode === 'on-site') {
                    $yearChapters[$year]['onsite_days']++;
                }
            }
            if ($entry->moduleSocialDensity?->social_density === 'alone') {
                $yearChapters[$year]['alone_days']++;
            } elseif ($entry->moduleSocialDensity?->social_density !== null) {
                $yearChapters[$year]['social_days']++;
            }

            foreach ($entryTags as $tName) {
                $yearChapters[$year]['tags'][$tName] = ($yearChapters[$year]['tags'][$tName] ?? 0) + 1;
                $tagByYear[$tName][$year] = ($tagByYear[$tName][$year] ?? 0) + 1;
            }

            // Monthly overload tracker
            if (!isset($monthLoadMap[$monthKey])) {
                $monthLoadMap[$monthKey] = [
                    'month' => $monthKey,
                    'entries' => 0,
                    'heavy_work' => 0,
                    'high_cog' => 0,
                    'short_sleep' => 0,
                    'low_mood' => 0,
                    'moods' => [],
                ];
            }
            $monthLoadMap[$monthKey]['entries']++;
            if ($isHeavyWork) {
                $monthLoadMap[$monthKey]['heavy_work']++;
            }
            if ($isOverwhelmingCog) {
                $monthLoadMap[$monthKey]['high_cog']++;
            }
            if ($sleepHours !== null && $sleepHours < 6.5) {
                $monthLoadMap[$monthKey]['short_sleep']++;
            }
            if ($moodScore !== null) {
                $monthLoadMap[$monthKey]['moods'][] = $moodScore;
                if ($moodScore <= 2.0) {
                    $monthLoadMap[$monthKey]['low_mood']++;
                }
            }

            // Analyze note text for emotions, cues, and declared-vs-narrative tension
            $posHits = 0;
            $negHits = 0;
            $matchedEmotionsToday = [];

            if ($lowerNote !== '') {
                foreach (self::EMOTION_THEMES as $eKey => $eCfg) {
                    $hit = $this->firstMatchedPattern($lowerNote, $eCfg['patterns']);
                    if ($hit === null) {
                        continue;
                    }
                    $matchedEmotionsToday[] = $eKey;
                    $emotionStats[$eKey]['count']++;
                    $emotionStats[$eKey]['by_year'][$year] = ($emotionStats[$eKey]['by_year'][$year] ?? 0) + 1;
                    $yearChapters[$year]['emotions'][$eKey] = ($yearChapters[$year]['emotions'][$eKey] ?? 0) + 1;

                    foreach ($entryTags as $tName) {
                        $emotionStats[$eKey]['tags'][$tName] = ($emotionStats[$eKey]['tags'][$tName] ?? 0) + 1;
                    }
                    foreach ($entryPeople as $pName) {
                        $emotionStats[$eKey]['people'][$pName] = ($emotionStats[$eKey]['people'][$pName] ?? 0) + 1;
                    }
                    if (count($emotionStats[$eKey]['excerpts']) < 12) {
                        $emotionStats[$eKey]['excerpts'][] = [
                            'date' => $dateStr,
                            'mood' => $moodStr,
                            'cue' => $hit,
                            'excerpt' => Str::limit($plainNote, 200),
                        ];
                    }
                    if ($eCfg['polarity'] === 'positive') {
                        $posHits++;
                    } elseif ($eCfg['polarity'] === 'negative') {
                        $negHits++;
                    }
                }

                // Qualitative cues
                foreach (self::QUALITATIVE_CUES as $cKey => $patterns) {
                    $hit = $this->firstMatchedPattern($lowerNote, $patterns);
                    if ($hit !== null && count($cueMatches[$cKey]) < 20) {
                        $cueMatches[$cKey][] = [
                            'date' => $dateStr,
                            'year' => $year,
                            'mood' => $moodStr,
                            'cue' => $hit,
                            'people' => $entryPeople,
                            'tags' => $entryTags,
                            'excerpt' => Str::limit($plainNote, 220),
                        ];
                    }
                }

                // Declared vs narrative tension
                if ($moodScore !== null && $moodScore >= 3.0 && $negHits >= 2 && $posHits === 0 && count($declaredVsNarrativeGaps) < 15) {
                    $declaredVsNarrativeGaps[] = [
                        'date' => $dateStr,
                        'declared_mood' => $moodStr,
                        'narrative_signal' => implode(', ', array_intersect($matchedEmotionsToday, ['anxiety_worry', 'frustration_anger', 'demotivation_burnout', 'sadness_loneliness'])),
                        'type' => 'positive_or_neutral_label_with_distress_narrative',
                        'excerpt' => Str::limit($plainNote, 200),
                    ];
                } elseif ($moodScore !== null && $moodScore <= 2.0 && $posHits >= 1 && $negHits === 0 && count($declaredVsNarrativeGaps) < 15) {
                    $declaredVsNarrativeGaps[] = [
                        'date' => $dateStr,
                        'declared_mood' => $moodStr,
                        'narrative_signal' => implode(', ', array_intersect($matchedEmotionsToday, ['enthusiasm_joy', 'serenity_clarity'])),
                        'type' => 'negative_label_with_positive_narrative',
                        'excerpt' => Str::limit($plainNote, 200),
                    ];
                }

                // High-salience turning point note candidates
                $noteLen = mb_strlen($plainNote);
                if ($noteLen >= 180 || in_array('self_reflection_identity', $matchedEmotionsToday, true)) {
                    $noteTimelineIndex[] = [
                        'date' => $dateStr,
                        'year' => $year,
                        'len' => $noteLen,
                        'mood' => $moodStr,
                        'excerpt' => Str::limit($plainNote, 240),
                    ];
                }

                if (count($yearChapters[$year]['sample_excerpts']) < 5 && $noteLen >= 60) {
                    $yearChapters[$year]['sample_excerpts'][] = [
                        'date' => $dateStr,
                        'mood' => $moodStr,
                        'excerpt' => Str::limit($plainNote, 180),
                    ];
                }
            }

            // Relational tracking per person
            $hasConflictNote = $lowerNote !== '' && $this->firstMatchedPattern($lowerNote, self::QUALITATIVE_CUES['relational_conflict']) !== null;
            $hasSupportNote = $lowerNote !== '' && $this->firstMatchedPattern($lowerNote, self::QUALITATIVE_CUES['relational_support']) !== null;

            foreach ($entryPeople as $pName) {
                $yearChapters[$year]['people'][$pName] = ($yearChapters[$year]['people'][$pName] ?? 0) + 1;
                if (!isset($peopleMap[$pName])) {
                    $peopleMap[$pName] = [
                        'name' => $pName,
                        'total_days' => 0,
                        'first_seen' => $dateStr,
                        'last_seen' => $dateStr,
                        'by_year' => [],
                        'moods' => [],
                        'support_days' => 0,
                        'conflict_days' => 0,
                        'key_episodes' => [],
                    ];
                }
                $peopleMap[$pName]['total_days']++;
                $peopleMap[$pName]['last_seen'] = $dateStr;
                $peopleMap[$pName]['by_year'][$year] = ($peopleMap[$pName]['by_year'][$year] ?? 0) + 1;
                if ($moodScore !== null) {
                    $peopleMap[$pName]['moods'][] = $moodScore;
                }
                if ($hasSupportNote) {
                    $peopleMap[$pName]['support_days']++;
                }
                if ($hasConflictNote) {
                    $peopleMap[$pName]['conflict_days']++;
                }
                if ($plainNote !== '' && count($peopleMap[$pName]['key_episodes']) < 5 && ($hasConflictNote || $hasSupportNote || $moodScore === 5.0 || $moodScore === 1.0 || count($peopleMap[$pName]['key_episodes']) < 2)) {
                    $peopleMap[$pName]['key_episodes'][] = [
                        'date' => $dateStr,
                        'mood' => $moodStr,
                        'tone' => $hasConflictNote ? 'conflict' : ($hasSupportNote ? 'support' : 'general'),
                        'excerpt' => Str::limit($plainNote, 160),
                    ];
                }
            }

            // Structured LifeEvent turning points
            foreach ($entry->lifeEvents as $ev) {
                /** @var LifeEvent $ev */
                if ($ev->merged_into_event_id !== null) {
                    continue;
                }
                if (in_array($ev->event_type, ['milestone', 'achievement', 'difficulty', 'trip', 'concert', 'health'], true)) {
                    $turningPointEvents[] = [
                        'date' => $ev->event_date?->format('Y-m-d') ?? $dateStr,
                        'type' => $ev->event_type,
                        'name' => $ev->name,
                        'description' => $ev->description !== null ? Str::limit($ev->description, 160) : null,
                    ];
                }
            }
        }

        $sortedYears = array_keys($yearsSeen);
        sort($sortedYears);
        $baselineMood = $allMoodScores !== [] ? round(array_sum($allMoodScores) / count($allMoodScores), 2) : null;
        $latestYear = $sortedYears !== [] ? $sortedYears[count($sortedYears) - 1] : null;
        $earliestYear = $sortedYears !== [] ? $sortedYears[0] : null;

        // 1. Finalize Emotional Landscape
        $emotionSummary = [];
        foreach ($emotionStats as $eData) {
            if ($eData['count'] === 0) {
                continue;
            }
            arsort($eData['tags']);
            arsort($eData['people']);
            arsort($eData['by_year']);
            $emotionSummary[] = [
                'key' => $eData['key'],
                'label' => $eData['label'],
                'polarity' => $eData['polarity'],
                'count' => $eData['count'],
                'peak_year' => array_key_first($eData['by_year']),
                'by_year' => $eData['by_year'],
                'top_tags' => array_slice(array_keys($eData['tags']), 0, 5),
                'top_people' => array_slice(array_keys($eData['people']), 0, 5),
                'excerpts' => array_slice($eData['excerpts'], 0, 6),
            ];
        }
        usort($emotionSummary, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);

        // 2. Finalize Relational Dynamics
        $relationships = [];
        foreach ($peopleMap as $pData) {
            $avgMood = $pData['moods'] !== [] ? round(array_sum($pData['moods']) / count($pData['moods']), 2) : null;
            $moodDelta = ($avgMood !== null && $baselineMood !== null) ? round($avgMood - $baselineMood, 2) : null;
            $trajectory = $this->classifyPersonTrajectory($pData['by_year'], $sortedYears);

            $relationships[] = [
                'name' => $pData['name'],
                'total_days' => $pData['total_days'],
                'first_seen' => $pData['first_seen'],
                'last_seen' => $pData['last_seen'],
                'by_year' => $pData['by_year'],
                'trajectory' => $trajectory,
                'avg_mood' => $avgMood,
                'mood_delta' => $moodDelta,
                'support_days' => $pData['support_days'],
                'conflict_days' => $pData['conflict_days'],
                'key_episodes' => $pData['key_episodes'],
            ];
        }
        usort($relationships, static fn(array $a, array $b): int => $b['total_days'] <=> $a['total_days']);

        // 3. Finalize Chronological Life Chapters
        ksort($yearChapters);
        $chapters = [];
        foreach ($yearChapters as $yr => $ch) {
            arsort($ch['people']);
            arsort($ch['tags']);
            arsort($ch['hobbies']);
            arsort($ch['emotions']);

            $avgM = $ch['moods'] !== [] ? round(array_sum($ch['moods']) / count($ch['moods']), 2) : null;
            $avgE = $ch['energies'] !== [] ? round(array_sum($ch['energies']) / count($ch['energies']), 2) : null;
            $avgS = $ch['sleeps'] !== [] ? round(array_sum($ch['sleeps']) / count($ch['sleeps']), 2) : null;
            $heavyRate = $ch['work_days'] > 0 ? round(($ch['heavy_work_days'] / $ch['work_days']) * 100.0, 1) : 0.0;
            $workoutRate = round(($ch['workout_days'] / $ch['entries_count']) * 100.0, 1);
            $hobbyRate = round(($ch['hobbies_days'] / $ch['entries_count']) * 100.0, 1);

            $phaseLabel = match (true) {
                $heavyRate >= 40.0 || ($avgM !== null && $avgM < 2.8) => 'overload_or_challenge',
                $avgM !== null && $avgM >= 3.8 && $workoutRate >= 25.0 => 'growth_and_vitality',
                $avgM !== null && $avgM >= 3.4 => 'stability_and_flow',
                default => 'transition_and_reflection',
            };

            $topEmotionKey = array_key_first($ch['emotions']);
            $chapters[] = [
                'year' => $yr,
                'phase' => $phaseLabel,
                'entries_count' => $ch['entries_count'],
                'notes_count' => $ch['notes_count'],
                'avg_mood' => $avgM,
                'avg_energy' => $avgE,
                'avg_sleep_hours' => $avgS,
                'workout_rate_pct' => $workoutRate,
                'hobbies_rate_pct' => $hobbyRate,
                'heavy_work_rate_pct' => $heavyRate,
                'procrastination_rate_pct' => $ch['work_days'] > 0 ? round(($ch['procrastinated_days'] / $ch['work_days']) * 100.0, 1) : null,
                'dominant_emotion' => is_string($topEmotionKey) ? self::EMOTION_THEMES[$topEmotionKey]['label'] : null,
                'top_people' => array_slice(array_keys($ch['people']), 0, 5),
                'top_tags' => array_slice(array_keys($ch['tags']), 0, 6),
                'top_hobbies' => array_slice(array_keys($ch['hobbies']), 0, 4),
                'sample_excerpts' => $ch['sample_excerpts'],
            ];
        }

        // 4. Overload Months
        $overloadMonths = [];
        foreach ($monthLoadMap as $mRow) {
            if ($mRow['entries'] < 3) {
                continue;
            }
            $score = ($mRow['heavy_work'] * 2) + ($mRow['high_cog'] * 2) + $mRow['short_sleep'] + ($mRow['low_mood'] * 2);
            if ($score >= 4) {
                $overloadMonths[] = [
                    'month' => $mRow['month'],
                    'entries' => $mRow['entries'],
                    'heavy_work_days' => $mRow['heavy_work'],
                    'high_cog_days' => $mRow['high_cog'],
                    'short_sleep_days' => $mRow['short_sleep'],
                    'low_mood_days' => $mRow['low_mood'],
                    'avg_mood' => $mRow['moods'] !== [] ? round(array_sum($mRow['moods']) / count($mRow['moods']), 2) : null,
                    'overload_score' => $score,
                ];
            }
        }
        usort($overloadMonths, static fn(array $a, array $b): int => $b['overload_score'] <=> $a['overload_score']);

        // 5. Growing vs Abandoned Activities (Hobbies + Multi-year Tags)
        $growingActivities = [];
        $fadingActivities = [];
        if (count($sortedYears) >= 2 && $latestYear !== null) {
            foreach ($hobbyByYear as $hKey => $yrMap) {
                $recentCount = $yrMap[$latestYear] ?? 0;
                $earlierTotal = array_sum($yrMap) - $recentCount;
                $earlierYears = max(1, count($sortedYears) - 1);
                $earlierAvg = $earlierTotal / $earlierYears;
                if ($earlierTotal >= 2 && $recentCount === 0) {
                    $fadingActivities[] = [
                        'name' => str_replace('_', ' ', $hKey),
                        'kind' => 'hobby',
                        'earlier_total' => $earlierTotal,
                        'recent_count' => $recentCount,
                    ];
                } elseif ($recentCount >= 3 && $recentCount > ($earlierAvg * 1.4)) {
                    $growingActivities[] = [
                        'name' => str_replace('_', ' ', $hKey),
                        'kind' => 'hobby',
                        'earlier_avg' => round($earlierAvg, 1),
                        'recent_count' => $recentCount,
                    ];
                }
            }
        }

        // 6. Recurring Autobiographical Themes (tags across >= 2 years)
        $recurringThemes = [];
        foreach ($tagByYear as $tagName => $yrMap) {
            if (count($yrMap) >= 2 || array_sum($yrMap) >= 5) {
                $recurringThemes[] = [
                    'tag' => $tagName,
                    'years_count' => count($yrMap),
                    'total_days' => array_sum($yrMap),
                    'first_year' => min(array_keys($yrMap)),
                    'last_year' => max(array_keys($yrMap)),
                ];
            }
        }
        usort($recurringThemes, static fn(array $a, array $b): int => [$b['years_count'], $b['total_days']] <=> [$a['years_count'], $a['total_days']]);

        // 7. Goals & Intention-Action Gap
        $goalsAudit = [
            'total' => $goals->count(),
            'completed' => [],
            'active_on_track' => [],
            'neglected_or_stalled' => [],
            'abandoned' => [],
        ];
        foreach ($goals as $g) {
            $lastDate = $g->progressLogs->first()?->recorded_date?->format('Y-m-d');
            $daysSince = $lastDate !== null ? (int) Date::parse($lastDate)->diffInDays(now()) : null;
            $item = [
                'title' => $g->title,
                'category' => $g->category,
                'status' => $g->status,
                'progress_pct' => $g->progressPercent(),
                'last_update' => $lastDate,
                'days_since_update' => $daysSince,
            ];
            if ($g->status === 'completed') {
                $goalsAudit['completed'][] = $item;
            } elseif ($g->status === 'abandoned' || $g->status === 'paused') {
                $goalsAudit['abandoned'][] = $item;
            } elseif ($daysSince === null || $daysSince >= 14) {
                $goalsAudit['neglected_or_stalled'][] = $item;
            } else {
                $goalsAudit['active_on_track'][] = $item;
            }
        }

        // Pick longest / deepest turning point notes
        foreach ($cueMatches['turning_points'] as $tp) {
            $turningPointNotes[] = $tp;
        }
        usort($noteTimelineIndex, static fn(array $a, array $b): int => $b['len'] <=> $a['len']);

        return [
            'meta' => [
                'entries_analyzed' => $totalEntries,
                'notes_analyzed' => $notesCount,
                'years_covered' => $sortedYears,
                'earliest_year' => $earliestYear,
                'latest_year' => $latestYear,
                'baseline_mood' => $baselineMood,
                'facts_count' => $facts->count(),
            ],
            'emotional_landscape' => [
                'themes' => $emotionSummary,
                'declared_vs_narrative_gaps' => $declaredVsNarrativeGaps,
            ],
            'relational_dynamics' => [
                'core_people' => array_slice($relationships, 0, 15),
                'strengthening' => array_values(array_filter($relationships, static fn(array $r): bool => $r['trajectory'] === 'strengthening')),
                'fading_or_ended' => array_values(array_filter($relationships, static fn(array $r): bool => in_array($r['trajectory'], ['fading', 'dormant_or_ended'], true))),
                'new_recent' => array_values(array_filter($relationships, static fn(array $r): bool => $r['trajectory'] === 'new_recent')),
                'positive_mood_links' => array_slice(array_values(array_filter($relationships, static fn(array $r): bool => $r['mood_delta'] !== null && $r['mood_delta'] >= 0.25 && $r['total_days'] >= 2)), 0, 8),
                'stress_or_conflict_links' => array_slice(array_values(array_filter($relationships, static fn(array $r): bool => $r['conflict_days'] > 0 || ($r['mood_delta'] !== null && $r['mood_delta'] <= -0.25 && $r['total_days'] >= 2))), 0, 8),
                'support_excerpts' => array_slice($cueMatches['relational_support'], 0, 8),
                'conflict_excerpts' => array_slice($cueMatches['relational_conflict'], 0, 8),
            ],
            'turning_points_and_chapters' => [
                'chapters' => $chapters,
                'structured_milestones' => array_slice($turningPointEvents, 0, 20),
                'turning_point_notes' => array_slice($turningPointNotes, 0, 12),
                'deepest_reflections' => array_slice($noteTimelineIndex, 0, 10),
            ],
            'decisions_and_loops' => [
                'decisions_taken' => array_slice($cueMatches['decisions_taken'], 0, 12),
                'decisions_avoided' => array_slice($cueMatches['decisions_avoided'], 0, 12),
                'repeating_problems' => array_slice($cueMatches['repeating_problems'], 0, 12),
            ],
            'goals_and_reality_gap' => [
                'goals_audit' => $goalsAudit,
                'aspirations_in_notes' => array_slice($cueMatches['aspirations_dreams'], 0, 12),
                'desired_vs_real_notes' => array_slice($cueMatches['desired_vs_real'], 0, 10),
            ],
            'values_and_identity' => [
                'values_and_needs_notes' => array_slice($cueMatches['values_needs'], 0, 12),
                'self_reflection_notes' => array_slice($emotionStats['self_reflection_identity']['excerpts'], 0, 10),
                'recorded_facts' => $facts->take(20)->map(static fn(DataAssertion $f): array => [
                    'domain' => $f->domain,
                    'key' => $f->attribute_key,
                    'value' => $f->value_json,
                    'observed_at' => $f->observed_at?->format('Y-m-d'),
                ])->all(),
            ],
            'time_and_routines' => [
                'overload_months' => array_slice($overloadMonths, 0, 10),
                'growing_activities' => $growingActivities,
                'fading_activities' => $fadingActivities,
            ],
            'memory_and_autobiographical_arc' => [
                'recurring_themes' => array_slice($recurringThemes, 0, 15),
                'nostalgia_and_regrets' => array_slice($emotionStats['nostalgia_regret']['excerpts'], 0, 10),
                'earliest_chapter' => $chapters[0] ?? null,
                'latest_chapter' => $chapters !== [] ? $chapters[count($chapters) - 1] : null,
            ],
        ];
    }

    /**
     * Format a compact, multi-year Autobiographical Evidence Dossier for Local LLM synthesis.
     *
     * @param  array<string, mixed>  $profile
     */
    public static function toLlmDossier(array $profile): string
    {
        $meta = $profile['meta'];
        $lines = [
            '## Autobiographical & Qualitative Multi-Year Dossier (Deterministic Extraction)',
            sprintf(
                'Coverage: %d entries (%d with rich notes) spanning years: %s. Overall baseline mood: %s/5.',
                $meta['entries_analyzed'],
                $meta['notes_analyzed'],
                $meta['years_covered'] !== [] ? implode(', ', $meta['years_covered']) : 'none',
                $meta['baseline_mood'] !== null ? number_format((float) $meta['baseline_mood'], 2) : 'n/a',
            ),
        ];

        $chapters = $profile['turning_points_and_chapters']['chapters'] ?? [];
        if ($chapters !== []) {
            $lines[] = '';
            $lines[] = '### Chronological Life Chapters by Year';
            foreach ($chapters as $ch) {
                $lines[] = sprintf(
                    '- %d [%s]: %d entries (%d notes), mood=%s, energy=%s, sleep=%sh, workouts=%.0f%%, hobbies=%.0f%%, heavy_work=%.0f%%, dominant_emotion=%s, top_people=[%s], top_tags=[%s]',
                    $ch['year'],
                    $ch['phase'],
                    $ch['entries_count'],
                    $ch['notes_count'],
                    $ch['avg_mood'] ?? 'n/a',
                    $ch['avg_energy'] ?? 'n/a',
                    $ch['avg_sleep_hours'] ?? 'n/a',
                    $ch['workout_rate_pct'],
                    $ch['hobbies_rate_pct'],
                    $ch['heavy_work_rate_pct'],
                    $ch['dominant_emotion'] ?? 'n/a',
                    implode(', ', $ch['top_people']),
                    implode(', ', $ch['top_tags']),
                );
            }
        }

        $emotions = $profile['emotional_landscape']['themes'] ?? [];
        if ($emotions !== []) {
            $lines[] = '';
            $lines[] = '### Recurring Emotional Themes & Context';
            foreach (array_slice($emotions, 0, 8) as $em) {
                $lines[] = sprintf(
                    '- %s (%d notes, peak=%s, tags=[%s], people=[%s])',
                    $em['label'],
                    $em['count'],
                    $em['peak_year'] ?? 'n/a',
                    implode(', ', $em['top_tags']),
                    implode(', ', $em['top_people']),
                );
                foreach (array_slice($em['excerpts'], 0, 2) as $ex) {
                    $lines[] = sprintf('  - [%s] (mood=%s): "%s"', $ex['date'], $ex['mood'] ?? 'n/a', $ex['excerpt']);
                }
            }
        }

        $gaps = $profile['emotional_landscape']['declared_vs_narrative_gaps'] ?? [];
        if ($gaps !== []) {
            $lines[] = '';
            $lines[] = '### Declared Mood vs Narrative Tensions';
            foreach (array_slice($gaps, 0, 5) as $g) {
                $lines[] = sprintf('- [%s] declared=%s vs narrative=%s: "%s"', $g['date'], $g['declared_mood'], $g['narrative_signal'], $g['excerpt']);
            }
        }

        $people = $profile['relational_dynamics']['core_people'] ?? [];
        if ($people !== []) {
            $lines[] = '';
            $lines[] = '### Key Relationships & Trajectories';
            foreach (array_slice($people, 0, 10) as $p) {
                $lines[] = sprintf(
                    '- %s: %d days (%s to %s), trajectory=%s, avg_mood=%s (delta=%s), support=%d, conflict=%d',
                    $p['name'],
                    $p['total_days'],
                    $p['first_seen'],
                    $p['last_seen'],
                    $p['trajectory'],
                    $p['avg_mood'] ?? 'n/a',
                    $p['mood_delta'] !== null ? sprintf('%+.2f', $p['mood_delta']) : 'n/a',
                    $p['support_days'],
                    $p['conflict_days'],
                );
            }
        }

        $appendExcerptSection = static function (string $title, array $items) use (&$lines): void {
            if ($items === []) {
                return;
            }
            $lines[] = '';
            $lines[] = '### ' . $title;
            foreach (array_slice($items, 0, 5) as $it) {
                $lines[] = sprintf('- [%s]: "%s"', $it['date'], $it['excerpt']);
            }
        };

        $appendExcerptSection('Turning Points & Milestones in Notes', $profile['turning_points_and_chapters']['turning_point_notes'] ?? []);
        $appendExcerptSection('Decisions Taken', $profile['decisions_and_loops']['decisions_taken'] ?? []);
        $appendExcerptSection('Postponed Decisions & Dilemmas', $profile['decisions_and_loops']['decisions_avoided'] ?? []);
        $appendExcerptSection('Repeating Problems / Errors', $profile['decisions_and_loops']['repeating_problems'] ?? []);
        $appendExcerptSection('Stated Dreams & Aspirations', $profile['goals_and_reality_gap']['aspirations_in_notes'] ?? []);
        $appendExcerptSection('Values, Needs & Self-Reflection', $profile['values_and_identity']['self_reflection_notes'] ?? []);
        $appendExcerptSection('Nostalgia & Regrets', $profile['memory_and_autobiographical_arc']['nostalgia_and_regrets'] ?? []);

        $fading = $profile['time_and_routines']['fading_activities'] ?? [];
        $growing = $profile['time_and_routines']['growing_activities'] ?? [];
        if ($fading !== [] || $growing !== []) {
            $lines[] = '';
            $lines[] = '### Routine & Activity Shifts';
            foreach ($fading as $f) {
                $lines[] = sprintf('- Faded/Abandoned: %s (earlier=%d, latest_year=%d)', $f['name'], $f['earlier_total'], $f['recent_count']);
            }
            foreach ($growing as $g) {
                $lines[] = sprintf('- Growing: %s (earlier_avg=%.1f, latest_year=%d)', $g['name'], $g['earlier_avg'], $g['recent_count']);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, string>  $patterns
     */
    private function firstMatchedPattern(string $lowerText, array $patterns): ?string
    {
        foreach ($patterns as $pat) {
            if (str_contains($lowerText, $pat)) {
                return $pat;
            }
        }

        return null;
    }

    /**
     * @param  array<int, int>  $byYear
     * @param  array<int, int>  $allYears
     */
    private function classifyPersonTrajectory(array $byYear, array $allYears): string
    {
        if (count($allYears) < 2) {
            return 'steady';
        }

        $latest = $allYears[count($allYears) - 1];
        $recentCount = $byYear[$latest] ?? 0;
        $earlierYears = array_slice($allYears, 0, -1);
        $earlierTotal = 0;
        foreach ($earlierYears as $ey) {
            $earlierTotal += $byYear[$ey] ?? 0;
        }
        $earlierAvg = $earlierTotal / max(1, count($earlierYears));

        if ($earlierTotal === 0 && $recentCount >= 2) {
            return 'new_recent';
        }
        if ($earlierTotal >= 3 && $recentCount === 0) {
            return 'dormant_or_ended';
        }
        if ($earlierAvg >= 2.0 && $recentCount < ($earlierAvg * 0.5)) {
            return 'fading';
        }
        if ($recentCount >= 3 && $recentCount > ($earlierAvg * 1.4)) {
            return 'strengthening';
        }

        return 'steady';
    }
}
