<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property Carbon $snapshot_date
 * @property float $total_assets
 * @property float $total_liabilities
 * @property float $net_worth
 * @property string $currency
 * @property array<string, mixed>|null $breakdown
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class NetWorthSnapshot extends Model
{
    protected $table = 'net_worth_snapshots';

    protected $fillable = [
        'journal_id',
        'snapshot_date',
        'total_assets',
        'total_liabilities',
        'net_worth',
        'currency',
        'breakdown',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'total_assets' => 'float',
            'total_liabilities' => 'float',
            'net_worth' => 'float',
            'breakdown' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
