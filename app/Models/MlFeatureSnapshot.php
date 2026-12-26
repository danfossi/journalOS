<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property string $snapshot_uuid
 * @property string $feature_schema_version
 * @property Carbon|null $window_from
 * @property Carbon|null $window_to
 * @property int $row_count
 * @property array<int, string> $feature_keys
 * @property array<string, float> $coverage_stats
 * @property string $content_sha256
 * @property Carbon $computed_at
 */
final class MlFeatureSnapshot extends Model
{
    protected $table = 'ml_feature_snapshots';

    protected $fillable = [
        'journal_id',
        'snapshot_uuid',
        'feature_schema_version',
        'window_from',
        'window_to',
        'row_count',
        'feature_keys',
        'coverage_stats',
        'content_sha256',
        'computed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'window_from' => 'date',
            'window_to' => 'date',
            'row_count' => 'integer',
            'feature_keys' => 'array',
            'coverage_stats' => 'array',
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
