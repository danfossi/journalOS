<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $mobile_device_id
 * @property int|null $mobile_sync_batch_id
 * @property int|null $source_record_id
 * @property int|null $journal_entry_id
 * @property int|null $life_event_id
 * @property string $event_id
 * @property string $schema_version
 * @property string $collector_id
 * @property string $source_type
 * @property string|null $source_id
 * @property string $acquisition_method
 * @property string $completeness_level
 * @property Carbon|null $source_timestamp
 * @property Carbon|null $occurred_at
 * @property Carbon|null $recorded_at
 * @property Carbon|null $extracted_at
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 * @property string|null $timezone
 * @property array<string, mixed> $payload
 * @property array<string, mixed>|null $metadata
 * @property float|null $confidence
 * @property string|null $extraction_method
 * @property string|null $evidence_reference
 * @property string $inference_level
 * @property string $verification_status
 * @property string|null $content_hash
 * @property array<int, array<string, mixed>>|null $attachments
 * @property array<int, array<string, mixed>>|null $relationships
 * @property string $processing_status
 * @property string|null $processing_notes
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class MobileEvidenceItem extends Model
{
    public const string SCHEMA_VERSION = '1.0';

    public const array SUPPORTED_SCHEMA_VERSIONS = ['1.0', 'mobile-evidence-v1'];

    public const array INFERENCE_LEVELS = ['observed', 'extracted', 'inferred', 'calculated'];

    public const array VERIFICATION_STATUSES = ['unverified', 'verified', 'rejected'];

    public const array COMPLETENESS_LEVELS = ['complete', 'partial_notification', 'summary', 'sampled'];

    protected $table = 'mobile_evidence_items';

    protected $fillable = [
        'journal_id',
        'mobile_device_id',
        'mobile_sync_batch_id',
        'source_record_id',
        'journal_entry_id',
        'life_event_id',
        'event_id',
        'schema_version',
        'collector_id',
        'source_type',
        'source_id',
        'acquisition_method',
        'completeness_level',
        'source_timestamp',
        'occurred_at',
        'recorded_at',
        'extracted_at',
        'received_at',
        'processed_at',
        'synthesized_at',
        'timezone',
        'payload',
        'metadata',
        'confidence',
        'extraction_method',
        'evidence_reference',
        'inference_level',
        'verification_status',
        'content_hash',
        'attachments',
        'relationships',
        'processing_status',
        'processing_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_timestamp' => 'datetime',
            'occurred_at' => 'datetime',
            'recorded_at' => 'datetime',
            'extracted_at' => 'datetime',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
            'synthesized_at' => 'datetime',
            'payload' => 'array',
            'metadata' => 'array',
            'confidence' => 'float',
            'attachments' => 'array',
            'relationships' => 'array',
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
     * @return BelongsTo<MobileDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(MobileDevice::class, 'mobile_device_id');
    }

    /**
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<LifeEvent, $this>
     */
    public function lifeEvent(): BelongsTo
    {
        return $this->belongsTo(LifeEvent::class);
    }
}
