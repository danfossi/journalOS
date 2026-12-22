<?php

/**
 * @var array<string, mixed> $module
 */
?>

<x-module>
  <x-slot:title>{{ __('Sleep tracking') }}</x-slot>
  <x-slot:emoji>🌖</x-slot>
  <x-slot:action>
    <div id="reset">
      @if ($module['display_reset'])
        <x-form x-target="sleep-container notifications reset days-listing months-listing" :action="$module['reset_url']" method="put">
          <button type="submit" class="inline cursor-pointer underline decoration-gray-300 underline-offset-4 transition-colors duration-200 hover:text-blue-600 hover:decoration-blue-400 hover:decoration-[1.15px] dark:decoration-gray-600 dark:hover:text-blue-400 dark:hover:decoration-blue-400">
            {{ __('Reset') }}
          </button>
        </x-form>
      @endif
    </div>
  </x-slot>

  <div id="sleep-container" class="space-y-4">
    <div class="space-y-2">
      <!-- Time you went to sleep -->
      <div class="flex items-center justify-between">
        <p>{{ __('Time you went to sleep') }}</p>
        <div class="flex gap-1.5">
          <a x-target="sleep-container" href="{{ $module['previous_bedtime_url'] }}" class="inline-flex cursor-pointer items-center justify-center rounded-md border border-gray-200 p-1.5 text-gray-500 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
            <x-phosphor-caret-left class="size-4" />
          </a>
          <a x-target="sleep-container" href="{{ $module['next_bedtime_url'] }}" class="inline-flex cursor-pointer items-center justify-center rounded-md border border-gray-200 p-1.5 text-gray-500 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
            <x-phosphor-caret-right class="size-4" />
          </a>
        </div>
      </div>
      <div class="grid grid-cols-3 gap-1.5 sm:flex sm:w-full sm:gap-0 sm:divide-x sm:divide-gray-200 sm:overflow-hidden sm:rounded-lg sm:border sm:border-gray-200 sm:dark:divide-gray-700 sm:dark:border-gray-700">
        @foreach ($module['bedtime'] as $option)
          <div class="min-w-0 sm:flex-1">
            <x-form x-target="sleep-container notifications reset days-listing months-listing" :action="$module['sleep_url']" method="put" class="h-full">
              <input type="hidden" name="bedtime" value="{{ $option['time'] }}" />
              <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} flex h-full min-h-[42px] w-full cursor-pointer items-center justify-center rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:rounded-none sm:border-0 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
                {{ \App\Helpers\TimeHelper::format($option['time']) }}
              </button>
            </x-form>
          </div>
        @endforeach
      </div>
    </div>

    <!-- Time you woke up -->
    <div class="space-y-2">
      <div class="flex items-center justify-between">
        <p>{{ __('Time you woke up') }}</p>
        <div class="flex gap-1.5">
          <a x-target="sleep-container" href="{{ $module['previous_wake_up_url'] }}" class="inline-flex cursor-pointer items-center justify-center rounded-md border border-gray-200 p-1.5 text-gray-500 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
            <x-phosphor-caret-left class="size-4" />
          </a>
          <a x-target="sleep-container" href="{{ $module['next_wake_up_url'] }}" class="inline-flex cursor-pointer items-center justify-center rounded-md border border-gray-200 p-1.5 text-gray-500 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
            <x-phosphor-caret-right class="size-4" />
          </a>
        </div>
      </div>
      <div class="grid grid-cols-3 gap-1.5 sm:flex sm:w-full sm:gap-0 sm:divide-x sm:divide-gray-200 sm:overflow-hidden sm:rounded-lg sm:border sm:border-gray-200 sm:dark:divide-gray-700 sm:dark:border-gray-700">
        @foreach ($module['wake_up_time'] as $option)
          <div class="min-w-0 sm:flex-1">
            <x-form x-target="sleep-container notifications reset days-listing months-listing" :action="$module['sleep_url']" method="put" class="h-full">
              <input type="hidden" name="wake_up_time" value="{{ $option['time'] }}" />
              <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} flex h-full min-h-[42px] w-full cursor-pointer items-center justify-center rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:rounded-none sm:border-0 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
                {{ \App\Helpers\TimeHelper::format($option['time']) }}
              </button>
            </x-form>
          </div>
        @endforeach
      </div>
    </div>

    <!-- Sleep quality -->
    <div class="space-y-2">
      <p>{{ __('Sleep quality') }}</p>
      <div class="grid grid-cols-2 gap-1.5 sm:flex sm:w-full sm:gap-0 sm:divide-x sm:divide-gray-200 sm:overflow-hidden sm:rounded-lg sm:border sm:border-gray-200 sm:dark:divide-gray-700 sm:dark:border-gray-700">
        @foreach ($module['sleep_quality_options'] as $option)
          <div class="min-w-0 sm:flex-1">
            <x-form x-target="sleep-container notifications reset days-listing months-listing" :action="$module['sleep_url']" method="put" class="h-full">
              <input type="hidden" name="sleep_quality" value="{{ $option['value'] }}" />
              <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} flex h-full min-h-[42px] w-full cursor-pointer items-center justify-center rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:rounded-none sm:border-0 dark:border-gray-700 dark:hover:bg-green-900/40">
                {{ $option['label'] }}
              </button>
            </x-form>
          </div>
        @endforeach
      </div>
    </div>

    <!-- Awakenings -->
    <div class="space-y-2">
      <p>{{ __('Awakenings') }}</p>
      <div class="grid grid-cols-3 gap-1.5 sm:flex sm:w-full sm:gap-0 sm:divide-x sm:divide-gray-200 sm:overflow-hidden sm:rounded-lg sm:border sm:border-gray-200 sm:dark:divide-gray-700 sm:dark:border-gray-700">
        @foreach ($module['awakenings_options'] as $option)
          <div class="min-w-0 sm:flex-1">
            <x-form x-target="sleep-container notifications reset days-listing months-listing" :action="$module['sleep_url']" method="put" class="h-full">
              <input type="hidden" name="awakenings" value="{{ $option['value'] }}" />
              <button type="submit" class="{{ $option['is_selected'] ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} flex h-full min-h-[42px] w-full cursor-pointer items-center justify-center rounded-lg border border-gray-200 px-2 py-2 text-center text-xs leading-tight hover:bg-green-50 sm:rounded-none sm:border-0 sm:text-sm dark:border-gray-700 dark:hover:bg-green-900/40">
                {{ $option['label'] }}
              </button>
            </x-form>
          </div>
        @endforeach
      </div>
    </div>

    <!-- Nap duration -->
    <div class="space-y-2">
      <p>{{ __('Nap (minutes)') }}</p>
      <div class="flex flex-wrap gap-1.5">
        @foreach ($module['nap_presets'] as $preset)
          <x-form x-target="sleep-container notifications reset days-listing months-listing" :action="$module['sleep_url']" method="put">
            <input type="hidden" name="nap_minutes" value="{{ $preset }}" />
            <button type="submit" class="{{ $module['nap_minutes'] === $preset ? 'bg-green-50 font-bold dark:bg-green-900/40' : '' }} cursor-pointer rounded-lg border border-gray-200 px-2.5 py-1 text-xs hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
              {{ $preset === 0 ? __('None') : $preset . 'm' }}
            </button>
          </x-form>
        @endforeach
      </div>
      <x-form x-target="sleep-container notifications reset days-listing months-listing" :action="$module['sleep_url']" method="put" class="flex items-center gap-2">
        <input type="number" name="nap_minutes" min="0" max="1440" value="{{ $module['nap_minutes'] ?? '' }}" placeholder="{{ __('Custom minutes') }}" class="w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
        <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
          {{ __('Save') }}
        </button>
      </x-form>
    </div>
  </div>
</x-module>
