<?php

/**
 * @var array<int, array{key: string, name: string, emoji: string, represents: string, brings: string, count: int}> $categories
 * @var array<int, array{
 *   key: string,
 *   title: string,
 *   label: string,
 *   emoji: string,
 *   category_key: string,
 *   category_name: string,
 *   category_emoji: string,
 *   summary: string,
 *   encrypted: bool,
 *   fields: array<string, array{
 *     type: string,
 *     values?: array<int, string>,
 *     min?: int,
 *     max?: int,
 *     description: string
 *   }>
 * }> $modules
 */
?>

@php
  $filterCategories = array_merge(
      [[
          'key' => 'all',
          'name' => __('All'),
          'emoji' => '📋',
          'count' => count($modules),
      ]],
      array_map(static fn (array $cat): array => [
          'key' => $cat['key'],
          'name' => $cat['name'],
          'emoji' => $cat['emoji'],
          'count' => $cat['count'],
      ], $categories),
  );
@endphp

<x-marketing-layout :breadcrumbItems="[
  ['label' => __('Home'), 'route' => route('marketing.index')],
  ['label' => __('Modules')],
]">
  <div
    class="relative bg-white dark:bg-gray-900"
    x-data="{
      selectedCategory: 'all',
      searchQuery: '',
      categories: @js($filterCategories),
      matches(categoryKey, haystack) {
        if (this.selectedCategory !== 'all' && this.selectedCategory !== categoryKey) {
          return false;
        }
        const q = this.searchQuery.trim().toLowerCase();
        if (q === '') {
          return true;
        }
        return haystack.includes(q);
      }
    }"
  >
    <div class="mx-auto max-w-7xl px-6 py-8 sm:pt-20 sm:pb-16 lg:px-8 xl:px-0">
      <!-- Title -->
      <div class="mb-14 text-center">
        <h2 class="mb-6 text-4xl font-semibold tracking-tight text-gray-900 sm:text-6xl dark:text-gray-100">
          {{ __('All the modules you can use in your journal') }}
        </h2>
        <p class="mx-auto mt-4 max-w-2xl text-lg leading-8 text-gray-600 dark:text-gray-400">
          {{ __('We have :count daily modules across 5 core categories, plus 6 structured PLIS tracking domains.', ['count' => count($modules)]) }}
        </p>
        <div class="mt-6">
          <a href="{{ route('marketing.docs.concepts.modules') }}#features" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-800 transition-colors hover:border-blue-400 hover:bg-blue-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:border-blue-500">
            {{ __('Read full modules & features documentation') }} &rarr;
          </a>
        </div>
      </div>

      <!-- Tabs filter + search field -->
      <div class="mb-10 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap gap-2">
          <template x-for="category in categories" :key="category.key">
            <button
              type="button"
              @click="selectedCategory = category.key"
              :class="selectedCategory === category.key
                ? 'bg-blue-600 text-white dark:bg-blue-500'
                : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'"
              class="cursor-pointer rounded-lg px-4 py-2 text-sm font-medium transition-colors"
            >
              <span x-text="category.emoji" class="mr-1"></span>
              <span x-text="category.name"></span>
              <span x-text="'(' + category.count + ')'" class="ml-1 opacity-70"></span>
            </button>
          </template>
        </div>

        <div class="relative w-full sm:w-80">
          <input
            type="text"
            x-model="searchQuery"
            placeholder="{{ __('Search modules or fields...') }}"
            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 pl-10 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:placeholder-gray-400"
          />
          <x-phosphor-magnifying-glass class="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-gray-400" />
        </div>
      </div>

      <!-- Dynamic module list -->
      <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($modules as $module)
          @php
            $searchTokens = mb_strtolower(implode(' ', [
                $module['key'],
                $module['title'],
                $module['summary'],
                $module['category_name'],
                implode(' ', array_keys($module['fields'])),
            ]));
          @endphp
          <div x-show="matches(@js($module['category_key']), @js($searchTokens))" x-transition>
            <x-marketing.module :emoji="$module['emoji']" :name="$module['title']" :category="$module['category_name']">
              <x-slot:trackedData>
                @foreach (array_slice(array_keys($module['fields']), 0, 6) as $fieldName)
                  <li>
                    <code class="text-xs text-gray-700 dark:text-gray-300">{{ $fieldName }}</code>
                  </li>
                @endforeach
                @if (count($module['fields']) > 6)
                  <li class="pt-1 text-xs">
                    <a href="{{ route('marketing.docs.concepts.modules') }}#module-{{ $module['key'] }}" class="text-blue-600 hover:underline dark:text-blue-400">
                      {{ __('+:count more fields →', ['count' => count($module['fields']) - 6]) }}
                    </a>
                  </li>
                @endif
              </x-slot>
            </x-marketing.module>
          </div>
        @endforeach
      </div>
    </div>
  </div>
</x-marketing-layout>
