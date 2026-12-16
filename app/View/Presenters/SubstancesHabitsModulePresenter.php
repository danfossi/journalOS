<?php

declare(strict_types=1);

namespace App\View\Presenters;

use App\Models\JournalEntry;
use App\Models\ModuleSubstancesHabits;
use Illuminate\Support\Collection;

final readonly class SubstancesHabitsModulePresenter
{
    public function __construct(
        private JournalEntry $entry,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $module = $this->entry->moduleSubstancesHabits;

        return [
            'substances_habits_url' => route('journal.entry.substances-habits.update', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'reset_url' => route('journal.entry.substances-habits.reset', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'alcohol' => $module?->alcohol,
            'alcohol_options' => $this->alcoholOptions(),
            'caffeine_cups' => $module?->caffeineCupsInt(),
            'caffeine_presets' => [0, 1, 2, 3, 4, 5],
            'nicotine' => $module?->nicotine,
            'nicotine_options' => $this->nicotineOptions(),
            'medications_supplements' => $module?->medicationsSupplementsList() ?? [],
            'medications_supplements_text' => $module?->medicationsSupplementsText() ?? '',
            'drugs' => $module?->drugs,
            'drugs_options' => $this->drugsOptions(),
            'display_reset' => $module !== null
                && (
                    $module->alcohol !== null
                    || $module->caffeine_cups !== null
                    || $module->nicotine !== null
                    || $module->medications_supplements !== null
                    || $module->drugs !== null
                ),
        ];
    }

    /**
     * @return Collection<int, array{value: string, label: string, is_selected: bool}>
     */
    private function alcoholOptions(): Collection
    {
        $current = $this->entry->moduleSubstancesHabits?->alcohol;

        return collect(ModuleSubstancesHabits::ALCOHOL_VALUES)->map(fn(string $value): array => [
            'value' => $value,
            'label' => (string) match ($value) {
                'none' => __('None'),
                'light' => __('Light'),
                'moderate' => __('Moderate'),
                'heavy' => __('Heavy'),
                default => ucfirst($value),
            },
            'is_selected' => $current === $value,
        ]);
    }

    /**
     * @return Collection<int, array{value: string, label: string, is_selected: bool}>
     */
    private function nicotineOptions(): Collection
    {
        $current = $this->entry->moduleSubstancesHabits?->nicotine;

        return collect(ModuleSubstancesHabits::NICOTINE_VALUES)->map(fn(string $value): array => [
            'value' => $value,
            'label' => (string) match ($value) {
                'no' => __('No'),
                'light' => __('Light'),
                'moderate' => __('Moderate'),
                'heavy' => __('Heavy'),
                default => ucfirst($value),
            },
            'is_selected' => $current === $value,
        ]);
    }

    /**
     * @return Collection<int, array{value: string, label: string, is_selected: bool}>
     */
    private function drugsOptions(): Collection
    {
        $current = $this->entry->moduleSubstancesHabits?->drugs;

        return collect(ModuleSubstancesHabits::DRUGS_VALUES)->map(fn(string $value): array => [
            'value' => $value,
            'label' => (string) match ($value) {
                'no' => __('No'),
                'light' => __('Light'),
                'moderate' => __('Moderate'),
                'heavy' => __('Heavy'),
                default => ucfirst($value),
            },
            'is_selected' => $current === $value,
        ]);
    }
}
