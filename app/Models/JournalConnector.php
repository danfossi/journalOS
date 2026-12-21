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
 * @property string $provider_key
 * @property string $name
 * @property string $status
 * @property array<string, mixed>|null $config
 * @property string|null $webhook_secret
 * @property string $sync_schedule
 * @property Carbon|null $last_synced_at
 * @property string|null $last_status
 * @property string|null $last_error
 * @property int $items_imported_total
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalConnector extends Model
{
    protected $table = 'journal_connectors';

    protected $fillable = [
        'journal_id',
        'provider_key',
        'name',
        'status',
        'config',
        'webhook_secret',
        'sync_schedule',
        'last_synced_at',
        'last_status',
        'last_error',
        'items_imported_total',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config' => 'encrypted:array',
            'webhook_secret' => 'encrypted',
            'last_synced_at' => 'datetime',
            'items_imported_total' => 'integer',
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
     * @return HasMany<ConnectorSyncLog, $this>
     */
    public function syncLogs(): HasMany
    {
        return $this->hasMany(ConnectorSyncLog::class);
    }
}
