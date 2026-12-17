<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Models\DataAssertion;
use App\Models\JournalEntity;
use App\Models\JournalEntityAlias;
use App\Models\JournalEntityMerge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Performs a reversible merge of $source into $target, preserving alias history
 * and storing a full rollback snapshot in journal_entity_merges.
 */
final readonly class MergeEntities
{
    public function __construct(
        private JournalEntity $source,
        private JournalEntity $target,
        private ?User $actor = null,
        private ?string $reason = null,
    ) {}

    public function execute(): JournalEntityMerge
    {
        if ($this->source->journal_id !== $this->target->journal_id) {
            throw ValidationException::withMessages([
                'entity' => 'Cannot merge entities belonging to different journals.',
            ]);
        }

        if ($this->source->id === $this->target->id) {
            throw ValidationException::withMessages([
                'entity' => 'Cannot merge an entity into itself.',
            ]);
        }

        if ($this->source->entity_type !== $this->target->entity_type) {
            throw ValidationException::withMessages([
                'entity_type' => 'Cannot merge entities of different types.',
            ]);
        }

        /** @var JournalEntityMerge $merge */
        $merge = DB::transaction(function (): JournalEntityMerge {
            $reassignedAssertionIds = DataAssertion::query()
                ->where('subject_entity_id', $this->source->id)
                ->pluck('id')
                ->all();

            $reassignedEventLinks = DB::table('life_event_entities')
                ->where('entity_id', $this->source->id)
                ->get(['life_event_id', 'role'])
                ->map(static fn(object $row): array => [
                    'life_event_id' => (int) $row->life_event_id,
                    'role' => (string) $row->role,
                ])
                ->all();

            $movedAliasIds = JournalEntityAlias::query()
                ->where('entity_id', $this->source->id)
                ->pluck('id')
                ->all();

            $createdAlias = JournalEntityAlias::query()->firstOrCreate(
                [
                    'journal_id' => $this->target->journal_id,
                    'entity_id' => $this->target->id,
                    'normalized_alias' => $this->source->normalized_name,
                ],
                [
                    'alias' => $this->source->canonical_name,
                    'source_type' => 'entity_merge',
                    'is_active' => true,
                ],
            );

            if ($movedAliasIds !== []) {
                JournalEntityAlias::query()
                    ->whereIn('id', $movedAliasIds)
                    ->update(['entity_id' => $this->target->id]);
            }

            if ($reassignedAssertionIds !== []) {
                DataAssertion::query()
                    ->whereIn('id', $reassignedAssertionIds)
                    ->update(['subject_entity_id' => $this->target->id]);
            }

            foreach ($reassignedEventLinks as $link) {
                $existsOnTarget = DB::table('life_event_entities')
                    ->where('life_event_id', $link['life_event_id'])
                    ->where('entity_id', $this->target->id)
                    ->where('role', $link['role'])
                    ->exists();

                if ($existsOnTarget) {
                    DB::table('life_event_entities')
                        ->where('life_event_id', $link['life_event_id'])
                        ->where('entity_id', $this->source->id)
                        ->where('role', $link['role'])
                        ->delete();
                } else {
                    DB::table('life_event_entities')
                        ->where('life_event_id', $link['life_event_id'])
                        ->where('entity_id', $this->source->id)
                        ->where('role', $link['role'])
                        ->update(['entity_id' => $this->target->id]);
                }
            }

            $this->source->merged_into_entity_id = $this->target->id;
            $this->source->save();

            return JournalEntityMerge::query()->create([
                'journal_id' => $this->target->journal_id,
                'source_entity_id' => $this->source->id,
                'target_entity_id' => $this->target->id,
                'reason' => $this->reason,
                'snapshot' => [
                    'created_alias_id' => $createdAlias->id,
                    'moved_alias_ids' => $movedAliasIds,
                    'reassigned_assertion_ids' => $reassignedAssertionIds,
                    'reassigned_event_links' => $reassignedEventLinks,
                ],
                'merged_by_user_id' => $this->actor?->id,
            ]);
        });

        return $merge;
    }

    public static function revert(JournalEntityMerge $merge): void
    {
        if ($merge->reverted_at !== null) {
            return;
        }

        DB::transaction(function () use ($merge): void {
            $snapshot = $merge->snapshot;

            JournalEntity::query()
                ->where('id', $merge->source_entity_id)
                ->update(['merged_into_entity_id' => null]);

            if (!empty($snapshot['moved_alias_ids'])) {
                JournalEntityAlias::query()
                    ->whereIn('id', $snapshot['moved_alias_ids'])
                    ->update(['entity_id' => $merge->source_entity_id]);
            }

            if (!empty($snapshot['created_alias_id'])) {
                JournalEntityAlias::query()
                    ->where('id', $snapshot['created_alias_id'])
                    ->where('source_type', 'entity_merge')
                    ->delete();
            }

            if (!empty($snapshot['reassigned_assertion_ids'])) {
                DataAssertion::query()
                    ->whereIn('id', $snapshot['reassigned_assertion_ids'])
                    ->update(['subject_entity_id' => $merge->source_entity_id]);
            }

            foreach ($snapshot['reassigned_event_links'] ?? [] as $link) {
                $existsOnSource = DB::table('life_event_entities')
                    ->where('life_event_id', $link['life_event_id'])
                    ->where('entity_id', $merge->source_entity_id)
                    ->where('role', $link['role'])
                    ->exists();

                if (!$existsOnSource) {
                    DB::table('life_event_entities')->insert([
                        'life_event_id' => $link['life_event_id'],
                        'entity_id' => $merge->source_entity_id,
                        'role' => $link['role'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $merge->reverted_at = now();
            $merge->save();
        });
    }
}
