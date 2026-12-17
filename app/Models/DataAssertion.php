<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AssertionKind;
use App\Enums\InferenceLevel;
use App\Enums\MissingDataState;
use App\Enums\VerificationStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $journal_entry_id
 * @property AssertionKind $assertion_kind
 * @property string $domain
 * @property int|null $subject_entity_id
 * @property string $attribute_key
 * @property mixed $value_json
 * @property string|null $value_text
 * @property string|null $unit
 * @property MissingDataState $missing_state
 * @property InferenceLevel $inference_level
 * @property VerificationStatus $verification_status
 * @property float|null $confidence
 * @property string|null $extraction_method
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_to
 * @property Carbon|null $observed_at
 * @property Carbon|null $extracted_at
 * @property Carbon|null $recorded_at
 * @property int|null $superseded_by_assertion_id
 * @property Carbon|null $invalidated_at
 * @property string|null $invalidation_reason
 * @property string|null $conflict_group_key
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class DataAssertion extends Model
{
    protected $table = 'data_assertions';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'assertion_kind',
        'domain',
        'subject_entity_id',
        'attribute_key',
        'value_json',
        'value_text',
        'unit',
        'missing_state',
        'inference_level',
        'verification_status',
        'confidence',
        'extraction_method',
        'valid_from',
        'valid_to',
        'observed_at',
        'extracted_at',
        'recorded_at',
        'superseded_by_assertion_id',
        'invalidated_at',
        'invalidation_reason',
        'conflict_group_key',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assertion_kind' => AssertionKind::class,
            'value_json' => 'array',
            'missing_state' => MissingDataState::class,
            'inference_level' => InferenceLevel::class,
            'verification_status' => VerificationStatus::class,
            'confidence' => 'float',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
            'observed_at' => 'datetime',
            'extracted_at' => 'datetime',
            'recorded_at' => 'datetime',
            'invalidated_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<JournalEntity, $this>
     */
    public function subjectEntity(): BelongsTo
    {
        return $this->belongsTo(JournalEntity::class, 'subject_entity_id');
    }

    /**
     * @return HasMany<AssertionEvidence, $this>
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(AssertionEvidence::class, 'assertion_id');
    }

    /**
     * @return HasMany<AssertionRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(AssertionRevision::class, 'assertion_id')->orderByDesc('version');
    }

    public function isActive(): bool
    {
        return $this->invalidated_at === null
            && $this->superseded_by_assertion_id === null
            && $this->verification_status !== VerificationStatus::Rejected;
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshotState(): array
    {
        return [
            'assertion_kind' => $this->assertion_kind->value,
            'domain' => $this->domain,
            'subject_entity_id' => $this->subject_entity_id,
            'attribute_key' => $this->attribute_key,
            'value_json' => $this->value_json,
            'value_text' => $this->value_text,
            'unit' => $this->unit,
            'missing_state' => $this->missing_state->value,
            'inference_level' => $this->inference_level->value,
            'verification_status' => $this->verification_status->value,
            'confidence' => $this->confidence,
            'valid_from' => $this->valid_from?->toIso8601String(),
            'valid_to' => $this->valid_to?->toIso8601String(),
            'invalidated_at' => $this->invalidated_at?->toIso8601String(),
            'invalidation_reason' => $this->invalidation_reason,
            'conflict_group_key' => $this->conflict_group_key,
            'version' => $this->version,
        ];
    }
}
