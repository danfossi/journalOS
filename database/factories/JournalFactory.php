<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Journal>
 */
final class JournalFactory extends Factory
{
    protected $model = Journal::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => $this->faker->word(),
            'slug' => null,
            'can_edit_past' => true,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE,
            'llm_access_key' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Journal $journal): void {
            $journal->slug = $journal->id . '-' . Str::lower($journal->name);

            if ($journal->has_llm_access && $journal->llm_access_mode === LlmAccessMode::NONE) {
                $journal->llm_access_mode = LlmAccessMode::READ;
            } elseif (!$journal->has_llm_access && $journal->llm_access_mode !== null && $journal->llm_access_mode !== LlmAccessMode::NONE) {
                $journal->has_llm_access = true;
            }

            $journal->save();
        });
    }

    public function withLlmReadAccess(?string $accessKey = null): static
    {
        return $this->state(fn(): array => [
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => $accessKey ?? Str::random(64),
        ]);
    }

    public function withLlmWriteAccess(?string $accessKey = null): static
    {
        return $this->state(fn(): array => [
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => $accessKey ?? Str::random(64),
        ]);
    }
}
