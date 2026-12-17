<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $journal_entry_id
 * @property string $meal_type
 * @property string $food_name
 * @property Carbon|null $eaten_at
 * @property float|null $calories
 * @property float|null $protein_g
 * @property float|null $carbs_g
 * @property float|null $fats_g
 * @property float|null $fiber_g
 * @property int|null $water_ml
 * @property string $measurement_kind
 * @property string|null $estimation_source
 * @property float|null $confidence
 * @property int|null $source_record_id
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class NutritionItem extends Model
{
    public const array MEAL_TYPES = ['breakfast', 'lunch', 'dinner', 'snack', 'supplement', 'drink', 'meal'];

    public const array MEASUREMENT_KINDS = ['measured', 'estimated'];

    public const array ESTIMATION_SOURCES = ['label', 'scale', 'photo', 'manual', 'database', 'other'];

    protected $table = 'nutrition_items';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'meal_type',
        'food_name',
        'eaten_at',
        'calories',
        'protein_g',
        'carbs_g',
        'fats_g',
        'fiber_g',
        'water_ml',
        'measurement_kind',
        'estimation_source',
        'confidence',
        'source_record_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'eaten_at' => 'datetime',
            'calories' => 'float',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fats_g' => 'float',
            'fiber_g' => 'float',
            'water_ml' => 'integer',
            'confidence' => 'float',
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
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id');
    }
}
