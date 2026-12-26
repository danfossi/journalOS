<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Enums\EntityType;
use App\Models\Decision;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntity;
use App\Models\JournalEntityAlias;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
use App\Models\LifeEvent;
use App\Models\MobileEvidenceItem;
use App\Models\RawEvidence;
use App\Models\SocialInteraction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Consolidates every observed interaction across pivot links, unlinked diary notes, LifeEvents,
 * Decisions, SocialInteractions, and smartphone communications into an evidence-backed biographical
 * and 6-dimension psychological dossier with full multi-year pagination and LLM/MCP ingestion.
 */
final class PeopleIntelligenceService
{
    /** @var array<int, string> */
    public const array RELATIONSHIP_STATUSES = [
        'partner',
        'ex_partner',
        'spouse',
        'family',
        'close_friend',
        'friend',
        'colleague',
        'professional',
        'acquaintance',
        'estranged',
        'other',
    ];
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

    /** @var array<int, string> */
    private const array CONFLICT_WORDS = [
        'litig', 'discuss', 'tension', 'arrabbi', 'delus', 'bloccat', 'blocco', 'scler', 'conflitt',
        'polemic', 'frustraz', 'stanc', 'pesant', 'ansia', 'stress', 'rott', 'chiusura', 'distanz', 'sfog', 'gelosi',
    ];

    /** @var array<int, string> */
    private const array POSITIVE_WORDS = [
        'felic', 'content', 'rid', 'divert', 'seren', 'ottim', 'bella serata', 'ringraz', 'grazie',
        'rassicur', 'support', 'aiut', 'fiduc', 'amiciz', 'abbracc', 'sorpres', 'fantast', 'affettuos',
    ];

    /** @var array<int, string> */
    private const array ROMANTIC_WORDS = [
        'coppia', 'fidanzat', 'partner', 'storia', 'amore', 'gelosi', 'convivenz', 'chiusura definitiva',
        'tatuaggio', 'anniversario', 'baci', 'nostra passata', 'ci siamo lasciat', 'siamo stati insieme',
    ];

