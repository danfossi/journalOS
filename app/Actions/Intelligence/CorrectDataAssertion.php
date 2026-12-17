<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Enums\VerificationStatus;
use App\Models\AssertionRevision;
use App\Models\DataAssertion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Bitemporal correction / verification / rejection / invalidation of an assertion.
 * Always preserves previous state in assertion_revisions.
 */
final readonly class CorrectDataAssertion
{
    public function __construct(
        private DataAssertion $assertion,
        private ?User $actor = null,
        private mixed $newValue = null,
        private bool $updateValue = false,
        private ?VerificationStatus $verificationStatus = null,
        private bool $invalidate = false,
        private ?string $reason = null,
    ) {}

    public function execute(): DataAssertion
    {
        DB::transaction(function (): void {
            $changeType = match (true) {
                $this->invalidate => 'invalidation',
                $this->verificationStatus === VerificationStatus::Verified => 'verification',
                $this->verificationStatus === VerificationStatus::Rejected => 'rejection',
                default => 'correction',
            };

            AssertionRevision::query()->create([
                'assertion_id' => $this->assertion->id,
                'version' => $this->assertion->version,
                'previous_state' => $this->assertion->snapshotState(),
                'change_type' => $changeType,
                'change_reason' => $this->reason,
                'changed_by_user_id' => $this->actor?->id,
                'changed_at' => now(),
            ]);

            if ($this->updateValue) {
                $this->assertion->value_json = $this->newValue !== null ? ['value' => $this->newValue] : null;
                $this->assertion->value_text = is_scalar($this->newValue)
                    ? (string) $this->newValue
                    : ($this->newValue !== null ? (string) json_encode($this->newValue) : null);
            }

            if ($this->verificationStatus !== null) {
                $this->assertion->verification_status = $this->verificationStatus;
            }

            if ($this->invalidate) {
                $this->assertion->invalidated_at = now();
                $this->assertion->invalidation_reason = $this->reason ?? 'Invalidated';
            }

            $this->assertion->version++;
            $this->assertion->save();
        });

        $this->assertion->refresh();
        $this->assertion->load(['revisions', 'evidences.sourceRecord']);

        return $this->assertion;
    }
}
