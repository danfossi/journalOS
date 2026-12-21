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
 * @property int|null $journal_entry_id
 * @property string $title
 * @property Carbon $decided_at
 * @property string $domain
 * @property string $status
 * @property string|null $context
 * @property string|null $problem
 * @property array<int, string>|null $alternatives
 * @property string|null $selected_option
 * @property string|null $reasoning
 * @property string|null $expected_outcomes
 * @property string|null $risks
 * @property string|null $actual_outcomes
 * @property string|null $lessons_learned
 * @property string|null $outcome_alignment
 * @property float|null $confidence
 * @property array<int, string>|null $related_people
 * @property array<int, int>|null $related_event_ids
 * @property string|null $related_project
 * @property array<int, int>|null $review_intervals_days
 * @property Carbon|null $next_review_date
 * @property int|null $source_record_id
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class Decision extends Model
{
    public const array DOMAINS = [
        'career',
        'personal',
        'finance',
        'health',
        'relationships',
        'education',
        'projects',
        'lifestyle',
    ];

    public const array STATUSES = [
        'decided',
        'in_progress',
        'reviewed',
        'reversed',
        'deferred',
    ];

    public const array ALIGNMENTS = [
        'exceeded',
        'matched',
        'partial',
        'diverged',
        'unexpected',
    ];

    protected $table = 'decisions';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'title',
        'decided_at',
        'domain',
        'status',
        'context',
        'problem',
        'alternatives',
        'selected_option',
        'reasoning',
        'expected_outcomes',
        'risks',
        'actual_outcomes',
        'lessons_learned',
        'outcome_alignment',
        'confidence',
        'related_people',
        'related_event_ids',
        'related_project',
        'review_intervals_days',
        'next_review_date',
        'source_record_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decided_at' => 'date',
            'alternatives' => 'array',
            'confidence' => 'float',
            'related_people' => 'array',
            'related_event_ids' => 'array',
            'review_intervals_days' => 'array',
            'next_review_date' => 'date',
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
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return HasMany<DecisionReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(DecisionReview::class);
    }
}
