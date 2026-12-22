<?php

/**
 * @var array<string, mixed> $module
 */
?>

<x-module>
  <x-slot:title>{{ __('Physical Activity') }}</x-slot>
  <x-slot:emoji>🏃‍♂️</x-slot>
  <x-slot:action>
    <div id="physical-activity-reset">
      @if ($module['display_reset'])
        <x-form x-target="physical-activity-container notifications physical-activity-reset days-listing months-listing" :action="$module['reset_url']" method="put">
          <button type="submit" class="inline cursor-pointer underline decoration-gray-300 underline-offset-4 transition-colors duration-200 hover:text-blue-600 hover:decoration-blue-400 hover:decoration-[1.15px] dark:decoration-gray-600 dark:hover:text-blue-400 dark:hover:decoration-blue-400">
            {{ __('Reset') }}
          </button>
        </x-form>
      @endif
    </div>
  </x-slot>

  <div id="physical-activity-container" x-data="{
    showActivityDetails:
      {{ $module['has_done_physical_activity'] === 'yes' ? 'true' : 'false' }},
  }">
    <div>
      <!-- Did you do physical activity? -->
      <div class="space-y-2">
        <p>{{ __('Did you do physical activity?') }}</p>
        <div class="flex w-full rounded-lg border border-gray-200 dark:border-gray-700">
          <x-button.yes name="has_done_physical_activity" value="yes" x-target="physical-activity-container notifications physical-activity-reset days-listing months-listing" :action="$module['physical_activity_url']" selected="{{ $module['has_done_physical_activity'] === 'yes' }}" @click="showActivityDetails = true" />
          <x-button.no name="has_done_physical_activity" value="no" x-target="physical-activity-container notifications physical-activity-reset days-listing months-listing" :action="$module['physical_activity_url']" selected="{{ $module['has_done_physical_activity'] === 'no' }}" @click="showActivityDetails = false" />
        </div>
      </div>
    </div>

    <!-- Activity details (shown when has_done_physical_activity is 'yes') -->
    <div x-show="showActivityDetails" x-cloak class="mt-4 space-y-4">
      <!-- Activity types (multi-select) -->
      <div class="space-y-2">
        <p>{{ __('What type of activity?') }}</p>
        <x-form x-target="physical-activity-container notifications physical-activity-reset days-listing months-listing" :action="$module['physical_activity_url']" method="put" id="physical-activity-types-form">
          <input type="hidden" name="activity_types_submitted" value="1" />
          <div class="flex flex-wrap justify-center gap-2">
            @foreach ($module['activity_types'] as $option)
              <label class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} cursor-pointer rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
                <input type="checkbox" name="activity_types[]" value="{{ $option['value'] }}" {{ $option['is_selected'] ? 'checked' : '' }} onchange="document.getElementById('physical-activity-types-form').requestSubmit()" class="hidden" />
                <span>{{ $option['label'] }}</span>
              </label>
            @endforeach
          </div>
        </x-form>
      </div>

      <!-- Activity intensity -->
      <div class="mt-4 space-y-2">
        <p>{{ __('How intense was it?') }}</p>
        <div class="grid grid-cols-2 gap-1.5 sm:flex sm:w-full sm:gap-0 sm:divide-x sm:divide-gray-200 sm:overflow-hidden sm:rounded-lg sm:border sm:border-gray-200 sm:dark:divide-gray-700 sm:dark:border-gray-700">
          @foreach ($module['activity_intensities'] as $option)
            <div class="min-w-0 sm:flex-1">
              <x-form x-target="physical-activity-container notifications physical-activity-reset days-listing months-listing" :action="$module['physical_activity_url']" method="put" class="h-full">
                <input type="hidden" name="activity_intensity" value="{{ $option['value'] }}" />
                <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} flex h-full min-h-[42px] w-full cursor-pointer items-center justify-center rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:rounded-none sm:border-0 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
                  {{ $option['label'] }}
                </button>
              </x-form>
            </div>
          @endforeach
        </div>
      </div>

      <!-- Duration (minutes) -->
      <div class="space-y-2">
        <p>{{ __('Duration (minutes)') }}</p>
        <div class="flex flex-wrap gap-1.5">
          @foreach ($module['duration_presets'] as $preset)
            <x-form x-target="physical-activity-container notifications physical-activity-reset days-listing months-listing" :action="$module['physical_activity_url']" method="put">
              <input type="hidden" name="duration_minutes" value="{{ $preset }}" />
              <button type="submit" class="{{ $module['duration_minutes'] === $preset ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} cursor-pointer rounded-lg border border-gray-200 px-2.5 py-1 text-xs hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
                {{ $preset }}m
              </button>
            </x-form>
          @endforeach
        </div>
        <x-form x-target="physical-activity-container notifications physical-activity-reset days-listing months-listing" :action="$module['physical_activity_url']" method="put" class="flex items-center gap-2">
          <input type="number" name="duration_minutes" min="0" max="1440" value="{{ $module['duration_minutes'] ?? '' }}" placeholder="{{ __('Custom minutes') }}" class="w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
          <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
            {{ __('Save') }}
          </button>
        </x-form>
      </div>
    </div>
  </div>
</x-module>
