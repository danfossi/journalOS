<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $journal_id
 * @property string $source_type
 * @property string $source_identifier
 * @property Carbon|null $source_timestamp
 * @property Carbon|null $recorded_at
 * @property string|null $title
 * @property string|null $excerpt
 * @property string|null $content_hash
 * @property array<string, mixed>|null $metadata
 * @property bool $is_deleted
 * @property Carbon|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class SourceRecord extends Model
{
    public const array SOURCE_TYPES = [
        'manual',
        'journal_note',
        'whatsapp',
        'sms',
        'email',
        'photo',
        'calendar',
        'wearable',
        'bank',
        'document',
        'web',
        'mobile_agent',
        'health_connect',
        'gps_location',
        'call_log',
        'app_usage',
        'connector',
        'other',
    ];

    protected $table = 'source_records';

    protected $fillable = [
        'journal_id',
        'source_type',
        'source_identifier',
        'source_timestamp',
        'recorded_at',
        'title',
        'excerpt',
        'content_hash',
        'metadata',
        'is_deleted',
        'deleted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_timestamp' => 'datetime',
            'recorded_at' => 'datetime',
            'metadata' => 'array',
            'is_deleted' => 'boolean',
            'deleted_at' => 'datetime',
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
     * @return HasMany<AssertionEvidence, $this>
     */
    public function assertionEvidences(): HasMany
    {
        return $this->hasMany(AssertionEvidence::class, 'source_record_id');
    }

    /**
     * @return HasMany<LifeEventSource, $this>
     */
    public function lifeEventSources(): HasMany
    {
        return $this->hasMany(LifeEventSource::class, 'source_record_id');
    }

    /**
     * @return HasMany<JournalAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(JournalAttachment::class, 'source_record_id');
    }
}
