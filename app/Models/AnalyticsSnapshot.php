<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property string $period_type
 * @property Carbon $from_date
 * @property Carbon $to_date
 * @property string $methodology_version
 * @property string $input_hash
 * @property array<string, mixed> $payload
 * @property Carbon $computed_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class AnalyticsSnapshot extends Model
{
    protected $table = 'analytics_snapshots';

    protected $fillable = [
        'journal_id',
        'period_type',
        'from_date',
        'to_date',
        'methodology_version',
        'input_hash',
        'payload',
        'computed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'payload' => 'array',
            'computed_at' => 'datetime',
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
