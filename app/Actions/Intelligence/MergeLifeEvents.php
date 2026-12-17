<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Models\JournalAttachment;
use App\Models\LifeEvent;
use App\Models\LifeEventRelation;
use App\Models\LifeEventRevision;
use App\Models\LifeEventSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reversible fusion of $sourceEvent into $targetEvent, preserving all original sources,
 * entities, attachments, and merge history.
 */
final readonly class MergeLifeEvents
{
    public function __construct(
        private LifeEvent $sourceEvent,
        private LifeEvent $targetEvent,
        private ?User $actor = null,
        private ?string $reason = null,
    ) {}

    public function execute(): LifeEvent
    {
        if ($this->sourceEvent->journal_id !== $this->targetEvent->journal_id) {
            throw ValidationException::withMessages([
                'event' => 'Cannot merge events belonging to different journals.',
            ]);
        }

        if ($this->sourceEvent->id === $this->targetEvent->id) {
            throw ValidationException::withMessages([
                'event' => 'Cannot merge an event into itself.',
            ]);
        }

        DB::transaction(function (): void {
            $movedSources = $this->sourceEvent->eventSources()->get();
            $movedSourceIds = [];
            foreach ($movedSources as $evSource) {
                LifeEventSource::query()->firstOrCreate(
                    [
                        'life_event_id' => $this->targetEvent->id,
                        'source_record_id' => $evSource->source_record_id,
                    ],
                    [
                        'evidence_excerpt' => $evSource->evidence_excerpt,
                        'reported_status' => $evSource->reported_status,
                        'confidence' => $evSource->confidence,
                    ],
                );
                $movedSourceIds[] = $evSource->source_record_id;
            }

            $movedEntities = DB::table('life_event_entities')
                ->where('life_event_id', $this->sourceEvent->id)
                ->get(['entity_id', 'role'])
                ->all();

            foreach ($movedEntities as $row) {
                $exists = DB::table('life_event_entities')
                    ->where('life_event_id', $this->targetEvent->id)
                    ->where('entity_id', $row->entity_id)
                    ->where('role', $row->role)
                    ->exists();

                if (!$exists) {
                    DB::table('life_event_entities')->insert([
                        'life_event_id' => $this->targetEvent->id,
                        'entity_id' => $row->entity_id,
                        'role' => $row->role,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $movedAttachmentIds = JournalAttachment::query()
                ->where('life_event_id', $this->sourceEvent->id)
                ->pluck('id')
                ->all();

            if ($movedAttachmentIds !== []) {
                JournalAttachment::query()
                    ->whereIn('id', $movedAttachmentIds)
                    ->update(['life_event_id' => $this->targetEvent->id]);
            }

            LifeEventRevision::query()->create([
                'life_event_id' => $this->targetEvent->id,
                'version' => $this->targetEvent->version,
                'previous_state' => $this->targetEvent->snapshotState(),
                'change_type' => 'event_merge',
                'change_reason' => $this->reason ?? sprintf('Merged event #%d into #%d', $this->sourceEvent->id, $this->targetEvent->id),
                'changed_by_user_id' => $this->actor?->id,
                'changed_at' => now(),
            ]);

            LifeEventRevision::query()->create([
                'life_event_id' => $this->sourceEvent->id,
                'version' => $this->sourceEvent->version,
                'previous_state' => array_merge($this->sourceEvent->snapshotState(), [
                    'moved_source_ids' => $movedSourceIds,
                    'moved_attachment_ids' => $movedAttachmentIds,
                ]),
                'change_type' => 'merged_into',
                'change_reason' => $this->reason,
                'changed_by_user_id' => $this->actor?->id,
                'changed_at' => now(),
            ]);

            $this->sourceEvent->merged_into_event_id = $this->targetEvent->id;
            $this->sourceEvent->version++;
            $this->sourceEvent->save();

            $this->targetEvent->version++;
            $this->targetEvent->save();

            LifeEventRelation::query()->create([
                'journal_id' => $this->targetEvent->journal_id,
                'source_event_id' => $this->targetEvent->id,
                'target_event_id' => $this->sourceEvent->id,
                'relation_type' => 'merged_from',
                'metadata' => [
                    'moved_source_ids' => $movedSourceIds,
                    'moved_attachment_ids' => $movedAttachmentIds,
                ],
            ]);
        });

        $this->targetEvent->refresh();
        $this->targetEvent->load(['eventSources.sourceRecord', 'entities', 'attachments']);

        return $this->targetEvent;
    }

    public static function revert(LifeEvent $mergedSourceEvent, ?User $actor = null): LifeEvent
    {
        if ($mergedSourceEvent->merged_into_event_id === null) {
            return $mergedSourceEvent;
        }

        DB::transaction(function () use ($mergedSourceEvent, $actor): void {
            $targetId = $mergedSourceEvent->merged_into_event_id;

            $relation = LifeEventRelation::query()
                ->where('source_event_id', $targetId)
                ->where('target_event_id', $mergedSourceEvent->id)
                ->where('relation_type', 'merged_from')
                ->latest('id')
                ->first();

            $movedAttachmentIds = is_array($relation?->metadata['moved_attachment_ids'] ?? null)
                ? $relation->metadata['moved_attachment_ids']
                : [];

            if ($movedAttachmentIds !== []) {
                JournalAttachment::query()
                    ->whereIn('id', $movedAttachmentIds)
                    ->update(['life_event_id' => $mergedSourceEvent->id]);
            }

            LifeEventRevision::query()->create([
                'life_event_id' => $mergedSourceEvent->id,
                'version' => $mergedSourceEvent->version,
                'previous_state' => $mergedSourceEvent->snapshotState(),
                'change_type' => 'unmerge',
                'change_reason' => 'Reverted event merge',
                'changed_by_user_id' => $actor?->id,
                'changed_at' => now(),
            ]);

            $mergedSourceEvent->merged_into_event_id = null;
            $mergedSourceEvent->version++;
            $mergedSourceEvent->save();

            $relation?->delete();
        });

        return $mergedSourceEvent->fresh() ?? $mergedSourceEvent;
    }
}
