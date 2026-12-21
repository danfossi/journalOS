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
 * @property string $category
 * @property string $horizon
 * @property string $objective_type
 * @property string $title
 * @property string|null $description
 * @property Carbon|null $start_date
 * @property Carbon|null $target_date
 * @property string $status
 * @property float|null $target_value
 * @property float|null $current_value
 * @property string|null $unit
 * @property string|null $linked_module
 * @property bool $is_habit
 * @property string|null $habit_frequency
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class Goal extends Model
{
    public const array CATEGORIES = [
        'health',
        'fitness',
        'career',
        'finance',
        'relationships',
        'learning',
        'hobbies',
        'personal_development',
    ];

    public const array HORIZONS = ['short_term', 'medium_term', 'long_term'];

    public const array OBJECTIVE_TYPES = ['quantitative', 'qualitative'];

    public const array STATUSES = ['active', 'paused', 'completed', 'abandoned'];

    protected $table = 'goals';

    protected $fillable = [
        'journal_id',
        'category',
        'horizon',
        'objective_type',
        'title',
        'description',
        'start_date',
        'target_date',
        'status',
        'target_value',
        'current_value',
        'unit',
        'linked_module',
        'is_habit',
        'habit_frequency',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'target_date' => 'date',
            'target_value' => 'float',
            'current_value' => 'float',
            'is_habit' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function progressPercent(): ?float
    {
        if ($this->target_value === null || $this->target_value <= 0.0) {
            return null;
        }

        $current = $this->current_value ?? 0.0;

        return round(min(100.0, max(0.0, ($current / $this->target_value) * 100.0)), 1);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return HasMany<GoalMilestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(GoalMilestone::class, 'goal_id')->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<GoalProgressLog, $this>
     */
    public function progressLogs(): HasMany
    {
        return $this->hasMany(GoalProgressLog::class, 'goal_id')->orderByDesc('recorded_date')->orderByDesc('id');
    }
}
