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
 * @property int $ml_model_id
 * @property int|null $ml_model_version_id
 * @property int|null $ml_training_run_id
 * @property string $prediction_uuid
 * @property string $prediction_type
 * @property string $domain
 * @property string|null $target_metric
 * @property Carbon|null $target_date
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property float|null $predicted_value
 * @property string|null $predicted_label
 * @property float|null $calibrated_probability
 * @property float|null $uncertainty_low
 * @property float|null $uncertainty_high
 * @property float|null $confidence
 * @property array<string, float>|null $feature_importances
 * @property string|null $explanation_text
 * @property array<int, string>|null $evidence_references
 * @property string|null $limitations
 * @property string $validation_status
 * @property float|null $actual_value
 * @property string|null $actual_label
 * @property float|null $absolute_error
 * @property Carbon|null $evaluated_at
 * @property Carbon $predicted_at
 */
final class MlPrediction extends Model
{
    public const array VALIDATION_STATUSES = [
        'unverified',
        'confirmed',
        'rejected',
        'evaluated',
    ];

    protected $table = 'ml_predictions';

    protected $fillable = [
        'journal_id',
        'user_id',
        'ml_model_id',
        'ml_model_version_id',
        'ml_training_run_id',
        'prediction_uuid',
        'prediction_type',
        'domain',
        'target_metric',
        'target_date',
        'subject_type',
        'subject_id',
        'predicted_value',
        'predicted_label',
        'calibrated_probability',
        'uncertainty_low',
        'uncertainty_high',
        'confidence',
        'feature_importances',
        'explanation_text',
        'evidence_references',
        'limitations',
        'validation_status',
        'actual_value',
        'actual_label',
        'absolute_error',
        'evaluated_at',
        'predicted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'predicted_value' => 'float',
            'calibrated_probability' => 'float',
            'uncertainty_low' => 'float',
            'uncertainty_high' => 'float',
            'confidence' => 'float',
            'feature_importances' => 'array',
            'evidence_references' => 'array',
            'actual_value' => 'float',
            'absolute_error' => 'float',
            'evaluated_at' => 'datetime',
            'predicted_at' => 'datetime',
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
