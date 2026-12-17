<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class ModuleWork
 *
 * Represents work tracking data for a journal entry.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property string $category # Format: string
 * @property string|null $worked # Format: 'yes'|'no'
 * @property string|null $work_mode # Format: 'on-site'|'remote'|'hybrid'
 * @property string|null $work_load # Format: 'light'|'medium'|'heavy'
 * @property string|null $work_procrastinated # Format: 'yes'|'no'
 * @property string|null $work_sessions_count
 * @property string|null $focus_minutes
 * @property string|null $meetings_count
 * @property string|null $context_switches
 * @property string|null $tasks_completed
 * @property string|null $tasks_postponed
 * @property string|null $deadlines_met
 * @property string|null $overtime_minutes
 * @property string|null $interruptions_count
 * @property string|null $breaks_count
 * @property string|null $project_progress
 * @property string|null $work_travel
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class ModuleWork extends Model
{
    /** @use HasFactory<\Database\Factories\ModuleWorkFactory> */
    use HasFactory;

    public const array WORK_MODES = [
        'remote',
        'on-site',
        'hybrid',
    ];

    public const array WORK_LOADS = [
        'light',
        'medium',
        'heavy',
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'module_work';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'journal_entry_id',
        'category',
        'worked',
        'work_mode',
        'work_load',
        'work_procrastinated',
        'work_sessions_count',
        'focus_minutes',
        'meetings_count',
        'context_switches',
        'tasks_completed',
        'tasks_postponed',
        'deadlines_met',
        'overtime_minutes',
        'interruptions_count',
        'breaks_count',
        'project_progress',
        'work_travel',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'worked' => 'encrypted',
            'work_mode' => 'encrypted',
            'work_load' => 'encrypted',
            'work_procrastinated' => 'encrypted',
            'work_sessions_count' => 'encrypted',
            'focus_minutes' => 'encrypted',
            'meetings_count' => 'encrypted',
            'context_switches' => 'encrypted',
            'tasks_completed' => 'encrypted',
            'tasks_postponed' => 'encrypted',
            'deadlines_met' => 'encrypted',
            'overtime_minutes' => 'encrypted',
            'interruptions_count' => 'encrypted',
            'breaks_count' => 'encrypted',
            'project_progress' => 'encrypted',
            'work_travel' => 'encrypted',
        ];
    }

    public function focusMinutesInt(): ?int
    {
        return is_numeric($this->focus_minutes) ? (int) $this->focus_minutes : null;
    }

    public function tasksCompletedInt(): ?int
    {
        return is_numeric($this->tasks_completed) ? (int) $this->tasks_completed : null;
    }

    public function overtimeMinutesInt(): ?int
    {
        return is_numeric($this->overtime_minutes) ? (int) $this->overtime_minutes : null;
    }

    /**
     * Get the journal entry that owns the work module.
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
