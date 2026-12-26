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
 * @property int|null $loop_id
 * @property string $title
 * @property string $observed_problem
 * @property array<int, array<string, mixed>>|null $supporting_evidence
 * @property string $proposed_intervention
 * @property string $expected_outcome
 * @property string $measurement_criteria
 * @property int $evaluation_days
 * @property string $status
 * @property Carbon|null $started_at
 * @property Carbon|null $ends_at
 * @property string|null $actual_outcome
 * @property int|null $outcome_rating
 * @property Carbon|null $evaluated_at
 */
final class IntelligenceBehavioralExperiment extends Model
{
    public const array STATUSES = [
        'suggested',
        'adopted',
        'completed',
        'abandoned',
        'dismissed',
    ];

    protected $table = 'intelligence_behavioral_experiments';

    protected $fillable = [
        'journal_id',
        'user_id',
        'loop_id',
        'title',
        'observed_problem',
        'supporting_evidence',
        'proposed_intervention',
        'expected_outcome',
        'measurement_criteria',
        'evaluation_days',
        'status',
        'started_at',
        'ends_at',
        'actual_outcome',
        'outcome_rating',
        'evaluated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'supporting_evidence' => 'array',
            'evaluation_days' => 'integer',
            'started_at' => 'date',
            'ends_at' => 'date',
            'outcome_rating' => 'integer',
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

    /**
     * @return BelongsTo<IntelligenceBehavioralLoop, $this>
     */
    public function loop(): BelongsTo
    {
        return $this->belongsTo(IntelligenceBehavioralLoop::class, 'loop_id');
    }
}
