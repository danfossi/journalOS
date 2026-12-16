<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\JournalEntry;
use App\Models\ModuleHobbies;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ModuleHobbies>
 */
final class ModuleHobbiesFactory extends Factory
{
    protected $model = ModuleHobbies::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'journal_entry_id' => JournalEntry::factory(),
            'did_hobbies' => $this->faker->randomElement(['yes', 'no']),
            'hobby_types' => $this->faker->randomElements(ModuleHobbies::HOBBY_TYPES, 2),
            'duration_minutes' => (string) $this->faker->randomElement([30, 60, 90, 120]),
            'enjoyment' => $this->faker->randomElement(ModuleHobbies::ENJOYMENT_VALUES),
        ];
    }
}
