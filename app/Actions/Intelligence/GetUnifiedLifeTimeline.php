<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Helpers\TextSanitizer;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\LifeEvent;
use App\Models\LifeEventRelation;
use App\Models\LifeEventSource;
use App\Models\OwnerIntelligenceSnapshot;
use App\Models\SourceRecord;
use App\Services\Intelligence\TimelineHeadlineService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Throwable;

final readonly class GetUnifiedLifeTimeline
{
    public const array HORIZONS = ['day', 'week', 'month', 'year', 'all', 'custom'];

    public const array GROUP_MODES = ['day', 'week', 'month'];

    public function __construct(
        private Journal $journal,
        private string $horizon = 'month',
        private ?string $anchorDate = null,
        private ?string $from = null,
        private ?string $to = null,
        private ?string $eventType = null,
        private ?string $module = null,
        private ?string $person = null,
        private ?string $tag = null,
        private ?string $sourceType = null,
        private ?float $minConfidence = null,
        private ?string $inferenceLevel = null,
        private ?string $status = null,
        private ?string $query = null,
        private string $groupBy = 'day',
        private string $sort = 'newest',
        private bool $includeModuleItems = true,
        private int $limit = 200,
        private int $page = 1,
    ) {}

    /**
     * @return array{
     *   horizon: string,
     *   group_by: string,
     *   sort: string,
     *   from: string,
     *   to: string,
     *   anchor_date: string,
     *   prev_anchor: string,
     *   next_anchor: string,
     *   page: int,
     *   per_page: int,
     *   last_page: int,
     *   showing_from: int,
     *   showing_to: int,
     *   available_years: array<int, int>,
     *   total_items: int,
     *   structured_event_count: int,
     *   module_item_count: int,
     *   multi_source_event_count: int,
     *   uncertain_event_count: int,
     *   duplicate_candidate_count: int,
     *   filters: array<string, mixed>,
     *   groups: array<int, array<string, mixed>>,
     *   items: array<int, array<string, mixed>>
     * }
     */
    public function execute(): array
    {
        $horizon = in_array($this->horizon, self::HORIZONS, true) ? $this->horizon : 'month';
        $groupBy = in_array($this->groupBy, self::GROUP_MODES, true) ? $this->groupBy : 'day';
        $sort = $this->sort === 'oldest' ? 'oldest' : 'newest';
        $perPage = max(1, min(500, $this->limit));

        [$rangeStart, $rangeEnd, $anchor, $prevAnchor, $nextAnchor] = $this->resolveWindow($horizon);
        $availableYears = $this->resolveAvailableYears();

        $eventType = $this->cleanFilter($this->eventType);
        $module = $this->cleanFilter($this->module);
        $personNorm = $this->person !== null && mb_trim($this->person) !== ''
            ? JournalPerson::normalizeName($this->person)
            : null;
        $tagNorm = $this->tag !== null && mb_trim($this->tag) !== ''
            ? JournalTag::normalizeName($this->tag)
            : null;
        $sourceType = $this->cleanFilter($this->sourceType);
        $inferenceLevel = $this->cleanFilter($this->inferenceLevel);
        $status = $this->cleanFilter($this->status);
        $searchNeedle = $this->query !== null && mb_trim($this->query) !== ''
            ? mb_strtolower(TextSanitizer::plainText($this->query))
            : null;

        $structuredEvents = LifeEvent::query()
            ->where('journal_id', $this->journal->id)
            ->whereNull('merged_into_event_id')
            ->where(static function ($q) use ($rangeStart, $rangeEnd): void {
                $q->whereBetween('event_date', [$rangeStart->format('Y-m-d'), $rangeEnd->format('Y-m-d')])
                    ->orWhere(static function ($q2) use ($rangeStart, $rangeEnd): void {
                        $q2->whereNull('event_date')
                            ->whereBetween('started_at', [$rangeStart->copy()->startOfDay(), $rangeEnd->copy()->endOfDay()]);
                    });
            })
            ->with([
                'entry.tags',
                'entry.people',
                'eventSources.sourceRecord',
                'entities',
                'attachments',
                'outgoingRelations.targetEvent',
                'incomingRelations.sourceEvent',
            ])
            ->get();

        $headlineService = new TimelineHeadlineService();
        $ownerSelfNames = $headlineService->ownerSelfNames($this->journal);

        $items = [];
        $coveredEntryModules = [];
        $structuredCount = 0;
        $multiSourceCount = 0;
        $uncertainCount = 0;
        $duplicateCandidateCount = 0;

        foreach ($structuredEvents as $event) {
            if ($headlineService->isNoisyAutoEvent($event)) {
                continue;
            }

            $item = $this->formatStructuredEvent($event);

            if ($event->journal_entry_id !== null && is_array($event->related_modules)) {
                foreach ($event->related_modules as $relMod) {
                    if (is_string($relMod)) {
                        $coveredEntryModules[$event->journal_entry_id . ':' . $relMod] = true;
                    }
                }
            }

            if (!$this->matchesFilters(
                $item,
                $eventType,
                $module,
                $personNorm,
                $tagNorm,
                $sourceType,
                $inferenceLevel,
                $status,
                $searchNeedle,
            )) {
                continue;
            }

            $structuredCount++;
            if (count($item['sources']) > 1) {
                $multiSourceCount++;
            }
            if ($item['is_uncertain']) {
                $uncertainCount++;
            }
            if ($item['has_duplicate_candidates']) {
                $duplicateCandidateCount++;
            }

            $items[] = $item;
        }

        $moduleItemCount = 0;
        if ($this->includeModuleItems) {
            $todayInt = (int) now()->format('Ymd');
            $fromInt = (int) $rangeStart->format('Ymd');
            $toInt = $horizon === 'custom' ? (int) $rangeEnd->format('Ymd') : min((int) $rangeEnd->format('Ymd'), $todayInt);

            $entries = JournalEntry::query()
                ->where('journal_id', $this->journal->id)
                ->whereRaw('(year * 10000 + month * 100 + day) BETWEEN ? AND ?', [$fromInt, $toInt])
                ->with([
                    'richTextNotes',
                    'moduleSleep',
                    'moduleWork',
                    'moduleTravel',
                    'modulePhysicalActivity',
                    'moduleHealth',
                    'moduleMeals',
                    'moduleShopping',
                    'moduleHobbies',
                    'moduleSocialEvents',
                    'moduleMood',
                    'moduleEnergy',
                    'moduleReading',
                    'moduleDigitalActivity',
                    'mobileEvidenceItems',
                    'people',
                    'tags',
                    'attachments',
                ])
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->orderByDesc('day')
                ->get();

            foreach ($entries as $entry) {
                foreach ($this->extractModuleItems($entry, $coveredEntryModules, $headlineService, $ownerSelfNames, $module) as $moduleItem) {
                    if (!$this->matchesFilters(
                        $moduleItem,
                        $eventType,
                        $module,
                        $personNorm,
                        $tagNorm,
                        $sourceType,
                        $inferenceLevel,
                        $status,
                        $searchNeedle,
                    )) {
                        continue;
                    }

                    $moduleItemCount++;
                    $items[] = $moduleItem;
                }
            }
        }

        if ($module === null || $module === 'evolution') {
            $evoSnapshots = OwnerIntelligenceSnapshot::query()
                ->where('journal_id', $this->journal->id)
                ->where('snapshot_type', 'evolution_snapshot')
                ->whereNotNull('period_to')
                ->whereDate('period_to', '>=', $rangeStart->format('Y-m-d'))
                ->whereDate('period_to', '<=', $rangeEnd->format('Y-m-d'))
                ->orderByDesc('period_to')
                ->get();

            foreach ($evoSnapshots as $snap) {
                $dStr = $snap->period_to !== null ? Carbon::parse($snap->period_to)->format('Y-m-d') : now()->format('Y-m-d');
                $evoItem = [
                    'uid' => 'evolution:' . $snap->id,
                    'kind' => 'evolution_snapshot',
                    'life_event_id' => null,
                    'journal_entry_id' => null,
                    'date' => $dStr,
                    'time' => null,
                    'sort_key' => $dStr . 'T23:58#0:' . mb_str_pad((string) $snap->id, 10, '0', STR_PAD_LEFT),
                    'event_type' => 'milestone',
                    'title' => (string) __('Evolution Snapshot v:version: :label', [
                        'version' => $snap->version,
                        'label' => $snap->period_label ?? $dStr,
                    ]),
                    'description' => (string) __('Longitudinal snapshot capturing coverage (:cov%) and evolving personal dimensions.', [
                        'cov' => number_format((float) $snap->overall_coverage_pct, 1),
                    ]),
                    'duration_minutes' => null,
                    'temporal_precision' => 'day',
                    'date_uncertainty' => null,
                    'is_uncertain' => false,
                    'status' => 'actual',
                    'inference_level' => 'calculated',
                    'verification_status' => 'verified',
                    'confidence' => 0.9,
                    'modules' => ['evolution'],
                    'people' => [],
                    'places' => [],
                    'projects' => [],
                    'organizations' => [],
                    'activities' => [],
                    'tags' => [],
                    'sources' => [],
                    'source_count' => 0,
                    'relations' => [],
                    'has_duplicate_candidates' => false,
                    'conflict_group_key' => null,
                    'attachments' => [],
                    'entry_url' => route('journal.owner-intelligence.evolution', ['slug' => $this->journal->slug]),
                ];

                if ($this->matchesFilters($evoItem, $eventType, $module, $personNorm, $tagNorm, $sourceType, $inferenceLevel, $status, $searchNeedle)) {
                    $items[] = $evoItem;
                }
            }
        }

        usort($items, static function (array $a, array $b) use ($sort): int {
            $cmp = strcmp((string) $a['sort_key'], (string) $b['sort_key']);

            return $sort === 'oldest' ? $cmp : -$cmp;
        });

        $totalItems = count($items);
        $lastPage = max(1, (int) ceil($totalItems / $perPage));
        $page = max(1, min($lastPage, $this->page));
        $offset = ($page - 1) * $perPage;
        $items = array_slice($items, $offset, $perPage);
        $showingFrom = $totalItems > 0 ? ($offset + 1) : 0;
        $showingTo = $offset + count($items);
        $groups = $this->groupItems($items, $groupBy);

        return [
            'horizon' => $horizon,
            'group_by' => $groupBy,
            'sort' => $sort,
            'from' => $rangeStart->format('Y-m-d'),
            'to' => $rangeEnd->format('Y-m-d'),
            'anchor_date' => $anchor->format('Y-m-d'),
            'prev_anchor' => $prevAnchor->format('Y-m-d'),
            'next_anchor' => $nextAnchor->format('Y-m-d'),
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'showing_from' => $showingFrom,
            'showing_to' => $showingTo,
            'available_years' => $availableYears,
            'total_items' => $totalItems,
            'structured_event_count' => $structuredCount,
            'module_item_count' => $moduleItemCount,
            'multi_source_event_count' => $multiSourceCount,
            'uncertain_event_count' => $uncertainCount,
            'duplicate_candidate_count' => $duplicateCandidateCount,
            'filters' => array_filter([
                'event_type' => $eventType,
                'module' => $module,
                'person' => $this->person !== null && mb_trim($this->person) !== '' ? mb_trim($this->person) : null,
                'tag' => $this->tag !== null && mb_trim($this->tag) !== '' ? mb_trim($this->tag) : null,
                'source_type' => $sourceType,
                'min_confidence' => $this->minConfidence,
                'inference_level' => $inferenceLevel,
                'status' => $status,
                'q' => $searchNeedle,
            ], static fn(mixed $v): bool => $v !== null),
            'groups' => $groups,
            'items' => $items,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function resolveAvailableYears(): array
    {
        $entryYears = JournalEntry::query()
            ->where('journal_id', $this->journal->id)
            ->select('year')
            ->distinct()
            ->pluck('year')
            ->map(static fn(mixed $y): int => (int) $y)
            ->all();

        $eventDates = LifeEvent::query()
            ->where('journal_id', $this->journal->id)
            ->whereNull('merged_into_event_id')
            ->whereNotNull('event_date')
            ->pluck('event_date');

        foreach ($eventDates as $dt) {
            if ($dt instanceof Carbon) {
                $entryYears[] = $dt->year;
            }
        }

        $years = array_values(array_unique($entryYears));
        rsort($years);

        return $years;
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon, 4: Carbon}
     */
    private function resolveWindow(string $horizon): array
    {
        $anchor = $this->parseDate($this->anchorDate) ?? $this->latestJournalDate() ?? Date::now();

        if ($horizon === 'custom') {
            $start = $this->parseDate($this->from) ?? $anchor->copy()->startOfMonth();
            $end = $this->parseDate($this->to) ?? $anchor->copy()->endOfMonth();
            if ($end->lt($start)) {
                [$start, $end] = [$end, $start];
            }
            $spanDays = max(1, (int) $start->diffInDays($end) + 1);

            return [
                $start,
                $end,
                $start,
                $start->copy()->subDays($spanDays),
                $end->copy()->addDay(),
            ];
        }

        if ($horizon === 'all') {
            $bounds = JournalEntry::query()
                ->where('journal_id', $this->journal->id)
                ->selectRaw('MIN(year * 10000 + month * 100 + day) as min_d, MAX(year * 10000 + month * 100 + day) as max_d')
                ->first();

            $eventBounds = LifeEvent::query()
                ->where('journal_id', $this->journal->id)
                ->whereNull('merged_into_event_id')
                ->selectRaw('MIN(event_date) as min_e, MAX(event_date) as max_e')
                ->first();

            $candidatesStart = [];
            $candidatesEnd = [];

            if ($bounds !== null && $bounds->getAttribute('min_d') !== null) {
                $candidatesStart[] = $this->intToDate((int) $bounds->getAttribute('min_d'));
                $candidatesEnd[] = $this->intToDate((int) $bounds->getAttribute('max_d'));
            }
            if ($eventBounds !== null && is_string($eventBounds->getAttribute('min_e'))) {
                $candidatesStart[] = Date::parse($eventBounds->getAttribute('min_e'));
            }
            if ($eventBounds !== null && is_string($eventBounds->getAttribute('max_e'))) {
                $candidatesEnd[] = Date::parse($eventBounds->getAttribute('max_e'));
            }

            $start = $candidatesStart !== []
                ? collect($candidatesStart)->sortBy(static fn(Carbon $d): int => $d->timestamp)->first()
                : $anchor->copy()->startOfYear();
            $end = $candidatesEnd !== []
                ? collect($candidatesEnd)->sortByDesc(static fn(Carbon $d): int => $d->timestamp)->first()
                : $anchor->copy()->endOfYear();

            return [$start, $end, $anchor, $start->copy()->subYear(), $end->copy()->addYear()];
        }

        return match ($horizon) {
            'day' => [
                $anchor->copy()->startOfDay(),
                $anchor->copy()->endOfDay(),
                $anchor->copy(),
                $anchor->copy()->subDay(),
                $anchor->copy()->addDay(),
            ],
            'week' => [
                $anchor->copy()->startOfWeek(Carbon::MONDAY),
                $anchor->copy()->endOfWeek(Carbon::SUNDAY),
                $anchor->copy(),
                $anchor->copy()->subWeek(),
                $anchor->copy()->addWeek(),
            ],
            'year' => [
                $anchor->copy()->startOfYear(),
                $anchor->copy()->endOfYear(),
                $anchor->copy(),
                $anchor->copy()->subYear(),
                $anchor->copy()->addYear(),
            ],
            default => [
                $anchor->copy()->startOfMonth(),
                $anchor->copy()->endOfMonth(),
                $anchor->copy(),
                $anchor->copy()->subMonthNoOverflow(),
                $anchor->copy()->addMonthNoOverflow(),
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStructuredEvent(LifeEvent $event): array
    {
        $dateStr = $event->event_date?->format('Y-m-d')
            ?? $event->started_at?->format('Y-m-d')
            ?? Date::now()->format('Y-m-d');

        $timeStr = $event->started_at?->format('H:i');

        $people = [];
        $places = [];
        $projects = [];
        $organizations = [];
        $activities = [];

        foreach ($event->entities as $entity) {
            /** @var JournalEntity $entity */
            $payload = [
                'id' => $entity->id,
                'name' => $entity->canonical_name,
                'normalized' => $entity->normalized_name,
                'type' => $entity->entity_type->value,
            ];

            match ($entity->entity_type->value) {
                'person' => $people[] = $payload,
                'location' => $places[] = $payload,
                'project' => $projects[] = $payload,
                'organization' => $organizations[] = $payload,
                'activity' => $activities[] = $payload,
            };
        }

        $tags = [];
        if ($event->entry !== null) {
            foreach ($event->entry->tags as $tag) {
                $tags[] = [
                    'name' => $tag->name,
                    'normalized' => $tag->normalized_name,
                ];
            }
        }

        $sources = [];
        foreach ($event->eventSources as $es) {
            /** @var LifeEventSource $es */
            /** @var SourceRecord|null $sr */
            $sr = $es->sourceRecord;
            if ($sr === null) {
                continue;
            }
            $sources[] = [
                'id' => $sr->id,
                'source_type' => $sr->source_type,
                'source_identifier' => $sr->source_identifier,
                'source_title' => $sr->title,
                'source_timestamp' => $sr->source_timestamp?->toIso8601String(),
                'evidence_excerpt' => $es->evidence_excerpt,
                'reported_status' => $es->reported_status,
                'confidence' => $es->confidence,
                'is_invalidated' => $sr->is_deleted,
            ];
        }

        $relations = [];
        $hasDuplicateCandidates = false;
        foreach ($event->outgoingRelations as $rel) {
            /** @var LifeEventRelation $rel */
            if ($rel->relation_type === 'duplicate_candidate') {
                $hasDuplicateCandidates = true;
            }
            $relations[] = [
                'id' => $rel->id,
                'direction' => 'outgoing',
                'relation_type' => $rel->relation_type,
                'related_event_id' => $rel->target_event_id,
                'related_event_name' => $rel->targetEvent !== null ? $rel->targetEvent->name : ('#' . $rel->target_event_id),
                'similarity_score' => $rel->similarity_score,
                'notes' => is_array($rel->metadata) && is_string($rel->metadata['reason'] ?? null) ? $rel->metadata['reason'] : null,
            ];
        }
        foreach ($event->incomingRelations as $rel) {
            /** @var LifeEventRelation $rel */
            if ($rel->relation_type === 'duplicate_candidate') {
                $hasDuplicateCandidates = true;
            }
            $relations[] = [
                'id' => $rel->id,
                'direction' => 'incoming',
                'relation_type' => $rel->relation_type,
                'related_event_id' => $rel->source_event_id,
                'related_event_name' => $rel->sourceEvent !== null ? $rel->sourceEvent->name : ('#' . $rel->source_event_id),
                'similarity_score' => $rel->similarity_score,
                'notes' => is_array($rel->metadata) && is_string($rel->metadata['reason'] ?? null) ? $rel->metadata['reason'] : null,
            ];
        }

        $attachments = [];
        foreach ($event->attachments as $att) {
            /** @var JournalAttachment $att */
            $attachments[] = [
                'id' => $att->id,
                'filename' => $att->original_filename,
                'mime_type' => $att->mime_type,
                'caption' => $att->caption,
                'taken_at' => $att->taken_at?->toIso8601String(),
                'url' => route('journal.attachments.show', ['slug' => $this->journal->slug, 'attachment' => $att->id]),
            ];
        }

        $entryUrl = null;
        if ($event->entry !== null) {
            $entryUrl = route('journal.entry.show', [
                'slug' => $this->journal->slug,
                'year' => $event->entry->year,
                'month' => $event->entry->month,
                'day' => $event->entry->day,
            ]);
        } else {
            $parsedDate = Date::parse($dateStr);
            $entryUrl = route('journal.entry.show', [
                'slug' => $this->journal->slug,
                'year' => $parsedDate->year,
                'month' => $parsedDate->month,
                'day' => $parsedDate->day,
            ]);
        }

        $isUncertain = $event->date_uncertainty !== null
            || in_array($event->temporal_precision->value, ['approximate', 'month', 'year', 'unknown'], true);

        return [
            'uid' => 'event:' . $event->id,
            'kind' => 'life_event',
            'life_event_id' => $event->id,
            'journal_entry_id' => $event->journal_entry_id,
            'date' => $dateStr,
            'time' => $timeStr,
            'sort_key' => $dateStr . 'T' . ($timeStr ?? '23:59') . '#1:' . mb_str_pad((string) $event->id, 10, '0', STR_PAD_LEFT),
            'event_type' => $event->event_type,
            'title' => $event->name,
            'description' => $event->description,
            'duration_minutes' => $event->duration_minutes,
            'temporal_precision' => $event->temporal_precision->value,
            'date_uncertainty' => $event->date_uncertainty,
            'is_uncertain' => $isUncertain,
            'status' => $event->status->value,
            'inference_level' => $event->inference_level->value,
            'verification_status' => $event->verification_status->value,
            'confidence' => $event->confidence,
            'modules' => array_values(array_filter(
                is_array($event->related_modules) ? $event->related_modules : [],
                static fn(string $m): bool => $m !== '',
            )),
            'people' => $people,
            'places' => $places,
            'projects' => $projects,
            'organizations' => $organizations,
            'activities' => $activities,
            'tags' => $tags,
            'sources' => $sources,
            'source_count' => count($sources),
            'relations' => $relations,
            'has_duplicate_candidates' => $hasDuplicateCandidates,
            'conflict_group_key' => $event->conflict_group_key,
            'attachments' => $attachments,
            'entry_url' => $entryUrl,
        ];
    }

    /**
     * @param  array<string, bool>  $coveredEntryModules
     * @param  array<int, string>  $ownerSelfNames
     * @return array<int, array<string, mixed>>
     */
    private function extractModuleItems(
        JournalEntry $entry,
        array $coveredEntryModules,
        TimelineHeadlineService $headlineService,
        array $ownerSelfNames,
        ?string $requestedModule,
    ): array {
        $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
        $entryUrl = route('journal.entry.show', [
            'slug' => $this->journal->slug,
            'year' => $entry->year,
            'month' => $entry->month,
            'day' => $entry->day,
        ]);

        $people = $entry->people
            ->filter(static fn(JournalPerson $p): bool => !in_array($p->normalized_name, $ownerSelfNames, true))
            ->map(static fn(JournalPerson $p): array => [
                'id' => null,
                'name' => $p->name,
                'normalized' => $p->normalized_name,
                'type' => 'person',
            ])->values()->all();

        $tags = $entry->tags->map(static fn(JournalTag $t): array => [
            'name' => $t->name,
            'normalized' => $t->normalized_name,
        ])->values()->all();

        $attachments = $entry->attachments->map(fn(JournalAttachment $a): array => [
            'id' => $a->id,
            'filename' => $a->original_filename,
            'mime_type' => $a->mime_type,
            'caption' => $a->caption,
            'taken_at' => $a->taken_at?->toIso8601String(),
            'url' => route('journal.attachments.show', ['slug' => $this->journal->slug, 'attachment' => $a->id]),
        ])->values()->all();

        $baseSources = [];
        $richNotesPlain = $entry->richTextNotes !== null
            ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            : '';
        $baseSources[] = [
            'id' => null,
            'source_type' => 'journal_entry',
            'source_identifier' => 'entry:' . $entry->id,
            'source_title' => 'Journal entry ' . $dateStr,
            'source_timestamp' => $entry->created_at->toIso8601String(),
            'evidence_excerpt' => $richNotesPlain !== '' ? Str::limit($richNotesPlain, 320) : null,
            'reported_status' => EventStatus::Actual->value,
            'confidence' => 1.0,
            'is_invalidated' => false,
            'maps_url' => null,
        ];

        foreach ($entry->mobileEvidenceItems->sortByDesc('occurred_at')->take(25) as $evItem) {
            $p = is_array($evItem->payload) ? $evItem->payload : [];
            $speaker = $p['contact_name'] ?? $p['sender'] ?? null;
            $excerpt = $p['message_excerpt']
                ?? $p['summary']
                ?? $p['title']
                ?? (is_string($speaker) ? $speaker : null)
                ?? $p['place_name']
                ?? $p['merchant']
                ?? $p['filename']
                ?? $p['description']
                ?? null;
            $mapsUrl = isset($p['latitude'], $p['longitude']) && is_numeric($p['latitude']) && is_numeric($p['longitude'])
                ? sprintf('https://maps.google.com/?q=%s,%s', (string) $p['latitude'], (string) $p['longitude'])
                : null;
            $baseSources[] = [
                'id' => $evItem->source_record_id,
                'source_type' => $evItem->collector_id,
                'source_identifier' => $evItem->event_id,
                'source_title' => ucfirst(str_replace('_', ' ', $evItem->collector_id)),
                'source_timestamp' => $evItem->occurred_at?->toIso8601String(),
                'evidence_excerpt' => is_string($excerpt) && mb_trim($excerpt) !== '' ? Str::limit(mb_trim($excerpt), 320) : null,
                'reported_status' => $evItem->completeness_level,
                'confidence' => $evItem->confidence,
                'is_invalidated' => false,
                'maps_url' => $mapsUrl,
            ];
        }

        $out = [];

        $makeItem = static function (
            string $suffix,
            string $eventType,
            string $moduleKey,
            string $title,
            ?string $description,
            ?int $durationMinutes = null,
            ?string $time = null,
            array $itemAttachments = [],
        ) use ($entry, $dateStr, $entryUrl, $people, $tags, $baseSources, $attachments): array {
            $resolvedAttachments = $itemAttachments !== [] ? $itemAttachments : $attachments;

            return [
                'uid' => 'module:' . $entry->id . ':' . $suffix,
                'kind' => 'module_record',
                'life_event_id' => null,
                'journal_entry_id' => $entry->id,
                'date' => $dateStr,
                'time' => $time,
                'sort_key' => $dateStr . 'T' . ($time ?? '12:00') . '#2:' . $suffix,
                'event_type' => $eventType,
                'title' => $title,
                'description' => $description,
                'duration_minutes' => $durationMinutes,
                'temporal_precision' => $time !== null ? 'exact' : 'day',
                'date_uncertainty' => null,
                'is_uncertain' => false,
                'status' => EventStatus::Actual->value,
                'inference_level' => InferenceLevel::Observed->value,
                'verification_status' => 'verified',
                'confidence' => 1.0,
                'modules' => [$moduleKey],
                'people' => $people,
                'places' => [],
                'projects' => [],
                'organizations' => [],
                'activities' => [],
                'tags' => $tags,
                'sources' => $baseSources,
                'source_count' => count($baseSources),
                'relations' => [],
                'has_duplicate_candidates' => false,
                'conflict_group_key' => null,
                'attachments' => $resolvedAttachments,
                'entry_url' => $entryUrl,
            ];
        };

        $plainNote = $entry->richTextNotes !== null
            ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            : '';

        // Default Timeline mode (no explicit module filter): emit ONE clean event-centric daily headline card
        // instead of noisy telemetry cards ("Screen Time: 353 min", "Journal Note (date) · Mood: bad", "WhatsApp (5)").
        // All smartphone collector items stay attached in `sources` so the Evidence drawer remains complete.
        if ($requestedModule === null) {
            $hasAnyContent = $plainNote !== ''
                || $people !== []
                || $tags !== []
                || $attachments !== []
                || $entry->mobileEvidenceItems->isNotEmpty()
                || ($entry->modulePhysicalActivity?->has_done_physical_activity === 'yes')
                || ($entry->moduleHobbies?->did_hobbies === 'yes')
                || ($entry->moduleSocialEvents?->event_type !== null)
                || ($entry->moduleTravel?->has_traveled_today === 'yes')
                || ($entry->moduleWork?->worked === 'yes');

            if ($hasAnyContent && !isset($coveredEntryModules[$entry->id . ':notes'])) {
                $headline = $headlineService->extractEntryHeadline($entry, $plainNote, $ownerSelfNames);
                $excerpt = $headlineService->extractCleanExcerpt($plainNote, 260);

                $metaBits = [];
                if ($entry->moduleMood?->mood !== null) {
                    $metaBits[] = 'Umore: ' . $entry->moduleMood->mood;
                }
                if ($entry->moduleEnergy?->energy !== null) {
                    $metaBits[] = 'Energia: ' . $entry->moduleEnergy->energy;
                }
                if ($entry->moduleWork?->worked === 'yes' && $entry->moduleWork->work_mode !== null) {
                    $metaBits[] = 'Lavoro: ' . $entry->moduleWork->work_mode;
                }
                if ($entry->modulePhysicalActivity?->has_done_physical_activity === 'yes') {
                    $paTypes = $entry->modulePhysicalActivity->resolvedActivityTypes();
                    if ($paTypes !== []) {
                        $metaBits[] = 'Attività: ' . implode(', ', $paTypes);
                    }
                }
                if ($entry->moduleDigitalActivity?->screen_time_minutes !== null && (int) $entry->moduleDigitalActivity->screen_time_minutes > 0) {
                    $metaBits[] = 'Schermo: ' . (int) $entry->moduleDigitalActivity->screen_time_minutes . ' min';
                }

                $descParts = [];
                if ($excerpt !== null) {
                    $descParts[] = $excerpt;
                }
                if ($metaBits !== []) {
                    $descParts[] = implode(' · ', $metaBits);
                }

                $dayEventType = match (true) {
                    $entry->moduleTravel?->has_traveled_today === 'yes' && isset($tags[0]) => 'trip',
                    $entry->moduleSocialEvents?->event_type !== null => 'social',
                    $entry->moduleHobbies?->did_hobbies === 'yes' => 'hobby',
                    $entry->modulePhysicalActivity?->has_done_physical_activity === 'yes'
                        && array_diff($entry->modulePhysicalActivity->resolvedActivityTypes(), ['walking']) !== [] => 'workout',
                    $entry->moduleWork?->worked === 'yes' => 'work',
                    default => 'other',
                };

                return [$makeItem(
                    'daily_headline',
                    $dayEventType,
                    'notes',
                    $headline,
                    $descParts !== [] ? implode("\n", $descParts) : null,
                    null,
                    null,
                    $attachments,
                )];
            }

            return [];
        }

        if (
            $entry->modulePhysicalActivity !== null
            && $entry->modulePhysicalActivity->has_done_physical_activity === 'yes'
            && !isset($coveredEntryModules[$entry->id . ':physical_activity'])
        ) {
            $pa = $entry->modulePhysicalActivity;
            $types = $pa->resolvedActivityTypes();
            $label = $types !== [] ? implode(', ', $types) : 'physical activity';
            $desc = array_filter([
                $pa->activity_intensity !== null ? 'Intensity: ' . $pa->activity_intensity : null,
                $pa->duration_minutes !== null ? $pa->duration_minutes . ' min' : null,
            ]);
            $out[] = $makeItem(
                'physical_activity',
                'workout',
                'physical_activity',
                'Workout: ' . $label,
                $desc !== [] ? implode(' · ', $desc) : null,
                $pa->duration_minutes !== null ? (int) $pa->duration_minutes : null,
            );
        }

        if (
            $entry->moduleTravel !== null
            && $entry->moduleTravel->has_traveled_today === 'yes'
            && !isset($coveredEntryModules[$entry->id . ':travel'])
        ) {
            $tr = $entry->moduleTravel;
            $modes = is_array($tr->travel_mode) ? implode(', ', $tr->travel_mode) : '';
            $out[] = $makeItem(
                'travel',
                'trip',
                'travel',
                'Travel' . ($modes !== '' ? ': ' . $modes : ''),
                $tr->travel_details,
            );
        }

        if (
            $entry->moduleHobbies !== null
            && $entry->moduleHobbies->did_hobbies === 'yes'
            && !isset($coveredEntryModules[$entry->id . ':hobbies'])
        ) {
            $hb = $entry->moduleHobbies;
            $types = is_array($hb->hobby_types) ? implode(', ', $hb->hobby_types) : 'hobbies';
            $out[] = $makeItem(
                'hobbies',
                'hobby',
                'hobbies',
                'Hobbies: ' . $types,
                $hb->enjoyment !== null ? 'Enjoyment: ' . $hb->enjoyment : null,
                $hb->duration_minutes !== null ? (int) $hb->duration_minutes : null,
            );
        }

        if (
            $entry->moduleWork !== null
            && $entry->moduleWork->worked === 'yes'
            && !isset($coveredEntryModules[$entry->id . ':work'])
        ) {
            $wk = $entry->moduleWork;
            $parts = array_filter([
                $wk->work_mode !== null ? 'Mode: ' . $wk->work_mode : null,
                $wk->work_load !== null ? 'Load: ' . $wk->work_load : null,
                $wk->work_procrastinated !== null ? 'Procrastinated: ' . $wk->work_procrastinated : null,
            ]);
            $out[] = $makeItem(
                'work',
                'work',
                'work',
                'Workday' . ($wk->work_mode !== null ? ' (' . $wk->work_mode . ')' : ''),
                $parts !== [] ? implode(' · ', $parts) : null,
            );
        }

        if (
            $entry->moduleSocialEvents !== null
            && $entry->moduleSocialEvents->event_type !== null
            && !isset($coveredEntryModules[$entry->id . ':social_events'])
        ) {
            $se = $entry->moduleSocialEvents;
            $out[] = $makeItem(
                'social_events',
                'social',
                'social_events',
                'Social event: ' . $se->event_type,
                $se->tone !== null ? 'Tone: ' . $se->tone : null,
            );
        }

        if (
            $entry->moduleShopping !== null
            && $entry->moduleShopping->has_shopped_today === 'yes'
            && !isset($coveredEntryModules[$entry->id . ':shopping'])
        ) {
            $sh = $entry->moduleShopping;
            $types = is_array($sh->shopping_type) ? implode(', ', $sh->shopping_type) : 'shopping';
            $out[] = $makeItem(
                'shopping',
                'purchase',
                'shopping',
                'Shopping: ' . $types,
                $sh->shopping_context !== null ? 'Context: ' . $sh->shopping_context : null,
            );
        }

        $plainNote = $entry->richTextNotes !== null
            ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            : '';
        if ($plainNote !== '' && !isset($coveredEntryModules[$entry->id . ':notes'])) {
            $headline = $headlineService->extractEntryHeadline($entry, $plainNote, $ownerSelfNames);
            $excerpt = $headlineService->extractCleanExcerpt($plainNote, 260);
            $out[] = $makeItem(
                'notes',
                'other',
                'notes',
                $headline,
                $excerpt,
                null,
                null,
                $attachments,
            );
        }

        if ($requestedModule === 'digital_activity' && $entry->moduleDigitalActivity !== null && $entry->moduleDigitalActivity->screen_time_minutes !== null) {
            $da = $entry->moduleDigitalActivity;
            $out[] = $makeItem(
                'digital_activity',
                'other',
                'digital_activity',
                'Screen Time: ' . $da->screen_time_minutes . ' min',
                sprintf('Social: %dm · Video: %dm · Music: %dm · Gaming: %dm', (int) ($da->social_media_minutes ?? 0), (int) ($da->video_minutes ?? 0), (int) ($da->music_minutes ?? 0), (int) ($da->gaming_minutes ?? 0)),
                (int) $da->screen_time_minutes,
            );
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function matchesFilters(
        array $item,
        ?string $eventType,
        ?string $module,
        ?string $personNorm,
        ?string $tagNorm,
        ?string $sourceType,
        ?string $inferenceLevel,
        ?string $status,
        ?string $searchNeedle,
    ): bool {
        if ($eventType !== null && $item['event_type'] !== $eventType) {
            return false;
        }

        if ($module !== null && !in_array($module, $item['modules'], true)) {
            return false;
        }

        if ($personNorm !== null) {
            $hasPerson = false;
            foreach ($item['people'] as $p) {
                if (($p['normalized'] ?? '') === $personNorm || str_contains((string) ($p['normalized'] ?? ''), $personNorm)) {
                    $hasPerson = true;
                    break;
                }
            }
            if (!$hasPerson) {
                return false;
            }
        }

        if ($tagNorm !== null) {
            $hasTag = false;
            foreach ($item['tags'] as $t) {
                if (($t['normalized'] ?? '') === $tagNorm) {
                    $hasTag = true;
                    break;
                }
            }
            if (!$hasTag) {
                return false;
            }
        }

        if ($sourceType !== null) {
            $hasSource = false;
            foreach ($item['sources'] as $s) {
                if (($s['source_type'] ?? '') === $sourceType) {
                    $hasSource = true;
                    break;
                }
            }
            if (!$hasSource) {
                return false;
            }
        }

        if ($this->minConfidence !== null) {
            $conf = $item['confidence'];
            if (!is_float($conf) && !is_int($conf)) {
                return false;
            }
            if ((float) $conf < $this->minConfidence) {
                return false;
            }
        }

        if ($inferenceLevel !== null && $item['inference_level'] !== $inferenceLevel) {
            return false;
        }

        if ($status !== null && $item['status'] !== $status) {
            return false;
        }

        if ($searchNeedle !== null) {
            $haystack = mb_strtolower(implode(' ', array_filter([
                (string) $item['title'],
                (string) ($item['description'] ?? ''),
                (string) $item['event_type'],
            ])));
            if (!str_contains($haystack, $searchNeedle)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function groupItems(array $items, string $groupBy): array
    {
        $buckets = [];

        foreach ($items as $item) {
            $date = Date::parse((string) $item['date']);

            [$key, $label] = match ($groupBy) {
                'week' => [
                    $date->format('o-\WW'),
                    sprintf('Week %s (%s – %s)', $date->format('W, o'), $date->copy()->startOfWeek(Carbon::MONDAY)->format('M j'), $date->copy()->endOfWeek(Carbon::SUNDAY)->format('M j')),
                ],
                'month' => [
                    $date->format('Y-m'),
                    $date->format('F Y'),
                ],
                default => [
                    $date->format('Y-m-d'),
                    $date->format('l, F j, Y'),
                ],
            };

            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'count' => 0,
                    'items' => [],
                ];
            }

            $buckets[$key]['items'][] = $item;
            $buckets[$key]['count']++;
        }

        return array_values($buckets);
    }

    private function latestJournalDate(): ?Carbon
    {
        $maxEntry = JournalEntry::query()
            ->where('journal_id', $this->journal->id)
            ->selectRaw('MAX(year * 10000 + month * 100 + day) as max_d')
            ->value('max_d');

        $maxEvent = LifeEvent::query()
            ->where('journal_id', $this->journal->id)
            ->whereNull('merged_into_event_id')
            ->max('event_date');

        $entryDate = $maxEntry !== null ? $this->intToDate((int) $maxEntry) : null;
        $eventDate = is_string($maxEvent) ? Date::parse($maxEvent) : null;

        if ($entryDate !== null && $eventDate !== null) {
            return $eventDate->gt($entryDate) ? $eventDate : $entryDate;
        }

        return $eventDate ?? $entryDate;
    }

    private function intToDate(int $yyyymmdd): Carbon
    {
        $year = intdiv($yyyymmdd, 10000);
        $month = intdiv($yyyymmdd % 10000, 100);
        $day = $yyyymmdd % 100;

        return Date::createFromDate($year, max(1, $month), max(1, $day))->startOfDay();
    }

    private function parseDate(?string $raw): ?Carbon
    {
        if ($raw === null || mb_trim($raw) === '') {
            return null;
        }

        try {
            return Date::parse(mb_trim($raw))->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function cleanFilter(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = mb_strtolower(TextSanitizer::plainText($value));

        return $clean !== '' ? $clean : null;
    }
}
