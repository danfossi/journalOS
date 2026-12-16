<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class ModulePhysicalActivity
 *
 * Represents physical activity tracking data for a journal entry.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property string $category # Format: string
 * @property string|null $has_done_physical_activity # Format: 'yes'|'no'
 * @property string|null $activity_type # Legacy single activity type
 * @property array<int, string>|null $activity_types # Multiple activity types
 * @property string|null $activity_intensity # Format: 'light', 'moderate', 'intense'
 * @property string|null $duration_minutes # Format: '45'
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class ModulePhysicalActivity extends Model
{
    /** @use HasFactory<\Database\Factories\ModulePhysicalActivityFactory> */
    use HasFactory;

    public const array ACTIVITY_TYPES = [
        'running',
        'cycling',
        'swimming',
        'gym',
        'walking',
        'weights',
        'martial_arts',
        'motorsport',
        'calisthenics',
        'stretching',
        'other',
    ];

    public const array ACTIVITY_INTENSITIES = [
        'light',
        'moderate',
        'intense',
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'module_physical_activity';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'journal_entry_id',
        'category',
        'has_done_physical_activity',
        'activity_type',
        'activity_types',
        'activity_intensity',
        'duration_minutes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_done_physical_activity' => 'encrypted',
            'activity_type' => 'encrypted',
            'activity_types' => 'encrypted:array',
            'activity_intensity' => 'encrypted',
            'duration_minutes' => 'encrypted',
        ];
    }

    /**
     * Get the journal entry that owns the physical activity module.
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * Get all activity types for this entry, falling back to legacy single activity_type.
     *
     * @return array<int, string>
     */
    public function resolvedActivityTypes(): array
    {
        if (is_array($this->activity_types) && $this->activity_types !== []) {
            return array_values(array_unique($this->activity_types));
        }

        if ($this->activity_type !== null && $this->activity_type !== '') {
            return [$this->activity_type];
        }

        return [];
    }

    public function durationMinutesInt(): ?int
    {
        if ($this->duration_minutes === null || $this->duration_minutes === '') {
            return null;
        }

        return (int) $this->duration_minutes;
    }
}
