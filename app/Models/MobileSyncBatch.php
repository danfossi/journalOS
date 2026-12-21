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
 * @property int $mobile_device_id
 * @property string $batch_uid
 * @property string $schema_version
 * @property string $status
 * @property int $submitted_count
 * @property int $accepted_count
 * @property int $duplicate_count
 * @property int $rejected_count
 * @property int $processed_count
 * @property array<int, string>|null $accepted_event_ids
 * @property array<int, string>|null $duplicate_event_ids
 * @property array<int, array<string, mixed>>|null $rejected_records
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class MobileSyncBatch extends Model
{
    protected $table = 'mobile_sync_batches';

    protected $fillable = [
        'journal_id',
        'mobile_device_id',
        'batch_uid',
        'schema_version',
        'status',
        'submitted_count',
        'accepted_count',
        'duplicate_count',
        'rejected_count',
        'processed_count',
        'accepted_event_ids',
        'duplicate_event_ids',
        'rejected_records',
        'received_at',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_count' => 'integer',
            'accepted_count' => 'integer',
            'duplicate_count' => 'integer',
            'rejected_count' => 'integer',
            'processed_count' => 'integer',
            'accepted_event_ids' => 'array',
            'duplicate_event_ids' => 'array',
            'rejected_records' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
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
     * @return HasMany<MobileEvidenceItem, $this>
     */
    public function evidenceItems(): HasMany
    {
        return $this->hasMany(MobileEvidenceItem::class);
    }
}
