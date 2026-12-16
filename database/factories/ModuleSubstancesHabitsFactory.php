<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\JournalEntry;
use App\Models\ModuleSubstancesHabits;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ModuleSubstancesHabits>
 */
final class ModuleSubstancesHabitsFactory extends Factory
{
    protected $model = ModuleSubstancesHabits::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'journal_entry_id' => JournalEntry::factory(),
            'alcohol' => $this->faker->randomElement(ModuleSubstancesHabits::ALCOHOL_VALUES),
            'caffeine_cups' => (string) $this->faker->numberBetween(0, 5),
            'nicotine' => $this->faker->randomElement(ModuleSubstancesHabits::NICOTINE_VALUES),
            'medications_supplements' => ['Vitamin D'],
            'drugs' => $this->faker->randomElement(ModuleSubstancesHabits::DRUGS_VALUES),
        ];
    }
}
