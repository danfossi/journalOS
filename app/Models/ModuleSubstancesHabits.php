<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class ModuleSubstancesHabits
 *
 * Represents substances and habits data for a journal entry.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property string $category
 * @property string|null $alcohol # Format: 'none', 'light', 'moderate', 'heavy'
 * @property string|null $caffeine_cups # Format: numeric string >= 0
 * @property string|null $nicotine # Format: 'no', 'light', 'moderate', 'heavy'
 * @property array<int, string>|null $medications_supplements
 * @property string|null $drugs # Format: 'no', 'light', 'moderate', 'heavy'
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class ModuleSubstancesHabits extends Model
{
    /** @use HasFactory<\Database\Factories\ModuleSubstancesHabitsFactory> */
    use HasFactory;

    public const array ALCOHOL_VALUES = [
        'none',
        'light',
        'moderate',
        'heavy',
    ];

    public const array NICOTINE_VALUES = [
        'no',
        'light',
        'moderate',
        'heavy',
    ];

    public const array DRUGS_VALUES = [
        'no',
        'light',
        'moderate',
        'heavy',
    ];

    /**
     * @var string
     */
    protected $table = 'module_substances_habits';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'journal_entry_id',
        'category',
        'alcohol',
        'caffeine_cups',
        'nicotine',
        'medications_supplements',
        'drugs',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'alcohol' => 'encrypted',
            'caffeine_cups' => 'encrypted',
            'nicotine' => 'encrypted',
            'medications_supplements' => 'encrypted:array',
            'drugs' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function caffeineCupsInt(): ?int
    {
        if ($this->caffeine_cups === null || $this->caffeine_cups === '' || !is_numeric($this->caffeine_cups)) {
            return null;
        }

        return (int) $this->caffeine_cups;
    }

    /**
     * @return array<int, string>
     */
    public function medicationsSupplementsList(): array
    {
        if (!is_array($this->medications_supplements)) {
            return [];
        }

        return array_values(array_filter(
            $this->medications_supplements,
            static fn(string $item): bool => mb_trim($item) !== '',
        ));
    }

    public function medicationsSupplementsText(): ?string
    {
        $items = $this->medicationsSupplementsList();

        return $items !== [] ? implode(', ', $items) : null;
    }
}
