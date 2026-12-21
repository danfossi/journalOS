<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property string|null $insight_key
 * @property string $category
 * @property string $title
 * @property string $description
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property array<string, mixed>|null $supporting_data
 * @property array<int, array<string, mixed>>|null $evidence_references
 * @property int $sample_size
 * @property float|null $confidence
 * @property string $inference_level
 * @property array<int, string>|null $alternative_explanations
 * @property array<int, string>|null $related_domains
 * @property string $status
 * @property Carbon $generated_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class LifeInsight extends Model
{
    public const array CATEGORIES = [
        'pattern',
        'correlation',
        'trend',
        'anomaly',
        'positive_impact',
        'negative_impact',
        'goal_alignment',
        'decision_outcome',
        'prediction',
    ];

    protected $table = 'life_insights';

    protected $fillable = [
        'journal_id',
        'insight_key',
        'category',
        'title',
        'description',
        'period_start',
        'period_end',
        'supporting_data',
        'evidence_references',
        'sample_size',
        'confidence',
        'inference_level',
        'alternative_explanations',
        'related_domains',
        'status',
        'generated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'supporting_data' => 'array',
            'evidence_references' => 'array',
            'sample_size' => 'integer',
            'confidence' => 'float',
            'alternative_explanations' => 'array',
            'related_domains' => 'array',
            'generated_at' => 'datetime',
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
