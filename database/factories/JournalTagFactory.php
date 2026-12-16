<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Journal;
use App\Models\JournalTag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\JournalTag>
 */
final class JournalTagFactory extends Factory
{
    protected $model = JournalTag::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->slug(2);

        return [
            'journal_id' => Journal::factory(),
            'name' => $name,
            'normalized_name' => JournalTag::normalizeName($name),
        ];
    }
}
