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
 * @property int $user_id
 * @property string $loop_key
 * @property string $title
 * @property string $trigger_description
 * @property string|null $context_description
 * @property string $behavior_description
 * @property string|null $immediate_consequence
 * @property string|null $long_term_consequence
 * @property int $frequency_count
 * @property int|null $avg_duration_minutes
 * @property string $habit_status
 * @property array<int, string>|null $environmental_conditions
 * @property array<int, string>|null $associated_people
 * @property float|null $confidence
 * @property array<int, array<string, mixed>>|null $supporting_evidence
 * @property string|null $limitations
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 */
final class IntelligenceBehavioralLoop extends Model
{
    public const array HABIT_STATUSES = [
        'stable',
        'emerging',
        'interrupted',
        'recovered',
        'failed_attempt',
        'watch',
    ];

    protected $table = 'intelligence_behavioral_loops';

    protected $fillable = [
        'journal_id',
        'user_id',
        'loop_key',
        'title',
        'trigger_description',
        'context_description',
        'behavior_description',
        'immediate_consequence',
        'long_term_consequence',
        'frequency_count',
        'avg_duration_minutes',
        'habit_status',
        'environmental_conditions',
        'associated_people',
        'confidence',
        'supporting_evidence',
        'limitations',
        'first_seen_at',
        'last_seen_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'frequency_count' => 'integer',
            'avg_duration_minutes' => 'integer',
            'environmental_conditions' => 'array',
            'associated_people' => 'array',
            'confidence' => 'float',
            'supporting_evidence' => 'array',
            'first_seen_at' => 'date',
            'last_seen_at' => 'date',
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
     * @return HasMany<IntelligenceBehavioralExperiment, $this>
     */
    public function experiments(): HasMany
    {
        return $this->hasMany(IntelligenceBehavioralExperiment::class, 'loop_id');
    }
}
