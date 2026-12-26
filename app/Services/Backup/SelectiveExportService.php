<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Models\Decision;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\KnowledgeGraphEdge;
use App\Models\LifeEvent;
use App\Models\RawEvidence;
use App\Services\Intelligence\PeopleIntelligenceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Exports a selective slice of a journal (by person, place, event category, hobby, tag, or date range)
 * as a portable ZIP containing BOTH untouched raw files/verbatim evidence AND processed notes,
 * module data, events, decisions, graph links, and person dossiers.
 */
final class SelectiveExportService
{
    public const string FORMAT = 'journalos-selective-export-v1';

    /** @var array<int, string> */
    public const array SCOPES = [
        'person',
        'place',
        'event_category',
        'hobby',
        'tag',
        'date_range',
    ];

    public function __construct(
        private readonly PeopleIntelligenceService $peopleIntelligence = new PeopleIntelligenceService(),
    ) {}

    /**
     * @param array{
     *   scope: string,
     *   person_id?: int|null,
     *   place_query?: string|null,
     *   event_category?: string|null,
     *   hobby_type?: string|null,
     *   tag_id?: int|null,
     *   from?: string|null,
     *   to?: string|null,
     *   include_raw_files?: bool,
     *   include_processed?: bool,
     * } $filters
     */
    public function exportToZip(Journal $journal, array $filters): string
    {
        $scope = in_array($filters['scope'] ?? '', self::SCOPES, true) ? $filters['scope'] : 'date_range';
        $personId = isset($filters['person_id']) ? (int) $filters['person_id'] : null;
        $placeQuery = isset($filters['place_query']) ? mb_trim((string) $filters['place_query']) : '';
        $eventCategory = isset($filters['event_category']) ? mb_trim((string) $filters['event_category']) : '';
        $hobbyType = isset($filters['hobby_type']) ? mb_trim((string) $filters['hobby_type']) : '';
        $tagId = isset($filters['tag_id']) ? (int) $filters['tag_id'] : null;
        $from = isset($filters['from']) && $filters['from'] !== '' ? (string) $filters['from'] : null;
        $to = isset($filters['to']) && $filters['to'] !== '' ? (string) $filters['to'] : null;
        $includeRaw = (bool) ($filters['include_raw_files'] ?? true);
        $includeProcessed = (bool) ($filters['include_processed'] ?? true);

        $targetPerson = null;
        if ($scope === 'person' && $personId !== null) {
            $targetPerson = JournalPerson::query()
                ->where('journal_id', $journal->id)
                ->findOrFail($personId);
        }

        $targetTag = null;
        if ($scope === 'tag' && $tagId !== null) {
            $targetTag = JournalTag::query()
                ->where('journal_id', $journal->id)
                ->findOrFail($tagId);
        }

        // Eager-load entries with encrypted modules; ALWAYS filter encrypted columns in PHP.
        $entriesQuery = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'richTextNotes',
                'people',
                'tags',
                'moduleMood',
                'moduleEnergy',
                'moduleSleep',
                'moduleWork',
                'modulePhysicalActivity',
                'moduleHobbies',
                'moduleSubstancesHabits',
                'moduleSocialDensity',
            ])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day');

        $allEntries = $entriesQuery->get();

        // Preload events with linked entities for date/person/place/event_type matching
        $allEvents = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->with('entities')
            ->orderBy('event_date')
            ->get();

        $matchedEvents = $allEvents->filter(function (LifeEvent $ev) use ($scope, $targetPerson, $placeQuery, $eventCategory, $targetTag, $from, $to): bool {
            $dateStr = $ev->event_date?->toDateString();
            if (!$this->dateInRange($dateStr, $from, $to)) {
                return false;
            }

            $meta = is_array($ev->metadata) ? $ev->metadata : [];
            $entityNames = $ev->entities->pluck('name')->map(static fn(mixed $n): string => mb_strtolower((string) $n))->all();

            if ($scope === 'person' && $targetPerson !== null) {
                $needle = mb_strtolower($targetPerson->name);
                $peopleList = is_array($meta['people'] ?? null) ? $meta['people'] : [];
                $inMeta = collect($peopleList)->contains(static fn(mixed $p): bool => is_string($p) && str_contains(mb_strtolower($p), $needle));
                $inEntities = collect($entityNames)->contains(static fn(string $n): bool => str_contains($n, $needle));

                return $inMeta
                    || $inEntities
                    || str_contains(mb_strtolower($ev->name), $needle)
                    || str_contains(mb_strtolower((string) $ev->description), $needle);
            }

            if ($scope === 'place' && $placeQuery !== '') {
                $needle = mb_strtolower($placeQuery);
                $metaLoc = is_string($meta['location'] ?? null) ? mb_strtolower($meta['location']) : '';
                $inEntities = collect($entityNames)->contains(static fn(string $n): bool => str_contains($n, $needle));

                return str_contains($metaLoc, $needle)
                    || $inEntities
                    || str_contains(mb_strtolower($ev->name), $needle)
                    || str_contains(mb_strtolower((string) $ev->description), $needle);
            }

            if ($scope === 'event_category' && $eventCategory !== '') {
                return mb_strtolower($ev->event_type) === mb_strtolower($eventCategory);
            }

            if ($scope === 'tag' && $targetTag !== null) {
                $needle = mb_strtolower($targetTag->name);

                return str_contains(mb_strtolower((string) $ev->description), $needle)
                    || str_contains(mb_strtolower($ev->name), $needle);
            }

            return $scope === 'date_range';
        })->values();

        $eventDates = $matchedEvents
            ->map(static fn(LifeEvent $ev): ?string => $ev->event_date?->toDateString())
            ->filter()
            ->unique()
            ->all();

        $matchedEntries = $allEntries->filter(function (JournalEntry $entry) use ($scope, $targetPerson, $placeQuery, $hobbyType, $targetTag, $eventDates, $from, $to): bool {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            if (!$this->dateInRange($dateStr, $from, $to)) {
                return false;
            }

            if ($scope === 'person' && $targetPerson !== null) {
                $hasPivot = $entry->people->contains('id', $targetPerson->id);
                $notesText = $entry->notes !== null ? (string) $entry->notes : '';
                $inNotes = $notesText !== '' && str_contains(mb_strtolower($notesText), mb_strtolower($targetPerson->name));

                return $hasPivot || $inNotes || in_array($dateStr, $eventDates, true);
            }

            if ($scope === 'place' && $placeQuery !== '') {
                $notesText = $entry->notes !== null ? (string) $entry->notes : '';
                $inNotes = $notesText !== '' && str_contains(mb_strtolower($notesText), mb_strtolower($placeQuery));

                return $inNotes || in_array($dateStr, $eventDates, true);
            }

            if ($scope === 'event_category') {
                return in_array($dateStr, $eventDates, true);
            }

            if ($scope === 'hobby' && $hobbyType !== '') {
                $types = $entry->moduleHobbies?->hobby_types;

                return is_array($types) && in_array($hobbyType, $types, true);
            }

            if ($scope === 'tag' && $targetTag !== null) {
                return $entry->tags->contains('id', $targetTag->id);
            }

            return true;
        })->values();

        $matchedEntryIds = $matchedEntries->pluck('id')->all();
        $matchedDates = $matchedEntries
            ->map(static fn(JournalEntry $e): string => sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day))
            ->unique()
            ->merge($eventDates)
            ->unique()
            ->values()
            ->all();
        $matchedEventIds = $matchedEvents->pluck('id')->all();

        $decisions = Decision::query()
            ->where('journal_id', $journal->id)
            ->orderBy('decided_at')
            ->get()
            ->filter(function (Decision $d) use ($scope, $targetPerson, $placeQuery, $matchedDates, $from, $to): bool {
                $dateStr = $d->decided_at->toDateString();
                if (!$this->dateInRange($dateStr, $from, $to)) {
                    return false;
                }
                if ($scope === 'person' && $targetPerson !== null) {
                    $needle = mb_strtolower($targetPerson->name);

                    return str_contains(mb_strtolower((string) $d->title), $needle)
                        || str_contains(mb_strtolower((string) $d->context), $needle);
                }
                if ($scope === 'place' && $placeQuery !== '') {
                    $needle = mb_strtolower($placeQuery);

                    return str_contains(mb_strtolower((string) $d->title), $needle)
                        || str_contains(mb_strtolower((string) $d->context), $needle);
                }

                return $dateStr !== null && in_array($dateStr, $matchedDates, true);
            })->values();

        $graphEdges = KnowledgeGraphEdge::query()
            ->where('journal_id', $journal->id)
            ->get()
            ->filter(static function (KnowledgeGraphEdge $edge) use ($scope, $targetPerson, $placeQuery, $targetTag): bool {
                $src = mb_strtolower((string) $edge->source_label);
                $tgt = mb_strtolower((string) $edge->target_label);
                if ($scope === 'person' && $targetPerson !== null) {
                    $needle = mb_strtolower($targetPerson->name);

                    return str_contains($src, $needle) || str_contains($tgt, $needle);
                }
                if ($scope === 'place' && $placeQuery !== '') {
                    $needle = mb_strtolower($placeQuery);

                    return str_contains($src, $needle) || str_contains($tgt, $needle);
                }
                if ($scope === 'tag' && $targetTag !== null) {
                    $needle = mb_strtolower($targetTag->name);

                    return str_contains($src, $needle) || str_contains($tgt, $needle);
                }

                return $scope === 'date_range';
            })->values();

        $rawEvidences = RawEvidence::query()
            ->where('journal_id', $journal->id)
            ->orderBy('entry_date')
            ->get()
            ->filter(static function (RawEvidence $rev) use ($targetPerson, $matchedEntryIds, $matchedDates): bool {
                if ($targetPerson !== null && $rev->journal_person_id === $targetPerson->id) {
                    return true;
                }
                if ($rev->journal_entry_id !== null && in_array($rev->journal_entry_id, $matchedEntryIds, true)) {
                    return true;
                }
                $dateStr = $rev->entry_date->toDateString();

                return in_array($dateStr, $matchedDates, true);
            })->values();

        $attachments = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->orderBy('created_at')
            ->get()
            ->filter(static function (JournalAttachment $att) use ($targetPerson, $matchedEntryIds, $matchedEventIds): bool {
                if ($targetPerson !== null && $att->journal_person_id === $targetPerson->id) {
                    return true;
                }
                if ($att->journal_entry_id !== null && in_array($att->journal_entry_id, $matchedEntryIds, true)) {
                    return true;
                }

                return $att->life_event_id !== null && in_array($att->life_event_id, $matchedEventIds, true);
            })->values();

        $tmpPath = tempnam(sys_get_temp_dir(), 'jos_sel_export_');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to allocate temporary file for selective export.');
        }
        $zipPath = $tmpPath . '.zip';
        @unlink($tmpPath);

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create ZIP archive for selective export.');
        }

        $includedRawFiles = [];

        if ($includeProcessed) {
            $entriesPayload = $this->serializeEntries($matchedEntries);
            $zip->addFromString('processed/entries.json', $this->encodeJson($entriesPayload));
            $zip->addFromString('processed/notes_timeline.md', $this->buildNotesMarkdown($journal, $scope, $matchedEntries));
            $zip->addFromString('processed/events.json', $this->encodeJson($matchedEvents->toArray()));
            $zip->addFromString('processed/decisions.json', $this->encodeJson($decisions->toArray()));
            $zip->addFromString('processed/graph_edges.json', $this->encodeJson($graphEdges->toArray()));

            if ($targetPerson !== null) {
                $dossier = $this->peopleIntelligence->getPersonDossier($journal, $targetPerson);
                unset($dossier['raw_attachments'], $dossier['raw_evidences']);
                $zip->addFromString('processed/person_dossier.json', $this->encodeJson($dossier));
            }
        }

        if ($includeRaw) {
            $evIndex = [];
            foreach ($rawEvidences as $rev) {
                $dateStr = $rev->entry_date->format('Y-m-d');
                $entryPath = sprintf('raw/raw_evidence/%d_%s_%s.txt', $rev->id, $dateStr, $rev->source_type);
                $zip->addFromString($entryPath, (string) $rev->raw_excerpt_or_transcript);
                $evIndex[] = [
                    'id' => $rev->id,
                    'entry_date' => $dateStr,
                    'source_type' => $rev->source_type,
                    'source_identifier' => $rev->source_identifier,
                    'journal_person_id' => $rev->journal_person_id,
                    'sha256' => $rev->sha256,
                    'zip_path' => $entryPath,
                ];
            }
            $zip->addFromString('raw/raw_evidence_index.json', $this->encodeJson($evIndex));

            foreach ($attachments as $att) {
                $disk = Storage::disk($att->disk);
                if (!$disk->exists($att->storage_path)) {
                    continue;
                }
                $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $att->original_filename) ?: 'file.bin';
                $zipEntryPath = sprintf('raw/files/%d_%s', $att->id, mb_substr($safeName, -120));
                $bytes = $disk->get($att->storage_path);
                if (is_string($bytes)) {
                    $zip->addFromString($zipEntryPath, $bytes);
                    $includedRawFiles[] = [
                        'id' => $att->id,
                        'original_filename' => $att->original_filename,
                        'mime_type' => $att->mime_type,
                        'is_raw_source' => $att->is_raw_source,
                        'sha256' => $att->sha256,
                        'size_bytes' => $att->size_bytes,
                        'zip_path' => $zipEntryPath,
                    ];
                }
            }
        }

        $manifest = [
            'format' => self::FORMAT,
            'exported_at' => now()->toIso8601String(),
            'journal' => [
                'id' => $journal->id,
                'name' => $journal->name,
                'slug' => $journal->slug,
            ],
            'filters' => [
                'scope' => $scope,
                'person_id' => $personId,
                'person_name' => $targetPerson?->name,
                'place_query' => $placeQuery !== '' ? $placeQuery : null,
                'event_category' => $eventCategory !== '' ? $eventCategory : null,
                'hobby_type' => $hobbyType !== '' ? $hobbyType : null,
                'tag_id' => $tagId,
                'tag_name' => $targetTag?->name,
                'from' => $from,
                'to' => $to,
                'include_raw_files' => $includeRaw,
                'include_processed' => $includeProcessed,
            ],
            'counts' => [
                'entries' => $matchedEntries->count(),
                'events' => $matchedEvents->count(),
                'decisions' => $decisions->count(),
                'graph_edges' => $graphEdges->count(),
                'raw_evidences' => $rawEvidences->count(),
                'attachments_matched' => $attachments->count(),
                'raw_files_bundled' => count($includedRawFiles),
            ],
            'bundled_files' => $includedRawFiles,
        ];

        $zip->addFromString('manifest.json', $this->encodeJson($manifest));
        $zip->close();

        return $zipPath;
    }

    private function dateInRange(?string $date, ?string $from, ?string $to): bool
    {
        if ($date === null) {
            return $from === null && $to === null;
        }
        if ($from !== null && $date < $from) {
            return false;
        }
        if ($to !== null && $date > $to) {
            return false;
        }

        return true;
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function serializeEntries(Collection $entries): array
    {
        return $entries->map(static function (JournalEntry $entry): array {
            return [
                'id' => $entry->id,
                'date' => sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day),
                'notes' => $entry->notes !== null ? (string) $entry->notes : null,
                'people' => $entry->people->pluck('name')->values()->all(),
                'tags' => $entry->tags->pluck('name')->values()->all(),
                'modules' => [
                    'mood' => $entry->moduleMood?->mood,
                    'energy' => $entry->moduleEnergy?->energy,
                    'sleep' => $entry->moduleSleep ? [
                        'bedtime' => $entry->moduleSleep->bedtime,
                        'wake_up_time' => $entry->moduleSleep->wake_up_time,
                        'duration_minutes' => $entry->moduleSleep->sleep_duration_in_minutes,
                        'sleep_quality' => $entry->moduleSleep->sleep_quality,
                    ] : null,
                    'work' => $entry->moduleWork ? [
                        'worked' => $entry->moduleWork->worked,
                        'work_mode' => $entry->moduleWork->work_mode,
                        'work_load' => $entry->moduleWork->work_load,
                        'work_procrastinated' => $entry->moduleWork->work_procrastinated,
                    ] : null,
                    'physical_activity' => $entry->modulePhysicalActivity ? [
                        'has_done_physical_activity' => $entry->modulePhysicalActivity->has_done_physical_activity,
                        'activity_types' => $entry->modulePhysicalActivity->activity_types,
                        'duration_minutes' => $entry->modulePhysicalActivity->duration_minutes,
                    ] : null,
                    'hobbies' => $entry->moduleHobbies ? [
                        'did_hobbies' => $entry->moduleHobbies->did_hobbies,
                        'hobby_types' => $entry->moduleHobbies->hobby_types,
                        'duration_minutes' => $entry->moduleHobbies->duration_minutes,
                        'enjoyment' => $entry->moduleHobbies->enjoyment,
                    ] : null,
                    'social_density' => $entry->moduleSocialDensity?->social_density,
                    'substances_habits' => $entry->moduleSubstancesHabits ? [
                        'alcohol' => $entry->moduleSubstancesHabits->alcohol,
                        'caffeine_cups' => $entry->moduleSubstancesHabits->caffeine_cups,
                    ] : null,
                ],
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     */
    private function buildNotesMarkdown(Journal $journal, string $scope, Collection $entries): string
    {
        $lines = [
            '# ' . $journal->name . ' — Selective Export (' . $scope . ')',
            '',
            'Generated: ' . now()->toIso8601String(),
            'Entries: ' . $entries->count(),
            '',
        ];

        foreach ($entries as $entry) {
            $date = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $lines[] = '## ' . $date;
            if ($entry->moduleMood?->mood !== null) {
                $lines[] = '- **Mood:** ' . $entry->moduleMood->mood;
            }
            if ($entry->people->isNotEmpty()) {
                $lines[] = '- **People:** ' . $entry->people->pluck('name')->implode(', ');
            }
            if ($entry->tags->isNotEmpty()) {
                $lines[] = '- **Tags:** #' . $entry->tags->pluck('name')->implode(' #');
            }
            $lines[] = '';
            $lines[] = trim((string) ($entry->notes ?? '*(No notes)*'));
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function encodeJson(mixed $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
