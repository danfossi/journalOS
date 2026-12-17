<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Models\AssertionEvidence;
use App\Models\AssertionRevision;
use App\Models\DataAssertion;
use App\Models\SourceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Marks a source record as deleted/invalidated and cascades invalidation
 * to assertions whose ONLY remaining active evidence came from that source.
 */
final readonly class InvalidateSourceRecord
{
    public function __construct(
        private SourceRecord $sourceRecord,
        private ?User $actor = null,
        private string $reason = 'Source deleted or invalidated',
    ) {}

    /**
     * @return array{source_id: int, invalidated_assertions: int}
     */
    public function execute(): array
    {
        if ($this->actor !== null && $this->sourceRecord->journal->user_id !== $this->actor->id) {
            throw new ModelNotFoundException('Source record not found');
        }

        $invalidatedCount = 0;

        DB::transaction(function () use (&$invalidatedCount): void {
            $now = now();
            $this->sourceRecord->is_deleted = true;
            $this->sourceRecord->deleted_at = $now;
            $this->sourceRecord->save();

            $assertionIds = AssertionEvidence::query()
                ->where('source_record_id', $this->sourceRecord->id)
                ->pluck('assertion_id')
                ->unique()
                ->all();

            if ($assertionIds === []) {
                return;
            }

            $assertions = DataAssertion::query()
                ->whereIn('id', $assertionIds)
                ->whereNull('invalidated_at')
                ->with(['evidences.sourceRecord'])
                ->get();

            foreach ($assertions as $assertion) {
                $hasOtherActiveSource = $assertion->evidences->contains(
                    fn(AssertionEvidence $ev): bool => $ev->source_record_id !== $this->sourceRecord->id
                        && $ev->sourceRecord !== null
                        && !$ev->sourceRecord->is_deleted,
                );

                if ($hasOtherActiveSource) {
                    continue;
                }

                AssertionRevision::query()->create([
                    'assertion_id' => $assertion->id,
                    'version' => $assertion->version,
                    'previous_state' => $assertion->snapshotState(),
                    'change_type' => 'invalidation',
                    'change_reason' => $this->reason,
                    'changed_by_user_id' => $this->actor?->id,
                    'changed_at' => $now,
                ]);

                $assertion->invalidated_at = $now;
                $assertion->invalidation_reason = $this->reason;
                $assertion->version++;
                $assertion->save();
                $invalidatedCount++;
            }
        });

        return [
            'source_id' => $this->sourceRecord->id,
            'invalidated_assertions' => $invalidatedCount,
        ];
    }
}
