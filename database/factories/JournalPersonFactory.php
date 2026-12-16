<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Journal;
use App\Models\JournalPerson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\JournalPerson>
 */
final class JournalPersonFactory extends Factory
{
    protected $model = JournalPerson::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->name();

        return [
            'journal_id' => Journal::factory(),
            'name' => $name,
            'normalized_name' => JournalPerson::normalizeName($name),
        ];
    }
}
