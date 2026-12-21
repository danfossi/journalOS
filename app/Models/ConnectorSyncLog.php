<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_connector_id
 * @property int $journal_id
 * @property string $status
 * @property string $trigger_type
 * @property int $items_processed
 * @property int $items_created
 * @property int $items_skipped_duplicate
 * @property int $items_failed
 * @property string|null $summary
 * @property array<string, mixed>|null $error_details
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class ConnectorSyncLog extends Model
{
    protected $table = 'connector_sync_logs';

    protected $fillable = [
        'journal_connector_id',
        'journal_id',
        'status',
        'trigger_type',
        'items_processed',
        'items_created',
        'items_skipped_duplicate',
        'items_failed',
        'summary',
        'error_details',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items_processed' => 'integer',
            'items_created' => 'integer',
            'items_skipped_duplicate' => 'integer',
            'items_failed' => 'integer',
            'error_details' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JournalConnector, $this>
     */
    public function connector(): BelongsTo
    {
        return $this->belongsTo(JournalConnector::class, 'journal_connector_id');
    }
}
