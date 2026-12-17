<?php

declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Actions\Intelligence\ResolveEntity;
use App\Enums\EntityType;
use App\Enums\InferenceLevel;
use App\Helpers\TextSanitizer;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\SocialInteraction;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

final readonly class LogSocialInteraction
{
    public function __construct(
        private Journal $journal,
        private string $personName,
        private string $interactionType = 'conversation',
        private string $channel = 'in_person',
        private ?JournalEntry $entry = null,
        private ?int $durationMinutes = null,
        private ?string $initiator = null,
        private ?string $context = null,
        private ?string $sharedActivity = null,
        private Carbon|string|null $interactedAt = null,
        private ?SourceRecord $sourceRecord = null,
        private ?float $confidence = null,
        private InferenceLevel|string $inferenceLevel = InferenceLevel::Observed,
    ) {}

    public function execute(): SocialInteraction
    {
        $cleanName = TextSanitizer::nullablePlainText($this->personName);
        if ($cleanName === null || mb_strlen($cleanName) > 160) {
            throw ValidationException::withMessages(['person_name' => 'person_name is required (max 160 chars).']);
        }

        $channel = mb_strtolower(TextSanitizer::plainText($this->channel));
        if (!in_array($channel, SocialInteraction::CHANNELS, true)) {
            throw ValidationException::withMessages(['channel' => 'Invalid communication channel.']);
        }

        $type = mb_strtolower(TextSanitizer::plainText($this->interactionType));
        if (!in_array($type, SocialInteraction::INTERACTION_TYPES, true)) {
            throw ValidationException::withMessages(['interaction_type' => 'Invalid interaction_type.']);
        }

        $initiator = $this->initiator !== null ? mb_strtolower(TextSanitizer::plainText($this->initiator)) : null;
        if ($initiator !== null && $initiator !== '' && !in_array($initiator, SocialInteraction::INITIATORS, true)) {
            throw ValidationException::withMessages(['initiator' => 'Invalid initiator.']);
        }

        $inference = $this->inferenceLevel instanceof InferenceLevel
            ? $this->inferenceLevel
            : InferenceLevel::tryFrom(mb_strtolower(TextSanitizer::plainText($this->inferenceLevel)));
        if ($inference === null) {
            throw ValidationException::withMessages(['inference_level' => 'Invalid inference_level.']);
        }

        // Reuse existing people & canonical entity registry!
        $entity = new ResolveEntity(
            journal: $this->journal,
            entityType: EntityType::Person,
            name: $cleanName,
        )->execute();

        $interactedAt = $this->interactedAt instanceof Carbon
            ? $this->interactedAt
            : (is_string($this->interactedAt) && mb_trim($this->interactedAt) !== '' ? Date::parse($this->interactedAt) : null);

        if ($interactedAt === null && $this->entry !== null) {
            $interactedAt = Date::create($this->entry->year, $this->entry->month, $this->entry->day, 18, 0, 0);
        }

        return SocialInteraction::query()->create([
            'journal_id' => $this->journal->id,
            'journal_entry_id' => $this->entry?->id,
            'journal_person_id' => $entity->journal_person_id,
            'entity_id' => $entity->id,
            'person_name' => $entity->canonical_name,
            'interaction_type' => $type,
            'channel' => $channel,
            'is_in_person' => $channel === 'in_person',
            'duration_minutes' => $this->durationMinutes !== null ? max(0, $this->durationMinutes) : null,
            'initiator' => $initiator !== '' ? $initiator : null,
            'context' => $this->context !== null ? TextSanitizer::nullablePlainText($this->context) : null,
            'shared_activity' => $this->sharedActivity !== null ? TextSanitizer::nullablePlainText($this->sharedActivity) : null,
            'interacted_at' => $interactedAt,
            'source_record_id' => $this->sourceRecord?->id,
            'confidence' => $this->confidence,
            'inference_level' => $inference,
        ]);
    }
}