    /**
     * Resolve a JournalPerson by numeric ID, canonical name, or entity alias.
     */
    public function resolvePerson(Journal $journal, int|string $identifier): ?JournalPerson
    {
        if (is_int($identifier) || ctype_digit(mb_trim((string) $identifier))) {
            $byId = JournalPerson::query()
                ->where('journal_id', $journal->id)
                ->whereKey((int) $identifier)
                ->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        $norm = JournalPerson::normalizeName((string) $identifier);
        if ($norm === '') {
            return null;
        }

        $byName = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->where('normalized_name', $norm)
            ->first();
        if ($byName !== null) {
            return $byName;
        }

        $aliasEntity = JournalEntityAlias::query()
            ->where('normalized_alias', $norm)
            ->whereHas('entity', static function ($q) use ($journal): void {
                $q->where('journal_id', $journal->id)
                    ->where('entity_type', EntityType::Person->value)
                    ->whereNotNull('journal_person_id');
            })
            ->with('entity')
            ->first();

        if ($aliasEntity !== null && $aliasEntity->entity->journal_person_id !== null) {
            return JournalPerson::query()
                ->where('journal_id', $journal->id)
                ->whereKey($aliasEntity->entity->journal_person_id)
                ->first();
        }

        return null;
    }

    /**
     * Build the fast, searchable, sortable People Intelligence directory for a journal.
     *
     * @return array{
     *   baseline: array{mood: float|null, energy: float|null, sample_size: int},
     *   kpis: array{total_people: int, active_30d: int, positive_anchors: int, cooling_ties: int},
     *   people: array<int, array<string, mixed>>
     * }
     */
    public function getDirectory(Journal $journal, ?string $search = null, string $sort = 'interactions'): array
    {
        $ownerSelfNames = (new TimelineHeadlineService())->ownerSelfNames($journal);

        $entitiesByPersonId = JournalEntity::query()
            ->where('journal_id', $journal->id)
            ->where('entity_type', EntityType::Person->value)
            ->whereNotNull('journal_person_id')
            ->get()
            ->keyBy('journal_person_id');

        $peopleRows = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->get()
            ->filter(static function (JournalPerson $p) use ($ownerSelfNames, $entitiesByPersonId): bool {
                if (in_array($p->normalized_name, $ownerSelfNames, true)) {
                    return false;
                }
                if (ContactNoiseFilter::isNonHumanContact($p->name)) {
                    return false;
                }
                $ent = $entitiesByPersonId->get($p->id);
                $meta = is_array($ent?->metadata) ? $ent->metadata : [];

                return ($meta['is_self'] ?? false) !== true;
            })
            ->values();

        // Fast indexed SQL aggregation for counts & date spans per person
        $pivotStats = DB::table('journal_entry_person as jep')
            ->join('journal_entries as je', 'je.id', '=', 'jep.journal_entry_id')
            ->where('je.journal_id', $journal->id)
            ->groupBy('jep.journal_person_id')
            ->selectRaw('jep.journal_person_id as pid, COUNT(DISTINCT je.id) as days_count, MIN(je.year * 10000 + je.month * 100 + je.day) as min_d, MAX(je.year * 10000 + je.month * 100 + je.day) as max_d, COUNT(DISTINCT je.year) as years_count')
            ->get()
            ->keyBy('pid');

        $tagRows = DB::table('journal_entry_person as jep')
            ->join('journal_entries as je', 'je.id', '=', 'jep.journal_entry_id')
            ->join('journal_entry_tag as jet', 'jet.journal_entry_id', '=', 'je.id')
            ->join('journal_tags as jt', 'jt.id', '=', 'jet.journal_tag_id')
            ->where('je.journal_id', $journal->id)
            ->groupBy('jep.journal_person_id', 'jt.name')
            ->selectRaw('jep.journal_person_id as pid, jt.name as tag_name, COUNT(*) as cnt')
            ->orderByDesc('cnt')
            ->get();

        /** @var array<int, array<string, int>> $topTagsByPid */
        $topTagsByPid = [];
        foreach ($tagRows as $tr) {
            $pid = (int) $tr->pid;
            if (!isset($topTagsByPid[$pid])) {
                $topTagsByPid[$pid] = [];
            }
            if (count($topTagsByPid[$pid]) < 6) {
                $topTagsByPid[$pid][(string) $tr->tag_name] = (int) $tr->cnt;
            }
        }

        // Load mood/energy only for entries (encrypted fields must be decrypted in PHP)
        $entriesMood = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['people:id', 'moduleMood', 'moduleEnergy'])
            ->get(['id', 'journal_id', 'year', 'month', 'day']);

        $allMoods = [];
        $allEnergies = [];
        /** @var array<int, array{moods: array<int, float>, energies: array<int, float>}> $moodByPid */
        $moodByPid = [];

        foreach ($entriesMood as $entry) {
            $mv = ($entry->moduleMood?->mood !== null && isset(self::MOOD_SCORES[$entry->moduleMood->mood]))
                ? self::MOOD_SCORES[$entry->moduleMood->mood]
                : null;
            $ev = ($entry->moduleEnergy?->energy !== null && isset(self::ENERGY_SCORES[$entry->moduleEnergy->energy]))
                ? self::ENERGY_SCORES[$entry->moduleEnergy->energy]
                : null;
            if ($mv !== null) {
                $allMoods[] = $mv;
            }
            if ($ev !== null) {
                $allEnergies[] = $ev;
            }
            if ($mv === null && $ev === null) {
                continue;
            }
            foreach ($entry->people as $p) {
                if (!isset($moodByPid[$p->id])) {
                    $moodByPid[$p->id] = ['moods' => [], 'energies' => []];
                }
                if ($mv !== null) {
                    $moodByPid[$p->id]['moods'][] = $mv;
                }
                if ($ev !== null) {
                    $moodByPid[$p->id]['energies'][] = $ev;
                }
            }
        }

        // SocialInteraction aggregates
        $siStats = [];
        foreach (SocialInteraction::query()->where('journal_id', $journal->id)->get() as $si) {
            if ($si->journal_person_id === null) {
                continue;
            }
            $pid = $si->journal_person_id;
            if (!isset($siStats[$pid])) {
                $siStats[$pid] = ['count' => 0, 'calls' => 0, 'call_minutes' => 0, 'messages' => 0, 'in_person' => 0, 'channels' => [], 'last' => null, 'first' => null];
            }
            $siStats[$pid]['count']++;
            $siStats[$pid]['channels'][$si->channel] = ($siStats[$pid]['channels'][$si->channel] ?? 0) + 1;
            if ($si->channel === 'phone') {
                $siStats[$pid]['calls']++;
                $siStats[$pid]['call_minutes'] += (int) ($si->duration_minutes ?? 0);
            } elseif (in_array($si->channel, ['whatsapp', 'sms', 'email', 'social_media'], true)) {
                $siStats[$pid]['messages']++;
            }
            if ($si->is_in_person || $si->channel === 'in_person') {
                $siStats[$pid]['in_person']++;
            }
            if ($si->interacted_at !== null) {
                $ds = $si->interacted_at->format('Y-m-d');
                if ($siStats[$pid]['first'] === null || $ds < $siStats[$pid]['first']) {
                    $siStats[$pid]['first'] = $ds;
                }
                if ($siStats[$pid]['last'] === null || $ds > $siStats[$pid]['last']) {
                    $siStats[$pid]['last'] = $ds;
                }
            }
        }

        // LifeEvent pivot counts
        $evCounts = DB::table('life_event_entities as lee')
            ->join('life_events as le', 'le.id', '=', 'lee.life_event_id')
            ->join('journal_entities as jent', 'jent.id', '=', 'lee.entity_id')
            ->where('le.journal_id', $journal->id)
            ->whereNull('le.merged_into_event_id')
            ->whereNotNull('jent.journal_person_id')
            ->groupBy('jent.journal_person_id')
            ->selectRaw('jent.journal_person_id as pid, COUNT(DISTINCT le.id) as cnt')
            ->pluck('cnt', 'pid')
            ->all();

        $baseMood = $allMoods !== [] ? round(array_sum($allMoods) / count($allMoods), 2) : null;
        $baseEnergy = $allEnergies !== [] ? round(array_sum($allEnergies) / count($allEnergies), 2) : null;
        $today = Carbon::today();
        $searchLower = $search !== null && mb_trim($search) !== '' ? mb_strtolower(mb_trim($search)) : null;

        $active30d = 0;
        $positiveAnchors = 0;
        $coolingTies = 0;
        $out = [];

        foreach ($peopleRows as $p) {
            $pv = $pivotStats->get($p->id);
            $daysCount = $pv !== null ? (int) $pv->days_count : 0;
            $yearsCount = $pv !== null ? (int) $pv->years_count : 0;
            $firstSeen = $pv !== null && $pv->min_d !== null ? $this->intDateToString((int) $pv->min_d) : null;
            $lastSeen = $pv !== null && $pv->max_d !== null ? $this->intDateToString((int) $pv->max_d) : null;

            $si = $siStats[$p->id] ?? ['count' => 0, 'calls' => 0, 'call_minutes' => 0, 'messages' => 0, 'in_person' => 0, 'channels' => [], 'first' => null, 'last' => null];
            if ($si['first'] !== null && ($firstSeen === null || $si['first'] < $firstSeen)) {
                $firstSeen = $si['first'];
            }
            if ($si['last'] !== null && ($lastSeen === null || $si['last'] > $lastSeen)) {
                $lastSeen = $si['last'];
            }

            $eventsCount = (int) ($evCounts[$p->id] ?? 0);
            $totalInteractions = $daysCount + $eventsCount + $si['count'];

            $pMoods = $moodByPid[$p->id]['moods'] ?? [];
            $pEnergies = $moodByPid[$p->id]['energies'] ?? [];
            $avgMood = $pMoods !== [] ? round(array_sum($pMoods) / count($pMoods), 2) : null;
            $avgEnergy = $pEnergies !== [] ? round(array_sum($pEnergies) / count($pEnergies), 2) : null;
            $moodDelta = ($avgMood !== null && $baseMood !== null) ? round($avgMood - $baseMood, 2) : null;
            $energyDelta = ($avgEnergy !== null && $baseEnergy !== null) ? round($avgEnergy - $baseEnergy, 2) : null;

            $daysSinceLast = $lastSeen !== null ? max(0, (int) Carbon::parse($lastSeen)->diffInDays($today, false)) : null;
            $topTags = array_keys($topTagsByPid[$p->id] ?? []);
            arsort($si['channels']);

            $entity = $entitiesByPersonId->get($p->id);
            $meta = is_array($entity?->metadata) ? $entity->metadata : [];
            $dossier = $this->extractStoredDossier($meta);
            $role = $dossier['biographical']['relationship_role'] !== ''
                ? $dossier['biographical']['relationship_role']
                : $this->inferRoleFromData($p->name, $topTags, $daysCount, $yearsCount, 0, false);

            $completeness = $this->computeCompleteness($dossier, $si['count'], $daysCount);
            $status = $this->classifyRelationshipStatus($totalInteractions, $daysCount, $daysSinceLast);

            if ($daysSinceLast !== null && $daysSinceLast <= 30) {
                $active30d++;
            }
            if ($moodDelta !== null && $moodDelta >= 0.25 && count($pMoods) >= 2) {
                $positiveAnchors++;
            }
            if ($status === 'cooling' || ($status === 'dormant' && $daysCount >= 4)) {
                $coolingTies++;
            }

            if ($searchLower !== null) {
                $haystack = mb_strtolower($p->name . ' ' . $role . ' ' . implode(' ', $topTags));
                if (!str_contains($haystack, $searchLower)) {
                    continue;
                }
            }

            $out[] = [
                'id' => $p->id,
                'name' => $p->name,
                'role' => $role,
                'status' => $status,
                'has_ai_profile' => isset($meta['ai_profile']['text']) && is_string($meta['ai_profile']['text']) && $meta['ai_profile']['text'] !== '',
                'completeness_pct' => $completeness['percent'],
                'documented_days_count' => $daysCount,
                'entries_count' => $daysCount,
                'events_count' => $eventsCount,
                'direct_comms_count' => $si['count'],
                'interactions_count' => $totalInteractions,
                'total_interactions' => $totalInteractions,
                'calls_count' => $si['calls'],
                'call_minutes' => $si['call_minutes'],
                'messages_count' => $si['messages'],
                'in_person_count' => $si['in_person'],
                'years_count' => $yearsCount,
                'first_seen' => $firstSeen,
                'last_seen' => $lastSeen,
                'days_since_last' => $daysSinceLast,
                'avg_mood' => $avgMood,
                'mood_delta' => $moodDelta,
                'avg_energy' => $avgEnergy,
                'energy_delta' => $energyDelta,
                'top_tags' => array_slice($topTags, 0, 4),
                'top_channels' => array_slice(array_keys($si['channels']), 0, 3),
                'url' => route('journal.people.show', ['slug' => $journal->slug, 'person' => $p->id]),
            ];
        }

        usort($out, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'recent' => strcmp((string) ($b['last_seen'] ?? ''), (string) ($a['last_seen'] ?? '')),
                'positive' => ($b['mood_delta'] ?? -99.0) <=> ($a['mood_delta'] ?? -99.0),
                'friction' => ($a['mood_delta'] ?? 99.0) <=> ($b['mood_delta'] ?? 99.0),
                'name' => strcasecmp((string) $a['name'], (string) $b['name']),
                default => ($b['total_interactions'] <=> $a['total_interactions']) ?: strcmp((string) ($b['last_seen'] ?? ''), (string) ($a['last_seen'] ?? '')),
            };
        });

        return [
            'baseline' => [
                'mood' => $baseMood,
                'energy' => $baseEnergy,
                'sample_size' => max(count($allMoods), count($allEnergies)),
            ],
            'kpis' => [
                'total_people' => $peopleRows->count(),
                'active_30d' => $active30d,
                'positive_anchors' => $positiveAnchors,
                'cooling_ties' => $coolingTies,
            ],
            'people' => $out,
        ];
    }

    /**
     * Build a complete multi-year People Intelligence dossier with accurate counts, biographical
     * & 6-dimension psychological profiling, external influence matrix, and paginated history.
     *
     * @param  array{
     *   year?: int|null,
     *   month?: int|null,
     *   from?: string|null,
     *   to?: string|null,
     *   q?: string|null,
     *   kind?: string|null,
     *   sort?: string|null,
     *   page?: int|null,
     *   per_page?: int|null
     * }  $historyFilters
     * @return array<string, mixed>
     */
    public function getPersonDossier(Journal $journal, JournalPerson $person, array $historyFilters = []): array
    {
        $headlineService = new TimelineHeadlineService();
        $ownerSelfNames = $headlineService->ownerSelfNames($journal);
        $entity = $this->ensurePersonEntity($journal, $person);
        $entity->load('aliases');
        $meta = is_array($entity->metadata) ? $entity->metadata : [];
        $storedDossier = $this->extractStoredDossier($meta);
        $aliases = $entity->aliases->pluck('alias')->filter(static fn(mixed $v): bool => is_string($v) && mb_trim($v) !== '')->values()->all();

        // Build match needles (canonical full name + aliases >= 5 chars) to recover unlinked diary mentions
        $matchNeedles = array_values(array_unique(array_filter(
            array_merge([$person->name], $aliases),
            static fn(string $n): bool => mb_strlen(mb_trim($n)) >= 4,
        )));

        // Baseline mood/energy across journal
        $allMoodEntries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleMood', 'moduleEnergy'])
            ->get(['id', 'journal_id', 'year', 'month', 'day']);

        $allMoods = [];
        $allEnergies = [];
        foreach ($allMoodEntries as $e) {
            $mv = ($e->moduleMood?->mood !== null && isset(self::MOOD_SCORES[$e->moduleMood->mood])) ? self::MOOD_SCORES[$e->moduleMood->mood] : null;
            $ev = ($e->moduleEnergy?->energy !== null && isset(self::ENERGY_SCORES[$e->moduleEnergy->energy])) ? self::ENERGY_SCORES[$e->moduleEnergy->energy] : null;
            if ($mv !== null) {
                $allMoods[] = $mv;
            }
            if ($ev !== null) {
                $allEnergies[] = $ev;
            }
        }
        $baseMood = $allMoods !== [] ? round(array_sum($allMoods) / count($allMoods), 2) : null;
        $baseEnergy = $allEnergies !== [] ? round(array_sum($allEnergies) / count($allEnergies), 2) : null;

        // 1. Collect pivot-linked entry IDs + unlinked note mentions
        $pivotEntryIds = DB::table('journal_entry_person')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_person.journal_entry_id')
            ->where('journal_entries.journal_id', $journal->id)
            ->where('journal_entry_person.journal_person_id', $person->id)
            ->pluck('journal_entries.id')
            ->map(static fn(mixed $v): int => (int) $v)
            ->all();

        $textMentionEntryIds = [];
        if ($matchNeedles !== []) {
            $richMatches = DB::table('rich_texts')
                ->where('record_type', JournalEntry::class)
                ->where(static function ($q) use ($matchNeedles): void {
                    foreach ($matchNeedles as $needle) {
                        $q->orWhere('body', 'like', '%' . $needle . '%');
                    }
                })
                ->pluck('record_id')
                ->map(static fn(mixed $v): int => (int) $v)
                ->all();

            if ($richMatches !== []) {
                $textMentionEntryIds = JournalEntry::query()
                    ->where('journal_id', $journal->id)
                    ->whereIn('id', $richMatches)
                    ->pluck('id')
                    ->map(static fn(mixed $v): int => (int) $v)
                    ->all();
            }
        }

        $allEntryIds = array_values(array_unique(array_merge($pivotEntryIds, $textMentionEntryIds)));
        $unlinkedRecoveredCount = count(array_diff($textMentionEntryIds, $pivotEntryIds));

        $sharedEntries = $allEntryIds !== []
            ? JournalEntry::query()
                ->where('journal_id', $journal->id)
                ->whereIn('id', $allEntryIds)
                ->with([
                    'richTextNotes',
                    'people',
                    'tags',
                    'moduleMood',
                    'moduleEnergy',
                    'moduleWork',
                    'modulePhysicalActivity',
                    'moduleHobbies',
                    'moduleTravel',
                    'moduleSocialEvents',
                    'lifeEvents.entities',
                ])
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->orderByDesc('day')
                ->get()
            : collect();

        $personMoods = [];
        $personEnergies = [];
        $moodDist = ['terrible' => 0, 'bad' => 0, 'okay' => 0, 'good' => 0, 'great' => 0];
        $toneDist = [];
        $yearlyCounts = [];
        $monthlyCounts = [];
        $yearlyStats = [];
        $tagCounts = [];
        $placeCounts = [];
        $coPeopleCounts = [];
        $coPeopleNames = [];
        $coPeopleMoods = [];
        $coPeopleFriction = [];
        $positiveDays = [];
        $frictionDays = [];
        $fullChronology = [];
        $notesCount = 0;
        $romanticHits = 0;
        $closureRecentHits = 0;
        $weekdayCount = 0;
        $weekendCount = 0;
        $positiveLexiconHits = 0;
        $conflictLexiconHits = 0;
        $firstSeen = null;
        $lastSeen = null;
        $minedNoteRecords = [];
        $sixMonthsAgo = Carbon::today()->subMonths(6)->format('Y-m-d');

        foreach ($sharedEntries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $dObj = Carbon::parse($dateStr);
            if ($firstSeen === null || $dateStr < $firstSeen) {
                $firstSeen = $dateStr;
            }
            if ($lastSeen === null || $dateStr > $lastSeen) {
                $lastSeen = $dateStr;
            }

            $yr = $entry->year;
            $ym = sprintf('%04d-%02d', $entry->year, $entry->month);
            $yearlyCounts[(string) $yr] = ($yearlyCounts[(string) $yr] ?? 0) + 1;
            $monthlyCounts[$ym] = ($monthlyCounts[$ym] ?? 0) + 1;
            if (!isset($yearlyStats[$yr])) {
                $yearlyStats[$yr] = ['year' => $yr, 'days' => 0, 'events' => 0, 'moods' => [], 'pos' => 0, 'neg' => 0, 'tags' => []];
            }
            $yearlyStats[$yr]['days']++;

            if ($dObj->isWeekend()) {
                $weekendCount++;
            } else {
                $weekdayCount++;
            }

            $moodStr = $entry->moduleMood?->mood;
            $energyStr = $entry->moduleEnergy?->energy;
            $mv = ($moodStr !== null && isset(self::MOOD_SCORES[$moodStr])) ? self::MOOD_SCORES[$moodStr] : null;
            $ev = ($energyStr !== null && isset(self::ENERGY_SCORES[$energyStr])) ? self::ENERGY_SCORES[$energyStr] : null;
            if ($moodStr !== null && isset($moodDist[$moodStr])) {
                $moodDist[$moodStr]++;
            }
            if ($mv !== null) {
                $personMoods[] = $mv;
                $yearlyStats[$yr]['moods'][] = $mv;
            }
            if ($ev !== null) {
                $personEnergies[] = $ev;
            }
            if ($entry->moduleSocialEvents?->tone !== null) {
                $t = $entry->moduleSocialEvents->tone;
                $toneDist[$t] = ($toneDist[$t] ?? 0) + 1;
            }

            $plain = $entry->richTextNotes !== null
                ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                : '';
            if ($plain !== '') {
                $notesCount++;
                $minedNoteRecords[] = ['date' => $dateStr, 'plain' => $plain];
            }
            $headline = $headlineService->extractEntryHeadline($entry, $plain, $ownerSelfNames);
            $focusedExcerpt = $this->extractPersonFocusedExcerpt($plain, $person->name, $headlineService);
            $entryUrl = route('journal.entry.show', ['slug' => $journal->slug, 'year' => $entry->year, 'month' => $entry->month, 'day' => $entry->day]);

            $pLower = mb_strtolower($plain);
            foreach (self::ROMANTIC_WORDS as $rw) {
                if (str_contains($pLower, $rw)) {
                    $romanticHits++;
                    if ($dateStr >= $sixMonthsAgo && in_array($rw, ['chiusura definitiva', 'nostra passata', 'ci siamo lasciat'], true)) {
                        $closureRecentHits++;
                    }
                    break;
                }
            }

            $focusLower = mb_strtolower($focusedExcerpt ?? $plain);
            $hasPos = false;
            $hasNeg = false;
            foreach (self::POSITIVE_WORDS as $w) {
                if (str_contains($focusLower, $w)) {
                    $positiveLexiconHits++;
                    $hasPos = true;
                    break;
                }
            }
            foreach (self::CONFLICT_WORDS as $w) {
                if (str_contains($focusLower, $w)) {
                    $conflictLexiconHits++;
                    $hasNeg = true;
                    break;
                }
            }

            $isPositiveDay = ($mv !== null && $mv >= 4.0) || ($entry->moduleSocialEvents?->tone === 'positive') || ($hasPos && !$hasNeg);
            $isFrictionDay = ($mv !== null && $mv <= 2.0) || ($entry->moduleSocialEvents?->tone === 'draining') || $hasNeg;

            if ($isPositiveDay) {
                $yearlyStats[$yr]['pos']++;
                $positiveDays[] = [
                    'date' => $dateStr,
                    'title' => $headline,
                    'excerpt' => $focusedExcerpt,
                    'mood' => $moodStr,
                    'url' => $entryUrl,
                ];
            }
            if ($isFrictionDay) {
                $yearlyStats[$yr]['neg']++;
                $frictionDays[] = [
                    'date' => $dateStr,
                    'title' => $headline,
                    'excerpt' => $focusedExcerpt,
                    'mood' => $moodStr,
                    'url' => $entryUrl,
                ];
            }

            $entryTags = [];
            foreach ($entry->tags as $tag) {
                $tagCounts[$tag->name] = ($tagCounts[$tag->name] ?? 0) + 1;
                $yearlyStats[$yr]['tags'][$tag->name] = ($yearlyStats[$yr]['tags'][$tag->name] ?? 0) + 1;
                $entryTags[] = $tag->name;
            }
            foreach ($entry->lifeEvents as $evObj) {
                foreach ($evObj->entities as $ent) {
                    if ($ent->entity_type === EntityType::Location) {
                        $placeCounts[$ent->canonical_name] = ($placeCounts[$ent->canonical_name] ?? 0) + 1;
                    }
                }
            }
            foreach ($entry->people as $other) {
                if ($other->id === $person->id || in_array($other->normalized_name, $ownerSelfNames, true)) {
                    continue;
                }
                $coPeopleCounts[$other->id] = ($coPeopleCounts[$other->id] ?? 0) + 1;
                $coPeopleNames[$other->id] = $other->name;
                if ($mv !== null) {
                    $coPeopleMoods[$other->id][] = $mv;
                }
                if ($isFrictionDay) {
                    $coPeopleFriction[$other->id] = ($coPeopleFriction[$other->id] ?? 0) + 1;
                }
            }

            $fullChronology[] = [
                'kind' => 'entry',
                'date' => $dateStr,
                'year' => $entry->year,
                'month' => $entry->month,
                'title' => $headline,
                'excerpt' => $focusedExcerpt,
                'search_blob' => mb_strtolower($headline . ' ' . $plain . ' ' . implode(' ', $entryTags)),
                'is_positive' => $isPositiveDay,
                'is_friction' => $isFrictionDay,
                'mood' => $moodStr,
                'energy' => $energyStr,
                'tags' => array_slice($entryTags, 0, 5),
                'source' => in_array($entry->id, $pivotEntryIds, true) ? 'Diario' : 'Diario (menzione)',
                'url' => $entryUrl,
            ];
        }

        // 2. Social interactions (calls, WhatsApp, SMS, in-person)
        $normalizedMatchSet = array_map(static fn(string $n): string => JournalPerson::normalizeName($n), array_merge([$person->name], $aliases));
        $interactions = SocialInteraction::query()
            ->where('journal_id', $journal->id)
            ->where(static function ($q) use ($person, $normalizedMatchSet): void {
                $q->where('journal_person_id', $person->id);
                foreach ($normalizedMatchSet as $normName) {
                    $q->orWhereRaw('LOWER(person_name) = ?', [$normName]);
                }
            })
            ->orderByDesc('interacted_at')
            ->get();

        $channelCounts = [];
        $initiatorCounts = ['self' => 0, 'other' => 0, 'mutual' => 0, 'unknown' => 0];
        $timeWindowCounts = ['mattino' => 0, 'pomeriggio' => 0, 'sera' => 0, 'notte' => 0];
        $callsCount = 0;
        $callMinutes = 0;
        $inPersonCount = 0;

        foreach ($interactions as $si) {
            $ch = $si->channel ?: 'other';
            $channelCounts[$ch] = ($channelCounts[$ch] ?? 0) + 1;
            $init = is_string($si->initiator) && isset($initiatorCounts[$si->initiator]) ? $si->initiator : 'unknown';
            $initiatorCounts[$init]++;

            if ($ch === 'phone') {
                $callsCount++;
                $callMinutes += (int) ($si->duration_minutes ?? 0);
            }
            if ($si->is_in_person || $ch === 'in_person') {
                $inPersonCount++;
            }

            if ($si->interacted_at !== null) {
                $h = $si->interacted_at->hour;
                $win = match (true) {
                    $h >= 6 && $h < 12 => 'mattino',
                    $h >= 12 && $h < 18 => 'pomeriggio',
                    $h >= 18 && $h < 23 => 'sera',
                    default => 'notte',
                };
                $timeWindowCounts[$win]++;
                $dStr = $si->interacted_at->format('Y-m-d');
                if ($firstSeen === null || $dStr < $firstSeen) {
                    $firstSeen = $dStr;
                }
                if ($lastSeen === null || $dStr > $lastSeen) {
                    $lastSeen = $dStr;
                }
                $siTitle = ucfirst(str_replace('_', ' ', $si->interaction_type)) . ' (' . ucfirst(str_replace('_', ' ', $ch)) . ')';
                $siExcerpt = implode(' · ', array_filter([$si->context, $si->shared_activity, $si->duration_minutes ? $si->duration_minutes . ' min' : null]));
                $parts = explode('-', $dStr);
                $fullChronology[] = [
                    'kind' => 'interaction',
                    'date' => $dStr,
                    'year' => (int) $parts[0],
                    'month' => (int) $parts[1],
                    'title' => $siTitle,
                    'excerpt' => $siExcerpt !== '' ? $siExcerpt : null,
                    'search_blob' => mb_strtolower($siTitle . ' ' . $siExcerpt),
                    'is_positive' => false,
                    'is_friction' => false,
                    'mood' => null,
                    'energy' => null,
                    'tags' => [$ch],
                    'source' => 'Interazione',
                    'url' => route('journal.entry.show', ['slug' => $journal->slug, 'year' => (int) $parts[0], 'month' => (int) $parts[1], 'day' => (int) $parts[2]]),
                ];
            }
        }

        // 3. Raw mobile communication excerpts
        $mobileQuotes = [];
        $firstWord = mb_strtolower(explode(' ', $person->name)[0] ?? $person->name);
        $rawCandidates = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereIn('collector_id', ['whatsapp_communications', 'sms_messages', 'call_logs', 'messaging_notifications'])
            ->orderByDesc('occurred_at')
            ->limit(800)
            ->get();

        foreach ($rawCandidates as $evItem) {
            $p = is_array($evItem->payload) ? $evItem->payload : [];
            $contact = mb_strtolower(mb_trim((string) ($p['contact_name'] ?? $p['sender'] ?? '')));
            if ($contact === '') {
                continue;
            }
            if (!in_array($contact, $normalizedMatchSet, true) && !(mb_strlen($firstWord) >= 4 && str_starts_with($contact, $firstWord))) {
                continue;
            }
            $dir = mb_strtolower((string) ($p['direction'] ?? ''));
            if ($dir === 'outgoing' && $evItem->collector_id !== 'call_logs') {
                $initiatorCounts['self']++;
            } elseif ($dir === 'incoming' && $evItem->collector_id !== 'call_logs') {
                $initiatorCounts['other']++;
            }
            $excerpt = is_string($p['message_excerpt'] ?? null) ? mb_trim($p['message_excerpt']) : '';
            if ($evItem->collector_id === 'call_logs') {
                $sec = (int) ($p['duration_seconds'] ?? 0);
                $durMin = max(1, (int) round($sec / 60.0));
                $excerpt = sprintf('Chiamata %s (~%d min)', $dir === 'outgoing' ? 'effettuata' : 'ricevuta', $durMin);
            }
            if ($excerpt !== '' && count($mobileQuotes) < 40) {
                $mobileQuotes[] = [
                    'date' => $evItem->occurred_at?->format('Y-m-d') ?? '',
                    'time' => $evItem->occurred_at?->format('H:i'),
                    'channel' => ucfirst(str_replace(['_communications', '_messages', '_notifications'], '', $evItem->collector_id)),
                    'direction' => $dir,
                    'excerpt' => Str::limit($excerpt, 240),
                ];
            }
        }

        // 4. LifeEvents (entity pivot + text match, deduplicated)
        $pivotEvents = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->whereHas('entities', static fn($q) => $q->where('journal_entities.id', $entity->id))
            ->get();

        $textEvents = $matchNeedles !== []
            ? LifeEvent::query()
                ->where('journal_id', $journal->id)
                ->whereNull('merged_into_event_id')
                ->where(static function ($q) use ($matchNeedles): void {
                    foreach ($matchNeedles as $needle) {
                        $q->orWhere('name', 'like', '%' . $needle . '%')
                            ->orWhere('description', 'like', '%' . $needle . '%');
                    }
                })
                ->get()
            : collect();

        $lifeEvents = $pivotEvents->concat($textEvents)->unique('id')->sortByDesc(static fn(LifeEvent $e): string => $e->event_date?->format('Y-m-d') ?? '')->values();

        foreach ($lifeEvents as $evObj) {
            $dStr = $evObj->event_date?->format('Y-m-d') ?? $evObj->started_at?->format('Y-m-d') ?? '';
            $parts = $dStr !== '' ? explode('-', $dStr) : [];
            $yr = count($parts) === 3 ? (int) $parts[0] : 0;
            if ($yr > 0 && isset($yearlyStats[$yr])) {
                $yearlyStats[$yr]['events']++;
            }
            $fullChronology[] = [
                'kind' => 'event',
                'date' => $dStr,
                'year' => $yr,
                'month' => count($parts) === 3 ? (int) $parts[1] : 0,
                'title' => $evObj->name,
                'excerpt' => $evObj->description !== null ? Str::limit($evObj->description, 260) : null,
                'search_blob' => mb_strtolower($evObj->name . ' ' . ($evObj->description ?? '') . ' ' . $evObj->event_type),
                'is_positive' => in_array($evObj->event_type, ['achievement', 'milestone', 'celebration'], true),
                'is_friction' => $evObj->event_type === 'difficulty',
                'mood' => null,
                'energy' => null,
                'tags' => [$evObj->event_type],
                'source' => 'Life Event',
                'url' => count($parts) === 3 ? route('journal.entry.show', ['slug' => $journal->slug, 'year' => (int) $parts[0], 'month' => (int) $parts[1], 'day' => (int) $parts[2]]) : null,
            ];
        }

        $decisions = Decision::query()
            ->where('journal_id', $journal->id)
            ->get()
            ->filter(static function (Decision $d) use ($normalizedMatchSet): bool {
                $people = array_map(static fn(mixed $v): string => mb_strtolower((string) $v), (array) ($d->related_people ?? []));

                return array_intersect($normalizedMatchSet, $people) !== [];
            })
            ->values();

        $graphEdges = KnowledgeGraphEdge::query()
            ->where('journal_id', $journal->id)
            ->where(static function ($q) use ($person): void {
                $q->whereRaw('LOWER(source_label) = ?', [$person->normalized_name])
                    ->orWhereRaw('LOWER(target_label) = ?', [$person->normalized_name]);
            })
            ->orderByDesc('weight')
            ->limit(25)
            ->get();

        // Sort & paginate COMPLETE chronology (no 60-item cap!)
        $filterYear = isset($historyFilters['year']) && is_numeric($historyFilters['year']) && (int) $historyFilters['year'] > 1900 ? (int) $historyFilters['year'] : null;
        $filterMonth = isset($historyFilters['month']) && is_numeric($historyFilters['month']) && (int) $historyFilters['month'] >= 1 && (int) $historyFilters['month'] <= 12 ? (int) $historyFilters['month'] : null;
        $filterFrom = is_string($historyFilters['from'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $historyFilters['from']) === 1 ? $historyFilters['from'] : null;
        $filterTo = is_string($historyFilters['to'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $historyFilters['to']) === 1 ? $historyFilters['to'] : null;
        $filterQ = is_string($historyFilters['q'] ?? null) && mb_trim($historyFilters['q']) !== '' ? mb_strtolower(mb_trim($historyFilters['q'])) : null;
        $filterKind = in_array($historyFilters['kind'] ?? 'all', ['all', 'entry', 'event', 'interaction', 'positive', 'friction'], true) ? (string) ($historyFilters['kind'] ?? 'all') : 'all';
        $filterSort = ($historyFilters['sort'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest';
        $perPage = max(10, min(100, (int) ($historyFilters['per_page'] ?? 30)));
        $reqPage = max(1, (int) ($historyFilters['page'] ?? 1));

        $availableYears = [];
        $availableMonthsForYear = [];
        foreach ($fullChronology as $row) {
            if ($row['year'] > 0) {
                $availableYears[$row['year']] = ($availableYears[$row['year']] ?? 0) + 1;
                if ($filterYear !== null && $row['year'] === $filterYear && $row['month'] > 0) {
                    $availableMonthsForYear[$row['month']] = ($availableMonthsForYear[$row['month']] ?? 0) + 1;
                }
            }
        }
        krsort($availableYears);
        ksort($availableMonthsForYear);

        $filteredChronology = array_values(array_filter($fullChronology, static function (array $row) use ($filterYear, $filterMonth, $filterFrom, $filterTo, $filterQ, $filterKind): bool {
            if ($filterYear !== null && $row['year'] !== $filterYear) {
                return false;
            }
            if ($filterMonth !== null && $row['month'] !== $filterMonth) {
                return false;
            }
            if ($filterFrom !== null && $row['date'] < $filterFrom) {
                return false;
            }
            if ($filterTo !== null && $row['date'] > $filterTo) {
                return false;
            }
            if ($filterKind === 'positive' && !$row['is_positive']) {
                return false;
            }
            if ($filterKind === 'friction' && !$row['is_friction']) {
                return false;
            }
            if (in_array($filterKind, ['entry', 'event', 'interaction'], true) && $row['kind'] !== $filterKind) {
                return false;
            }
            if ($filterQ !== null && !str_contains((string) $row['search_blob'], $filterQ)) {
                return false;
            }

            return true;
        }));

        usort($filteredChronology, static function (array $a, array $b) use ($filterSort): int {
            $cmp = strcmp((string) $a['date'], (string) $b['date']);

            return $filterSort === 'oldest' ? $cmp : -$cmp;
        });

        $totalUnfiltered = count($fullChronology);
        $totalFiltered = count($filteredChronology);
        $lastPage = max(1, (int) ceil($totalFiltered / $perPage));
        $page = min($reqPage, $lastPage);
        $offset = ($page - 1) * $perPage;
        $chronologySlice = array_slice($filteredChronology, $offset, $perPage);

        // Yearly Relationship Phases
        ksort($yearlyStats);
        $relationshipPhases = [];
        foreach ($yearlyStats as $ys) {
            arsort($ys['tags']);
            $ymAvg = $ys['moods'] !== [] ? round(array_sum($ys['moods']) / count($ys['moods']), 2) : null;
            $relationshipPhases[] = [
                'year' => $ys['year'],
                'days_count' => $ys['days'],
                'events_count' => $ys['events'],
                'avg_mood' => $ymAvg,
                'mood_delta' => ($ymAvg !== null && $baseMood !== null) ? round($ymAvg - $baseMood, 2) : null,
                'positive_days' => $ys['pos'],
                'friction_days' => $ys['neg'],
                'top_tags' => array_slice(array_keys($ys['tags']), 0, 4),
            ];
        }

        // Averages & role inference
        ksort($yearlyCounts);
        ksort($monthlyCounts);
        arsort($tagCounts);
        arsort($placeCounts);
        arsort($coPeopleCounts);
        arsort($channelCounts);
        arsort($timeWindowCounts);

        $avgMood = $personMoods !== [] ? round(array_sum($personMoods) / count($personMoods), 2) : null;
        $avgEnergy = $personEnergies !== [] ? round(array_sum($personEnergies) / count($personEnergies), 2) : null;
        $moodDelta = ($avgMood !== null && $baseMood !== null) ? round($avgMood - $baseMood, 2) : null;
        $energyDelta = ($avgEnergy !== null && $baseEnergy !== null) ? round($avgEnergy - $baseEnergy, 2) : null;
        $daysSinceLast = $lastSeen !== null ? max(0, (int) Carbon::parse($lastSeen)->diffInDays(Carbon::today(), false)) : null;

        // Mathematical External Influence Matrix (nearby people co-presence impact vs person alone)
        $externalInfluenceMatrix = [];
        foreach (array_slice($coPeopleCounts, 0, 12, true) as $otherId => $cnt) {
            if ($cnt < 3) {
                continue;
            }
            $mTogether = $coPeopleMoods[$otherId] ?? [];
            $avgTogether = $mTogether !== [] ? round(array_sum($mTogether) / count($mTogether), 2) : null;
            $shift = ($avgTogether !== null && $avgMood !== null) ? round($avgTogether - $avgMood, 2) : null;
            $fricRate = (int) round((($coPeopleFriction[$otherId] ?? 0) / max(1, $cnt)) * 100);
            $externalInfluenceMatrix[] = [
                'id' => $otherId,
                'name' => $coPeopleNames[$otherId],
                'shared_days' => $cnt,
                'avg_mood_together' => $avgTogether,
                'mood_shift_vs_person_baseline' => $shift,
                'friction_rate_pct' => $fricRate,
                'url' => route('journal.people.show', ['slug' => $journal->slug, 'person' => $otherId]),
            ];
        }

        $coOccurring = [];
        foreach (array_slice($coPeopleCounts, 0, 12, true) as $otherId => $cnt) {
            $coOccurring[] = [
                'id' => $otherId,
                'name' => $coPeopleNames[$otherId],
                'count' => $cnt,
                'url' => route('journal.people.show', ['slug' => $journal->slug, 'person' => $otherId]),
            ];
        }

        $topTags = array_slice(array_keys($tagCounts), 0, 12);
        $role = $storedDossier['biographical']['relationship_role'] !== ''
            ? $storedDossier['biographical']['relationship_role']
            : $this->inferRoleFromData($person->name, $topTags, $sharedEntries->count(), count($yearlyCounts), $romanticHits, $closureRecentHits > 0);

        $totalInteractions = $sharedEntries->count() + $lifeEvents->count() + $interactions->count();
        $status = $this->classifyRelationshipStatus($totalInteractions, $sharedEntries->count(), $daysSinceLast);

        // Auto-mine biographical & psychological signals from diary notes
        $minedSignals = $this->mineSignalsFromNotes($journal, $person, $minedNoteRecords);
        $completeness = $this->computeCompleteness($storedDossier, $interactions->count(), $sharedEntries->count());

        $deterministicProfile = $this->buildDeterministicProfile(
            personName: $person->name,
            role: $role,
            entriesCount: $sharedEntries->count(),
            interactionsCount: $interactions->count(),
            channelCounts: $channelCounts,
            initiatorCounts: $initiatorCounts,
            timeWindowCounts: $timeWindowCounts,
            weekdayCount: $weekdayCount,
            weekendCount: $weekendCount,
            callsCount: $callsCount,
            callMinutes: $callMinutes,
            inPersonCount: $inPersonCount,
            moodDelta: $moodDelta,
            energyDelta: $energyDelta,
            moodSampleSize: count($personMoods),
            positiveLexiconHits: $positiveLexiconHits,
            conflictLexiconHits: $conflictLexiconHits,
            topTags: $topTags,
            places: array_slice(array_keys($placeCounts), 0, 5),
            status: $status,
            daysSinceLast: $daysSinceLast,
        );

        // Stratified multi-year evidence sample for LLM psychological profiling
        $stratifiedSample = $this->buildStratifiedEvidenceSample($filteredChronology, $positiveDays, $frictionDays);
        $llmPrompt = $this->buildLlmDossierPrompt(
            personName: $person->name,
            role: $role,
            firstSeen: $firstSeen,
            lastSeen: $lastSeen,
            documentedDays: $sharedEntries->count(),
            lifeEventsCount: $lifeEvents->count(),
            directCommsCount: $interactions->count(),
            avgMood: $avgMood,
            baseMood: $baseMood,
            avgEnergy: $avgEnergy,
            baseEnergy: $baseEnergy,
            channelCounts: $channelCounts,
            initiatorCounts: $initiatorCounts,
            topTags: $topTags,
            places: array_slice(array_keys($placeCounts), 0, 6),
            storedDossier: $storedDossier,
            externalInfluenceMatrix: $externalInfluenceMatrix,
            relationshipPhases: $relationshipPhases,
            stratifiedChronology: $stratifiedSample,
            mobileQuotes: array_slice($mobileQuotes, 0, 20),
            minedSignals: $minedSignals,
        );

        return [
            'person' => $person,
            'entity' => $entity,
            'role' => $role,
            'status' => $status,
            'aliases' => $aliases,
            'completeness' => $completeness,
            'summary' => [
                'documented_days_count' => $sharedEntries->count(),
                'entries_count' => $sharedEntries->count(),
                'unlinked_mentions_recovered' => $unlinkedRecoveredCount,
                'notes_count' => $notesCount,
                'life_events_count' => $lifeEvents->count(),
                'direct_comms_count' => $interactions->count(),
                'interactions_count' => $totalInteractions,
                'total_interactions' => $totalInteractions,
                'decisions_count' => $decisions->count(),
                'calls_count' => $callsCount,
                'call_minutes' => $callMinutes,
                'in_person_count' => $inPersonCount,
                'first_seen' => $firstSeen,
                'last_seen' => $lastSeen,
                'years_span' => count($yearlyCounts),
                'days_since_last' => $daysSinceLast,
                'avg_mood' => $avgMood,
                'baseline_mood' => $baseMood,
                'mood_delta' => $moodDelta,
                'avg_energy' => $avgEnergy,
                'baseline_energy' => $baseEnergy,
                'energy_delta' => $energyDelta,
                'mood_sample_size' => count($personMoods),
                'positive_hits' => $positiveLexiconHits,
                'conflict_hits' => $conflictLexiconHits,
            ],
            'biographical' => $storedDossier['biographical'],
            'psychological' => $storedDossier['psychological'],
            'mined_signals' => $minedSignals,
            'relationship_phases' => $relationshipPhases,
            'external_influence_matrix' => $externalInfluenceMatrix,
            'dynamics' => [
                'yearly_counts' => $yearlyCounts,
                'monthly_counts' => array_slice($monthlyCounts, -12, 12, true),
                'channel_counts' => $channelCounts,
                'initiator_counts' => $initiatorCounts,
                'time_window_counts' => $timeWindowCounts,
                'weekday_count' => $weekdayCount,
                'weekend_count' => $weekendCount,
                'mood_distribution' => $moodDist,
                'tone_distribution' => $toneDist,
            ],
            'context' => [
                'top_tags' => array_slice($tagCounts, 0, 12, true),
                'top_places' => array_slice($placeCounts, 0, 8, true),
                'co_occurring_people' => $coOccurring,
                'graph_edges' => $graphEdges,
                'decisions' => $decisions,
            ],
            'highlights' => [
                'positive_days' => array_slice($positiveDays, 0, 6),
                'friction_days' => array_slice($frictionDays, 0, 6),
            ],
            'deterministic_profile' => $deterministicProfile,
            'ai_profile' => is_array($meta['ai_profile'] ?? null) ? $meta['ai_profile'] : null,
            'manual_notes' => [
                'relationship_role' => $storedDossier['biographical']['relationship_role'],
                'psychological_notes' => is_string($meta['psychological_notes'] ?? null) ? $meta['psychological_notes'] : '',
                'interaction_playbook_notes' => is_string($meta['interaction_playbook_notes'] ?? null) ? $meta['interaction_playbook_notes'] : '',
            ],
            'raw_attachments' => JournalAttachment::query()
                ->where('journal_id', $journal->id)
                ->where('journal_person_id', $person->id)
                ->orderByDesc('created_at')
                ->get(),
            'raw_evidences' => RawEvidence::query()
                ->where('journal_id', $journal->id)
                ->where('journal_person_id', $person->id)
                ->orderByDesc('entry_date')
                ->orderByDesc('id')
                ->get(),
            'chronology' => $chronologySlice,
            'history_filters' => [
                'year' => $filterYear,
                'month' => $filterMonth,
                'from' => $filterFrom ?? '',
                'to' => $filterTo ?? '',
                'q' => $filterQ ?? '',
                'kind' => $filterKind,
                'sort' => $filterSort,
                'per_page' => $perPage,
                'available_years' => $availableYears,
                'available_months' => $availableMonthsForYear,
            ],
            'pagination' => [
                'total_unfiltered' => $totalUnfiltered,
                'total_filtered' => $totalFiltered,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
                'showing_from' => $totalFiltered > 0 ? ($offset + 1) : 0,
                'showing_to' => $offset + count($chronologySlice),
            ],
            'mobile_quotes' => $mobileQuotes,
            'llm_prompt' => $llmPrompt,
        ];
    }

    /**
     * Upsert/merge a structured biographical & 6-dimension psychological dossier for a person.
     * Used by Web UI, REST LLM API, Bulk API, and MCP tools.
     *
     * @param  array<string, mixed>  $payload
     * @return array{person_id: int, name: string, entity_id: int, completeness_pct: int, missing_fields: array<int, string>}
     */
    public function upsertPersonDossierFromPayload(Journal $journal, array $payload, bool $merge = true): array
    {
        $rawName = mb_trim((string) ($payload['name'] ?? $payload['canonical_name'] ?? ''));
        $personIdInput = $payload['person_id'] ?? null;
        $person = null;

        if ($personIdInput !== null && (is_int($personIdInput) || ctype_digit((string) $personIdInput))) {
            $person = $this->resolvePerson($journal, (int) $personIdInput);
        }
        if ($person === null && $rawName !== '') {
            $person = $this->resolvePerson($journal, $rawName);
        }
        if ($person === null) {
            if ($rawName === '') {
                throw new InvalidArgumentException('Person name or person_id is required.');
            }
            $person = JournalPerson::query()->create([
                'journal_id' => $journal->id,
                'name' => $rawName,
                'normalized_name' => JournalPerson::normalizeName($rawName),
            ]);
        }

        $entity = $this->ensurePersonEntity($journal, $person);

        // Save aliases if provided
        if (is_array($payload['aliases'] ?? null)) {
            foreach ($payload['aliases'] as $rawAlias) {
                if (!is_string($rawAlias)) {
                    continue;
                }
                $cleanAlias = mb_trim($rawAlias);
                $normAlias = JournalEntity::normalizeName($cleanAlias);
                if ($cleanAlias === '' || $normAlias === $person->normalized_name) {
                    continue;
                }
                JournalEntityAlias::query()->firstOrCreate([
                    'journal_id' => $journal->id,
                    'entity_id' => $entity->id,
                    'normalized_alias' => $normAlias,
                ], [
                    'alias' => $cleanAlias,
                    'source_type' => 'dossier',
                    'is_active' => true,
                ]);
            }
        }

        $meta = is_array($entity->metadata) ? $entity->metadata : [];
        $current = $merge ? $this->extractStoredDossier($meta) : $this->emptyDossier();

        $bioIn = is_array($payload['biographical'] ?? null) ? $payload['biographical'] : [];
        foreach (['relationship_role', 'relationship_status', 'relationship_duration_summary', 'birth_date_or_age', 'city_or_residence', 'occupation', 'spouse_or_partner'] as $strKey) {
            if (array_key_exists($strKey, $bioIn) && is_string($bioIn[$strKey])) {
                $val = mb_trim($bioIn[$strKey]);
                if (!$merge || $val !== '') {
                    $current['biographical'][$strKey] = $val;
                }
            }
        }
        foreach (['children', 'parents', 'siblings_and_relatives', 'pets', 'important_dates_and_preferences'] as $arrKey) {
            if (array_key_exists($arrKey, $bioIn)) {
                $incoming = $this->normalizeStringList($bioIn[$arrKey]);
                $current['biographical'][$arrKey] = $merge
                    ? array_values(array_unique(array_merge($current['biographical'][$arrKey], $incoming)))
                    : $incoming;
            }
        }

        $psyIn = is_array($payload['psychological'] ?? null) ? $payload['psychological'] : [];
        foreach (['writing_and_communication_style', 'behavioral_patterns', 'values_needs_fears'] as $arrKey) {
            if (array_key_exists($arrKey, $psyIn)) {
                $incoming = $this->normalizeStringList($psyIn[$arrKey]);
                $current['psychological'][$arrKey] = $merge
                    ? array_values(array_unique(array_merge($current['psychological'][$arrKey], $incoming)))
                    : $incoming;
            }
        }

        if (array_key_exists('words_vs_actions', $psyIn) && is_array($psyIn['words_vs_actions'])) {
            $incomingWva = [];
            foreach ($psyIn['words_vs_actions'] as $item) {
                if (is_string($item) && mb_trim($item) !== '') {
                    $incomingWva[] = ['date' => null, 'stated' => mb_trim($item), 'action' => '', 'alignment' => 'observed', 'note' => null];
                } elseif (is_array($item) && (isset($item['stated']) || isset($item['action']))) {
                    $incomingWva[] = [
                        'date' => is_string($item['date'] ?? null) && $item['date'] !== '' ? $item['date'] : null,
                        'stated' => mb_trim((string) ($item['stated'] ?? '')),
                        'action' => mb_trim((string) ($item['action'] ?? '')),
                        'alignment' => mb_trim((string) ($item['alignment'] ?? 'mismatch')),
                        'note' => is_string($item['note'] ?? null) && mb_trim($item['note']) !== '' ? mb_trim($item['note']) : null,
                    ];
                }
            }
            $current['psychological']['words_vs_actions'] = $merge
                ? $this->dedupeStructuredItems($current['psychological']['words_vs_actions'], $incomingWva, 'stated')
                : $incomingWva;
        }

        if (array_key_exists('external_influences', $psyIn) && is_array($psyIn['external_influences'])) {
            $incomingInf = [];
            foreach ($psyIn['external_influences'] as $item) {
                if (is_string($item) && mb_trim($item) !== '') {
                    $incomingInf[] = ['person' => mb_trim($item), 'relation' => null, 'effect' => '', 'dates' => []];
                } elseif (is_array($item) && isset($item['person']) && mb_trim((string) $item['person']) !== '') {
                    $incomingInf[] = [
                        'person' => mb_trim((string) $item['person']),
                        'relation' => is_string($item['relation'] ?? null) && mb_trim($item['relation']) !== '' ? mb_trim($item['relation']) : null,
                        'effect' => mb_trim((string) ($item['effect'] ?? '')),
                        'dates' => $this->normalizeStringList($item['dates'] ?? []),
                    ];
                }
            }
            $current['psychological']['external_influences'] = $merge
                ? $this->dedupeStructuredItems($current['psychological']['external_influences'], $incomingInf, 'person')
                : $incomingInf;
        }

        if (is_array($psyIn['interaction_playbook'] ?? null)) {
            $pbIn = $psyIn['interaction_playbook'];
            foreach (['optimal_approach', 'what_works', 'what_to_avoid', 'healthy_boundaries'] as $pbKey) {
                if (array_key_exists($pbKey, $pbIn)) {
                    $incoming = $this->normalizeStringList($pbIn[$pbKey]);
                    $current['psychological']['interaction_playbook'][$pbKey] = $merge
                        ? array_values(array_unique(array_merge($current['psychological']['interaction_playbook'][$pbKey], $incoming)))
                        : $incoming;
                }
            }
        }

        if (array_key_exists('is_self', $payload)) {
            $meta['is_self'] = (bool) $payload['is_self'];
        }
        $meta['relationship_role'] = $current['biographical']['relationship_role'];
        $meta['dossier'] = $current;
        $meta['dossier_updated_at'] = now()->toIso8601String();
        if (array_key_exists('psychological_notes', $payload) && is_string($payload['psychological_notes'])) {
            $meta['psychological_notes'] = mb_trim($payload['psychological_notes']);
        }
        if (array_key_exists('interaction_playbook_notes', $payload) && is_string($payload['interaction_playbook_notes'])) {
            $meta['interaction_playbook_notes'] = mb_trim($payload['interaction_playbook_notes']);
        }

        $entity->update(['metadata' => $meta]);
        $completeness = $this->computeCompleteness($current, 0, 0);

        return [
            'person_id' => $person->id,
            'name' => $person->name,
            'entity_id' => $entity->id,
            'completeness_pct' => $completeness['percent'],
            'missing_fields' => $completeness['missing_fields'],
        ];
    }

    /**
     * Generate and cache a deep evidence-backed AI psychological profile across ALL historical years.
     *
     * @return array{ok: bool, error: string|null, profile: array<string, mixed>|null}
     */
    public function generateAiPsychologicalProfile(
        Journal $journal,
        JournalPerson $person,
        AiProviderManager $ai,
        ?int $userId = null,
    ): array {
        $dossier = $this->getPersonDossier($journal, $person);

        $systemPrompt = implode("\n", [
            'Sei uno psicologo comportamentale e analista relazionale esperto, rigoroso e basato esclusivamente sulle evidenze.',
            'Rispondi sempre in italiano chiaro, approfondito e concreto.',
            'REGOLE OBBLIGATORIE ANTI-ALLUCINAZIONE:',
            '- Distingui sempre i FATTI OSSERVATI (citando date YYYY-MM-DD, canali, episodi) dalle IPOTESI PSICOLOGICHE.',
            '- Analizza in particolare: (1) modi di scrivere/comunicare, (2) pattern comportamentali ricorrenti, (3) discrepanza o coerenza tra parole e azioni, (4) influenza di persone vicine/terze parti, (5) valori/bisogni/paure, (6) playbook pratico per interfacciarsi.',
            '- Non inventare familiari, figli, animali o tratti non supportati dal dossier.',
        ]);

        $res = $ai->generate(
            journal: $journal,
            systemPrompt: $systemPrompt,
            userPrompt: (string) $dossier['llm_prompt'],
            taskType: 'analytical_reasoning',
            containsFinancialData: false,
            userId: $userId,
        );

        if (!$res['ok'] || $res['text'] === null || mb_trim($res['text']) === '') {
            return [
                'ok' => false,
                'error' => $res['error'] ?? 'Unable to generate AI profile.',
                'profile' => null,
            ];
        }

        $profile = [
            'text' => mb_trim($res['text']),
            'provider' => $res['provider'],
            'model' => $res['model'],
            'generated_at' => now()->toIso8601String(),
            'evidence_count' => (int) $dossier['summary']['total_interactions'],
        ];

        $entity = $this->ensurePersonEntity($journal, $person);
        $meta = is_array($entity->metadata) ? $entity->metadata : [];
        $meta['ai_profile'] = $profile;
        $entity->update(['metadata' => $meta]);

        return [
            'ok' => true,
            'error' => null,
            'profile' => $profile,
        ];
    }

    /**
     * Save structured biographical & psychological profile fields from the web editor.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveManualProfileNotes(Journal $journal, JournalPerson $person, array $data): void
    {
        $splitLines = static function (mixed $raw): array {
            if (!is_string($raw)) {
                return [];
            }

            return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $raw) ?: []), static fn(string $s): bool => $s !== ''));
        };
        $splitCsv = static function (mixed $raw): array {
            if (!is_string($raw)) {
                return [];
            }

            return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn(string $s): bool => $s !== ''));
        };

        $wva = [];
        foreach ($splitLines($data['words_vs_actions_text'] ?? null) as $line) {
            if (preg_match('/^(\d{4}-\d{2}-\d{2})?\s*\|?\s*(.*?)\s*=>\s*(.*)$/u', $line, $m) === 1) {
                $wva[] = [
                    'date' => $m[1] !== '' ? $m[1] : null,
                    'stated' => mb_trim($m[2]),
                    'action' => mb_trim($m[3]),
                    'alignment' => 'observed',
                    'note' => null,
                ];
            } else {
                $wva[] = ['date' => null, 'stated' => $line, 'action' => '', 'alignment' => 'observed', 'note' => null];
            }
        }

        $influences = [];
        foreach ($splitLines($data['external_influences_text'] ?? null) as $line) {
            $parts = array_map('trim', explode('|', $line));
            $influences[] = [
                'person' => $parts[0] ?? $line,
                'relation' => $parts[1] ?? null,
                'effect' => $parts[2] ?? '',
                'dates' => [],
            ];
        }

        $payload = [
            'person_id' => $person->id,
            'aliases' => $splitCsv($data['aliases_csv'] ?? null),
            'biographical' => [
                'relationship_role' => (string) ($data['relationship_role'] ?? ''),
                'relationship_status' => (string) ($data['relationship_status'] ?? ''),
                'relationship_duration_summary' => (string) ($data['relationship_duration_summary'] ?? ''),
                'birth_date_or_age' => (string) ($data['birth_date_or_age'] ?? ''),
                'city_or_residence' => (string) ($data['city_or_residence'] ?? ''),
                'occupation' => (string) ($data['occupation'] ?? ''),
                'spouse_or_partner' => (string) ($data['spouse_or_partner'] ?? ''),
                'children' => $splitCsv($data['children_csv'] ?? null),
                'parents' => $splitCsv($data['parents_csv'] ?? null),
                'siblings_and_relatives' => $splitCsv($data['siblings_csv'] ?? null),
                'pets' => $splitCsv($data['pets_csv'] ?? null),
            ],
            'psychological' => [
                'writing_and_communication_style' => $splitLines($data['writing_style_text'] ?? null),
                'behavioral_patterns' => $splitLines($data['behavioral_patterns_text'] ?? null),
                'words_vs_actions' => $wva,
                'external_influences' => $influences,
                'values_needs_fears' => $splitLines($data['values_needs_fears_text'] ?? null),
                'interaction_playbook' => [
                    'optimal_approach' => $splitLines($data['playbook_optimal_text'] ?? null),
                    'what_works' => $splitLines($data['playbook_works_text'] ?? null),
                    'what_to_avoid' => $splitLines($data['playbook_avoid_text'] ?? null),
                    'healthy_boundaries' => $splitLines($data['playbook_boundaries_text'] ?? null),
                ],
            ],
            'psychological_notes' => (string) ($data['psychological_notes'] ?? ''),
            'interaction_playbook_notes' => (string) ($data['interaction_playbook_notes'] ?? ''),
        ];

        $this->upsertPersonDossierFromPayload($journal, $payload, merge: false);
    }

    /**
     * @return array{biographical: array<string, mixed>, psychological: array<string, mixed>}
     */
    private function emptyDossier(): array
    {
        return [
            'biographical' => [
                'relationship_role' => '',
                'relationship_status' => '',
                'relationship_duration_summary' => '',
                'birth_date_or_age' => '',
                'city_or_residence' => '',
                'occupation' => '',
                'spouse_or_partner' => '',
                'children' => [],
                'parents' => [],
                'siblings_and_relatives' => [],
                'pets' => [],
                'important_dates_and_preferences' => [],
            ],
            'psychological' => [
                'writing_and_communication_style' => [],
                'behavioral_patterns' => [],
                'words_vs_actions' => [],
                'external_influences' => [],
                'values_needs_fears' => [],
                'interaction_playbook' => [
                    'optimal_approach' => [],
                    'what_works' => [],
                    'what_to_avoid' => [],
                    'healthy_boundaries' => [],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{biographical: array<string, mixed>, psychological: array<string, mixed>}
     */
    private function extractStoredDossier(array $meta): array
    {
        $base = $this->emptyDossier();
        $raw = is_array($meta['dossier'] ?? null) ? $meta['dossier'] : [];

        if (is_array($raw['biographical'] ?? null)) {
            $base['biographical'] = array_merge($base['biographical'], $raw['biographical']);
        }
        if ($base['biographical']['relationship_role'] === '' && is_string($meta['relationship_role'] ?? null)) {
            $base['biographical']['relationship_role'] = mb_trim($meta['relationship_role']);
        }

        if (is_array($raw['psychological'] ?? null)) {
            foreach (['writing_and_communication_style', 'behavioral_patterns', 'words_vs_actions', 'external_influences', 'values_needs_fears'] as $k) {
                if (is_array($raw['psychological'][$k] ?? null)) {
                    $base['psychological'][$k] = $raw['psychological'][$k];
                }
            }
            if (is_array($raw['psychological']['interaction_playbook'] ?? null)) {
                $base['psychological']['interaction_playbook'] = array_merge(
                    $base['psychological']['interaction_playbook'],
                    $raw['psychological']['interaction_playbook'],
                );
            }
        }

        return $base;
    }

    /**
     * @param  array{biographical: array<string, mixed>, psychological: array<string, mixed>}  $dossier
     * @return array{percent: int, filled: int, total: int, missing_fields: array<int, string>}
     */
    private function computeCompleteness(array $dossier, int $interactionsCount, int $daysCount): array
    {
        $bio = $dossier['biographical'];
        $psy = $dossier['psychological'];
        $pb = $psy['interaction_playbook'];

        $checks = [
            'relationship_role' => $bio['relationship_role'] !== '',
            'spouse_or_partner' => $bio['spouse_or_partner'] !== '',
            'children' => $bio['children'] !== [],
            'parents' => $bio['parents'] !== [],
            'pets' => $bio['pets'] !== [],
            'city_or_residence' => $bio['city_or_residence'] !== '',
            'occupation' => $bio['occupation'] !== '',
            'birth_date_or_age' => $bio['birth_date_or_age'] !== '',
            'writing_and_communication_style' => $psy['writing_and_communication_style'] !== [],
            'behavioral_patterns' => $psy['behavioral_patterns'] !== [],
            'words_vs_actions' => $psy['words_vs_actions'] !== [],
            'external_influences' => $psy['external_influences'] !== [],
            'values_needs_fears' => $psy['values_needs_fears'] !== [],
            'interaction_playbook' => ($pb['optimal_approach'] !== [] || $pb['what_works'] !== [] || $pb['what_to_avoid'] !== [] || $pb['healthy_boundaries'] !== []),
        ];

        $filled = count(array_filter($checks));
        $total = count($checks);
        $missing = array_keys(array_filter($checks, static fn(bool $ok): bool => !$ok));

        return [
            'percent' => (int) round(($filled / max(1, $total)) * 100),
            'filled' => $filled,
            'total' => $total,
            'missing_fields' => $missing,
        ];
    }

    /**
     * Auto-mine biographical relatives, pets, communication style cues, and words-vs-actions
     * clues directly from the person's historical diary notes.
     *
     * @param  array<int, array{date: string, plain: string}>  $noteRecords
     * @return array{
     *   related_entities_in_journal: array<int, array{name: string, hint: string, url: string}>,
     *   family_and_pets_clues: array<int, array{date: string, category: string, snippet: string}>,
     *   writing_style_clues: array<int, array{date: string, snippet: string}>,
     *   words_vs_actions_clues: array<int, array{date: string, snippet: string}>
     * }
     */
    private function mineSignalsFromNotes(Journal $journal, JournalPerson $person, array $noteRecords): array
    {
        $nameParts = array_values(array_filter(explode(' ', $person->name), static fn(string $p): bool => mb_strlen($p) >= 3));
        $firstName = $nameParts[0] ?? $person->name;
        $lastName = count($nameParts) > 1 ? $nameParts[count($nameParts) - 1] : null;

        // 1. Related JournalPerson rows (same surname or "(ex <FirstName>)")
        $relatedPeople = [];
        $allPeople = JournalPerson::query()->where('journal_id', $journal->id)->where('id', '!=', $person->id)->get();
        foreach ($allPeople as $other) {
            $otherLow = mb_strtolower($other->name);
            $fnLow = mb_strtolower($firstName);
            $hint = null;
            if ($lastName !== null && mb_strlen($lastName) >= 4 && str_contains($otherLow, mb_strtolower($lastName))) {
                $hint = "Stesso cognome ({$lastName})";
            } elseif (str_contains($otherLow, 'ex ' . $fnLow) || str_contains($otherLow, '(' . $fnLow)) {
                $hint = "Legame diretto nel nome";
            }
            if ($hint !== null) {
                $relatedPeople[] = [
                    'name' => $other->name,
                    'hint' => $hint,
                    'url' => route('journal.people.show', ['slug' => $journal->slug, 'person' => $other->id]),
                ];
            }
        }

        // 2. Scan sentences mentioning person for family/pets, communication style, and words-vs-actions
        $familyClues = [];
        $styleClues = [];
        $wvaClues = [];

        foreach ($noteRecords as $rec) {
            if (count($familyClues) >= 10 && count($styleClues) >= 8 && count($wvaClues) >= 8) {
                break;
            }
            $sentences = preg_split('/(?<=[.!?])\s+/u', $rec['plain']) ?: [];
            foreach ($sentences as $s) {
                $clean = mb_trim($s);
                if (mb_strlen($clean) < 18 || (mb_stripos($clean, $firstName) === false && mb_stripos($clean, $person->name) === false)) {
                    continue;
                }
                $low = mb_strtolower($clean);

                if (count($familyClues) < 10) {
                    if (preg_match('/\b(figli[oa]|bambin[oa]|madre|mamma|padre|papà|papa|marito|moglie|compagn[oa]|sorella|fratello|nonn[oa])\b/iu', $low) === 1) {
                        $familyClues[] = ['date' => $rec['date'], 'category' => 'Famiglia / Relazioni', 'snippet' => Str::limit($clean, 210)];
                    } elseif (preg_match('/\b(cane|cagnolin[oa]|gatto|gattin[oa]|animale domestico)\b/iu', $low) === 1) {
                        $familyClues[] = ['date' => $rec['date'], 'category' => 'Animali', 'snippet' => Str::limit($clean, 210)];
                    }
                }

                if (count($styleClues) < 8 && preg_match('/\b(vocale|vocali|tono polemico|tono freddo|tono affettuoso|ironia|ironic|bloccato|sbloccato|messaggi lunghi|freddezza|silenzi|scritto con calma|risposto con)\b/iu', $low) === 1) {
                    $styleClues[] = ['date' => $rec['date'], 'snippet' => Str::limit($clean, 210)];
                }

                if (count($wvaClues) < 8 && preg_match('/\b(promess|aveva detto|diceva|ma poi|invece|contradd|incoeren|bloccato di nuovo|scuse|chiedermi di non)\b/iu', $low) === 1) {
                    $wvaClues[] = ['date' => $rec['date'], 'snippet' => Str::limit($clean, 210)];
                }
            }
        }

        return [
            'related_entities_in_journal' => $relatedPeople,
            'family_and_pets_clues' => $familyClues,
            'writing_style_clues' => $styleClues,
            'words_vs_actions_clues' => $wvaClues,
        ];
    }

    /**
     * @param  array<int, string>  $topTags
     */
    private function inferRoleFromData(
        string $name,
        array $topTags,
        int $daysCount,
        int $yearsCount,
        int $romanticHits,
        bool $recentClosure,
    ): string {
        $lower = array_map('mb_strtolower', $topTags);

        // Multi-year high-density bond with romantic/couple signals (prevents misclassifying a 4-year partner as "Famiglia")
        if (($daysCount >= 120 && $yearsCount >= 2 && $romanticHits >= 3) || $romanticHits >= 12 || in_array('relazioni', $lower, true) && $daysCount >= 30) {
            return $recentClosure ? 'Ex-Partner (Relazione pluriennale)' : 'Partner / Relazione significativa';
        }
        if (str_contains(mb_strtolower($name), 'dr.') || str_contains(mb_strtolower($name), 'dr.ssa') || str_contains(mb_strtolower($name), 'avv.')) {
            return 'Professionista / Supporto';
        }
        if (array_intersect($lower, ['lavoro', 'ufficio', 'smart-working', 'riunioni', 'emergenza-server']) !== [] && $daysCount < 80) {
            return 'Lavoro / Collega';
        }
        if (array_intersect($lower, ['medico', 'salute', 'visita-medica', 'dottore']) !== [] && $daysCount < 30) {
            return 'Salute';
        }
        if (array_intersect($lower, ['famiglia', 'genitori', 'mamma', 'papa', 'fratello', 'sorella']) !== [] && $romanticHits < 3) {
            return 'Famiglia';
        }
        if (array_intersect($lower, ['amici', 'amicizia', 'cena-fuori', 'aperitivo', 'concerto', 'sala-prove', 'pista']) !== []) {
            return 'Amicizia';
        }

        return 'Contatto';
    }

    private function classifyRelationshipStatus(int $totalSignal, int $entriesCount, ?int $daysSinceLast): string
    {
        if ($daysSinceLast === null) {
            return 'dormant';
        }
        if ($daysSinceLast <= 21 && $totalSignal >= 5) {
            return 'close_active';
        }
        if ($daysSinceLast <= 45) {
            return $entriesCount <= 3 ? 'growing' : 'stable';
        }
        if ($daysSinceLast <= 120) {
            return 'cooling';
        }

        return 'dormant';
    }

    private function extractPersonFocusedExcerpt(string $plainNotes, string $personName, TimelineHeadlineService $headlineService): ?string
    {
        $human = $headlineService->stripBoilerplateNotes($plainNotes);
        $source = $human !== '' ? $human : mb_trim($plainNotes);
        if ($source === '') {
            return null;
        }

        $firstWord = explode(' ', $personName)[0] ?? $personName;
        $sentences = preg_split('/(?<=[.!?])\s+/u', $source) ?: [$source];
        $matching = [];
        foreach ($sentences as $s) {
            if (mb_stripos($s, $personName) !== false || (mb_strlen($firstWord) >= 4 && mb_stripos($s, $firstWord) !== false)) {
                $matching[] = mb_trim($s);
            }
        }

        if ($matching !== []) {
            return Str::limit(implode(' ', array_slice($matching, 0, 2)), 320);
        }

        return Str::limit($source, 260);
    }

    /**
     * @param  array<int, array<string, mixed>>  $chronology
     * @param  array<int, array<string, mixed>>  $positiveDays
     * @param  array<int, array<string, mixed>>  $frictionDays
     * @return array<int, array<string, mixed>>
     */
    private function buildStratifiedEvidenceSample(array $chronology, array $positiveDays, array $frictionDays): array
    {
        $total = count($chronology);
        if ($total <= 45) {
            return $chronology;
        }

        $sample = [];
        $seen = [];
        $push = static function (array $row) use (&$sample, &$seen): void {
            $k = ($row['date'] ?? '') . '|' . ($row['title'] ?? '');
            if (!isset($seen[$k])) {
                $seen[$k] = true;
                $sample[] = $row;
            }
        };

        // Pick 12 most recent, 6 oldest, and evenly spaced across middle years
        foreach (array_slice($chronology, 0, 12) as $r) {
            $push($r);
        }
        $step = max(1, (int) floor(($total - 18) / 20));
        for ($i = 12; $i < $total - 6; $i += $step) {
            if (count($sample) >= 34) {
                break;
            }
            $push($chronology[$i]);
        }
        foreach (array_slice($chronology, -6) as $r) {
            $push($r);
        }
        foreach (array_slice($positiveDays, 0, 4) as $r) {
            $push(array_merge($r, ['source' => 'Picco positivo']));
        }
        foreach (array_slice($frictionDays, 0, 6) as $r) {
            $push(array_merge($r, ['source' => 'Episodio attrito']));
        }

        usort($sample, static fn(array $a, array $b): int => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));

        return $sample;
    }

    /**
     * @param  array<string, int>  $channelCounts
     * @param  array<string, int>  $initiatorCounts
     * @param  array<string, int>  $timeWindowCounts
     * @param  array<int, string>  $topTags
     * @param  array<int, string>  $places
     * @return array{communication_style: array<int, string>, emotional_dynamics: array<int, string>, recurring_themes: array<int, string>, interaction_playbook: array<int, string>}
     */
    private function buildDeterministicProfile(
        string $personName,
        string $role,
        int $entriesCount,
        int $interactionsCount,
        array $channelCounts,
        array $initiatorCounts,
        array $timeWindowCounts,
        int $weekdayCount,
        int $weekendCount,
        int $callsCount,
        int $callMinutes,
        int $inPersonCount,
        ?float $moodDelta,
        ?float $energyDelta,
        int $moodSampleSize,
        int $positiveLexiconHits,
        int $conflictLexiconHits,
        array $topTags,
        array $places,
        string $status,
        ?int $daysSinceLast,
    ): array {
        $comm = [];
        $topChannel = $channelCounts !== [] ? array_key_first($channelCounts) : null;
        if ($topChannel !== null) {
            $chLabel = match ($topChannel) {
                'phone' => 'telefono (voce)',
                'whatsapp' => 'WhatsApp',
                'sms' => 'SMS',
                'in_person' => 'incontri dal vivo',
                default => ucfirst(str_replace('_', ' ', $topChannel)),
            };
            $comm[] = "Canale strutturato dominante: {$chLabel} ({$channelCounts[$topChannel]} record diretti su {$entriesCount} giorni totali documentati).";
        }
        if ($callsCount > 0) {
            $avgCall = round($callMinutes / max(1, $callsCount), 1);
            $comm[] = "Durata media chiamate: ~{$avgCall} min ({$callsCount} telefonate, {$callMinutes} min totali).";
        }
        $selfInit = $initiatorCounts['self'] ?? 0;
        $otherInit = $initiatorCounts['other'] ?? 0;
        if ($selfInit + $otherInit >= 3) {
            $ratio = $selfInit / max(1, $selfInit + $otherInit);
            $comm[] = match (true) {
                $ratio >= 0.68 => "Iniziativa prevalentemente tua ({$selfInit} vs {$otherInit}).",
                $ratio <= 0.32 => "Iniziativa prevalentemente di {$personName} ({$otherInit} vs {$selfInit}).",
                default => "Reciprocità equilibrata nell'iniziativa ({$selfInit} tu / {$otherInit} {$personName}).",
            };
        }
        if ($weekdayCount + $weekendCount >= 3) {
            $comm[] = $weekendCount > $weekdayCount
                ? "Frequenza maggiore nei weekend ({$weekendCount} vs {$weekdayCount} giorni feriali)."
                : "Presenza distribuita su {$weekdayCount} giorni feriali e {$weekendCount} weekend.";
        }
        if ($comm === []) {
            $comm[] = "Documentati {$entriesCount} giorni di diario e {$interactionsCount} record di interazione diretta.";
        }

        $emo = [];
        if ($moodDelta !== null && $moodSampleSize >= 2) {
            $emo[] = match (true) {
                $moodDelta >= 0.30 => sprintf('Umore medio sopra la tua baseline (%+.2f su n=%d giorni).', $moodDelta, $moodSampleSize),
                $moodDelta <= -0.30 => sprintf('Umore medio sotto la tua baseline (%+.2f su n=%d giorni): presenza associata anche a fasi complesse o attriti (correlazione ≠ causalità).', $moodDelta, $moodSampleSize),
                default => sprintf('Impatto umore vicino alla baseline (%+.2f su n=%d giorni).', $moodDelta, $moodSampleSize),
            };
        }
        if ($energyDelta !== null && $moodSampleSize >= 2) {
            $emo[] = sprintf('Delta energia nei giorni condivisi: %+.2f rispetto alla tua media personale.', $energyDelta);
        }
        if ($positiveLexiconHits > 0 || $conflictLexiconHits > 0) {
            $emo[] = "Segnali lessicali nei racconti: {$positiveLexiconHits} giornate positive/supportive vs {$conflictLexiconHits} giornate con segnali di tensione/conflitto.";
        }

        $themes = ["Ruolo stimato/confermato: {$role}."];
        if ($topTags !== []) {
            $themes[] = 'Contesti ricorrenti: ' . implode(', ', array_slice($topTags, 0, 7)) . '.';
        }
        if ($places !== []) {
            $themes[] = 'Luoghi ricorrenti associati: ' . implode(', ', $places) . '.';
        }

        $playbook = [];
        if ($topChannel === 'phone' || ($callsCount >= 2 && ($callMinutes / max(1, $callsCount)) >= 8)) {
            $playbook[] = 'Per chiarimenti o temi delicati privilegia una chiamata diretta rispetto ai messaggi brevi.';
        }
        if ($conflictLexiconHits >= 3) {
            $playbook[] = "Ricorrono episodi di tensione ({$conflictLexiconHits} giorni): mantieni chiarezza fattuale, evita reazioni impulsive e verifica i fatti rispetto alle parole.";
        }
        if ($moodDelta !== null && $moodDelta >= 0.25 && $inPersonCount > 0) {
            $playbook[] = 'Relazione ad alto valore emotivo: coltiva incontri dal vivo regolari.';
        }
        if ($status === 'cooling' && $daysSinceLast !== null) {
            $playbook[] = "Contatto in raffreddamento ({$daysSinceLast} giorni dall'ultima traccia).";
        }
        if ($playbook === []) {
            $playbook[] = 'Arricchisci la scheda biografica e le osservazioni comportamentali (anche via LLM/MCP) per rendere il playbook operativo molto più preciso.';
        }

        return [
            'communication_style' => $comm,
            'emotional_dynamics' => $emo,
            'recurring_themes' => $themes,
            'interaction_playbook' => $playbook,
        ];
    }

    /**
     * @param  array<string, int>  $channelCounts
     * @param  array<string, int>  $initiatorCounts
     * @param  array<int, string>  $topTags
     * @param  array<int, string>  $places
     * @param  array{biographical: array<string, mixed>, psychological: array<string, mixed>}  $storedDossier
     * @param  array<int, array<string, mixed>>  $externalInfluenceMatrix
     * @param  array<int, array<string, mixed>>  $relationshipPhases
     * @param  array<int, array<string, mixed>>  $stratifiedChronology
     * @param  array<int, array<string, mixed>>  $mobileQuotes
     * @param  array<string, mixed>  $minedSignals
     */
    private function buildLlmDossierPrompt(
        string $personName,
        string $role,
        ?string $firstSeen,
        ?string $lastSeen,
        int $documentedDays,
        int $lifeEventsCount,
        int $directCommsCount,
        ?float $avgMood,
        ?float $baseMood,
        ?float $avgEnergy,
        ?float $baseEnergy,
        array $channelCounts,
        array $initiatorCounts,
        array $topTags,
        array $places,
        array $storedDossier,
        array $externalInfluenceMatrix,
        array $relationshipPhases,
        array $stratifiedChronology,
        array $mobileQuotes,
        array $minedSignals,
    ): string {
        $lines = [
            "Analizza questo dossier storico multi-anno su **{$personName}** (ruolo: {$role}).",
            sprintf('Periodo: %s → %s | Giorni documentati: %d | Life Events: %d | Interazioni dirette (chiamate/chat strutturate): %d', $firstSeen ?? 'n/d', $lastSeen ?? 'n/d', $documentedDays, $lifeEventsCount, $directCommsCount),
            sprintf('Umore medio: %s (baseline: %s) | Energia media: %s (baseline: %s)', $avgMood ?? 'n/d', $baseMood ?? 'n/d', $avgEnergy ?? 'n/d', $baseEnergy ?? 'n/d'),
            'Canali: ' . json_encode($channelCounts) . ' | Iniziativa: ' . json_encode($initiatorCounts),
            'Tag: ' . implode(', ', $topTags) . ' | Luoghi: ' . implode(', ', $places),
        ];

        $bio = $storedDossier['biographical'];
        $lines[] = "\n--- DATI BIOGRAFICI & FAMILIARI CONFERMATI ---";
        $lines[] = json_encode($bio, JSON_UNESCAPED_UNICODE);

        if ($relationshipPhases !== []) {
            $lines[] = "\n--- ARCO STORICO ANNUALE ---";
            foreach ($relationshipPhases as $ph) {
                $lines[] = sprintf('- %d: %d giorni, %d eventi, umore=%s (Δ=%s), positivi=%d, attriti=%d, tag=%s', $ph['year'], $ph['days_count'], $ph['events_count'], $ph['avg_mood'] ?? 'n/d', $ph['mood_delta'] ?? 'n/d', $ph['positive_days'], $ph['friction_days'], implode('/', $ph['top_tags']));
            }
        }

        if ($externalInfluenceMatrix !== []) {
            $lines[] = "\n--- INFLUENZA MATEMATICA PERSONE VICINE (CO-PRESENZA) ---";
            foreach (array_slice($externalInfluenceMatrix, 0, 8) as $inf) {
                $lines[] = sprintf('- Con %s (%d giorni insieme): umore=%s (shift=%s vs persona da sola), tasso attrito=%d%%', $inf['name'], $inf['shared_days'], $inf['avg_mood_together'] ?? 'n/d', $inf['mood_shift_vs_person_baseline'] ?? 'n/d', $inf['friction_rate_pct']);
            }
        }

        if ($minedSignals['words_vs_actions_clues'] !== [] || $minedSignals['writing_style_clues'] !== []) {
            $lines[] = "\n--- INDIZI ESTRATTI DA NOTE (STILE / PAROLE VS AZIONI) ---";
            foreach ($minedSignals['writing_style_clues'] as $sc) {
                $lines[] = "- [Stile {$sc['date']}]: {$sc['snippet']}";
            }
            foreach ($minedSignals['words_vs_actions_clues'] as $wc) {
                $lines[] = "- [Parole vs Azioni {$wc['date']}]: {$wc['snippet']}";
            }
        }

        $lines[] = "\n--- CAMPIONE STRATIFICATO MULTIANNO (CRONOLOGIA) ---";
        foreach ($stratifiedChronology as $row) {
            $ex = is_string($row['excerpt'] ?? null) ? " — {$row['excerpt']}" : '';
            $mood = is_string($row['mood'] ?? null) ? " [mood: {$row['mood']}]" : '';
            $lines[] = "- {$row['date']} ({$row['source']}){$mood}: {$row['title']}{$ex}";
        }

        if ($mobileQuotes !== []) {
            $lines[] = "\n--- ESTRATTI COMUNICAZIONI (WHATSAPP / SMS / CHIAMATE) ---";
            foreach ($mobileQuotes as $q) {
                $lines[] = "- {$q['date']} {$q['time']} [{$q['channel']} {$q['direction']}]: {$q['excerpt']}";
            }
        }

        $lines[] = "\nProduci un profilo psicologico e comportamentale rigoroso in italiano con:";
        $lines[] = '1. **Scheda Biografica & Rete (solo fatti confermati o ipotesi esplicitamente marcate)**';
        $lines[] = '2. **Modi di Scrivere & Stile Comunicativo** (lessico, tono, vocali/chat, difese, chiusure/blocchi)';
        $lines[] = '3. **Pattern Comportamentali & Cicli Relazionali** (evoluzione anno per anno)';
        $lines[] = '4. **Azioni vs Affermazioni** (contraddizioni e coerenze con date `YYYY-MM-DD`)';
        $lines[] = '5. **Influenza delle Persone Vicine** (impatto di familiari/ex/amici sui comportamenti e sul clima)';
        $lines[] = '6. **Playbook Pratico: Come Interfacciarsi al Meglio** (approccio, cosa funziona, cosa evitare, confini sani)';
        $lines[] = '7. **Dati Mancanti & Limiti dell\'Analisi**';

        return implode("\n", $lines);
    }

    private function ensurePersonEntity(Journal $journal, JournalPerson $person): JournalEntity
    {
        $existing = JournalEntity::query()
            ->where('journal_id', $journal->id)
            ->where('entity_type', EntityType::Person->value)
            ->where(static function ($q) use ($person): void {
                $q->where('journal_person_id', $person->id)
                    ->orWhere('normalized_name', $person->normalized_name);
            })
            ->first();

        if ($existing !== null) {
            if ($existing->journal_person_id === null) {
                $existing->update(['journal_person_id' => $person->id]);
            }

            return $existing;
        }

        return JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => EntityType::Person,
            'canonical_name' => $person->name,
            'normalized_name' => $person->normalized_name,
            'journal_person_id' => $person->id,
        ]);
    }

    private function intDateToString(int $yyyymmdd): string
    {
        $y = intdiv($yyyymmdd, 10000);
        $m = intdiv($yyyymmdd % 10000, 100);
        $d = $yyyymmdd % 100;

        return sprintf('%04d-%02d-%02d', $y, max(1, $m), max(1, $d));
    }

    /**
     * @return array<int, string>
     */
    private function normalizeStringList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $item) {
            if (is_string($item) && mb_trim($item) !== '') {
                $out[] = mb_trim($item);
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<int, array<string, mixed>>  $existing
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function dedupeStructuredItems(array $existing, array $incoming, string $keyField): array
    {
        $seen = [];
        $out = [];
        foreach (array_merge($existing, $incoming) as $item) {
            $sig = mb_strtolower(mb_trim((string) ($item['date'] ?? ''))) . '|' . mb_strtolower(mb_trim((string) ($item[$keyField] ?? '')));
            if ($sig === '|' || isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;
            $out[] = $item;
        }

        return $out;
    }
}
