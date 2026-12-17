<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $goal_id
 * @property string $title
 * @property Carbon|null $target_date
 * @property float|null $target_value
 * @property Carbon|null $completed_at
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class GoalMilestone extends Model
{
    protected $table = 'goal_milestones';

    protected $fillable = [
        'goal_id',
        'title',
        'target_date',
        'target_value',
        'completed_at',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'target_value' => 'float',
            'completed_at' => 'datetime',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Goal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }
}
