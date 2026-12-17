<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Enums\EntityType;
use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\TemporalPrecision;
use App\Enums\VerificationStatus;
use App\Helpers\TextSanitizer;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\LifeEventRelation;
use App\Models\LifeEventRevision;
use App\Models\LifeEventSource;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a structured LifeEvent with temporal precision/uncertainty, canonical entities,
 * multi-source provenance, deduplication/fusion candidate detection, and conflict tracking.
 */
final readonly class RecordLifeEvent
{
    /**
     * @param  array<int, string>  $people
     * @param  array<int, string>  $locations
     * @param  array<int, string>  $organizations
     * @param  array<int, string>  $projects
     * @param  array<int, string>  $activities
     * @param  array<int, string>  $relatedModules
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        private Journal $journal,
        private string $eventType,
        private string $name,
        private ?string $description = null,
        private ?JournalEntry $entry = null,
        private Carbon|string|null $eventDate = null,
        private Carbon|string|null $startedAt = null,
        private Carbon|string|null $endedAt = null,
        private ?int $durationMinutes = null,
        private TemporalPrecision|string $temporalPrecision = TemporalPrecision::Day,
        private ?string $dateUncertainty = null,
        private ?string $timezone = null,
        private EventStatus|string $status = EventStatus::Actual,
        private InferenceLevel|string $inferenceLevel = InferenceLevel::Observed,
        private VerificationStatus|string $verificationStatus = VerificationStatus::Unverified,
        private ?float $confidence = null,
        private ?string $extractionMethod = null,
        private ?SourceRecord $sourceRecord = null,
        private ?string $evidenceExcerpt = null,
        private array $people = [],
        private array $locations = [],
        private array $organizations = [],
        private array $projects = [],
        private array $activities = [],
        private array $relatedModules = [],
        private ?array $metadata = null,
        private bool $allowAutoFusion = true,
    ) {}

    /**
     * @return array{
     *   event: LifeEvent,
     *   resolution: 'created'|'fused'|'conflict_recorded'|'duplicate_flagged',
     *   matched_event_id: int|null,
     *   similarity_score: float|null
     * }
     */
    public function execute(): array
    {
        $type = mb_strtolower(TextSanitizer::plainText($this->eventType));
        if (!in_array($type, LifeEvent::EVENT_TYPES, true)) {
            throw ValidationException::withMessages([
                'event_type' => sprintf('Invalid event type. Allowed: %s.', implode(', ', LifeEvent::EVENT_TYPES)),
            ]);
        }

        $cleanName = TextSanitizer::nullablePlainText($this->name);
        if ($cleanName === null || mb_strlen($cleanName) > 200) {
            throw ValidationException::withMessages([
                'name' => 'Event name must be a non-empty string up to 200 characters.',
            ]);
        }

        $precision = $this->temporalPrecision instanceof TemporalPrecision
            ? $this->temporalPrecision
            : TemporalPrecision::tryFrom(mb_strtolower(TextSanitizer::plainText($this->temporalPrecision)));
        $status = $this->status instanceof EventStatus
            ? $this->status
            : EventStatus::tryFrom(mb_strtolower(TextSanitizer::plainText($this->status)));
        $inference = $this->inferenceLevel instanceof InferenceLevel
            ? $this->inferenceLevel
            : InferenceLevel::tryFrom(mb_strtolower(TextSanitizer::plainText($this->inferenceLevel)));
        $verification = $this->verificationStatus instanceof VerificationStatus
            ? $this->verificationStatus
            : VerificationStatus::tryFrom(mb_strtolower(TextSanitizer::plainText($this->verificationStatus)));

        if ($precision === null || $status === null || $inference === null || $verification === null) {
            throw ValidationException::withMessages([
                'event' => 'Invalid temporal_precision, status, inference_level, or verification_status.',
            ]);
        }

        if ($this->confidence !== null && ($this->confidence < 0.0 || $this->confidence > 1.0)) {
            throw ValidationException::withMessages([
                'confidence' => 'Confidence must be between 0.0 and 1.0.',
            ]);
        }

        $startedAt = $this->parseDateTime($this->startedAt);
        $endedAt = $this->parseDateTime($this->endedAt);
        $eventDate = $this->parseDate($this->eventDate)
            ?? $startedAt?->copy()->startOfDay()
            ?? ($this->entry !== null ? Date::create($this->entry->year, $this->entry->month, $this->entry->day)->startOfDay() : null);

        $duration = $this->durationMinutes;
        if ($duration === null && $startedAt !== null && $endedAt !== null && $endedAt->gte($startedAt)) {
            $duration = (int) $startedAt->diffInMinutes($endedAt);
        }

        return DB::transaction(function () use (
            $type,
            $cleanName,
            $precision,
            $status,
            $inference,
            $verification,
            $startedAt,
            $endedAt,
            $eventDate,
            $duration,
        ): array {
            $entityLinks = $this->resolveEntityLinks();
            $entityIds = array_values(array_unique(array_map(static fn(array $l): int => $l['entity_id'], $entityLinks)));

            $candidateMatch = $this->findBestCandidate($type, $cleanName, $eventDate, $entityIds);

            if ($candidateMatch !== null) {
                /** @var LifeEvent $existing */
                $existing = $candidateMatch['event'];
                $score = $candidateMatch['score'];
                $isStatusConflict = $this->isStatusConflict($existing->status, $status);

                // High-confidence multi-source match with compatible status → fuse evidence without overwriting original source!
                if ($this->allowAutoFusion && !$isStatusConflict && $score >= 0.85 && $this->sourceRecord !== null) {
                    LifeEventRevision::query()->create([
                        'life_event_id' => $existing->id,
                        'version' => $existing->version,
                        'previous_state' => $existing->snapshotState(),
                        'change_type' => 'source_fusion',
                        'change_reason' => sprintf('Fused additional source (%s) with similarity %.2f', $this->sourceRecord->source_type, $score),
                        'changed_at' => now(),
                    ]);

                    LifeEventSource::query()->firstOrCreate(
                        [
                            'life_event_id' => $existing->id,
                            'source_record_id' => $this->sourceRecord->id,
                        ],
                        [
                            'evidence_excerpt' => $this->evidenceExcerpt ?? $this->sourceRecord->excerpt,
                            'reported_status' => $status->value,
                            'confidence' => $this->confidence,
                        ],
                    );

                    foreach ($entityLinks as $link) {
                        $this->attachEntity($existing->id, $link['entity_id'], $link['role']);
                    }

                    // Upgrade planned -> actual when observed/confirmed, never downgrade observed to inferred
                    if ($existing->status === EventStatus::Planned && $status === EventStatus::Actual) {
                        $existing->status = EventStatus::Actual;
                    }
                    if ($existing->description === null && $this->description !== null) {
                        $existing->description = TextSanitizer::nullablePlainText($this->description);
                    }
                    if ($existing->duration_minutes === null && $duration !== null) {
                        $existing->duration_minutes = $duration;
                    }
                    $existing->version++;
                    $existing->save();
                    $existing->load(['eventSources.sourceRecord', 'entities', 'outgoingRelations']);

                    return [
                        'event' => $existing,
                        'resolution' => 'fused',
                        'matched_event_id' => $existing->id,
                        'similarity_score' => $score,
                    ];
                }

                // Otherwise create new event and preserve conflict OR duplicate candidate link (never irreversible LLM guess!)
                $created = $this->createEventRecord(
                    $type,
                    $cleanName,
                    $precision,
                    $status,
                    $inference,
                    $verification,
                    $startedAt,
                    $endedAt,
                    $eventDate,
                    $duration,
                    $entityLinks,
                    $isStatusConflict ? ($existing->conflict_group_key ?? ('event-conflict:' . $existing->id)) : null,
                );

                if ($isStatusConflict) {
                    $conflictKey = $created->conflict_group_key;
                    if ($existing->conflict_group_key === null && $conflictKey !== null) {
                        $existing->conflict_group_key = $conflictKey;
                        $existing->save();
                    }

                    LifeEventRelation::query()->create([
                        'journal_id' => $this->journal->id,
                        'source_event_id' => $created->id,
                        'target_event_id' => $existing->id,
                        'relation_type' => 'conflicts_with',
                        'similarity_score' => $score,
                        'metadata' => [
                            'existing_status' => $existing->status->value,
                            'new_status' => $status->value,
                        ],
                    ]);

                    $created->load(['eventSources.sourceRecord', 'entities', 'outgoingRelations']);

                    return [
                        'event' => $created,
                        'resolution' => 'conflict_recorded',
                        'matched_event_id' => $existing->id,
                        'similarity_score' => $score,
                    ];
                }

                LifeEventRelation::query()->create([
                    'journal_id' => $this->journal->id,
                    'source_event_id' => $created->id,
                    'target_event_id' => $existing->id,
                    'relation_type' => 'duplicate_candidate',
                    'similarity_score' => $score,
                ]);

                $created->load(['eventSources.sourceRecord', 'entities', 'outgoingRelations']);

                return [
                    'event' => $created,
                    'resolution' => 'duplicate_flagged',
                    'matched_event_id' => $existing->id,
                    'similarity_score' => $score,
                ];
            }

            $created = $this->createEventRecord(
                $type,
                $cleanName,
                $precision,
                $status,
                $inference,
                $verification,
                $startedAt,
                $endedAt,
                $eventDate,
                $duration,
                $entityLinks,
                null,
            );
            $created->load(['eventSources.sourceRecord', 'entities', 'outgoingRelations']);

            return [
                'event' => $created,
                'resolution' => 'created',
                'matched_event_id' => null,
                'similarity_score' => null,
            ];
        });
    }

    /**
     * @param  array<int, array{entity_id: int, role: string}>  $entityLinks
     */
    private function createEventRecord(
        string $type,
        string $cleanName,
        TemporalPrecision $precision,
        EventStatus $status,
        InferenceLevel $inference,
        VerificationStatus $verification,
        ?Carbon $startedAt,
        ?Carbon $endedAt,
        ?Carbon $eventDate,
        ?int $duration,
        array $entityLinks,
        ?string $conflictGroupKey,
    ): LifeEvent {
        $event = LifeEvent::query()->create([
            'journal_id' => $this->journal->id,
            'journal_entry_id' => $this->entry?->id,
            'event_type' => $type,
            'name' => $cleanName,
            'description' => $this->description !== null ? TextSanitizer::nullablePlainText($this->description) : null,
            'event_date' => $eventDate?->format('Y-m-d'),
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'duration_minutes' => $duration,
            'temporal_precision' => $precision,
            'date_uncertainty' => $this->dateUncertainty !== null ? TextSanitizer::nullablePlainText($this->dateUncertainty) : null,
            'timezone' => $this->timezone,
            'status' => $status,
            'inference_level' => $inference,
            'verification_status' => $verification,
            'confidence' => $this->confidence,
            'extraction_method' => $this->extractionMethod,
            'source_recorded_at' => $this->sourceRecord?->source_timestamp,
            'extracted_at' => $inference !== InferenceLevel::Observed ? now() : null,
            'related_modules' => $this->relatedModules !== [] ? array_values(array_unique($this->relatedModules)) : null,
            'metadata' => $this->metadata,
            'conflict_group_key' => $conflictGroupKey,
            'version' => 1,
        ]);

        if ($this->sourceRecord !== null) {
            LifeEventSource::query()->create([
                'life_event_id' => $event->id,
                'source_record_id' => $this->sourceRecord->id,
                'evidence_excerpt' => $this->evidenceExcerpt ?? $this->sourceRecord->excerpt,
                'reported_status' => $status->value,
                'confidence' => $this->confidence,
            ]);
        }

        foreach ($entityLinks as $link) {
            $this->attachEntity($event->id, $link['entity_id'], $link['role']);
        }

        return $event;
    }

    /**
     * @return array<int, array{entity_id: int, role: string}>
     */
    private function resolveEntityLinks(): array
    {
        $links = [];
        $buckets = [
            ['type' => EntityType::Person, 'names' => $this->people, 'role' => 'participant'],
            ['type' => EntityType::Location, 'names' => $this->locations, 'role' => 'location'],
            ['type' => EntityType::Organization, 'names' => $this->organizations, 'role' => 'organization'],
            ['type' => EntityType::Project, 'names' => $this->projects, 'role' => 'project'],
            ['type' => EntityType::Activity, 'names' => $this->activities, 'role' => 'activity'],
        ];

        foreach ($buckets as $bucket) {
            foreach ($bucket['names'] as $name) {
                $clean = TextSanitizer::nullablePlainText($name);
                if ($clean === null) {
                    continue;
                }

                $entity = new ResolveEntity(
                    journal: $this->journal,
                    entityType: $bucket['type'],
                    name: $clean,
                    sourceType: $this->sourceRecord?->source_type,
                )->execute();

                $links[] = [
                    'entity_id' => $entity->id,
                    'role' => $bucket['role'],
                ];
            }
        }

        return $links;
    }

    private function attachEntity(int $eventId, int $entityId, string $role): void
    {
        $exists = DB::table('life_event_entities')
            ->where('life_event_id', $eventId)
            ->where('entity_id', $entityId)
            ->where('role', $role)
            ->exists();

        if (!$exists) {
            DB::table('life_event_entities')->insert([
                'life_event_id' => $eventId,
                'entity_id' => $entityId,
                'role' => $role,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<int, int>  $entityIds
     * @return array{event: LifeEvent, score: float}|null
     */
    private function findBestCandidate(string $type, string $name, ?Carbon $eventDate, array $entityIds): ?array
    {
        if ($eventDate === null) {
            return null;
        }

        $windowStart = $eventDate->copy()->subDay()->format('Y-m-d');
        $windowEnd = $eventDate->copy()->addDay()->format('Y-m-d');

        $candidates = LifeEvent::query()
            ->where('journal_id', $this->journal->id)
            ->whereNull('merged_into_event_id')
            ->whereBetween('event_date', [$windowStart, $windowEnd])
            ->with('entities')
            ->get();

        $best = null;
        $bestScore = 0.0;

        foreach ($candidates as $candidate) {
            $score = $this->computeSimilarity($candidate, $type, $name, $eventDate, $entityIds);
            if ($score >= 0.50 && $score > $bestScore) {
                $best = $candidate;
                $bestScore = $score;
            }
        }

        if ($best === null) {
            return null;
        }

        return [
            'event' => $best,
            'score' => round($bestScore, 3),
        ];
    }

    /**
     * @param  array<int, int>  $entityIds
     */
    private function computeSimilarity(LifeEvent $candidate, string $type, string $name, Carbon $eventDate, array $entityIds): float
    {
        $score = 0.0;

        // 1. Temporal similarity (max 0.35)
        if ($candidate->event_date !== null) {
            $dayDiff = abs((int) $candidate->event_date->diffInDays($eventDate));
            if ($dayDiff === 0) {
                $score += 0.35;
            } elseif ($dayDiff === 1) {
                $score += 0.15;
            }
        }

        // 2. Event type match (max 0.25)
        if ($candidate->event_type === $type) {
            $score += 0.25;
        }

        // 3. Entity overlap (max 0.20)
        $candEntityIds = $candidate->entities->pluck('id')->all();
        if ($entityIds !== [] && $candEntityIds !== []) {
            $intersection = count(array_intersect($entityIds, $candEntityIds));
            $union = count(array_unique(array_merge($entityIds, $candEntityIds)));
            if ($union > 0) {
                $score += 0.20 * ($intersection / $union);
            }
        } elseif ($entityIds === [] && $candEntityIds === []) {
            $score += 0.05;
        }

        // 4. Contextual / name token overlap (max 0.20)
        $tokensA = $this->nameTokens($candidate->name);
        $tokensB = $this->nameTokens($name);
        if ($tokensA !== [] && $tokensB !== []) {
            $inter = count(array_intersect($tokensA, $tokensB));
            $union = count(array_unique(array_merge($tokensA, $tokensB)));
            if ($union > 0) {
                $score += 0.20 * ($inter / $union);
            }
        }

        return min(1.0, $score);
    }

    /**
     * @return array<int, string>
     */
    private function nameTokens(string $text): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($text)) ?? mb_strtolower($text);
        $parts = preg_split('/\s+/u', mb_trim($clean)) ?: [];

        return array_values(array_unique(array_filter(
            $parts,
            static fn(string $t): bool => mb_strlen($t) >= 3,
        )));
    }

    private function isStatusConflict(EventStatus $existing, EventStatus $incoming): bool
    {
        if ($existing === EventStatus::Cancelled && $incoming === EventStatus::Actual) {
            return true;
        }
        if ($existing === EventStatus::Actual && $incoming === EventStatus::Cancelled) {
            return true;
        }

        return false;
    }

    private function parseDate(Carbon|string|null $raw): ?Carbon
    {
        if ($raw === null) {
            return null;
        }
        if ($raw instanceof Carbon) {
            return $raw->copy()->startOfDay();
        }
        $clean = mb_trim($raw);

        return $clean !== '' ? Date::parse($clean)->startOfDay() : null;
    }

    private function parseDateTime(Carbon|string|null $raw): ?Carbon
    {
        if ($raw === null) {
            return null;
        }
        if ($raw instanceof Carbon) {
            return $raw;
        }
        $clean = mb_trim($raw);

        return $clean !== '' ? Date::parse($clean) : null;
    }
}
