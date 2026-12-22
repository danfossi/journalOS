<?php

/**
 * @var array<string, mixed> $module
 */
?>

<x-module>
  <x-slot:title>{{ __('Substances & Habits') }}</x-slot>
  <x-slot:emoji>☕</x-slot>
  <x-slot:action>
    <div id="substances-habits-reset">
      @if ($module['display_reset'])
        <x-form x-target="substances-habits-container notifications substances-habits-reset days-listing months-listing" :action="$module['reset_url']" method="put">
          <button type="submit" class="inline cursor-pointer underline decoration-gray-300 underline-offset-4 transition-colors duration-200 hover:text-blue-600 hover:decoration-blue-400 hover:decoration-[1.15px] dark:decoration-gray-600 dark:hover:text-blue-400 dark:hover:decoration-blue-400">
            {{ __('Reset') }}
          </button>
        </x-form>
      @endif
    </div>
  </x-slot>

  <div id="substances-habits-container" class="space-y-4">
    <div class="space-y-2">
      <p>{{ __('Alcohol') }}</p>
      <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        @foreach ($module['alcohol_options'] as $option)
          <x-form x-target="substances-habits-container notifications substances-habits-reset days-listing months-listing" :action="$module['substances_habits_url']" method="put">
            <input type="hidden" name="alcohol" value="{{ $option['value'] }}" />
            <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} min-h-[40px] w-full cursor-pointer rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
              {{ $option['label'] }}
            </button>
          </x-form>
        @endforeach
      </div>
    </div>

    <div class="space-y-2">
      <p>{{ __('Caffeine (cups)') }}</p>
      <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
        @foreach ($module['caffeine_presets'] as $cups)
          <x-form x-target="substances-habits-container notifications substances-habits-reset days-listing months-listing" :action="$module['substances_habits_url']" method="put">
            <input type="hidden" name="caffeine_cups" value="{{ $cups }}" />
            <button type="submit" class="{{ $module['caffeine_cups'] === $cups ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} min-h-[40px] w-full cursor-pointer rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
              {{ $cups }}
            </button>
          </x-form>
        @endforeach
      </div>
      <x-form x-target="substances-habits-container notifications substances-habits-reset days-listing months-listing" :action="$module['substances_habits_url']" method="put" class="flex items-center gap-2">
        <input type="number" name="caffeine_cups" min="0" max="50" value="{{ $module['caffeine_cups'] ?? '' }}" placeholder="{{ __('Custom cups') }}" class="w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-900 focus:border-indigo-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" />
        <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
          {{ __('Save') }}
        </button>
      </x-form>
    </div>

    <div class="space-y-2">
      <p>{{ __('Nicotine') }}</p>
      <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        @foreach ($module['nicotine_options'] as $option)
          <x-form x-target="substances-habits-container notifications substances-habits-reset days-listing months-listing" :action="$module['substances_habits_url']" method="put">
            <input type="hidden" name="nicotine" value="{{ $option['value'] }}" />
            <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} min-h-[40px] w-full cursor-pointer rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
              {{ $option['label'] }}
            </button>
          </x-form>
        @endforeach
      </div>
    </div>

    <div class="space-y-2">
      <p>{{ __('Drugs') }}</p>
      <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        @foreach ($module['drugs_options'] as $option)
          <x-form x-target="substances-habits-container notifications substances-habits-reset days-listing months-listing" :action="$module['substances_habits_url']" method="put">
            <input type="hidden" name="drugs" value="{{ $option['value'] }}" />
            <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} min-h-[40px] w-full cursor-pointer rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
              {{ $option['label'] }}
            </button>
          </x-form>
        @endforeach
      </div>
    </div>

    <div class="space-y-2">
      <p>{{ __('Medications & supplements') }}</p>
      <x-form x-target="substances-habits-container notifications substances-habits-reset days-listing months-listing" :action="$module['substances_habits_url']" method="put" class="flex items-center gap-2">
        <input type="hidden" name="medications_supplements_submitted" value="1" />
        <input type="text" name="medications_supplements" value="{{ $module['medications_supplements_text'] }}" placeholder="{{ __('e.g. Vitamin D, Magnesium, Creatine') }}" class="w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-900 focus:border-indigo-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" />
        <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
          {{ __('Save') }}
        </button>
      </x-form>
    </div>
  </div>
</x-module>
