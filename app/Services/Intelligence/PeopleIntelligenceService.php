<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Enums\EntityType;
use App\Models\Decision;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
use App\Models\LifeEvent;
use App\Models\MobileEvidenceItem;
use App\Models\SocialInteraction;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Consolidates every observed interaction, diary note, life event, decision, communication channel,
 * emotional delta, social circle link, and behavioral signal for a person into an evidence-backed
 * psychological & relational dossier and interaction playbook.
 */
final class PeopleIntelligenceService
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

    /** @var array<int, string> */
    private const array CONFLICT_WORDS = [
        'litig', 'discuss', 'tension', 'arrabbi', 'delus', 'bloccat', 'blocco', 'scler', 'conflitt',
        'polemic', 'frustraz', 'stanc', 'pesant', 'ansia', 'stress', 'rott', 'chiusura', 'distanz', 'sfog',
    ];

    /** @var array<int, string> */
    private const array POSITIVE_WORDS = [
        'felic', 'content', 'rid', 'divert', 'seren', 'ottim', 'bella serata', 'ringraz', 'grazie',
        'rassicur', 'support', 'aiut', 'fiduc', 'amiciz', 'abbracc', 'sorpres', 'fantast', 'gran',
    ];

    /**
     * Build the searchable, sortable People Intelligence directory for a journal.
     *
     * @return array{
     *   baseline: array{mood: float|null, energy: float|null, sample_size: int},
     *   kpis: array{total_people: int, active_30d: int, positive_anchors: int, cooling_ties: int},
     *   people: array<int, array<string, mixed>>
     * }
     */
    public function getDirectory(Journal $journal, ?string $search = null, string $sort = 'interactions'): array
    {
        $headlineService = new TimelineHeadlineService();
        $ownerSelfNames = $headlineService->ownerSelfNames($journal);

        $peopleRows = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->get()
            ->filter(static fn(JournalPerson $p): bool => !in_array($p->normalized_name, $ownerSelfNames, true))
            ->values();

        $entitiesByPersonId = JournalEntity::query()
            ->where('journal_id', $journal->id)
            ->where('entity_type', EntityType::Person->value)
            ->whereNotNull('journal_person_id')
            ->get()
            ->keyBy('journal_person_id');

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['people', 'tags', 'moduleMood', 'moduleEnergy', 'moduleSocialEvents'])
            ->get();

        $allMoods = [];
        $allEnergies = [];
        /** @var array<int, array<string, mixed>> $stats */
        $stats = [];

        foreach ($peopleRows as $p) {
            $stats[$p->id] = [
                'entries_count' => 0,
                'interactions_count' => 0,
                'calls_count' => 0,
                'call_minutes' => 0,
                'messages_count' => 0,
                'in_person_count' => 0,
                'events_count' => 0,
                'first_seen' => null,
                'last_seen' => null,
                'moods' => [],
                'energies' => [],
                'tones' => [],
                'tags' => [],
                'channels' => [],
            ];
        }

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $moodVal = ($entry->moduleMood?->mood !== null && isset(self::MOOD_SCORES[$entry->moduleMood->mood]))
                ? self::MOOD_SCORES[$entry->moduleMood->mood]
                : null;
            $energyVal = ($entry->moduleEnergy?->energy !== null && isset(self::ENERGY_SCORES[$entry->moduleEnergy->energy]))
                ? self::ENERGY_SCORES[$entry->moduleEnergy->energy]
                : null;
            $tone = $entry->moduleSocialEvents?->tone;

            if ($moodVal !== null) {
                $allMoods[] = $moodVal;
            }
            if ($energyVal !== null) {
                $allEnergies[] = $energyVal;
            }

            foreach ($entry->people as $p) {
                if (!isset($stats[$p->id])) {
                    continue;
                }
                $stats[$p->id]['entries_count']++;
                if ($stats[$p->id]['first_seen'] === null || $dateStr < $stats[$p->id]['first_seen']) {
                    $stats[$p->id]['first_seen'] = $dateStr;
                }
                if ($stats[$p->id]['last_seen'] === null || $dateStr > $stats[$p->id]['last_seen']) {
                    $stats[$p->id]['last_seen'] = $dateStr;
                }
                if ($moodVal !== null) {
                    $stats[$p->id]['moods'][] = $moodVal;
                }
                if ($energyVal !== null) {
                    $stats[$p->id]['energies'][] = $energyVal;
                }
                if (is_string($tone) && $tone !== '') {
                    $stats[$p->id]['tones'][$tone] = ($stats[$p->id]['tones'][$tone] ?? 0) + 1;
                }
                foreach ($entry->tags as $tag) {
                    $stats[$p->id]['tags'][$tag->name] = ($stats[$p->id]['tags'][$tag->name] ?? 0) + 1;
                }
            }
        }

        $interactions = SocialInteraction::query()
            ->where('journal_id', $journal->id)
            ->get();

        foreach ($interactions as $si) {
            if ($si->journal_person_id === null || !isset($stats[$si->journal_person_id])) {
                continue;
            }
            $s = &$stats[$si->journal_person_id];
            $s['interactions_count']++;
            $s['channels'][$si->channel] = ($s['channels'][$si->channel] ?? 0) + 1;
            if ($si->channel === 'phone') {
                $s['calls_count']++;
                $s['call_minutes'] += (int) ($si->duration_minutes ?? 0);
            } elseif (in_array($si->channel, ['whatsapp', 'sms', 'email', 'social_media'], true)) {
                $s['messages_count']++;
            }
            if ($si->is_in_person || $si->channel === 'in_person') {
                $s['in_person_count']++;
            }
            if ($si->interacted_at !== null) {
                $dStr = $si->interacted_at->format('Y-m-d');
                if ($s['first_seen'] === null || $dStr < $s['first_seen']) {
                    $s['first_seen'] = $dStr;
                }
                if ($s['last_seen'] === null || $dStr > $s['last_seen']) {
                    $s['last_seen'] = $dStr;
                }
            }
            unset($s);
        }

        $events = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->with('entities')
            ->get();

        foreach ($events as $ev) {
            foreach ($ev->entities as $ent) {
                if ($ent->journal_person_id !== null && isset($stats[$ent->journal_person_id])) {
                    $stats[$ent->journal_person_id]['events_count']++;
                }
            }
        }

        $baseMood = $allMoods !== [] ? round(array_sum($allMoods) / count($allMoods), 2) : null;
        $baseEnergy = $allEnergies !== [] ? round(array_sum($allEnergies) / count($allEnergies), 2) : null;
        $today = Carbon::today();
        $searchLower = $search !== null && mb_trim($search) !== '' ? mb_strtolower(mb_trim($search)) : null;

        $active30d = 0;
        $positiveAnchors = 0;
        $coolingTies = 0;
        $out = [];

        foreach ($peopleRows as $p) {
            $s = $stats[$p->id];
            $entity = $entitiesByPersonId->get($p->id);
            $meta = is_array($entity?->metadata) ? $entity->metadata : [];

            $avgMood = $s['moods'] !== [] ? round(array_sum($s['moods']) / count($s['moods']), 2) : null;
            $avgEnergy = $s['energies'] !== [] ? round(array_sum($s['energies']) / count($s['energies']), 2) : null;
            $moodDelta = ($avgMood !== null && $baseMood !== null) ? round($avgMood - $baseMood, 2) : null;
            $energyDelta = ($avgEnergy !== null && $baseEnergy !== null) ? round($avgEnergy - $baseEnergy, 2) : null;

            $daysSinceLast = null;
            if ($s['last_seen'] !== null) {
                $daysSinceLast = max(0, (int) Carbon::parse($s['last_seen'])->diffInDays($today, false));
            }

            arsort($s['tags']);
            $topTags = array_slice(array_keys($s['tags']), 0, 4);
            arsort($s['tones']);
            $dominantTone = $s['tones'] !== [] ? array_key_first($s['tones']) : null;
            arsort($s['channels']);

            $role = is_string($meta['relationship_role'] ?? null) && mb_trim($meta['relationship_role']) !== ''
                ? mb_trim($meta['relationship_role'])
                : $this->inferRoleFromTags($topTags);

            $totalSignal = $s['entries_count'] + $s['interactions_count'] + $s['events_count'];
            $status = $this->classifyRelationshipStatus($totalSignal, $s['entries_count'], $daysSinceLast);

            if ($daysSinceLast !== null && $daysSinceLast <= 30) {
                $active30d++;
            }
            if ($moodDelta !== null && $moodDelta >= 0.25 && count($s['moods']) >= 2) {
                $positiveAnchors++;
            }
            if ($status === 'cooling' || ($status === 'dormant' && $s['entries_count'] >= 4)) {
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
                'entries_count' => $s['entries_count'],
                'interactions_count' => $s['interactions_count'],
                'calls_count' => $s['calls_count'],
                'call_minutes' => $s['call_minutes'],
                'messages_count' => $s['messages_count'],
                'in_person_count' => $s['in_person_count'],
                'events_count' => $s['events_count'],
                'total_signal' => $totalSignal,
                'first_seen' => $s['first_seen'],
                'last_seen' => $s['last_seen'],
                'days_since_last' => $daysSinceLast,
                'avg_mood' => $avgMood,
                'mood_delta' => $moodDelta,
                'avg_energy' => $avgEnergy,
                'energy_delta' => $energyDelta,
                'dominant_tone' => $dominantTone,
                'top_tags' => $topTags,
                'top_channels' => array_slice(array_keys($s['channels']), 0, 3),
                'url' => route('journal.people.show', ['slug' => $journal->slug, 'person' => $p->id]),
            ];
        }

        usort($out, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'recent' => strcmp((string) ($b['last_seen'] ?? ''), (string) ($a['last_seen'] ?? '')),
                'positive' => ($b['mood_delta'] ?? -99.0) <=> ($a['mood_delta'] ?? -99.0),
                'friction' => ($a['mood_delta'] ?? 99.0) <=> ($b['mood_delta'] ?? 99.0),
                'name' => strcasecmp((string) $a['name'], (string) $b['name']),
                default => ($b['total_signal'] <=> $a['total_signal']) ?: strcmp((string) ($b['last_seen'] ?? ''), (string) ($a['last_seen'] ?? '')),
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
     * Build a complete evidence-backed People Intelligence dossier for a single person.
     *
     * @return array<string, mixed>
     */
    public function getPersonDossier(Journal $journal, JournalPerson $person): array
    {
        $headlineService = new TimelineHeadlineService();
        $ownerSelfNames = $headlineService->ownerSelfNames($journal);
        $entity = $this->ensurePersonEntity($journal, $person);
        $entity->load('aliases');
        $meta = is_array($entity->metadata) ? $entity->metadata : [];

        // Baseline moods/energies across journal
        $allEntries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleMood', 'moduleEnergy'])
            ->get();

        $allMoods = [];
        $allEnergies = [];
        foreach ($allEntries as $e) {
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

        // Shared journal entries
        $sharedEntries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->whereHas('people', static fn($q) => $q->where('journal_people.id', $person->id))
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
                'moduleCognitiveLoad',
                'lifeEvents.entities',
            ])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('day')
            ->get();

        $personMoods = [];
        $personEnergies = [];
        $moodDist = ['terrible' => 0, 'bad' => 0, 'okay' => 0, 'good' => 0, 'great' => 0];
        $toneDist = [];
        $yearlyCounts = [];
        $monthlyCounts = [];
        $tagCounts = [];
        $placeCounts = [];
        $coPeopleCounts = [];
        $coPeopleNames = [];
        $positiveDays = [];
        $frictionDays = [];
        $chronology = [];
        $weekdayCount = 0;
        $weekendCount = 0;
        $positiveLexiconHits = 0;
        $conflictLexiconHits = 0;
        $firstSeen = null;
        $lastSeen = null;

        foreach ($sharedEntries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $dObj = Carbon::parse($dateStr);
            if ($firstSeen === null || $dateStr < $firstSeen) {
                $firstSeen = $dateStr;
            }
            if ($lastSeen === null || $dateStr > $lastSeen) {
                $lastSeen = $dateStr;
            }

            $yr = (string) $entry->year;
            $ym = sprintf('%04d-%02d', $entry->year, $entry->month);
            $yearlyCounts[$yr] = ($yearlyCounts[$yr] ?? 0) + 1;
            $monthlyCounts[$ym] = ($monthlyCounts[$ym] ?? 0) + 1;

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
            $headline = $headlineService->extractEntryHeadline($entry, $plain, $ownerSelfNames);
            $focusedExcerpt = $this->extractPersonFocusedExcerpt($plain, $person->name, $headlineService);
            $entryUrl = route('journal.entry.show', ['slug' => $journal->slug, 'year' => $entry->year, 'month' => $entry->month, 'day' => $entry->day]);

            $pLower = mb_strtolower($focusedExcerpt ?? $plain);
            $hasPos = false;
            $hasNeg = false;
            foreach (self::POSITIVE_WORDS as $w) {
                if (str_contains($pLower, $w)) {
                    $positiveLexiconHits++;
                    $hasPos = true;
                    break;
                }
            }
            foreach (self::CONFLICT_WORDS as $w) {
                if (str_contains($pLower, $w)) {
                    $conflictLexiconHits++;
                    $hasNeg = true;
                    break;
                }
            }

            if (($mv !== null && $mv >= 4.0) || ($entry->moduleSocialEvents?->tone === 'positive') || ($hasPos && !$hasNeg)) {
                $positiveDays[] = [
                    'date' => $dateStr,
                    'title' => $headline,
                    'excerpt' => $focusedExcerpt,
                    'mood' => $moodStr,
                    'url' => $entryUrl,
                ];
            }
            if (($mv !== null && $mv <= 2.0) || ($entry->moduleSocialEvents?->tone === 'draining') || $hasNeg) {
                $frictionDays[] = [
                    'date' => $dateStr,
                    'title' => $headline,
                    'excerpt' => $focusedExcerpt,
                    'mood' => $moodStr,
                    'url' => $entryUrl,
                ];
            }

            foreach ($entry->tags as $tag) {
                $tagCounts[$tag->name] = ($tagCounts[$tag->name] ?? 0) + 1;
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
            }

            $chronology[] = [
                'kind' => 'entry',
                'date' => $dateStr,
                'title' => $headline,
                'excerpt' => $focusedExcerpt,
                'mood' => $moodStr,
                'energy' => $energyStr,
                'tags' => $entry->tags->pluck('name')->take(5)->all(),
                'source' => 'Diario',
                'url' => $entryUrl,
            ];
        }

        // Social interactions (calls, WhatsApp, SMS, in-person)
        $interactions = SocialInteraction::query()
            ->where('journal_id', $journal->id)
            ->where(static function ($q) use ($person): void {
                $q->where('journal_person_id', $person->id)
                    ->orWhereRaw('LOWER(person_name) = ?', [$person->normalized_name]);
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
            }
        }

        // Raw mobile communication excerpts (WhatsApp / SMS / Calls) matching person name
        $mobileQuotes = [];
        $firstWord = mb_strtolower(explode(' ', $person->name)[0] ?? $person->name);
        $rawCandidates = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereIn('collector_id', ['whatsapp_communications', 'sms_messages', 'call_logs', 'messaging_notifications'])
            ->orderByDesc('occurred_at')
            ->limit(600)
            ->get();

        foreach ($rawCandidates as $evItem) {
            $p = is_array($evItem->payload) ? $evItem->payload : [];
            $contact = mb_strtolower(mb_trim((string) ($p['contact_name'] ?? $p['sender'] ?? '')));
            if ($contact === '') {
                continue;
            }
            if ($contact !== $person->normalized_name && !(mb_strlen($firstWord) >= 4 && str_starts_with($contact, $firstWord))) {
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
            if ($excerpt !== '' && count($mobileQuotes) < 25) {
                $dStr = $evItem->occurred_at?->format('Y-m-d') ?? '';
                $mobileQuotes[] = [
                    'date' => $dStr,
                    'time' => $evItem->occurred_at?->format('H:i'),
                    'channel' => ucfirst(str_replace(['_communications', '_messages', '_notifications'], '', $evItem->collector_id)),
                    'direction' => $dir,
                    'excerpt' => Str::limit($excerpt, 240),
                ];
            }
        }

        // LifeEvents & Decisions referencing person
        $lifeEvents = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->whereHas('entities', static fn($q) => $q->where('journal_entities.id', $entity->id))
            ->orderByDesc('event_date')
            ->limit(40)
            ->get();

        foreach ($lifeEvents as $evObj) {
            $dStr = $evObj->event_date?->format('Y-m-d') ?? $evObj->started_at?->format('Y-m-d') ?? '';
            $parts = $dStr !== '' ? explode('-', $dStr) : [];
            $chronology[] = [
                'kind' => 'event',
                'date' => $dStr,
                'title' => $evObj->name,
                'excerpt' => $evObj->description !== null ? Str::limit($evObj->description, 220) : null,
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
            ->filter(static function (Decision $d) use ($person): bool {
                $people = array_map(static fn(mixed $v): string => mb_strtolower((string) $v), (array) ($d->related_people ?? []));

                return in_array($person->normalized_name, $people, true);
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

        usort($chronology, static fn(array $a, array $b): int => strcmp((string) $b['date'], (string) $a['date']));

        ksort($yearlyCounts);
        ksort($monthlyCounts);
        arsort($tagCounts);
        arsort($placeCounts);
        arsort($coPeopleCounts);
        arsort($channelCounts);
        arsort($timeWindowCounts);

        $coOccurring = [];
        foreach (array_slice($coPeopleCounts, 0, 10, true) as $otherId => $cnt) {
            $coOccurring[] = [
                'id' => $otherId,
                'name' => $coPeopleNames[$otherId],
                'count' => $cnt,
                'url' => route('journal.people.show', ['slug' => $journal->slug, 'person' => $otherId]),
            ];
        }

        $avgMood = $personMoods !== [] ? round(array_sum($personMoods) / count($personMoods), 2) : null;
        $avgEnergy = $personEnergies !== [] ? round(array_sum($personEnergies) / count($personEnergies), 2) : null;
        $moodDelta = ($avgMood !== null && $baseMood !== null) ? round($avgMood - $baseMood, 2) : null;
        $energyDelta = ($avgEnergy !== null && $baseEnergy !== null) ? round($avgEnergy - $baseEnergy, 2) : null;
        $daysSinceLast = $lastSeen !== null ? max(0, (int) Carbon::parse($lastSeen)->diffInDays(Carbon::today(), false)) : null;

        $topTags = array_slice(array_keys($tagCounts), 0, 10);
        $role = is_string($meta['relationship_role'] ?? null) && mb_trim($meta['relationship_role']) !== ''
            ? mb_trim($meta['relationship_role'])
            : $this->inferRoleFromTags($topTags);
        $totalSignal = $sharedEntries->count() + $interactions->count() + $lifeEvents->count();
        $status = $this->classifyRelationshipStatus($totalSignal, $sharedEntries->count(), $daysSinceLast);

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

        $llmPrompt = $this->buildLlmDossierPrompt(
            personName: $person->name,
            role: $role,
            firstSeen: $firstSeen,
            lastSeen: $lastSeen,
            avgMood: $avgMood,
            baseMood: $baseMood,
            avgEnergy: $avgEnergy,
            baseEnergy: $baseEnergy,
            channelCounts: $channelCounts,
            initiatorCounts: $initiatorCounts,
            topTags: $topTags,
            places: array_slice(array_keys($placeCounts), 0, 6),
            chronology: array_slice($chronology, 0, 35),
            mobileQuotes: array_slice($mobileQuotes, 0, 15),
            manualNotes: is_string($meta['psychological_notes'] ?? null) ? $meta['psychological_notes'] : null,
        );

        return [
            'person' => $person,
            'entity' => $entity,
            'role' => $role,
            'status' => $status,
            'aliases' => $entity->aliases->pluck('alias_name')->all(),
            'summary' => [
                'entries_count' => $sharedEntries->count(),
                'interactions_count' => $interactions->count(),
                'life_events_count' => $lifeEvents->count(),
                'decisions_count' => $decisions->count(),
                'calls_count' => $callsCount,
                'call_minutes' => $callMinutes,
                'in_person_count' => $inPersonCount,
                'first_seen' => $firstSeen,
                'last_seen' => $lastSeen,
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
                'relationship_role' => is_string($meta['relationship_role'] ?? null) ? $meta['relationship_role'] : '',
                'psychological_notes' => is_string($meta['psychological_notes'] ?? null) ? $meta['psychological_notes'] : '',
                'interaction_playbook_notes' => is_string($meta['interaction_playbook_notes'] ?? null) ? $meta['interaction_playbook_notes'] : '',
            ],
            'chronology' => array_slice($chronology, 0, 60),
            'mobile_quotes' => $mobileQuotes,
            'llm_prompt' => $llmPrompt,
        ];
    }

    /**
     * Generate and cache an evidence-backed AI psychological & interaction profile for a person.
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
            'Rispondi sempre in italiano chiaro, strutturato e concreto.',
            'REGOLE OBBLIGATORIE ANTI-ALLUCINAZIONE:',
            '- Distingui sempre i FATTI OSSERVATI (citando date, canali, episodi) dalle IPOTESI PSICOLOGICHE.',
            '- Non inventare tratti, traumi, intenzioni o episodi non supportati dal dossier.',
            '- Se il campione è ridotto, segnalalo esplicitamente.',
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
            'evidence_count' => (int) $dossier['summary']['entries_count'] + (int) $dossier['summary']['interactions_count'],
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
     * @param  array{relationship_role?: string|null, psychological_notes?: string|null, interaction_playbook_notes?: string|null}  $data
     */
    public function saveManualProfileNotes(Journal $journal, JournalPerson $person, array $data): void
    {
        $entity = $this->ensurePersonEntity($journal, $person);
        $meta = is_array($entity->metadata) ? $entity->metadata : [];
        $meta['relationship_role'] = mb_trim((string) ($data['relationship_role'] ?? ''));
        $meta['psychological_notes'] = mb_trim((string) ($data['psychological_notes'] ?? ''));
        $meta['interaction_playbook_notes'] = mb_trim((string) ($data['interaction_playbook_notes'] ?? ''));
        $entity->update(['metadata' => $meta]);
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

    /**
     * @param  array<int, string>  $topTags
     */
    private function inferRoleFromTags(array $topTags): string
    {
        $lower = array_map('mb_strtolower', $topTags);
        if (array_intersect($lower, ['famiglia', 'genitori', 'mamma', 'papa', 'fratello', 'sorella']) !== []) {
            return 'Famiglia';
        }
        if (array_intersect($lower, ['lavoro', 'ufficio', 'smart-working', 'riunioni', 'emergenza-server']) !== []) {
            return 'Lavoro / Collega';
        }
        if (array_intersect($lower, ['medico', 'salute', 'visita-medica', 'dottore']) !== []) {
            return 'Salute';
        }
        if (array_intersect($lower, ['relazioni', 'amore', 'partner']) !== []) {
            return 'Relazione intima';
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
            $comm[] = "Canale dominante osservato: {$chLabel} ({$channelCounts[$topChannel]} interazioni registrate).";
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
                $ratio >= 0.68 => "Iniziativa prevalentemente tua ({$selfInit} vs {$otherInit}): potresti dover aprire tu la conversazione o proporre gli incontri.",
                $ratio <= 0.32 => "Iniziativa prevalentemente di {$personName} ({$otherInit} vs {$selfInit}): relazione ad alta spinta verso di te.",
                default => "Reciprocità equilibrata nell'iniziativa ({$selfInit} tu / {$otherInit} {$personName}).",
            };
        }
        $topWindow = ($timeWindowCounts !== [] && reset($timeWindowCounts) > 0) ? array_key_first($timeWindowCounts) : null;
        if ($topWindow !== null) {
            $comm[] = "Fascia oraria più frequente di contatto: {$topWindow}.";
        }
        if ($weekdayCount + $weekendCount >= 3) {
            $comm[] = $weekendCount > $weekdayCount
                ? "Frequenza maggiore nei weekend ({$weekendCount} vs {$weekdayCount} giorni feriali)."
                : "Prevalenza nei giorni feriali ({$weekdayCount} vs {$weekendCount} weekend).";
        }
        if ($comm === []) {
            $comm[] = "Dati di canale ancora limitati ({$entriesCount} giorni di diario, {$interactionsCount} interazioni strutturate).";
        }

        $emo = [];
        if ($moodDelta !== null && $moodSampleSize >= 2) {
            $emo[] = match (true) {
                $moodDelta >= 0.30 => sprintf('Umore associato nettamente sopra la tua media (%+.2f su n=%d giorni): figura potenzialmente rigenerante/positiva.', $moodDelta, $moodSampleSize),
                $moodDelta <= -0.30 => sprintf('Umore associato sotto la tua media (%+.2f su n=%d giorni): presenza legata a periodi di attrito, fatica o preoccupazione (correlazione ≠ causalità).', $moodDelta, $moodSampleSize),
                default => sprintf('Impatto umore neutro / vicino alla baseline (%+.2f su n=%d giorni).', $moodDelta, $moodSampleSize),
            };
        } else {
            $emo[] = 'Servono più giornate con umore compilato per stimare uno scostamento statistico affidabile.';
        }
        if ($energyDelta !== null && $moodSampleSize >= 2) {
            $emo[] = sprintf('Delta energia nei giorni condivisi: %+.2f rispetto alla tua media personale.', $energyDelta);
        }
        if ($positiveLexiconHits > 0 || $conflictLexiconHits > 0) {
            $emo[] = "Segnali lessicali nei racconti: {$positiveLexiconHits} giornate con tono positivo/supportivo, {$conflictLexiconHits} giornate con segnali di tensione/conflitto.";
        }

        $themes = [];
        $themes[] = "Ruolo/ambito prevalente: {$role}.";
        if ($topTags !== []) {
            $themes[] = 'Temi e contesti ricorrenti: ' . implode(', ', array_slice($topTags, 0, 6)) . '.';
        }
        if ($places !== []) {
            $themes[] = 'Luoghi ricorrenti associati: ' . implode(', ', $places) . '.';
        }

        $playbook = [];
        if ($topChannel === 'phone' || ($callsCount >= 2 && ($callMinutes / max(1, $callsCount)) >= 8)) {
            $playbook[] = "Per confronti importanti o chiarimenti preferisci una chiamata diretta (mostra propensione alla voce rispetto ai soli messaggi brevi).";
        } elseif ($topChannel === 'whatsapp') {
            $playbook[] = 'Per coordinamento rapido usa WhatsApp, lasciando gli argomenti emotivi o complessi a un vocale o incontro dal vivo.';
        }
        if ($topWindow !== null) {
            $playbook[] = "Momento statistico migliore per scrivere o chiamare: {$topWindow}.";
        }
        if ($conflictLexiconHits >= 2) {
            $playbook[] = "Attenzione ai segnali di tensione ricorrenti ({$conflictLexiconHits} episodi): verifica fatti ed esplicita le aspettative con calma prima di reagire.";
        }
        if ($moodDelta !== null && $moodDelta >= 0.25 && $inPersonCount > 0) {
            $playbook[] = 'Relazione ad alto valore emotivo: pianifica occasioni dal vivo regolari nei contesti che hanno funzionato meglio.';
        }
        if ($status === 'cooling' && $daysSinceLast !== null) {
            $playbook[] = "Il contatto si sta raffreddando ({$daysSinceLast} giorni dall'ultima traccia): se ti importa, un messaggio leggero su un interesse condiviso riapre bene il dialogo.";
        }
        if ($playbook === []) {
            $playbook[] = 'Continua a registrare interazioni dal vivo e note sui contesti di dialogo per affinare il playbook operativo.';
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
     * @param  array<int, array<string, mixed>>  $chronology
     * @param  array<int, array<string, mixed>>  $mobileQuotes
     */
    private function buildLlmDossierPrompt(
        string $personName,
        string $role,
        ?string $firstSeen,
        ?string $lastSeen,
        ?float $avgMood,
        ?float $baseMood,
        ?float $avgEnergy,
        ?float $baseEnergy,
        array $channelCounts,
        array $initiatorCounts,
        array $topTags,
        array $places,
        array $chronology,
        array $mobileQuotes,
        ?string $manualNotes,
    ): string {
        $lines = [
            "Analizza questo dossier storico reale su **{$personName}** (ruolo stimato: {$role}).",
            "Periodo osservato: " . ($firstSeen ?? 'n/d') . ' → ' . ($lastSeen ?? 'n/d'),
            sprintf('Umore medio nei giorni condivisi: %s (baseline utente: %s) | Energia media: %s (baseline: %s)', $avgMood ?? 'n/d', $baseMood ?? 'n/d', $avgEnergy ?? 'n/d', $baseEnergy ?? 'n/d'),
            'Canali: ' . ($channelCounts !== [] ? json_encode($channelCounts) : 'n/d'),
            'Iniziativa (self/other/mutual/unknown): ' . json_encode($initiatorCounts),
            'Contesti/Tag: ' . ($topTags !== [] ? implode(', ', $topTags) : 'n/d'),
            'Luoghi: ' . ($places !== [] ? implode(', ', $places) : 'n/d'),
        ];

        if ($manualNotes !== null && mb_trim($manualNotes) !== '') {
            $lines[] = "Note personali utente: {$manualNotes}";
        }

        $lines[] = "\n--- CRONOLOGIA DIARIO & EVENTI ---";
        foreach ($chronology as $row) {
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

        $lines[] = "\nProduci un'analisi strutturata in italiano con queste 5 sezioni:";
        $lines[] = '1. **Ritratto Psicologico & Comportamentale** (tratti osservati, stile comunicativo, bisogni ricorrenti, coerenza nel tempo — distinguendo fatti da ipotesi).';
        $lines[] = '2. **Dinamica Relazionale & Reciprocità** (ruolo nella mia vita, equilibrio di iniziativa, evoluzione vicinanza/distanza, episodi di svolta).';
        $lines[] = '3. **Trigger di Attrito vs Punti di Forza** (cosa genera tensione/chiusura vs cosa genera sintonia e supporto).';
        $lines[] = '4. **Playbook Pratico: Come Interfacciarmi al Meglio** (canale, tono, tempistiche, limiti sani, argomenti e modalità consigliate).';
        $lines[] = '5. **Incertezze & Dati Mancanti** (cosa NON è deducibile dai dati attuali).';

        return implode("\n", $lines);
    }
}
