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
 * @property string $diagnostic_type
 * @property string $severity
 * @property string|null $collector_id
 * @property string $summary
 * @property array<string, mixed>|null $payload
 * @property Carbon $reported_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class MobileDeviceDiagnostic extends Model
{
    public const array DIAGNOSTIC_TYPES = [
        'collector_status',
        'permission_change',
        'sync_failure',
        'app_error',
        'capability_change',
    ];

    public const array SEVERITIES = ['info', 'warning', 'error', 'critical'];

    protected $table = 'mobile_device_diagnostics';

    protected $fillable = [
        'journal_id',
        'mobile_device_id',
        'diagnostic_type',
        'severity',
        'collector_id',
        'summary',
        'payload',
        'reported_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'reported_at' => 'datetime',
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
