<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Enums\AssertionKind;
use App\Enums\InferenceLevel;
use App\Enums\MissingDataState;
use App\Enums\VerificationStatus;
use App\Helpers\TextSanitizer;
use App\Models\AssertionEvidence;
use App\Models\DataAssertion;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class RecordDataAssertion
{
    /**
     * @param  array<int, array{source: SourceRecord, excerpt?: string|null, location?: string|null, relevance_score?: float|null}>  $evidences
     */
    public function __construct(
        private Journal $journal,
        private string $domain,
        private string $attributeKey,
        private mixed $value = null,
        private ?string $unit = null,
        private AssertionKind|string $assertionKind = AssertionKind::Fact,
        private MissingDataState|string $missingState = MissingDataState::Present,
        private InferenceLevel|string $inferenceLevel = InferenceLevel::Observed,
        private VerificationStatus|string $verificationStatus = VerificationStatus::Unverified,
        private ?float $confidence = null,
        private ?string $extractionMethod = null,
        private ?JournalEntry $entry = null,
        private ?JournalEntity $subjectEntity = null,
        private Carbon|string|null $validFrom = null,
        private Carbon|string|null $validTo = null,
        private Carbon|string|null $observedAt = null,
        private Carbon|string|null $extractedAt = null,
        private array $evidences = [],
    ) {}

    public function execute(): DataAssertion
    {
        $domain = mb_strtolower(TextSanitizer::plainText($this->domain));
        $attributeKey = mb_strtolower(TextSanitizer::plainText($this->attributeKey));

        if ($domain === '' || mb_strlen($domain) > 64) {
            throw ValidationException::withMessages(['domain' => 'Domain must be a non-empty string up to 64 characters.']);
        }
        if ($attributeKey === '' || mb_strlen($attributeKey) > 120) {
            throw ValidationException::withMessages(['attribute_key' => 'Attribute key must be a non-empty string up to 120 characters.']);
        }

        $kind = $this->assertionKind instanceof AssertionKind
            ? $this->assertionKind
            : AssertionKind::tryFrom(mb_strtolower(TextSanitizer::plainText($this->assertionKind)));
        $missing = $this->missingState instanceof MissingDataState
            ? $this->missingState
            : MissingDataState::tryFrom(mb_strtolower(TextSanitizer::plainText($this->missingState)));
        $inference = $this->inferenceLevel instanceof InferenceLevel
            ? $this->inferenceLevel
            : InferenceLevel::tryFrom(mb_strtolower(TextSanitizer::plainText($this->inferenceLevel)));
        $verification = $this->verificationStatus instanceof VerificationStatus
            ? $this->verificationStatus
            : VerificationStatus::tryFrom(mb_strtolower(TextSanitizer::plainText($this->verificationStatus)));

        if ($kind === null || $missing === null || $inference === null || $verification === null) {
            throw ValidationException::withMessages([
                'classification' => 'Invalid assertion_kind, missing_state, inference_level, or verification_status.',
            ]);
        }

        if ($this->confidence !== null && ($this->confidence < 0.0 || $this->confidence > 1.0)) {
            throw ValidationException::withMessages([
                'confidence' => 'Confidence score must be between 0.0 and 1.0.',
            ]);
        }

        // Never auto-verify inferred assertions unless explicitly requested as verified by a human
        $valueText = is_scalar($this->value) ? (string) $this->value : ($this->value !== null ? (string) json_encode($this->value) : null);
        $valueJson = $this->value !== null ? ['value' => $this->value] : null;

        $validFrom = $this->parseDate($this->validFrom);
        $validTo = $this->parseDate($this->validTo);
        $observedAt = $this->parseDate($this->observedAt);
        $extractedAt = $this->parseDate($this->extractedAt) ?? ($inference !== InferenceLevel::Observed ? now() : null);

        /** @var DataAssertion $assertion */
        $assertion = DB::transaction(function () use (
            $domain,
            $attributeKey,
            $kind,
            $missing,
            $inference,
            $verification,
            $valueText,
            $valueJson,
            $validFrom,
            $validTo,
            $observedAt,
            $extractedAt,
        ): DataAssertion {
            $conflictGroupKey = null;

            // Detect conflicting active assertions for the exact same scope without silently overwriting!
            $existingActive = DataAssertion::query()
                ->where('journal_id', $this->journal->id)
                ->where('domain', $domain)
                ->where('attribute_key', $attributeKey)
                ->where('journal_entry_id', $this->entry?->id)
                ->where('subject_entity_id', $this->subjectEntity?->id)
                ->whereNull('invalidated_at')
                ->whereNull('superseded_by_assertion_id')
                ->where('verification_status', '!=', VerificationStatus::Rejected->value)
                ->get();

            $conflicting = $existingActive->filter(
                static fn(DataAssertion $existing): bool => $existing->value_text !== $valueText
                    || $existing->missing_state !== $missing,
            );

            if ($conflicting->isNotEmpty()) {
                $existingKey = $conflicting->first(static fn(DataAssertion $a): bool => $a->conflict_group_key !== null)?->conflict_group_key;
                $conflictGroupKey = $existingKey ?? sprintf(
                    'conflict:%d:%s:%s:%s:%s',
                    $this->journal->id,
                    $domain,
                    $attributeKey,
                    $this->entry !== null ? (string) $this->entry->id : 'global',
                    $this->subjectEntity !== null ? (string) $this->subjectEntity->id : 'self',
                );

                DataAssertion::query()
                    ->whereIn('id', $conflicting->pluck('id')->all())
                    ->whereNull('conflict_group_key')
                    ->update(['conflict_group_key' => $conflictGroupKey]);
            }

            $created = DataAssertion::query()->create([
                'journal_id' => $this->journal->id,
                'journal_entry_id' => $this->entry?->id,
                'assertion_kind' => $kind,
                'domain' => $domain,
                'subject_entity_id' => $this->subjectEntity?->id,
                'attribute_key' => $attributeKey,
                'value_json' => $valueJson,
                'value_text' => $valueText,
                'unit' => $this->unit !== null ? TextSanitizer::nullablePlainText($this->unit) : null,
                'missing_state' => $missing,
                'inference_level' => $inference,
                'verification_status' => $verification,
                'confidence' => $this->confidence,
                'extraction_method' => $this->extractionMethod,
                'valid_from' => $validFrom,
                'valid_to' => $validTo,
                'observed_at' => $observedAt,
                'extracted_at' => $extractedAt,
                'recorded_at' => now(),
                'conflict_group_key' => $conflictGroupKey,
                'version' => 1,
            ]);

            foreach ($this->evidences as $ev) {
                AssertionEvidence::query()->create([
                    'assertion_id' => $created->id,
                    'source_record_id' => $ev['source']->id,
                    'evidence_excerpt' => $ev['excerpt'] ?? $ev['source']->excerpt,
                    'evidence_location' => $ev['location'] ?? null,
                    'relevance_score' => $ev['relevance_score'] ?? null,
                ]);
            }

            return $created;
        });

        $assertion->load(['evidences.sourceRecord', 'subjectEntity']);

        return $assertion;
    }

    private function parseDate(Carbon|string|null $raw): ?Carbon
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
