<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\TemporalPrecision;
use App\Enums\VerificationStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $journal_entry_id
 * @property string $event_type
 * @property string $name
 * @property string|null $description
 * @property Carbon|null $event_date
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property int|null $duration_minutes
 * @property TemporalPrecision $temporal_precision
 * @property string|null $date_uncertainty
 * @property string|null $timezone
 * @property EventStatus $status
 * @property InferenceLevel $inference_level
 * @property VerificationStatus $verification_status
 * @property float|null $confidence
 * @property string|null $extraction_method
 * @property Carbon|null $source_recorded_at
 * @property Carbon|null $extracted_at
 * @property array<int, string>|null $related_modules
 * @property array<string, mixed>|null $metadata
 * @property int|null $merged_into_event_id
 * @property string|null $conflict_group_key
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class LifeEvent extends Model
{
    public const array EVENT_TYPES = [
        'workout',
        'meeting',
        'dinner',
        'meal',
        'trip',
        'social',
        'purchase',
        'hobby',
        'work',
        'health',
        'milestone',
        'achievement',
        'difficulty',
        'concert',
        'motorsport',
        'other',
    ];

    protected $table = 'life_events';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'event_type',
        'name',
        'description',
        'event_date',
        'started_at',
        'ended_at',
        'duration_minutes',
        'temporal_precision',
        'date_uncertainty',
        'timezone',
        'status',
        'inference_level',
        'verification_status',
        'confidence',
        'extraction_method',
        'source_recorded_at',
        'extracted_at',
        'related_modules',
        'metadata',
        'merged_into_event_id',
        'conflict_group_key',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'duration_minutes' => 'integer',
            'temporal_precision' => TemporalPrecision::class,
            'status' => EventStatus::class,
            'inference_level' => InferenceLevel::class,
            'verification_status' => VerificationStatus::class,
            'confidence' => 'float',
            'source_recorded_at' => 'datetime',
            'extracted_at' => 'datetime',
            'related_modules' => 'array',
            'metadata' => 'array',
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
     * @return BelongsTo<self, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_event_id');
    }

    /**
     * @return HasMany<LifeEventSource, $this>
     */
    public function eventSources(): HasMany
    {
        return $this->hasMany(LifeEventSource::class, 'life_event_id');
    }

    /**
     * @return BelongsToMany<JournalEntity, $this>
     */
    public function entities(): BelongsToMany
    {
        return $this->belongsToMany(JournalEntity::class, 'life_event_entities', 'life_event_id', 'entity_id')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<LifeEventRelation, $this>
     */
    public function outgoingRelations(): HasMany
    {
        return $this->hasMany(LifeEventRelation::class, 'source_event_id');
    }

    /**
     * @return HasMany<LifeEventRelation, $this>
     */
    public function incomingRelations(): HasMany
    {
        return $this->hasMany(LifeEventRelation::class, 'target_event_id');
    }

    /**
     * @return HasMany<LifeEventRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(LifeEventRevision::class, 'life_event_id')->orderByDesc('version');
    }

    /**
     * @return HasMany<JournalAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(JournalAttachment::class, 'life_event_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshotState(): array
    {
        return [
            'event_type' => $this->event_type,
            'name' => $this->name,
            'description' => $this->description,
            'event_date' => $this->event_date?->format('Y-m-d'),
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'duration_minutes' => $this->duration_minutes,
            'temporal_precision' => $this->temporal_precision->value,
            'date_uncertainty' => $this->date_uncertainty,
            'status' => $this->status->value,
            'inference_level' => $this->inference_level->value,
            'verification_status' => $this->verification_status->value,
            'confidence' => $this->confidence,
            'related_modules' => $this->related_modules,
            'merged_into_event_id' => $this->merged_into_event_id,
            'conflict_group_key' => $this->conflict_group_key,
            'version' => $this->version,
        ];
    }
}
