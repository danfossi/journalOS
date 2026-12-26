<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ml_model_id
 * @property int $journal_id
 * @property int $version
 * @property string $status
 * @property string|null $artifact_path
 * @property string|null $artifact_sha256
 * @property string|null $artifact_hmac
 * @property int $artifact_bytes
 * @property string $feature_schema_version
 * @property array<string, mixed>|null $hyperparameters
 * @property array<string, mixed>|null $training_summary
 * @property array<string, mixed>|null $evaluation_metrics
 * @property array<string, mixed>|null $baseline_metrics
 * @property bool $beats_baseline
 * @property Carbon|null $promoted_at
 * @property Carbon|null $rolled_back_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class MlModelVersion extends Model
{
    public const array STATUSES = [
        'candidate',
        'active',
        'deprecated',
        'rolled_back',
        'failed',
    ];

    protected $table = 'ml_model_versions';

    protected $fillable = [
        'ml_model_id',
        'journal_id',
        'version',
        'status',
        'artifact_path',
        'artifact_sha256',
        'artifact_hmac',
        'artifact_bytes',
        'feature_schema_version',
        'hyperparameters',
        'training_summary',
        'evaluation_metrics',
        'baseline_metrics',
        'beats_baseline',
        'promoted_at',
        'rolled_back_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'artifact_bytes' => 'integer',
            'hyperparameters' => 'array',
            'training_summary' => 'array',
            'evaluation_metrics' => 'array',
            'baseline_metrics' => 'array',
            'beats_baseline' => 'boolean',
            'promoted_at' => 'datetime',
            'rolled_back_at' => 'datetime',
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
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
