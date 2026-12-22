<?php

/**
 * @var array<string, mixed> $module
 */
?>

<x-module>
  <x-slot:title>{{ __('Hobbies & Leisure') }}</x-slot>
  <x-slot:emoji>🎮</x-slot>
  <x-slot:action>
    <div id="hobbies-reset">
      @if ($module['display_reset'])
        <x-form x-target="hobbies-container notifications hobbies-reset days-listing months-listing" :action="$module['reset_url']" method="put">
          <button type="submit" class="inline cursor-pointer underline decoration-gray-300 underline-offset-4 transition-colors duration-200 hover:text-blue-600 hover:decoration-blue-400 hover:decoration-[1.15px] dark:decoration-gray-600 dark:hover:text-blue-400 dark:hover:decoration-blue-400">
            {{ __('Reset') }}
          </button>
        </x-form>
      @endif
    </div>
  </x-slot>

  <div id="hobbies-container" x-data="{
    showDetails: {{ $module['did_hobbies'] === 'yes' ? 'true' : 'false' }},
  }">
    <div class="space-y-2">
      <p>{{ __('Did I spend time on hobbies today?') }}</p>
      <div class="flex w-full rounded-lg border border-gray-200 dark:border-gray-700">
        <x-button.yes name="did_hobbies" value="yes" x-target="hobbies-container notifications hobbies-reset days-listing months-listing" :action="$module['hobbies_url']" selected="{{ $module['did_hobbies'] === 'yes' }}" @click="showDetails = true" />
        <x-button.no name="did_hobbies" value="no" x-target="hobbies-container notifications hobbies-reset days-listing months-listing" :action="$module['hobbies_url']" selected="{{ $module['did_hobbies'] === 'no' }}" @click="showDetails = false" />
      </div>
    </div>

    <div x-show="showDetails" x-cloak class="mt-4 space-y-4">
      <div class="space-y-2">
        <p>{{ __('What hobbies did I do?') }}</p>
        <x-form x-target="hobbies-container notifications hobbies-reset days-listing months-listing" :action="$module['hobbies_url']" method="put" id="hobby-types-form">
          <input type="hidden" name="hobby_types_submitted" value="1" />
          <div class="grid grid-cols-2 gap-2">
            @foreach ($module['hobby_types'] as $option)
              <label class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} flex min-h-[40px] cursor-pointer items-center justify-center rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
                <input type="checkbox" name="hobby_types[]" value="{{ $option['value'] }}" {{ $option['is_selected'] ? 'checked' : '' }} onchange="document.getElementById('hobby-types-form').requestSubmit()" class="hidden" />
                <span>{{ $option['label'] }}</span>
              </label>
            @endforeach
          </div>
        </x-form>
      </div>

      <div class="space-y-2">
        <p>{{ __('Duration (minutes)') }}</p>
        <div class="grid grid-cols-3 gap-2">
          @foreach ($module['duration_presets'] as $minutes)
            <x-form x-target="hobbies-container notifications hobbies-reset days-listing months-listing" :action="$module['hobbies_url']" method="put">
              <input type="hidden" name="duration_minutes" value="{{ $minutes }}" />
              <button type="submit" class="{{ $module['duration_minutes'] === $minutes ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} min-h-[40px] w-full cursor-pointer rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
                {{ $minutes }}m
              </button>
            </x-form>
          @endforeach
        </div>
        <x-form x-target="hobbies-container notifications hobbies-reset days-listing months-listing" :action="$module['hobbies_url']" method="put" class="flex items-center gap-2">
          <input type="number" name="duration_minutes" min="0" max="1440" value="{{ $module['duration_minutes'] ?? '' }}" placeholder="{{ __('Custom minutes') }}" class="w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-900 focus:border-indigo-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" />
          <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
            {{ __('Save') }}
          </button>
        </x-form>
      </div>

      <div class="space-y-2">
        <p>{{ __('Enjoyment') }}</p>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
          @foreach ($module['enjoyment_options'] as $option)
            <x-form x-target="hobbies-container notifications hobbies-reset days-listing months-listing" :action="$module['hobbies_url']" method="put">
              <input type="hidden" name="enjoyment" value="{{ $option['value'] }}" />
              <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} min-h-[40px] w-full cursor-pointer rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
                {{ $option['label'] }}
              </button>
            </x-form>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</x-module>
