<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\Decision;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
use App\Models\LifeEvent;
use App\Models\MediaItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class KnowledgeGraphService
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
     * Synchronize the Knowledge Graph from structured journal entries, entities, events, goals, decisions, and media.
     * Preserves manually verified edges untouched.
     *
     * @return array{edges_upserted: int, total_edges: int}
     */
    public function syncGraphFromJournal(Journal $journal): array
    {
        $upserted = 0;
        $headlineService = new TimelineHeadlineService();
        $ownerSelfNames = $headlineService->ownerSelfNames($journal);

        DB::transaction(function () use ($journal, $headlineService, $ownerSelfNames, &$upserted): void {
            // Remove ALL stale unverified auto-generated edges; manually confirmed/verified edges are always preserved.
            KnowledgeGraphEdge::query()
                ->where('journal_id', $journal->id)
                ->where('verification_status', '!=', 'verified')
                ->delete();

            $allPersonEntities = JournalEntity::query()
                ->where('journal_id', $journal->id)
                ->where('entity_type', 'person')
                ->whereNull('merged_into_entity_id')
                ->with('aliases')
                ->get();

            /** @var array<int, array<int, string>> $entityAliases */
            $entityAliases = [];
            /** @var array<int, string> $entityRoles */
            $entityRoles = [];
            $isSelfEntityIds = [];
            foreach ($allPersonEntities as $pe) {
                $meta = is_array($pe->metadata) ? $pe->metadata : [];
                $aliasList = [];
                foreach ($pe->aliases as $al) {
                    $aliasList[] = mb_strtolower(mb_trim($al->alias));
                }
                $entityAliases[$pe->id] = $aliasList;
                $role = (string) ($meta['dossier']['biographical']['relationship_role'] ?? $meta['relationship_role'] ?? '');
                $entityRoles[$pe->id] = mb_strtolower(mb_trim($role));

                if (($meta['is_self'] ?? false) === true) {
                    $isSelfEntityIds[$pe->id] = true;
                    $ownerSelfNames[] = JournalPerson::normalizeName($pe->canonical_name);
                    foreach ($aliasList as $alStr) {
                        $ownerSelfNames[] = JournalPerson::normalizeName($alStr);
                    }
                }
            }
            $ownerSelfNames = array_values(array_unique(array_filter($ownerSelfNames)));

            $verifiedFamilyEdges = KnowledgeGraphEdge::query()
                ->where('journal_id', $journal->id)
                ->where('verification_status', 'verified')
                ->whereIn('relation_type', ['mother_of', 'father_of', 'spouse_of'])
                ->get(['source_node_id', 'target_node_id', 'relation_type']);
            $hasVerifiedParent = [];
            $hasVerifiedSpouse = [];
            foreach ($verifiedFamilyEdges as $ve) {
                $pairKey = min($ve->source_node_id, $ve->target_node_id) . ':' . max($ve->source_node_id, $ve->target_node_id);
                if (in_array($ve->relation_type, ['mother_of', 'father_of'], true)) {
                    $hasVerifiedParent[$pairKey] = true;
                } elseif ($ve->relation_type === 'spouse_of') {
                    $hasVerifiedSpouse[$pairKey] = true;
                }
            }

            /** @var array<int, int> $personEntryCountsByEntity */
            $personEntryCountsByEntity = [];
            $rawPersonCounts = DB::table('journal_entry_person')
                ->selectRaw('journal_person_id, COUNT(*) as cnt')
                ->groupBy('journal_person_id')
                ->pluck('cnt', 'journal_person_id')
                ->all();
            foreach ($allPersonEntities as $pe) {
                if ($pe->journal_person_id !== null && isset($rawPersonCounts[$pe->journal_person_id])) {
                    $personEntryCountsByEntity[$pe->id] = (int) $rawPersonCounts[$pe->journal_person_id];
                }
            }

            $events = LifeEvent::query()
                ->where('journal_id', $journal->id)
                ->whereNull('merged_into_event_id')
                ->with(['entities', 'eventSources.sourceRecord'])
                ->limit(800)
                ->get();

            /** @var array<string, array{p1_id: int, p1_name: string, p2_id: int, p2_name: string, weight: float, first: string|null, last: string|null, occurrences: array<int, array<string, mixed>>}> $eventPairMap */
            $eventPairMap = [];

            foreach ($events as $ev) {
                $validFrom = $ev->started_at ?? ($ev->event_date !== null ? Carbon::parse($ev->event_date->format('Y-m-d')) : null);
                $evDateStr = $ev->event_date?->format('Y-m-d') ?? $validFrom?->format('Y-m-d');
                $firstSrc = $ev->eventSources->first();
                $evOccurrence = $evDateStr !== null ? [[
                    'date' => $evDateStr,
                    'title' => $ev->name,
                    'excerpt' => $ev->description !== null && mb_trim($ev->description) !== '' ? mb_substr(mb_trim($ev->description), 0, 220) : null,
                    'source_type' => $firstSrc !== null ? $firstSrc->sourceRecord->source_type : ($ev->extraction_method ?: 'life_event'),
                ]] : [];
                $evMeta = $evOccurrence !== [] ? [
                    'total_occurrences' => 1,
                    'occurrences' => $evOccurrence,
                ] : null;
                /** @var array<int, JournalEntity> $eventPeople */
                $eventPeople = [];
                $evText = mb_strtolower($ev->name . ' ' . ($ev->description ?? ''));
                $candidatePeople = [];
                $mentionedPersonIds = [];
                foreach ($ev->entities as $cand) {
                    if ($cand->entity_type->value !== 'person') {
                        continue;
                    }
                    $normCand = JournalPerson::normalizeName($cand->canonical_name);
                    if (isset($isSelfEntityIds[$cand->id]) || in_array($normCand, $ownerSelfNames, true) || ContactNoiseFilter::isNonHumanContact($cand->canonical_name)) {
                        continue;
                    }
                    $candidatePeople[$cand->id] = $cand;
                    if ($this->isPersonReferencedInEvent($cand, $evText, $entityAliases[$cand->id] ?? [], $entityRoles[$cand->id] ?? '')) {
                        $mentionedPersonIds[$cand->id] = true;
                    }
                }
                $hasExplicitMentionInEvent = ($mentionedPersonIds !== []);

                foreach ($ev->entities as $entity) {
                    /** @var JournalEntity $entity */
                    $entTypeVal = $entity->entity_type->value;
                    $nodeType = match ($entTypeVal) {
                        'location' => 'place',
                        'organization' => 'organization',
                        'project' => 'project',
                        'activity' => 'activity',
                        default => 'person',
                    };
                    $relation = match ($nodeType) {
                        'place' => 'occurred_at',
                        'organization' => 'involved_organization',
                        'project' => 'advanced_project',
                        default => 'participated_in',
                    };

                    if ($nodeType === 'person') {
                        if (!isset($candidatePeople[$entity->id])) {
                            continue;
                        }
                        $isMentioned = isset($mentionedPersonIds[$entity->id]);
                        $isHighFreq = ($personEntryCountsByEntity[$entity->id] ?? 0) >= 30;
                        if (!$isMentioned && ($hasExplicitMentionInEvent || $isHighFreq)) {
                            continue;
                        }
                        $eventPeople[$entity->id] = $entity;
                        $this->upsertAutoEdge(
                            journalId: $journal->id,
                            sourceType: 'person',
                            sourceId: $entity->id,
                            sourceLabel: $entity->canonical_name,
                            relation: $relation,
                            targetType: 'event',
                            targetId: $ev->id,
                            targetLabel: $ev->name,
                            validFrom: $validFrom,
                            confidence: $ev->confidence ?? 0.85,
                            sourceRecordId: $firstSrc?->source_record_id,
                            metadata: $evMeta,
                        );
                    } else {
                        $this->upsertAutoEdge(
                            journalId: $journal->id,
                            sourceType: 'event',
                            sourceId: $ev->id,
                            sourceLabel: $ev->name,
                            relation: $relation,
                            targetType: $nodeType,
                            targetId: $entity->id,
                            targetLabel: $entity->canonical_name,
                            validFrom: $validFrom,
                            confidence: $ev->confidence ?? 0.85,
                            sourceRecordId: $firstSrc?->source_record_id,
                            metadata: $evMeta,
                        );
                    }
                    $upserted++;
                }

                // Co-participation ONLY within the same single LifeEvent (never day-level people_tags co-occurrence).
                $evPeopleList = array_values($eventPeople);
                $evPeopleCount = count($evPeopleList);
                for ($i = 0; $i < $evPeopleCount; $i++) {
                    for ($j = $i + 1; $j < $evPeopleCount; $j++) {
                        $a = $evPeopleList[$i];
                        $b = $evPeopleList[$j];
                        if ($a->id > $b->id) {
                            [$a, $b] = [$b, $a];
                        }
                        $k = $a->id . ':' . $b->id;
                        if (!isset($eventPairMap[$k])) {
                            $eventPairMap[$k] = [
                                'p1_id' => $a->id,
                                'p1_name' => $a->canonical_name,
                                'p2_id' => $b->id,
                                'p2_name' => $b->canonical_name,
                                'weight' => 0.0,
                                'first' => $evDateStr,
                                'last' => $evDateStr,
                                'occurrences' => [],
                            ];
                        }
                        $eventPairMap[$k]['weight'] += 1.0;
                        if ($evOccurrence !== [] && count($eventPairMap[$k]['occurrences']) < 15) {
                            $eventPairMap[$k]['occurrences'][] = $evOccurrence[0];
                        }
                        if ($evDateStr !== null && ($eventPairMap[$k]['first'] === null || $evDateStr < $eventPairMap[$k]['first'])) {
                            $eventPairMap[$k]['first'] = $evDateStr;
                        }
                        if ($evDateStr !== null && ($eventPairMap[$k]['last'] === null || $evDateStr > $eventPairMap[$k]['last'])) {
                            $eventPairMap[$k]['last'] = $evDateStr;
                        }
                    }
                }
            }

            foreach ($eventPairMap as $pair) {
                $this->upsertAutoEdge(
                    journalId: $journal->id,
                    sourceType: 'person',
                    sourceId: $pair['p1_id'],
                    sourceLabel: $pair['p1_name'],
                    relation: 'shared_experiences_with',
                    targetType: 'person',
                    targetId: $pair['p2_id'],
                    targetLabel: $pair['p2_name'],
                    weight: $pair['weight'],
                    validFrom: $pair['first'] !== null ? Carbon::parse($pair['first']) : null,
                    validUntil: $pair['last'] !== null ? Carbon::parse($pair['last']) : null,
                    confidence: 0.92,
                    metadata: [
                        'origin' => 'life_event',
                        'total_occurrences' => (int) $pair['weight'],
                        'occurrences' => $pair['occurrences'],
                    ],
                );
                $upserted++;
            }

            // Structural person <-> person edges declared in People Intelligence dossiers.
            $personEntities = $allPersonEntities;

            /** @var array<string, array{id: int, label: string}> $personLookup */
            $personLookup = [];
            foreach ($personEntities as $pe) {
                $norm = JournalPerson::normalizeName($pe->canonical_name);
                if ($norm !== '' && !isset($isSelfEntityIds[$pe->id]) && !in_array($norm, $ownerSelfNames, true) && !ContactNoiseFilter::isNonHumanContact($pe->canonical_name)) {
                    $personLookup[$norm] = ['id' => $pe->id, 'label' => $pe->canonical_name];
                }
                foreach ($pe->aliases as $al) {
                    $alNorm = JournalPerson::normalizeName($al->alias);
                    if ($alNorm !== '' && !isset($isSelfEntityIds[$pe->id]) && !in_array($alNorm, $ownerSelfNames, true) && !ContactNoiseFilter::isNonHumanContact($pe->canonical_name)) {
                        $personLookup[$alNorm] = ['id' => $pe->id, 'label' => $pe->canonical_name];
                    }
                }
            }
            foreach (JournalPerson::query()->where('journal_id', $journal->id)->get() as $jp) {
                if (!isset($personLookup[$jp->normalized_name]) && !in_array($jp->normalized_name, $ownerSelfNames, true) && !ContactNoiseFilter::isNonHumanContact($jp->name)) {
                    $personLookup[$jp->normalized_name] = ['id' => $jp->id, 'label' => $jp->name];
                }
            }

            $extractNames = static function (mixed $raw): array {
                $parts = is_array($raw)
                    ? $raw
                    : (is_string($raw) && mb_trim($raw) !== '' ? preg_split('/[,;]+/', $raw) : []);
                $clean = [];
                foreach ((array) $parts as $item) {
                    if (!is_string($item)) {
                        continue;
                    }
                    $stripped = mb_trim((string) preg_replace('/\s*\([^)]*\)\s*/', ' ', $item));
                    if ($stripped !== '') {
                        $clean[] = $stripped;
                    }
                }

                return array_values(array_unique($clean));
            };

            $resolvePersonRef = static function (string $name) use ($personLookup, $ownerSelfNames): ?array {
                $norm = JournalPerson::normalizeName($name);
                if ($norm === '' || in_array($norm, $ownerSelfNames, true)) {
                    return null;
                }

                return $personLookup[$norm] ?? ['id' => (int) sprintf('%u', crc32($norm)), 'label' => $name];
            };

            foreach ($personEntities as $pe) {
                $ownerNorm = JournalPerson::normalizeName($pe->canonical_name);
                if (in_array($ownerNorm, $ownerSelfNames, true)) {
                    continue;
                }
                $bio = is_array($pe->metadata['dossier']['biographical'] ?? null)
                    ? $pe->metadata['dossier']['biographical']
                    : null;
                if ($bio === null) {
                    continue;
                }

                $dossierDate = $pe->updated_at?->toDateString() ?? now()->toDateString();

                $declareLink = function (int $srcId, string $srcLabel, string $relation, int $tgtId, string $tgtLabel) use ($journal, $dossierDate, $hasVerifiedParent, $hasVerifiedSpouse, &$upserted): void {
                    if ($srcId === $tgtId) {
                        return;
                    }
                    $pairKey = min($srcId, $tgtId) . ':' . max($srcId, $tgtId);
                    if ($relation === 'parent_of' && isset($hasVerifiedParent[$pairKey])) {
                        return;
                    }
                    if ($relation === 'partner_of' && isset($hasVerifiedSpouse[$pairKey])) {
                        return;
                    }
                    $this->upsertAutoEdge(
                        journalId: $journal->id,
                        sourceType: 'person',
                        sourceId: $srcId,
                        sourceLabel: $srcLabel,
                        relation: $relation,
                        targetType: 'person',
                        targetId: $tgtId,
                        targetLabel: $tgtLabel,
                        weight: 1.0,
                        validFrom: Carbon::parse($dossierDate),
                        confidence: 0.95,
                        metadata: [
                            'origin' => 'people_dossier',
                            'total_occurrences' => 1,
                            'occurrences' => [[
                                'date' => $dossierDate,
                                'title' => sprintf('People Intelligence Dossier (%s)', str_replace('_', ' ', $relation)),
                                'excerpt' => sprintf('%s — %s (%s)', $srcLabel, $tgtLabel, str_replace('_', ' ', $relation)),
                                'source_type' => 'people_dossier',
                            ]],
                        ],
                    );
                    $upserted++;
                };

                foreach ($extractNames($bio['spouse_or_partner'] ?? null) as $partnerName) {
                    $ref = $resolvePersonRef($partnerName);
                    if ($ref === null) {
                        continue;
                    }
                    if ($pe->id <= $ref['id']) {
                        $declareLink($pe->id, $pe->canonical_name, 'partner_of', $ref['id'], $ref['label']);
                    } else {
                        $declareLink($ref['id'], $ref['label'], 'partner_of', $pe->id, $pe->canonical_name);
                    }
                }

                foreach ($extractNames($bio['parents'] ?? null) as $parentName) {
                    $ref = $resolvePersonRef($parentName);
                    if ($ref === null) {
                        continue;
                    }
                    $declareLink($ref['id'], $ref['label'], 'parent_of', $pe->id, $pe->canonical_name);
                }

                foreach ($extractNames($bio['children'] ?? null) as $childName) {
                    $ref = $resolvePersonRef($childName);
                    if ($ref === null) {
                        continue;
                    }
                    $declareLink($pe->id, $pe->canonical_name, 'parent_of', $ref['id'], $ref['label']);
                }

                foreach ($extractNames($bio['siblings_and_relatives'] ?? null) as $relName) {
                    $ref = $resolvePersonRef($relName);
                    if ($ref === null) {
                        continue;
                    }
                    if ($pe->id <= $ref['id']) {
                        $declareLink($pe->id, $pe->canonical_name, 'relative_of', $ref['id'], $ref['label']);
                    } else {
                        $declareLink($ref['id'], $ref['label'], 'relative_of', $pe->id, $pe->canonical_name);
                    }
                }
            }

            // People <-> tags/interests context links (NO day-level person <-> person co-occurrence edges).
            $entries = JournalEntry::query()
                ->where('journal_id', $journal->id)
                ->whereHas('people')
                ->with(['people', 'tags', 'richTextNotes', 'moduleWork', 'modulePhysicalActivity', 'moduleHobbies', 'moduleTravel', 'lifeEvents'])
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->orderByDesc('day')
                ->limit(2000)
                ->get();

            /** @var array<string, array{p_id: int, p_name: string, t_id: int, t_name: string, weight: float, first: string, last: string, occurrences: array<int, array<string, mixed>>}> $personTagMap */
            $personTagMap = [];

            /** @var array<int, int> $tagTotalCount */
            $tagTotalCount = [];
            /** @var array<int, int> $personTotalEntries */
            $personTotalEntries = [];
            $totalTaggedEntries = 0;

            foreach ($entries as $entry) {
                if ($entry->tags->isNotEmpty()) {
                    $totalTaggedEntries++;
                    foreach ($entry->tags as $tg) {
                        $tagTotalCount[$tg->id] = ($tagTotalCount[$tg->id] ?? 0) + 1;
                    }
                }
                $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
                $plainNote = $entry->richTextNotes !== null
                    ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                    : '';
                $headline = $headlineService->extractEntryHeadline($entry, $plainNote, $ownerSelfNames);
                $excerpt = $headlineService->extractCleanExcerpt($plainNote, 200);
                $sourceType = $entry->lifeEvents->isNotEmpty() ? 'life_event' : 'journal_entry';
                $entryOccurrence = [
                    'date' => $dateStr,
                    'title' => $headline,
                    'excerpt' => $excerpt,
                    'source_type' => $sourceType,
                ];

                $people = $entry->people
                    ->filter(static fn(JournalPerson $p): bool => !in_array($p->normalized_name, $ownerSelfNames, true) && !ContactNoiseFilter::isNonHumanContact($p->name))
                    ->values()
                    ->all();
                $count = count($people);
                for ($i = 0; $i < $count; $i++) {
                    $personTotalEntries[$people[$i]->id] = ($personTotalEntries[$people[$i]->id] ?? 0) + 1;
                    foreach ($entry->tags as $tag) {
                        $tk = $people[$i]->id . ':' . $tag->id;
                        if (!isset($personTagMap[$tk])) {
                            $personTagMap[$tk] = [
                                'p_id' => $people[$i]->id,
                                'p_name' => $people[$i]->name,
                                't_id' => $tag->id,
                                't_name' => $tag->name,
                                'weight' => 0.0,
                                'first' => $dateStr,
                                'last' => $dateStr,
                                'occurrences' => [],
                            ];
                        }
                        $personTagMap[$tk]['weight'] += 1.0;
                        if (count($personTagMap[$tk]['occurrences']) < 15) {
                            $personTagMap[$tk]['occurrences'][] = $entryOccurrence;
                        }
                        if ($dateStr < $personTagMap[$tk]['first']) {
                            $personTagMap[$tk]['first'] = $dateStr;
                        }
                        if ($dateStr > $personTagMap[$tk]['last']) {
                            $personTagMap[$tk]['last'] = $dateStr;
                        }
                    }
                }
            }

            arsort($personTagMap);
            $ctxAdded = 0;
            foreach ($personTagMap as $pt) {
                if ($ctxAdded >= 80) {
                    break;
                }
                if ($pt['weight'] < 3.0) {
                    continue;
                }
                $pRate = $pt['weight'] / max(1, $personTotalEntries[$pt['p_id']] ?? 1);
                $gRate = ($tagTotalCount[$pt['t_id']] ?? 1) / max(1, $totalTaggedEntries);
                $lift = $gRate > 0.0 ? ($pRate / $gRate) : 1.0;
                if ($lift < 1.4 && $totalTaggedEntries >= 20) {
                    continue;
                }
                $this->upsertAutoEdge(
                    journalId: $journal->id,
                    sourceType: 'person',
                    sourceId: $pt['p_id'],
                    sourceLabel: $pt['p_name'],
                    relation: 'associated_with_context',
                    targetType: 'interest',
                    targetId: $pt['t_id'],
                    targetLabel: '#' . $pt['t_name'],
                    weight: $pt['weight'],
                    validFrom: Carbon::parse($pt['first']),
                    validUntil: Carbon::parse($pt['last']),
                    confidence: 0.85,
                    metadata: [
                        'total_occurrences' => (int) $pt['weight'],
                        'lift' => round($lift, 2),
                        'occurrences' => $pt['occurrences'],
                    ],
                );
                $upserted++;
                $ctxAdded++;
            }

            foreach (Goal::query()->where('journal_id', $journal->id)->get() as $goal) {
                $this->upsertAutoEdge(
                    journalId: $journal->id,
                    sourceType: 'goal',
                    sourceId: $goal->id,
                    sourceLabel: $goal->title,
                    relation: 'belongs_to_domain',
                    targetType: 'domain',
                    targetId: crc32($goal->category),
                    targetLabel: ucfirst(str_replace('_', ' ', $goal->category)),
                    validFrom: $goal->start_date,
                    validUntil: $goal->completed_at,
                    confidence: 1.0,
                );
                $upserted++;
            }

            foreach (Decision::query()->where('journal_id', $journal->id)->get() as $dec) {
                if ($dec->related_project !== null && $dec->related_project !== '') {
                    $this->upsertAutoEdge(
                        journalId: $journal->id,
                        sourceType: 'decision',
                        sourceId: $dec->id,
                        sourceLabel: $dec->title,
                        relation: 'influenced_project',
                        targetType: 'project',
                        targetId: crc32($dec->related_project),
                        targetLabel: $dec->related_project,
                        validFrom: $dec->decided_at,
                        confidence: 0.95,
                    );
                    $upserted++;
                }
                foreach ((array) ($dec->related_people ?? []) as $pName) {
                    if (is_string($pName) && $pName !== '') {
                        $this->upsertAutoEdge(
                            journalId: $journal->id,
                            sourceType: 'decision',
                            sourceId: $dec->id,
                            sourceLabel: $dec->title,
                            relation: 'involved_person',
                            targetType: 'person',
                            targetId: crc32($pName),
                            targetLabel: $pName,
                            validFrom: $dec->decided_at,
                            confidence: 0.9,
                        );
                        $upserted++;
                    }
                }
            }

            foreach (MediaItem::query()->where('journal_id', $journal->id)->limit(200)->get() as $media) {
                foreach ((array) ($media->interests ?? []) as $interest) {
                    if (is_string($interest) && $interest !== '') {
                        $this->upsertAutoEdge(
                            journalId: $journal->id,
                            sourceType: 'media',
                            sourceId: $media->id,
                            sourceLabel: $media->title,
                            relation: 'reflects_interest',
                            targetType: 'interest',
                            targetId: crc32($interest),
                            targetLabel: $interest,
                            validFrom: $media->consumed_at,
                            confidence: 0.9,
                        );
                        $upserted++;
                    }
                }
            }

            foreach (JournalAttachment::query()->where('journal_id', $journal->id)->whereNotNull('life_event_id')->with('lifeEvent')->limit(200)->get() as $att) {
                if ($att->lifeEvent !== null) {
                    $this->upsertAutoEdge(
                        journalId: $journal->id,
                        sourceType: 'document',
                        sourceId: $att->id,
                        sourceLabel: $att->original_filename,
                        relation: 'documents_event',
                        targetType: 'event',
                        targetId: $att->lifeEvent->id,
                        targetLabel: $att->lifeEvent->name,
                        validFrom: $att->taken_at,
                        confidence: 1.0,
                    );
                    $upserted++;
                }
            }
        });

        return [
            'edges_upserted' => $upserted,
            'total_edges' => KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->count(),
        ];
    }

    /**
     * Build a visualizable, filterable Knowledge Graph snapshot with deterministic 2D SVG coordinates.
     *
     * @return array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>, stats: array<string, mixed>}
     */
    public function getGraphSnapshot(
        Journal $journal,
        ?string $nodeType = null,
        ?string $asOfDate = null,
        ?string $search = null,
        int $limit = 140,
        ?string $relationType = null,
    ): array {
        if (KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->count() === 0) {
            $this->syncGraphFromJournal($journal);
        }

        $query = KnowledgeGraphEdge::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('weight')
            ->orderByDesc('id');

        if ($nodeType !== null && $nodeType !== '' && $nodeType !== 'all') {
            $query->where(static function ($q) use ($nodeType): void {
                $q->where('source_node_type', $nodeType)->orWhere('target_node_type', $nodeType);
            });
        }

        if ($relationType !== null && $relationType !== '' && $relationType !== 'all') {
            $query->where('relation_type', $relationType);
        }

        if ($asOfDate !== null && $asOfDate !== '') {
            $query->where(static function ($q) use ($asOfDate): void {
                $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $asOfDate);
            })->where(static function ($q) use ($asOfDate): void {
                $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $asOfDate);
            });
        }

        if ($search !== null && mb_trim($search) !== '') {
            $term = '%' . mb_trim($search) . '%';
            $query->where(static function ($q) use ($term): void {
                $q->where('source_label', 'like', $term)
                    ->orWhere('target_label', 'like', $term)
                    ->orWhere('relation_type', 'like', $term);
            });
        }

        $edgesRaw = $query->with('sourceRecord')->limit(max(10, min(400, $limit)))->get();
        $hydratedProvenance = $this->hydrateEdgeProvenance($journal, $edgesRaw);

        $personIdsMap = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->pluck('id', 'normalized_name')
            ->all();

        /** @var array<string, array<string, mixed>> $nodesMap */
        $nodesMap = [];
        $edgesOut = [];

        foreach ($edgesRaw as $e) {
            $sKey = $e->source_node_type . ':' . $e->source_node_id;
            $tKey = $e->target_node_type . ':' . $e->target_node_id;

            if (!isset($nodesMap[$sKey])) {
                $sNorm = JournalPerson::normalizeName($e->source_label);
                $nodesMap[$sKey] = [
                    'key' => $sKey,
                    'type' => $e->source_node_type,
                    'id' => $e->source_node_id,
                    'person_id' => $e->source_node_type === 'person' ? ($personIdsMap[$sNorm] ?? null) : null,
                    'label' => $e->source_label,
                    'degree' => 0,
                    'weight_sum' => 0.0,
                ];
            }
            if (!isset($nodesMap[$tKey])) {
                $tNorm = JournalPerson::normalizeName($e->target_label);
                $nodesMap[$tKey] = [
                    'key' => $tKey,
                    'type' => $e->target_node_type,
                    'id' => $e->target_node_id,
                    'person_id' => $e->target_node_type === 'person' ? ($personIdsMap[$tNorm] ?? null) : null,
                    'label' => $e->target_label,
                    'degree' => 0,
                    'weight_sum' => 0.0,
                ];
            }

            $nodesMap[$sKey]['degree']++;
            $nodesMap[$sKey]['weight_sum'] += $e->weight;
            $nodesMap[$tKey]['degree']++;
            $nodesMap[$tKey]['weight_sum'] += $e->weight;

            $prov = $hydratedProvenance[$e->id] ?? ['occurrences' => [], 'provenance_sources' => [], 'total_occurrences' => (int) round($e->weight)];

            $edgesOut[] = [
                'id' => $e->id,
                'source' => $sKey,
                'target' => $tKey,
                'source_label' => $e->source_label,
                'target_label' => $e->target_label,
                'relation_type' => $e->relation_type,
                'weight' => $e->weight,
                'inference_level' => $e->inference_level,
                'verification_status' => $e->verification_status,
                'is_confirmed' => $e->verification_status === 'verified',
                'confidence' => $e->confidence,
                'valid_from' => $e->valid_from?->toDateString(),
                'valid_until' => $e->valid_until?->toDateString(),
                'total_occurrences' => $prov['total_occurrences'],
                'occurrences' => $prov['occurrences'],
                'provenance_sources' => $prov['provenance_sources'],
            ];
        }

        // Compute deterministic concentric layout coordinates (SVG 900 x 560)
        $isStrictNodeFilter = ($nodeType !== null && $nodeType !== '' && $nodeType !== 'all');
        $nodesList = array_values($isStrictNodeFilter
            ? array_filter($nodesMap, static fn(array $n): bool => $n['type'] === $nodeType)
            : $nodesMap);
        usort($nodesList, static fn(array $a, array $b): int => $b['degree'] <=> $a['degree']);
        $totalNodes = count($nodesList);
        $cx = 450.0;
        $cy = 280.0;

        foreach ($nodesList as $idx => &$node) {
            if ($idx === 0 && $totalNodes > 1) {
                $node['x'] = $cx;
                $node['y'] = $cy;
            } elseif ($idx <= 10) {
                $ringCount = min(10, $totalNodes - 1);
                $angle = (2.0 * M_PI * ($idx - 1)) / max(1, $ringCount);
                $node['x'] = round($cx + 145.0 * cos($angle), 1);
                $node['y'] = round($cy + 125.0 * sin($angle), 1);
            } else {
                $outerCount = max(1, $totalNodes - 11);
                $angle = (2.0 * M_PI * ($idx - 11)) / $outerCount;
                $radiusX = 280.0 + (($idx % 3) * 35.0);
                $radiusY = 205.0 + (($idx % 2) * 25.0);
                $node['x'] = round($cx + $radiusX * cos($angle), 1);
                $node['y'] = round($cy + $radiusY * sin($angle), 1);
            }
        }
        unset($node);

        $coordLookup = [];
        foreach ($nodesList as $n) {
            $coordLookup[$n['key']] = ['x' => $n['x'], 'y' => $n['y']];
        }
        $drawnEdgesCount = 0;
        foreach ($edgesOut as &$edge) {
            $hasSrc = isset($coordLookup[$edge['source']]);
            $hasTgt = isset($coordLookup[$edge['target']]);
            $edge['x1'] = $hasSrc ? $coordLookup[$edge['source']]['x'] : $cx;
            $edge['y1'] = $hasSrc ? $coordLookup[$edge['source']]['y'] : $cy;
            $edge['x2'] = $hasTgt ? $coordLookup[$edge['target']]['x'] : $cx;
            $edge['y2'] = $hasTgt ? $coordLookup[$edge['target']]['y'] : $cy;
            if ($hasSrc && $hasTgt) {
                $drawnEdgesCount++;
            }
        }
        unset($edge);

        $typeBreakdown = [];
        foreach ($nodesList as $n) {
            $typeBreakdown[$n['type']] = ($typeBreakdown[$n['type']] ?? 0) + 1;
        }
        arsort($typeBreakdown);

        $relationBreakdown = [];
        foreach ($edgesOut as $ed) {
            $rt = (string) $ed['relation_type'];
            $relationBreakdown[$rt] = ($relationBreakdown[$rt] ?? 0) + 1;
        }
        arsort($relationBreakdown);

        $topHubs = array_slice(array_map(static fn(array $n): array => [
            'key' => $n['key'],
            'type' => $n['type'],
            'label' => $n['label'],
            'degree' => $n['degree'],
            'person_id' => $n['person_id'] ?? null,
        ], $nodesList), 0, 10);

        return [
            'nodes' => $nodesList,
            'edges' => $edgesOut,
            'stats' => [
                'nodes_count' => $totalNodes,
                'edges_count' => count($edgesOut),
                'drawn_edges_count' => $drawnEdgesCount,
                'confirmed_edges' => count(array_filter($edgesOut, static fn(array $e): bool => $e['is_confirmed'])),
                'node_types' => $typeBreakdown,
                'relation_types' => $relationBreakdown,
                'top_hubs' => $topHubs,
            ],
        ];
    }

    /**
     * Multi-hop BFS traversal from a starting node.
     *
     * @return array{visited_nodes: array<int, string>, paths: array<int, array<string, mixed>>}
     */
    public function traverse(Journal $journal, string $startNodeKey, int $maxDepth = 2): array
    {
        $maxDepth = max(1, min(4, $maxDepth));
        $visited = [$startNodeKey => 0];
        $frontier = [$startNodeKey];
        $paths = [];

        for ($depth = 1; $depth <= $maxDepth; $depth++) {
            if ($frontier === []) {
                break;
            }
            $nextFrontier = [];
            foreach ($frontier as $nodeKey) {
                $parts = explode(':', $nodeKey, 2);
                if (count($parts) !== 2) {
                    continue;
                }
                [$type, $idStr] = $parts;
                $id = (int) $idStr;

                $neighbors = KnowledgeGraphEdge::query()
                    ->where('journal_id', $journal->id)
                    ->where(static function ($q) use ($type, $id): void {
                        $q->where(static function ($sq) use ($type, $id): void {
                            $sq->where('source_node_type', $type)->where('source_node_id', $id);
                        })->orWhere(static function ($tq) use ($type, $id): void {
                            $tq->where('target_node_type', $type)->where('target_node_id', $id);
                        });
                    })
                    ->limit(30)
                    ->get();

                foreach ($neighbors as $edge) {
                    $sKey = $edge->source_node_type . ':' . $edge->source_node_id;
                    $tKey = $edge->target_node_type . ':' . $edge->target_node_id;
                    $other = $sKey === $nodeKey ? $tKey : $sKey;
                    $paths[] = [
                        'depth' => $depth,
                        'from' => $sKey,
                        'from_label' => $edge->source_label,
                        'relation' => $edge->relation_type,
                        'to' => $tKey,
                        'to_label' => $edge->target_label,
                        'verification_status' => $edge->verification_status,
                    ];
                    if (!isset($visited[$other])) {
                        $visited[$other] = $depth;
                        $nextFrontier[] = $other;
                    }
                }
            }
            $frontier = $nextFrontier;
        }

        return [
            'visited_nodes' => array_keys($visited),
            'paths' => $paths,
        ];
    }

    /**
     * Executive Mission #11: Identify people, places, and circumstances/activities that have
     * a measurable positive or negative association with personal wellbeing compared to baseline.
     *
     * @return array{
     *   baseline: array{mood: float|null, energy: float|null, sample_size: int},
     *   encourage: array<int, array<string, mixed>>,
     *   eliminate_or_review: array<int, array<string, mixed>>,
     *   people_impacts: array<int, array<string, mixed>>,
     *   place_and_context_impacts: array<int, array<string, mixed>>
     * }
     */
    public function analyzeLifeImpacts(Journal $journal, int $minSamples = 3): array
    {
        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'moduleMood',
                'moduleEnergy',
                'moduleWork',
                'modulePhysicalActivity',
                'moduleHobbies',
                'moduleSubstancesHabits',
                'moduleSocialDensity',
                'people',
                'tags',
                'lifeEvents.entities',
            ])
            ->get();

        $allMoods = [];
        $allEnergies = [];

        /** @var array<string, array{kind: string, label: string, moods: array<int, float>, energies: array<int, float>, dates: array<int, string>}> $buckets */
        $buckets = [];

        $pushBucket = static function (string $key, string $kind, string $label, ?float $m, ?float $e, string $date) use (&$buckets): void {
            if ($m === null && $e === null) {
                return;
            }
            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'kind' => $kind,
                    'label' => $label,
                    'moods' => [],
                    'energies' => [],
                    'dates' => [],
                ];
            }
            if ($m !== null) {
                $buckets[$key]['moods'][] = $m;
            }
            if ($e !== null) {
                $buckets[$key]['energies'][] = $e;
            }
            if (count($buckets[$key]['dates']) < 6) {
                $buckets[$key]['dates'][] = $date;
            }
        };

        foreach ($entries as $entry) {
            $moodStr = $entry->moduleMood?->mood;
            $energyStr = $entry->moduleEnergy?->energy;
            $m = ($moodStr !== null && isset(self::MOOD_SCORES[$moodStr])) ? self::MOOD_SCORES[$moodStr] : null;
            $e = ($energyStr !== null && isset(self::ENERGY_SCORES[$energyStr])) ? self::ENERGY_SCORES[$energyStr] : null;
            if ($m !== null) {
                $allMoods[] = $m;
            }
            if ($e !== null) {
                $allEnergies[] = $e;
            }
            if ($m === null && $e === null) {
                continue;
            }

            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);

            foreach ($entry->people as $person) {
                $pushBucket('person:' . $person->name, 'person', $person->name, $m, $e, $dateStr);
            }
            foreach ($entry->tags as $tag) {
                $pushBucket('tag:' . $tag->name, 'circumstance', '#' . $tag->name, $m, $e, $dateStr);
            }
            foreach ($entry->lifeEvents as $ev) {
                foreach ($ev->entities as $ent) {
                    if ($ent->entity_type->value === 'location') {
                        $pushBucket('place:' . $ent->canonical_name, 'place', $ent->canonical_name, $m, $e, $dateStr);
                    }
                }
            }

            if ($entry->modulePhysicalActivity?->has_done_physical_activity === 'yes') {
                $pushBucket('circumstance:workout', 'circumstance', 'Physical workout day', $m, $e, $dateStr);
            }
            if ($entry->moduleWork?->work_load === 'heavy') {
                $pushBucket('circumstance:heavy_workload', 'circumstance', 'Heavy work load', $m, $e, $dateStr);
            }
            if ($entry->moduleWork?->work_procrastinated === 'yes') {
                $pushBucket('circumstance:procrastination', 'circumstance', 'Work procrastination', $m, $e, $dateStr);
            }
            if ($entry->moduleHobbies?->did_hobbies === 'yes') {
                $pushBucket('circumstance:hobbies', 'circumstance', 'Active hobby session', $m, $e, $dateStr);
            }
            if (in_array($entry->moduleSubstancesHabits?->alcohol, ['moderate', 'heavy'], true)) {
                $pushBucket('circumstance:moderate_heavy_alcohol', 'circumstance', 'Moderate/heavy alcohol intake', $m, $e, $dateStr);
            }
            if ($entry->moduleSocialDensity?->social_density === 'too much') {
                $pushBucket('circumstance:social_overload', 'circumstance', 'Social overload ("too much")', $m, $e, $dateStr);
            }
        }

        $baseMood = $allMoods !== [] ? round(array_sum($allMoods) / count($allMoods), 2) : null;
        $baseEnergy = $allEnergies !== [] ? round(array_sum($allEnergies) / count($allEnergies), 2) : null;

        $scored = [];
        foreach ($buckets as $b) {
            $n = max(count($b['moods']), count($b['energies']));
            if ($n < $minSamples) {
                continue;
            }
            $avgM = $b['moods'] !== [] ? round(array_sum($b['moods']) / count($b['moods']), 2) : null;
            $avgE = $b['energies'] !== [] ? round(array_sum($b['energies']) / count($b['energies']), 2) : null;
            $mDelta = ($avgM !== null && $baseMood !== null) ? round($avgM - $baseMood, 2) : 0.0;
            $eDelta = ($avgE !== null && $baseEnergy !== null) ? round($avgE - $baseEnergy, 2) : 0.0;
            $composite = round(($mDelta * 0.6) + ($eDelta * 0.4), 2);

            $recommendation = match (true) {
                $composite >= 0.25 => 'encourage',
                $composite <= -0.25 => 'review_or_eliminate',
                default => 'neutral',
            };

            $scored[] = [
                'kind' => $b['kind'],
                'label' => $b['label'],
                'sample_size' => $n,
                'avg_mood' => $avgM,
                'avg_energy' => $avgE,
                'mood_delta' => $mDelta,
                'energy_delta' => $eDelta,
                'composite_impact' => $composite,
                'recommendation' => $recommendation,
                'supporting_dates' => $b['dates'],
            ];
        }

        usort($scored, static fn(array $a, array $b): int => $b['composite_impact'] <=> $a['composite_impact']);

        $encourage = array_values(array_filter($scored, static fn(array $x): bool => $x['recommendation'] === 'encourage'));
        $eliminate = array_values(array_filter($scored, static fn(array $x): bool => $x['recommendation'] === 'review_or_eliminate'));
        usort($eliminate, static fn(array $a, array $b): int => $a['composite_impact'] <=> $b['composite_impact']);

        return [
            'baseline' => [
                'mood' => $baseMood,
                'energy' => $baseEnergy,
                'sample_size' => max(count($allMoods), count($allEnergies)),
            ],
            'encourage' => array_slice($encourage, 0, 12),
            'eliminate_or_review' => array_slice($eliminate, 0, 12),
            'people_impacts' => array_values(array_filter($scored, static fn(array $x): bool => $x['kind'] === 'person')),
            'place_and_context_impacts' => array_values(array_filter($scored, static fn(array $x): bool => $x['kind'] !== 'person')),
        ];
    }

    /**
     * Resolve concrete shared experiences, diary excerpts, and source provenance for graph edges.
     * Uses persisted metadata['occurrences'] when available and dynamically hydrates fallback records
     * for older edges created before provenance caching.
     *
     * @param  Collection<int, KnowledgeGraphEdge>  $edges
     * @return array<int, array{total_occurrences: int, occurrences: array<int, array<string, mixed>>, provenance_sources: array<int, string>}>
     */
    private function hydrateEdgeProvenance(Journal $journal, Collection $edges): array
    {
        $headlineService = new TimelineHeadlineService();
        $ownerSelfNames = $headlineService->ownerSelfNames($journal);
        $out = [];

        $missingTagEdges = [];
        $missingEventIds = [];
        $missingDecisionIds = [];

        foreach ($edges as $edge) {
            $meta = is_array($edge->metadata) ? $edge->metadata : [];
            $stored = is_array($meta['occurrences'] ?? null) ? $meta['occurrences'] : [];
            if ($stored !== []) {
                $formatted = [];
                $sources = [];
                foreach (array_slice($stored, 0, 15) as $occ) {
                    if (!is_array($occ) || !is_string($occ['date'] ?? null)) {
                        continue;
                    }
                    $dateStr = $occ['date'];
                    $parts = explode('-', $dateStr);
                    $url = count($parts) === 3 ? route('journal.entry.show', [
                        'slug' => $journal->slug,
                        'year' => (int) $parts[0],
                        'month' => (int) $parts[1],
                        'day' => (int) $parts[2],
                    ]) : null;
                    $srcType = (string) ($occ['source_type'] ?? 'journal_entry');
                    $srcLabel = $this->humanizeSourceLabel($srcType);
                    $sources[$srcLabel] = true;
                    $formatted[] = [
                        'date' => $dateStr,
                        'title' => (string) ($occ['title'] ?? $dateStr),
                        'excerpt' => is_string($occ['excerpt'] ?? null) ? $occ['excerpt'] : null,
                        'source_label' => $srcLabel,
                        'url' => $url,
                    ];
                }
                $out[$edge->id] = [
                    'total_occurrences' => (int) ($meta['total_occurrences'] ?? count($formatted)),
                    'occurrences' => $formatted,
                    'provenance_sources' => array_keys($sources),
                ];

                continue;
            }

            if ($edge->relation_type === 'associated_with_context') {
                $missingTagEdges[] = $edge;
            } elseif ($edge->target_node_type === 'event') {
                $missingEventIds[] = $edge->target_node_id;
            } elseif ($edge->source_node_type === 'event') {
                $missingEventIds[] = $edge->source_node_id;
            } elseif ($edge->source_node_type === 'decision') {
                $missingDecisionIds[] = $edge->source_node_id;
            }
        }

        if ($missingTagEdges !== []) {
            $entries = JournalEntry::query()
                ->where('journal_id', $journal->id)
                ->whereHas('people')
                ->with(['people', 'tags', 'richTextNotes', 'moduleWork', 'modulePhysicalActivity', 'moduleHobbies', 'moduleTravel', 'lifeEvents'])
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->orderByDesc('day')
                ->limit(1500)
                ->get();

            foreach ($missingTagEdges as $edge) {
                $pId = $edge->source_node_id;
                $tId = $edge->target_node_id;
                $occs = [];
                $sources = [];
                $total = 0;
                foreach ($entries as $entry) {
                    if (!$entry->people->contains('id', $pId) || !$entry->tags->contains('id', $tId)) {
                        continue;
                    }
                    $total++;
                    if (count($occs) < 12) {
                        $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
                        $plain = $entry->richTextNotes !== null
                            ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                            : '';
                        $srcLabel = $this->humanizeSourceLabel('journal_entry');
                        $sources[$srcLabel] = true;
                        $occs[] = [
                            'date' => $dateStr,
                            'title' => $headlineService->extractEntryHeadline($entry, $plain, $ownerSelfNames),
                            'excerpt' => $headlineService->extractCleanExcerpt($plain, 190),
                            'source_label' => $srcLabel,
                            'url' => route('journal.entry.show', ['slug' => $journal->slug, 'year' => $entry->year, 'month' => $entry->month, 'day' => $entry->day]),
                        ];
                    }
                }
                $out[$edge->id] = [
                    'total_occurrences' => max($total, (int) round($edge->weight)),
                    'occurrences' => $occs,
                    'provenance_sources' => $sources !== [] ? array_keys($sources) : ['Diario'],
                ];
            }
        }

        $eventsById = $missingEventIds !== []
            ? LifeEvent::query()->where('journal_id', $journal->id)->whereIn('id', array_unique($missingEventIds))->with('eventSources.sourceRecord')->get()->keyBy('id')
            : collect();

        $decisionsById = $missingDecisionIds !== []
            ? Decision::query()->where('journal_id', $journal->id)->whereIn('id', array_unique($missingDecisionIds))->get()->keyBy('id')
            : collect();

        foreach ($edges as $edge) {
            if (isset($out[$edge->id])) {
                continue;
            }
            $evId = $edge->target_node_type === 'event' ? $edge->target_node_id : ($edge->source_node_type === 'event' ? $edge->source_node_id : null);
            if ($evId !== null && isset($eventsById[$evId])) {
                /** @var LifeEvent $ev */
                $ev = $eventsById[$evId];
                $dateStr = $ev->event_date?->format('Y-m-d') ?? $ev->started_at?->format('Y-m-d');
                $parts = $dateStr !== null ? explode('-', $dateStr) : [];
                $firstEvSrc = $ev->eventSources->first();
                $srcType = $firstEvSrc !== null ? $firstEvSrc->sourceRecord->source_type : ($ev->extraction_method ?: 'life_event');
                $srcLabel = $this->humanizeSourceLabel($srcType);
                $out[$edge->id] = [
                    'total_occurrences' => 1,
                    'occurrences' => [[
                        'date' => $dateStr ?? '',
                        'title' => $ev->name,
                        'excerpt' => $ev->description !== null && mb_trim($ev->description) !== '' ? mb_substr(mb_trim($ev->description), 0, 220) : null,
                        'source_label' => $srcLabel,
                        'url' => count($parts) === 3 ? route('journal.entry.show', ['slug' => $journal->slug, 'year' => (int) $parts[0], 'month' => (int) $parts[1], 'day' => (int) $parts[2]]) : null,
                    ]],
                    'provenance_sources' => [$srcLabel],
                ];

                continue;
            }
            if ($edge->source_node_type === 'decision' && isset($decisionsById[$edge->source_node_id])) {
                /** @var Decision $dec */
                $dec = $decisionsById[$edge->source_node_id];
                $out[$edge->id] = [
                    'total_occurrences' => 1,
                    'occurrences' => [[
                        'date' => $dec->decided_at->format('Y-m-d'),
                        'title' => $dec->title,
                        'excerpt' => $dec->context !== null ? mb_substr($dec->context, 0, 200) : null,
                        'source_label' => 'Decisione',
                        'url' => route('journal.decisions.index', ['slug' => $journal->slug]),
                    ]],
                    'provenance_sources' => ['Decisione'],
                ];

                continue;
            }
            $fallbackLabel = $edge->sourceRecord !== null ? $this->humanizeSourceLabel($edge->sourceRecord->source_type) : ($edge->verification_status === 'verified' ? 'Confermato manualmente' : 'Diario');
            $out[$edge->id] = [
                'total_occurrences' => (int) round($edge->weight),
                'occurrences' => [],
                'provenance_sources' => [$fallbackLabel],
            ];
        }

        return $out;
    }

    private function humanizeSourceLabel(string $sourceType): string
    {
        return match (mb_strtolower($sourceType)) {
            'journal_entry', 'manual' => 'Diario',
            'life_event' => 'Life Event',
            'people_dossier' => 'Dossier Persone',
            'daily_life_synthesizer', 'mobile_agent' => 'Android Agent',
            'llm_api' => 'LLM Archive Import',
            'whatsapp', 'whatsapp_communications' => 'WhatsApp',
            'sms', 'sms_messages' => 'SMS',
            'call_logs', 'phone' => 'Chiamate',
            'calendar', 'calendar_events' => 'Calendario',
            default => ucfirst(str_replace('_', ' ', $sourceType)),
        };
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function upsertAutoEdge(
        int $journalId,
        string $sourceType,
        int $sourceId,
        string $sourceLabel,
        string $relation,
        string $targetType,
        int $targetId,
        string $targetLabel,
        float $weight = 1.0,
        ?Carbon $validFrom = null,
        ?Carbon $validUntil = null,
        float $confidence = 0.85,
        ?int $sourceRecordId = null,
        ?array $metadata = null,
    ): void {
        $existing = KnowledgeGraphEdge::query()
            ->where('journal_id', $journalId)
            ->where('source_node_type', $sourceType)
            ->where('source_node_id', $sourceId)
            ->where('relation_type', $relation)
            ->where('target_node_type', $targetType)
            ->where('target_node_id', $targetId)
            ->first();

        if ($existing !== null && $existing->verification_status === 'verified') {
            return;
        }

        if ($existing !== null) {
            $existing->update([
                'source_label' => mb_substr($sourceLabel, 0, 200),
                'target_label' => mb_substr($targetLabel, 0, 200),
                'weight' => $weight,
                'valid_from' => $validFrom ?? $existing->valid_from,
                'valid_until' => $validUntil ?? $existing->valid_until,
                'confidence' => $confidence,
                'source_record_id' => $sourceRecordId ?? $existing->source_record_id,
                'metadata' => $metadata ?? $existing->metadata,
            ]);

            return;
        }

        KnowledgeGraphEdge::query()->create([
            'journal_id' => $journalId,
            'source_node_type' => $sourceType,
            'source_node_id' => $sourceId,
            'source_label' => mb_substr($sourceLabel, 0, 200),
            'relation_type' => $relation,
            'target_node_type' => $targetType,
            'target_node_id' => $targetId,
            'target_label' => mb_substr($targetLabel, 0, 200),
            'weight' => $weight,
            'valid_from' => $validFrom,
            'valid_until' => $validUntil,
            'inference_level' => 'observed',
            'verification_status' => 'unverified',
            'confidence' => $confidence,
            'source_record_id' => $sourceRecordId,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Check whether a person entity is explicitly referenced by name, alias, or family role in an event's text.
     *
     * @param  array<int, string>  $aliases
     */
    private function isPersonReferencedInEvent(
        JournalEntity $entity,
        string $evTextLower,
        array $aliases,
        string $roleLower,
    ): bool {
        if ($evTextLower === '') {
            return false;
        }

        $candidates = array_merge([mb_strtolower(mb_trim($entity->canonical_name))], $aliases);
        $parts = preg_split('/\s+/u', mb_strtolower(mb_trim($entity->canonical_name))) ?: [];
        foreach ($parts as $idx => $tok) {
            $cleanTok = mb_trim($tok, ".,;:()'\"");
            if (($idx === 0 && mb_strlen($cleanTok) >= 4) || ($idx > 0 && mb_strlen($cleanTok) >= 5)) {
                $candidates[] = $cleanTok;
            }
        }

        foreach (array_unique(array_filter($candidates)) as $needle) {
            if (mb_strlen($needle) < 3) {
                continue;
            }
            if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($needle, '/') . '(?![\p{L}\p{N}])/u', $evTextLower) === 1) {
                return true;
            }
        }

        if ($roleLower !== '') {
            $roleKeywords = match (true) {
                str_contains($roleLower, 'madre') || str_contains($roleLower, 'mamma') => ['mamma', 'madre'],
                str_contains($roleLower, 'padre') || str_contains($roleLower, 'papà') || str_contains($roleLower, 'papa') => ['papà', 'papa', 'padre'],
                str_contains($roleLower, 'fratello') => ['fratello'],
                str_contains($roleLower, 'sorella') => ['sorella'],
                str_contains($roleLower, 'nonna') => ['nonna'],
                str_contains($roleLower, 'nonno') => ['nonno'],
                default => [],
            };
            foreach ($roleKeywords as $rk) {
                if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($rk, '/') . '(?![\p{L}\p{N}])/u', $evTextLower) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
