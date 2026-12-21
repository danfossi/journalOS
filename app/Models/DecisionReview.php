<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $decision_id
 * @property int $journal_id
 * @property int|null $interval_days
 * @property Carbon|null $scheduled_for
 * @property Carbon|null $reviewed_at
 * @property string $status
 * @property string|null $actual_outcome
 * @property string|null $expectation_comparison
 * @property int|null $outcome_score
 * @property string|null $lessons_learned
 * @property bool|null $would_decide_again
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class DecisionReview extends Model
{
    protected $table = 'decision_reviews';

    protected $fillable = [
        'decision_id',
        'journal_id',
        'interval_days',
        'scheduled_for',
        'reviewed_at',
        'status',
        'actual_outcome',
        'expectation_comparison',
        'outcome_score',
        'lessons_learned',
        'would_decide_again',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_days' => 'integer',
            'scheduled_for' => 'date',
            'reviewed_at' => 'datetime',
            'outcome_score' => 'integer',
            'would_decide_again' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Decision, $this>
     */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(Decision::class);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
