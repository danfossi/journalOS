<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $mobile_device_id
 * @property string $collector_id
 * @property string|null $cursor_token
 * @property string|null $last_event_id
 * @property Carbon|null $last_occurred_at
 * @property Carbon $last_synced_at
 * @property int $records_synced_total
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class MobileSyncCheckpoint extends Model
{
    protected $table = 'mobile_sync_checkpoints';

    protected $fillable = [
        'journal_id',
        'mobile_device_id',
        'collector_id',
        'cursor_token',
        'last_event_id',
        'last_occurred_at',
        'last_synced_at',
        'records_synced_total',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_occurred_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'records_synced_total' => 'integer',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<MobileDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(MobileDevice::class, 'mobile_device_id');
    }
}
