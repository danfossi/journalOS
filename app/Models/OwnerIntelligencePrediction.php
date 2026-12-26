<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OwnerIntelligencePrediction extends Model
{
    protected $table = 'owner_intelligence_predictions';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'prediction_key',
        'prediction_type',
        'title',
        'description',
        'is_sufficient_evidence',
        'estimated_probability',
        'horizon_days',
        'confidence',
        'sample_size',
        'supporting_evidence',
        'limitations',
        'recalculated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_sufficient_evidence' => 'boolean',
            'estimated_probability' => 'float',
            'horizon_days' => 'integer',
            'confidence' => 'float',
            'sample_size' => 'integer',
            'supporting_evidence' => 'array',
            'recalculated_at' => 'datetime',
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
