<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ml_model_id
 * @property int|null $ml_model_version_id
 * @property int $journal_id
 * @property int $user_id
 * @property string $run_uuid
 * @property string $status
 * @property string $trigger_source
 * @property int $sample_count
 * @property int $train_count
 * @property int $validation_count
 * @property string $split_strategy
 * @property Carbon|null $window_from
 * @property Carbon|null $window_to
 * @property int|null $duration_ms
 * @property float|null $memory_peak_mb
 * @property array<int, string>|null $logs
 * @property string|null $error_message
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class MlTrainingRun extends Model
{
    public const array STATUSES = [
        'queued',
        'running',
        'completed',
        'failed',
        'cancelled',
    ];

    protected $table = 'ml_training_runs';

    protected $fillable = [
        'ml_model_id',
        'ml_model_version_id',
        'journal_id',
        'user_id',
        'run_uuid',
        'status',
        'trigger_source',
        'sample_count',
        'train_count',
        'validation_count',
        'split_strategy',
        'window_from',
        'window_to',
        'duration_ms',
        'memory_peak_mb',
        'logs',
        'error_message',
        'started_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sample_count' => 'integer',
            'train_count' => 'integer',
            'validation_count' => 'integer',
            'window_from' => 'date',
            'window_to' => 'date',
            'duration_ms' => 'integer',
            'memory_peak_mb' => 'float',
            'logs' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MlModel, $this>
     */
    public function model(): BelongsTo
    {
        return $this->belongsTo(MlModel::class, 'ml_model_id');
    }

    /**
     * @return BelongsTo<MlModelVersion, $this>
     */
    public function modelVersion(): BelongsTo
    {
        return $this->belongsTo(MlModelVersion::class, 'ml_model_version_id');
    }
}
