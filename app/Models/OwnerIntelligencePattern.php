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
 * @property int|null $model_run_id
 * @property string $pattern_type
 * @property string $pattern_category
 * @property string $pattern_key
 * @property string $title
 * @property string|null $description
 * @property array<int, string>|null $sequence_steps
 * @property array<int, string>|null $related_domains
 * @property array<int, string>|null $involved_metrics
 * @property array<string, mixed>|null $trigger_conditions
 * @property array<string, mixed>|null $observed_consequences
 * @property int $occurrences_count
 * @property int $sample_size
 * @property float|null $confidence
 * @property array<string, mixed>|null $statistical_significance
 * @property array<int, string>|null $alternative_explanations
 * @property array<string, mixed>|null $contradictory_observations
 * @property string $classification
 * @property string $verification_status
 * @property string $lifecycle_status
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property array<int, string>|null $evidence_dates
 * @property array<int, array<string, mixed>>|null $supporting_evidence
 * @property float|null $novelty_score
 * @property int $version
 * @property array<int, array<string, mixed>>|null $history
 * @property Carbon|null $reviewed_at
 * @property string|null $user_note
 * @property array<string, mixed>|null $metadata
 */
final class OwnerIntelligencePattern extends Model
{
    public const array CATEGORIES = [
        'temporal',
        'behavioral',
        'emotional',
        'productivity',
        'social',
        'health_recovery',
        'environmental',
        'financial',
        'habit_dynamics',
        'cross_domain',
    ];

    public const array LIFECYCLE_STATUSES = [
        'discovered',
        'under_review',
        'validated',
        'rejected',
        'active',
        'dormant',
    ];

    protected $table = 'owner_intelligence_patterns';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'pattern_type',
        'pattern_category',
        'pattern_key',
        'title',
        'description',
        'sequence_steps',
        'related_domains',
        'involved_metrics',
        'trigger_conditions',
        'observed_consequences',
        'occurrences_count',
        'sample_size',
        'confidence',
        'statistical_significance',
        'alternative_explanations',
        'contradictory_observations',
        'classification',
        'verification_status',
        'lifecycle_status',
        'first_seen_at',
        'last_seen_at',
        'evidence_dates',
        'supporting_evidence',
        'novelty_score',
        'version',
        'history',
        'reviewed_at',
        'user_note',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence_steps' => 'array',
            'related_domains' => 'array',
            'involved_metrics' => 'array',
            'trigger_conditions' => 'array',
            'observed_consequences' => 'array',
            'occurrences_count' => 'integer',
            'sample_size' => 'integer',
            'confidence' => 'float',
            'statistical_significance' => 'array',
            'alternative_explanations' => 'array',
            'contradictory_observations' => 'array',
            'first_seen_at' => 'date',
            'last_seen_at' => 'date',
            'evidence_dates' => 'array',
            'supporting_evidence' => 'array',
            'novelty_score' => 'float',
            'version' => 'integer',
            'history' => 'array',
            'reviewed_at' => 'datetime',
            'metadata' => 'array',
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
