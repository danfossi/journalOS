<?php

declare(strict_types=1);

namespace App\View\Presenters;

use App\Models\JournalEntry;
use App\Models\ModuleHobbies;
use Illuminate\Support\Collection;

final readonly class HobbiesModulePresenter
{
    public function __construct(
        private JournalEntry $entry,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $module = $this->entry->moduleHobbies;

        return [
            'hobbies_url' => route('journal.entry.hobbies.update', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'reset_url' => route('journal.entry.hobbies.reset', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'did_hobbies' => $module?->did_hobbies,
            'hobby_types' => $this->hobbyTypes(),
            'duration_minutes' => $module?->durationMinutesInt(),
            'duration_presets' => [15, 30, 60, 90, 120, 180],
            'enjoyment' => $module?->enjoyment,
            'enjoyment_options' => $this->enjoymentOptions(),
            'display_reset' => $module !== null
                && (
                    $module->did_hobbies !== null
                    || $module->hobby_types !== null
                    || $module->duration_minutes !== null
                    || $module->enjoyment !== null
                ),
        ];
    }

    /**
     * @return Collection<int, array{value: string, label: string, is_selected: bool}>
     */
    private function hobbyTypes(): Collection
    {
        $module = $this->entry->moduleHobbies;
        $selected = $module !== null && is_array($module->hobby_types) ? $module->hobby_types : [];

        return collect(ModuleHobbies::HOBBY_TYPES)->map(fn(string $type): array => [
            'value' => $type,
            'label' => (string) match ($type) {
                'music_instrument' => __('Music / Instrument'),
                'gaming' => __('Gaming'),
                'concerts_live' => __('Concerts / Live'),
                'motorsport' => __('Motorsport'),
                'tech_homelab' => __('Tech / Homelab'),
                'movies_tv' => __('Movies & TV'),
                'art_creative' => __('Art & Creative'),
                'other' => __('Other'),
                default => ucfirst(str_replace('_', ' ', $type)),
            },
            'is_selected' => in_array($type, $selected, true),
        ]);
    }

    /**
     * @return Collection<int, array{value: string, label: string, is_selected: bool}>
     */
    private function enjoymentOptions(): Collection
    {
        $current = $this->entry->moduleHobbies?->enjoyment;

        return collect(ModuleHobbies::ENJOYMENT_VALUES)->map(fn(string $value): array => [
            'value' => $value,
            'label' => (string) match ($value) {
                'low' => __('Low'),
                'medium' => __('Medium'),
                'high' => __('High'),
                default => ucfirst($value),
            },
            'is_selected' => $current === $value,
        ]);
    }
}
