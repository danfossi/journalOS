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
 * @property int $user_id
 * @property string $model_key
 * @property string $name
 * @property string $domain
 * @property string $task_type
 * @property string $algorithm
 * @property string $framework
 * @property string $status
 * @property int|null $active_version_id
 * @property array<string, mixed>|null $config
 * @property array<int, string>|array<string, mixed>|null $feature_schema
 * @property int $min_samples_required
 * @property Carbon|null $last_trained_at
 * @property Carbon|null $last_evaluated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class MlModel extends Model
{
    public const array STATUSES = [
        'experimental',
        'training',
        'evaluating',
        'candidate',
        'active',
        'deprecated',
        'failed',
    ];

    public const array TASK_TYPES = [
        'classification',
        'regression',
        'clustering',
        'anomaly_detection',
        'forecasting',
        'similarity',
    ];

    protected $table = 'ml_models';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_key',
        'name',
        'domain',
        'task_type',
        'algorithm',
        'framework',
        'status',
        'active_version_id',
        'config',
        'feature_schema',
        'min_samples_required',
        'last_trained_at',
        'last_evaluated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'feature_schema' => 'array',
            'min_samples_required' => 'integer',
            'last_trained_at' => 'datetime',
            'last_evaluated_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MlModelVersion, $this>
     */
    public function activeVersion(): BelongsTo
    {
        return $this->belongsTo(MlModelVersion::class, 'active_version_id');
    }

    /**
     * @return HasMany<MlModelVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(MlModelVersion::class, 'ml_model_id');
    }

    /**
     * @return HasMany<MlTrainingRun, $this>
     */
    public function trainingRuns(): HasMany
    {
        return $this->hasMany(MlTrainingRun::class, 'ml_model_id');
    }

    /**
     * @return HasMany<MlPrediction, $this>
     */
    public function predictions(): HasMany
    {
        return $this->hasMany(MlPrediction::class, 'ml_model_id');
    }
}
