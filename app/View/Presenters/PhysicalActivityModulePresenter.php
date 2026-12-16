<?php

declare(strict_types=1);

namespace App\View\Presenters;

use App\Models\JournalEntry;
use App\Models\ModulePhysicalActivity;

final readonly class PhysicalActivityModulePresenter
{
    public function __construct(
        private JournalEntry $entry,
    ) {}

    public function build(): array
    {
        $modulePhysicalActivity = $this->entry->modulePhysicalActivity;
        $selectedTypes = $modulePhysicalActivity?->resolvedActivityTypes() ?? [];

        return [
            'physical_activity_url' => route('journal.entry.physical-activity.update', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'reset_url' => route('journal.entry.physical-activity.reset', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'has_done_physical_activity' => $modulePhysicalActivity?->has_done_physical_activity,
            'activity_types' => $this->activityTypes($selectedTypes),
            'activity_intensities' => $this->activityIntensities($modulePhysicalActivity?->activity_intensity),
            'duration_minutes' => $modulePhysicalActivity?->durationMinutesInt(),
            'duration_presets' => [15, 30, 45, 60, 90, 120],
            'display_reset'
                => $modulePhysicalActivity?->has_done_physical_activity !== null
                    || $selectedTypes !== []
                    || $modulePhysicalActivity?->activity_intensity !== null
                    || $modulePhysicalActivity?->duration_minutes !== null,
        ];
    }

    /**
     * @param  array<int, string>  $selectedTypes
     * @return array<int, array{value: string, label: string, is_selected: bool}>
     */
    private function activityTypes(array $selectedTypes): array
    {
        return collect(ModulePhysicalActivity::ACTIVITY_TYPES)->map(fn(string $value): array => [
            'value' => $value,
            'label' => match ($value) {
                'running' => __('Running'),
                'cycling' => __('Cycling'),
                'swimming' => __('Swimming'),
                'gym' => __('Gym'),
                'walking' => __('Walking'),
                'weights' => __('Weights'),
                'martial_arts' => __('Martial arts'),
                'motorsport' => __('Motorsport'),
                'calisthenics' => __('Calisthenics'),
                'stretching' => __('Stretching'),
                'other' => __('Other'),
                default => $value,
            },
            'is_selected' => in_array($value, $selectedTypes, true),
        ])->all();
    }

    /**
     * @return array<int, array{value: string, label: string, is_selected: bool}>
     */
    private function activityIntensities(?string $selectedIntensity): array
    {
        return collect(ModulePhysicalActivity::ACTIVITY_INTENSITIES)->map(fn(string $value): array => [
            'value' => $value,
            'label' => match ($value) {
                'light' => __('Light'),
                'moderate' => __('Moderate'),
                'intense' => __('Intense'),
                default => $value,
            },
            'is_selected' => $selectedIntensity === $value,
        ])->all();
    }
}
