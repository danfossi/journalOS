<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class ModuleHobbies
 *
 * Represents hobbies and leisure data for a journal entry.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property string $category
 * @property string|null $did_hobbies # Format: 'yes', 'no'
 * @property array<int, string>|null $hobby_types
 * @property string|null $duration_minutes # Format: numeric string
 * @property string|null $enjoyment # Format: 'low', 'medium', 'high'
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class ModuleHobbies extends Model
{
    /** @use HasFactory<\Database\Factories\ModuleHobbiesFactory> */
    use HasFactory;

    public const array HOBBY_TYPES = [
        'music_instrument',
        'gaming',
        'concerts_live',
        'motorsport',
        'tech_homelab',
        'movies_tv',
        'art_creative',
        'other',
    ];

    public const array ENJOYMENT_VALUES = [
        'low',
        'medium',
        'high',
    ];

    /**
     * @var string
     */
    protected $table = 'module_hobbies';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'journal_entry_id',
        'category',
        'did_hobbies',
        'hobby_types',
        'duration_minutes',
        'enjoyment',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'did_hobbies' => 'encrypted',
            'hobby_types' => 'encrypted:array',
            'duration_minutes' => 'encrypted',
            'enjoyment' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function durationMinutesInt(): ?int
    {
        if ($this->duration_minutes === null || $this->duration_minutes === '' || !is_numeric($this->duration_minutes)) {
            return null;
        }

        return (int) $this->duration_minutes;
    }
}
