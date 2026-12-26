<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $user_id
 * @property string $domain_category
 * @property string $horizon_type
 * @property string $model_identifier
 * @property string $model_version
 * @property int $evaluated_count
 * @property float|null $accuracy_rate
 * @property float|null $mean_absolute_error
 * @property float|null $mean_brier_score
 * @property int $false_positives
 * @property int $false_negatives
 * @property bool $drift_detected
 * @property float|null $drift_score
 * @property array<int, array<string, mixed>>|null $calibration_buckets
 * @property Carbon $evaluated_at
 */
final class IntelligenceModelEvaluation extends Model
{
    protected $table = 'intelligence_model_evaluations';

    protected $fillable = [
        'journal_id',
        'user_id',
        'domain_category',
        'horizon_type',
        'model_identifier',
        'model_version',
        'evaluated_count',
        'accuracy_rate',
        'mean_absolute_error',
        'mean_brier_score',
        'false_positives',
        'false_negatives',
        'drift_detected',
        'drift_score',
        'calibration_buckets',
        'evaluated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'evaluated_count' => 'integer',
            'accuracy_rate' => 'float',
            'mean_absolute_error' => 'float',
            'mean_brier_score' => 'float',
            'false_positives' => 'integer',
            'false_negatives' => 'integer',
            'drift_detected' => 'boolean',
            'drift_score' => 'float',
            'calibration_buckets' => 'array',
            'evaluated_at' => 'datetime',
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
