<?php

declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Helpers\TextSanitizer;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\NutritionItem;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

final readonly class LogNutritionItem
{
    public function __construct(
        private Journal $journal,
        private string $foodName,
        private string $mealType = 'meal',
        private ?JournalEntry $entry = null,
        private Carbon|string|null $eatenAt = null,
        private ?float $calories = null,
        private ?float $proteinG = null,
        private ?float $carbsG = null,
        private ?float $fatsG = null,
        private ?float $fiberG = null,
        private ?int $waterMl = null,
        private string $measurementKind = 'estimated',
        private ?string $estimationSource = null,
        private ?float $confidence = null,
        private ?SourceRecord $sourceRecord = null,
    ) {}

    public function execute(): NutritionItem
    {
        $food = TextSanitizer::nullablePlainText($this->foodName);
        if ($food === null || mb_strlen($food) > 255) {
            throw ValidationException::withMessages(['food_name' => 'food_name is required (max 255 chars).']);
        }

        $mealType = mb_strtolower(TextSanitizer::plainText($this->mealType));
        if (!in_array($mealType, NutritionItem::MEAL_TYPES, true)) {
            throw ValidationException::withMessages(['meal_type' => 'Invalid meal_type.']);
        }

        $kind = mb_strtolower(TextSanitizer::plainText($this->measurementKind));
        if (!in_array($kind, NutritionItem::MEASUREMENT_KINDS, true)) {
            throw ValidationException::withMessages(['measurement_kind' => 'measurement_kind must be measured or estimated.']);
        }

        $estSource = $this->estimationSource !== null ? mb_strtolower(TextSanitizer::plainText($this->estimationSource)) : null;
        if ($estSource === 'photo') {
            // Photo-derived nutritional estimates MUST remain labeled as estimated!
            $kind = 'estimated';
        }

        foreach ([
            'calories' => $this->calories,
            'protein_g' => $this->proteinG,
            'carbs_g' => $this->carbsG,
            'fats_g' => $this->fatsG,
            'fiber_g' => $this->fiberG,
        ] as $field => $val) {
            if ($val !== null && $val < 0.0) {
                throw ValidationException::withMessages([$field => $field . ' cannot be negative.']);
            }
        }

        if ($this->waterMl !== null && $this->waterMl < 0) {
            throw ValidationException::withMessages(['water_ml' => 'water_ml cannot be negative.']);
        }

        $eatenAt = $this->eatenAt instanceof Carbon
            ? $this->eatenAt
            : (is_string($this->eatenAt) && mb_trim($this->eatenAt) !== '' ? Date::parse($this->eatenAt) : null);

        if ($eatenAt === null && $this->entry !== null) {
            $eatenAt = Date::create($this->entry->year, $this->entry->month, $this->entry->day, 12, 30, 0);
        }

        return NutritionItem::query()->create([
            'journal_id' => $this->journal->id,
            'journal_entry_id' => $this->entry?->id,
            'meal_type' => $mealType,
            'food_name' => $food,
            'eaten_at' => $eatenAt,
            'calories' => $this->calories,
            'protein_g' => $this->proteinG,
            'carbs_g' => $this->carbsG,
            'fats_g' => $this->fatsG,
            'fiber_g' => $this->fiberG,
            'water_ml' => $this->waterMl,
            'measurement_kind' => $kind,
            'estimation_source' => $estSource !== '' ? $estSource : null,
            'confidence' => $this->confidence,
            'source_record_id' => $this->sourceRecord?->id,
        ]);
    }
}
