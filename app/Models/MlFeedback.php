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
 * @property int|null $ml_prediction_id
 * @property int|null $ml_model_id
 * @property string $feedback_type
 * @property string|null $corrected_label
 * @property float|null $corrected_value
 * @property string|null $note
 * @property bool $is_eligible_for_training
 * @property Carbon|null $reviewed_at
 */
final class MlFeedback extends Model
{
    public const array FEEDBACK_TYPES = [
        'confirm',
        'reject',
        'correct',
        'irrelevant',
        'data_issue',
    ];

    protected $table = 'ml_feedback';

    protected $fillable = [
        'journal_id',
        'user_id',
        'ml_prediction_id',
        'ml_model_id',
        'feedback_type',
        'corrected_label',
        'corrected_value',
        'note',
        'is_eligible_for_training',
        'reviewed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'corrected_value' => 'float',
            'is_eligible_for_training' => 'boolean',
            'reviewed_at' => 'datetime',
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
     * @return BelongsTo<MlPrediction, $this>
     */
    public function prediction(): BelongsTo
    {
        return $this->belongsTo(MlPrediction::class, 'ml_prediction_id');
    }
}
