<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable historical prediction record with post-horizon outcome evaluation.
 *
 * @property int $id
 * @property int $journal_id
 * @property int $user_id
 * @property int|null $model_run_id
 * @property string $prediction_uuid
 * @property string $category
 * @property string $subject_metric
 * @property string $statement
 * @property Carbon $predicted_at
 * @property Carbon|null $window_from
 * @property Carbon|null $window_to
 * @property string $horizon_type
 * @property int $horizon_days
 * @property Carbon $target_date
 * @property float|null $predicted_value
 * @property string|null $predicted_outcome
 * @property float|null $calibrated_probability
 * @property float|null $uncertainty_low
 * @property float|null $uncertainty_high
 * @property float|null $confidence
 * @property string $generation_method
 * @property string $model_identifier
 * @property string $model_version
 * @property bool $is_sufficient_evidence
 * @property int $sample_size
 * @property array<int, mixed>|null $supporting_evidence
 * @property array<int, int>|null $relevant_pattern_ids
 * @property string|null $limitations
 * @property string $validation_status
 * @property float|null $actual_value
 * @property string|null $actual_outcome
 * @property float|null $absolute_error
 * @property float|null $brier_score
 * @property string|null $outcome_classification
 * @property Carbon|null $evaluated_at
 */
final class IntelligencePredictionRecord extends Model
{
    public const array CATEGORIES = [
        'emotional_psychological',
        'health_physical',
        'productivity',
        'habits',
        'goals',
        'social_relational',
        'financial',
    ];

    public const array HORIZON_DAYS = [
        'short' => 7,
        'medium' => 30,
        'long' => 90,
    ];

    public const array GENERATION_METHODS = [
        'statistical_forecast',
        'ml_prediction',
        'llm_hypothesis',
        'scenario_simulation',
    ];

    protected $table = 'intelligence_prediction_records';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'prediction_uuid',
        'category',
        'subject_metric',
        'statement',
        'predicted_at',
        'window_from',
        'window_to',
        'horizon_type',
        'horizon_days',
        'target_date',
        'predicted_value',
        'predicted_outcome',
        'calibrated_probability',
        'uncertainty_low',
        'uncertainty_high',
        'confidence',
        'generation_method',
        'model_identifier',
        'model_version',
        'is_sufficient_evidence',
        'sample_size',
        'supporting_evidence',
        'relevant_pattern_ids',
        'limitations',
        'validation_status',
        'actual_value',
        'actual_outcome',
        'absolute_error',
        'brier_score',
        'outcome_classification',
        'evaluated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'predicted_at' => 'datetime',
            'window_from' => 'date',
            'window_to' => 'date',
            'horizon_days' => 'integer',
            'target_date' => 'date',
            'predicted_value' => 'float',
            'calibrated_probability' => 'float',
            'uncertainty_low' => 'float',
            'uncertainty_high' => 'float',
            'confidence' => 'float',
            'is_sufficient_evidence' => 'boolean',
            'sample_size' => 'integer',
            'supporting_evidence' => 'array',
            'relevant_pattern_ids' => 'array',
            'actual_value' => 'float',
            'absolute_error' => 'float',
            'brier_score' => 'float',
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
