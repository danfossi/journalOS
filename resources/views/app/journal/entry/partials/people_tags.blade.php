<?php

/**
 * @var array<string, mixed> $module
 */
?>

<x-module>
  <x-slot:title>{{ __('People & Tags') }}</x-slot>
  <x-slot:emoji>🏷️</x-slot>
  <x-slot:action>
    <div id="people-tags-reset">
      @if ($module['display_reset'])
        <x-form x-target="people-tags-container notifications people-tags-reset days-listing months-listing" :action="$module['reset_url']" method="put">
          <button type="submit" class="inline cursor-pointer underline decoration-gray-300 underline-offset-4 transition-colors duration-200 hover:text-blue-600 hover:decoration-blue-400 hover:decoration-[1.15px] dark:decoration-gray-600 dark:hover:text-blue-400 dark:hover:decoration-blue-400">
            {{ __('Reset') }}
          </button>
        </x-form>
      @endif
    </div>
  </x-slot>

  <div id="people-tags-container" class="space-y-4">
    <div class="space-y-2">
      <p>{{ __('People') }}</p>
      <x-form x-target="people-tags-container notifications people-tags-reset days-listing months-listing" :action="$module['people_tags_url']" method="put" class="flex gap-2">
        <div class="flex-1">
          <input type="text" name="add_person" list="journal-people-suggestions" class="w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-900 focus:border-indigo-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" placeholder="{{ __('Add person (comma-separated allowed)') }}" />
          <datalist id="journal-people-suggestions">
            @foreach ($module['people_suggestions'] as $personName)
              <option value="{{ $personName }}"></option>
            @endforeach
          </datalist>
        </div>
        <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
          {{ __('Add') }}
        </button>
      </x-form>

      @if ($module['people'] !== [])
        <div class="flex flex-wrap gap-1.5">
          @foreach ($module['people'] as $person)
            <x-form x-target="people-tags-container notifications people-tags-reset days-listing months-listing" :action="$module['people_tags_url']" method="put">
              <input type="hidden" name="remove_person" value="{{ $person['name'] }}" />
              <span class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-800 dark:border-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200">
                <span>{{ $person['name'] }}</span>
                <button type="submit" class="cursor-pointer text-indigo-500 hover:text-red-600 dark:text-indigo-300 dark:hover:text-red-400" title="{{ __('Remove') }}">&times;</button>
              </span>
            </x-form>
          @endforeach
        </div>
      @endif

      @if ($module['quick_people'] !== [])
        <div class="flex flex-wrap items-center gap-1 pt-1">
          <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('Frequent:') }}</span>
          @foreach ($module['quick_people'] as $quickPerson)
            <x-form x-target="people-tags-container notifications people-tags-reset days-listing months-listing" :action="$module['people_tags_url']" method="put">
              <input type="hidden" name="add_person" value="{{ $quickPerson }}" />
              <button type="submit" class="cursor-pointer rounded-full border border-dashed border-gray-300 px-2 py-0.5 text-xs text-gray-600 hover:border-indigo-400 hover:bg-indigo-50 hover:text-indigo-700 dark:border-gray-600 dark:text-gray-300 dark:hover:border-indigo-400 dark:hover:bg-indigo-900/30 dark:hover:text-indigo-200">
                + {{ $quickPerson }}
              </button>
            </x-form>
          @endforeach
        </div>
      @endif
    </div>

    <div class="space-y-2">
      <p>{{ __('Tags') }}</p>
      <x-form x-target="people-tags-container notifications people-tags-reset days-listing months-listing" :action="$module['people_tags_url']" method="put" class="flex gap-2">
        <div class="flex-1">
          <input type="text" name="add_tag" list="journal-tags-suggestions" class="w-full rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-900 focus:border-indigo-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" placeholder="{{ __('Add tag (e.g. concerto, pista, vacanza)') }}" />
          <datalist id="journal-tags-suggestions">
            @foreach ($module['tags_suggestions'] as $tagName)
              <option value="{{ $tagName }}"></option>
            @endforeach
          </datalist>
        </div>
        <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium hover:bg-green-50 dark:border-gray-700 dark:hover:bg-green-900/40">
          {{ __('Add') }}
        </button>
      </x-form>

      @if ($module['tags'] !== [])
        <div class="flex flex-wrap gap-1.5">
          @foreach ($module['tags'] as $tag)
            <x-form x-target="people-tags-container notifications people-tags-reset days-listing months-listing" :action="$module['people_tags_url']" method="put">
              <input type="hidden" name="remove_tag" value="{{ $tag['name'] }}" />
              <span class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-800 dark:border-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200">
                <span>#{{ $tag['name'] }}</span>
                <button type="submit" class="cursor-pointer text-emerald-600 hover:text-red-600 dark:text-emerald-300 dark:hover:text-red-400" title="{{ __('Remove') }}">&times;</button>
              </span>
            </x-form>
          @endforeach
        </div>
      @endif

      @if ($module['quick_tags'] !== [])
        <div class="flex flex-wrap items-center gap-1 pt-1">
          <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('Frequent:') }}</span>
          @foreach ($module['quick_tags'] as $quickTag)
            <x-form x-target="people-tags-container notifications people-tags-reset days-listing months-listing" :action="$module['people_tags_url']" method="put">
              <input type="hidden" name="add_tag" value="{{ $quickTag }}" />
              <button type="submit" class="cursor-pointer rounded-full border border-dashed border-gray-300 px-2 py-0.5 text-xs text-gray-600 hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-700 dark:border-gray-600 dark:text-gray-300 dark:hover:border-emerald-400 dark:hover:bg-emerald-900/30 dark:hover:text-emerald-200">
                +#{{ $quickTag }}
              </button>
            </x-form>
          @endforeach
        </div>
      @endif
    </div>
  </div>
</x-module>
