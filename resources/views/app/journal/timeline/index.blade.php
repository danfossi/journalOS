<?php

/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $timeline
 * @var array<string, string> $input
 * @var array<string, array<int, string>> $options
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Timeline') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6" x-data="{ showAddEvent: false, showFilters: {{ $timeline['filters'] !== [] ? 'true' : 'false' }} }">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Unified Life Timeline') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ $timeline['from'] }} &rarr; {{ $timeline['to'] }} &middot;
          {{ trans_choice('{0} No timeline items|{1} :count item|[2,*] :count items', $timeline['total_items'], ['count' => $timeline['total_items']]) }}
          @if (($timeline['last_page'] ?? 1) > 1)
            &middot; {{ __('Showing :from–:to', ['from' => $timeline['showing_from'], 'to' => $timeline['showing_to']]) }}
            ({{ __('Page :page of :last', ['page' => $timeline['page'], 'last' => $timeline['last_page']]) }})
          @endif
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        @if ($input['horizon'] !== 'all')
          <a href="{{ route('journal.timeline.index', array_merge(request()->except(['anchor', 'page']), ['slug' => $journal->slug, 'anchor' => $timeline['prev_anchor']])) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
            &larr; {{ __('Previous') }}
          </a>
          <a href="{{ route('journal.timeline.index', array_merge(request()->except(['anchor', 'page']), ['slug' => $journal->slug, 'anchor' => $timeline['next_anchor']])) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
            {{ __('Next') }} &rarr;
          </a>
        @endif
        <button type="button" @click="showAddEvent = !showAddEvent" class="cursor-pointer rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">
          + {{ __('Record event') }}
        </button>
      </div>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- KPI summary strip -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
      <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Total items') }}</p>
        <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $timeline['total_items'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Structured events') }}</p>
        <p class="mt-1 text-lg font-semibold text-indigo-700 dark:text-indigo-300">{{ $timeline['structured_event_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Multi-source fused') }}</p>
        <p class="mt-1 text-lg font-semibold text-emerald-700 dark:text-emerald-300">{{ $timeline['multi_source_event_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Uncertain dates') }}</p>
        <p class="mt-1 text-lg font-semibold text-amber-700 dark:text-amber-300">{{ $timeline['uncertain_event_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Duplicate candidates') }}</p>
        <p class="mt-1 text-lg font-semibold text-rose-700 dark:text-rose-300">{{ $timeline['duplicate_candidate_count'] }}</p>
      </div>
    </div>

    <!-- Add event modal/panel -->
    <form x-cloak x-show="showAddEvent" method="POST" action="{{ route('journal.timeline.events.store', ['slug' => $journal->slug]) }}" class="space-y-4 rounded-xl border border-indigo-200 bg-white p-4 shadow-xs dark:border-indigo-800 dark:bg-gray-900">
      @csrf
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Record structured life event') }}</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Event name') }}</label>
          <input type="text" name="name" required class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Category') }}</label>
          <select name="event_type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach ($options['event_types'] as $type)
              <option value="{{ $type }}">{{ ucfirst($type) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Event date') }}</label>
          <input type="date" name="event_date" value="{{ $input['anchor'] }}" required class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Temporal precision') }}</label>
          <select name="temporal_precision" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach ($options['precisions'] as $prec)
              <option value="{{ $prec }}" @selected($prec === 'day')>{{ ucfirst($prec) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Date uncertainty note') }}</label>
          <input type="text" name="date_uncertainty" placeholder="{{ __('e.g. circa mid-June') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Status') }}</label>
          <select name="status" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach ($options['statuses'] as $st)
              <option value="{{ $st }}" @selected($st === 'actual')>{{ ucfirst($st) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('People (comma separated)') }}</label>
          <input type="text" name="people_csv" placeholder="Marco, Sara" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Location') }}</label>
          <input type="text" name="location" placeholder="Milan" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Source type (optional)') }}</label>
          <input type="text" name="source_type" placeholder="whatsapp, photo, calendar..." class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Description') }}</label>
        <textarea name="description" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" @click="showAddEvent = false" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 dark:border-gray-700 dark:text-gray-200">{{ __('Cancel') }}</button>
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-indigo-500">{{ __('Save event') }}</button>
      </div>
    </form>

    <!-- Navigation & Filters -->
    <form method="GET" action="{{ route('journal.timeline.index', ['slug' => $journal->slug]) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1">
          @foreach (['day' => __('Day'), 'week' => __('Week'), 'month' => __('Month'), 'year' => __('Year'), 'all' => __('All'), 'custom' => __('Custom')] as $hKey => $hLabel)
            <a href="{{ route('journal.timeline.index', array_merge(request()->except(['horizon', 'page']), ['slug' => $journal->slug, 'horizon' => $hKey])) }}" class="{{ $input['horizon'] === $hKey ? 'border-indigo-500 bg-indigo-600 text-white' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200 dark:hover:bg-gray-800' }} rounded-lg border px-2.5 py-1 text-xs font-medium transition-colors">
              {{ $hLabel }}
            </a>
          @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <input type="hidden" name="horizon" value="{{ $input['horizon'] }}" />
          <input type="text" name="q" value="{{ $input['q'] }}" placeholder="{{ __('Filter timeline text...') }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          <select name="group_by" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="day" @selected($input['group_by'] === 'day')>{{ __('Group: Day') }}</option>
            <option value="week" @selected($input['group_by'] === 'week')>{{ __('Group: Week') }}</option>
            <option value="month" @selected($input['group_by'] === 'month')>{{ __('Group: Month') }}</option>
          </select>
          <select name="sort" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="newest" @selected($input['sort'] === 'newest')>{{ __('Newest first') }}</option>
            <option value="oldest" @selected($input['sort'] === 'oldest')>{{ __('Oldest first') }}</option>
          </select>
          <button type="button" @click="showFilters = !showFilters" class="cursor-pointer rounded-lg border border-gray-200 bg-gray-50 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
            {{ __('Filters') }}
          </button>
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-500">
            {{ __('Apply') }}
          </button>
        </div>
      </div>

      @if (($timeline['available_years'] ?? []) !== [])
        <div class="flex flex-wrap items-center gap-1.5 border-t border-gray-100 pt-2.5 text-xs dark:border-gray-800">
          <span class="text-gray-500 dark:text-gray-400">{{ __('Quick year:') }}</span>
          @foreach ($timeline['available_years'] as $yr)
            @php
              $isSelectedYear = $input['horizon'] === 'year' && str_starts_with($timeline['from'], $yr . '-');
            @endphp
            <a
              href="{{ route('journal.timeline.index', array_merge(request()->except(['horizon', 'anchor', 'from', 'to', 'page']), ['slug' => $journal->slug, 'horizon' => 'year', 'anchor' => $yr . '-01-01'])) }}"
              class="{{ $isSelectedYear ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-indigo-50 hover:text-indigo-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-indigo-950/60' }} rounded-md px-2 py-0.5 font-mono text-[11px] font-medium transition-colors"
            >
              {{ $yr }}
            </a>
          @endforeach
        </div>
      @endif

      <div x-show="showFilters" x-cloak class="grid grid-cols-1 gap-3 border-t border-gray-200 pt-4 sm:grid-cols-2 md:grid-cols-4 dark:border-gray-700">
        @if ($input['horizon'] === 'custom')
          <div>
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('From') }}</label>
            <input type="date" name="from" value="{{ $input['from'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('To') }}</label>
            <input type="date" name="to" value="{{ $input['to'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
        @else
          <div>
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Anchor date') }}</label>
            <input type="date" name="anchor" value="{{ $input['anchor'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
        @endif

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Category') }}</label>
          <select name="event_type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['event_types'] as $type)
              <option value="{{ $type }}" @selected($input['event_type'] === $type)>{{ ucfirst($type) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Module') }}</label>
          <select name="module" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['modules'] as $mod)
              <option value="{{ $mod }}" @selected($input['module'] === $mod)>{{ str_replace('_', ' ', ucfirst($mod)) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Person') }}</label>
          <input type="text" name="person" list="timeline-people" value="{{ $input['person'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          <datalist id="timeline-people">
            @foreach ($options['people'] as $p)
              <option value="{{ $p }}"></option>
            @endforeach
          </datalist>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Tag') }}</label>
          <input type="text" name="tag" list="timeline-tags" value="{{ $input['tag'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          <datalist id="timeline-tags">
            @foreach ($options['tags'] as $t)
              <option value="{{ $t }}"></option>
            @endforeach
          </datalist>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Source') }}</label>
          <select name="source_type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['source_types'] as $st)
              <option value="{{ $st }}" @selected($input['source_type'] === $st)>{{ $st }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Min confidence (0-1)') }}</label>
          <input type="number" name="min_confidence" step="0.05" min="0" max="1" value="{{ $input['min_confidence'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Inference level') }}</label>
          <select name="inference_level" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['inference_levels'] as $lvl)
              <option value="{{ $lvl }}" @selected($input['inference_level'] === $lvl)>{{ ucfirst($lvl) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Include journal modules') }}</label>
          <select name="include_modules" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="1" @selected($input['include_modules'] === '1')>{{ __('Yes (Unified)') }}</option>
            <option value="0" @selected($input['include_modules'] === '0')>{{ __('Structured events only') }}</option>
          </select>
        </div>
      </div>
    </form>

    <!-- Timeline groups -->
    @if ($timeline['groups'] === [])
      <div class="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
        {{ __('No events or module records match this time range and filter combination.') }}
      </div>
    @else
      <div class="space-y-6">
        @foreach ($timeline['groups'] as $group)
          <section class="space-y-3">
            <div class="flex items-center justify-between border-b border-gray-200 pb-1.5 dark:border-gray-700">
              <h2 class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $group['label'] }}</h2>
              <span class="text-xs text-gray-500 dark:text-gray-400">{{ $group['count'] }} {{ __('items') }}</span>
            </div>

            <div class="space-y-3 border-l-2 border-indigo-200 pl-4 dark:border-indigo-900">
              @foreach ($group['items'] as $item)
                <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900" x-data="{ openEvidence: false }">
                  <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="space-y-1">
                      <div class="flex flex-wrap items-center gap-1.5">
                        <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                          {{ ucfirst($item['event_type']) }}
                        </span>
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                          {{ $item['date'] }}@if ($item['time']) &middot; {{ $item['time'] }}@endif
                        </span>
                        <span class="rounded-full bg-sky-50 px-2 py-0.5 text-[11px] text-sky-700 dark:bg-sky-950 dark:text-sky-200">
                          {{ $item['inference_level'] }}
                        </span>
                        @if ($item['status'] !== 'actual')
                          <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] text-amber-700 dark:bg-amber-950 dark:text-amber-200">
                            {{ $item['status'] }}
                          </span>
                        @endif
                        @if ($item['is_uncertain'])
                          <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-200">
                            {{ __('Uncertain:') }} {{ $item['date_uncertainty'] ?? $item['temporal_precision'] }}
                          </span>
                        @endif
                        @if ($item['source_count'] > 1)
                          <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200">
                            {{ $item['source_count'] }} {{ __('sources fused') }}
                          </span>
                        @endif
                        @if ($item['confidence'] !== null)
                          <span class="text-[11px] text-gray-500 dark:text-gray-400">
                            {{ __('conf') }} {{ number_format((float) $item['confidence'], 2) }}
                          </span>
                        @endif
                      </div>

                      <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $item['title'] }}</h3>
                    </div>

                    <div class="flex items-center gap-2 text-xs">
                      <button type="button" @click="openEvidence = !openEvidence" class="cursor-pointer rounded-md border border-gray-200 px-2.5 py-1 text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                        {{ __('Evidence') }} ({{ $item['source_count'] }})
                      </button>
                      <a href="{{ $item['entry_url'] }}" class="rounded-md border border-gray-200 px-2.5 py-1 text-indigo-700 hover:bg-indigo-50 dark:border-gray-700 dark:text-indigo-300 dark:hover:bg-indigo-950/50">
                        {{ __('Open day') }} &rarr;
                      </a>
                    </div>
                  </div>

                  @if ($item['description'])
                    <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">{{ $item['description'] }}</p>
                  @endif

                  <!-- Contextual pills: people, places, projects, tags, modules -->
                  <div class="mt-3 flex flex-wrap items-center gap-1.5 text-[11px]">
                    @foreach ($item['people'] as $p)
                      <a href="{{ route('journal.timeline.index', ['slug' => $journal->slug, 'horizon' => 'all', 'person' => $p['name']]) }}" class="rounded-md bg-purple-50 px-2 py-0.5 text-purple-700 hover:underline dark:bg-purple-950/60 dark:text-purple-200">
                        &#64;{{ $p['name'] }}
                      </a>
                    @endforeach
                    @foreach ($item['places'] as $place)
                      <span class="rounded-md bg-teal-50 px-2 py-0.5 text-teal-700 dark:bg-teal-950/60 dark:text-teal-200">
                        {{ $place['name'] }}
                      </span>
                    @endforeach
                    @foreach ($item['projects'] as $proj)
                      <span class="rounded-md bg-blue-50 px-2 py-0.5 text-blue-700 dark:bg-blue-950/60 dark:text-blue-200">
                        {{ $proj['name'] }}
                      </span>
                    @endforeach
                    @foreach ($item['tags'] as $t)
                      <a href="{{ route('journal.timeline.index', ['slug' => $journal->slug, 'horizon' => 'all', 'tag' => $t['name']]) }}" class="rounded-md bg-gray-100 px-2 py-0.5 text-gray-700 hover:underline dark:bg-gray-800 dark:text-gray-300">
                        #{{ $t['name'] }}
                      </a>
                    @endforeach
                    @foreach ($item['modules'] as $mod)
                      <span class="rounded-md border border-gray-200 px-1.5 py-0.5 text-gray-500 dark:border-gray-700 dark:text-gray-400">
                        {{ $mod }}
                      </span>
                    @endforeach
                  </div>

                  <!-- Linked / duplicate candidate events -->
                  @if ($item['relations'] !== [])
                    <div class="mt-3 space-y-1.5 rounded-lg border border-amber-200 bg-amber-50/70 p-2.5 text-xs dark:border-amber-800/60 dark:bg-amber-950/30">
                      <p class="font-medium text-amber-900 dark:text-amber-200">{{ __('Linked events & resolution') }}</p>
                      @foreach ($item['relations'] as $rel)
                        <div class="flex flex-wrap items-center justify-between gap-2">
                          <span class="text-amber-800 dark:text-amber-300">
                            {{ str_replace('_', ' ', $rel['relation_type']) }} &rarr; <strong>{{ $rel['related_event_name'] }}</strong>
                            @if ($rel['similarity_score'] !== null)
                              ({{ number_format((float) $rel['similarity_score'] * 100, 0) }}%)
                            @endif
                          </span>
                          @if ($rel['relation_type'] === 'duplicate_candidate' && $item['life_event_id'] !== null)
                            <form method="POST" action="{{ route('journal.timeline.events.merge', ['slug' => $journal->slug]) }}">
                              @csrf
                              <input type="hidden" name="target_event_id" value="{{ $item['life_event_id'] }}" />
                              <input type="hidden" name="duplicate_event_id" value="{{ $rel['related_event_id'] }}" />
                              <button type="submit" class="cursor-pointer rounded bg-amber-600 px-2 py-0.5 text-[11px] font-medium text-white hover:bg-amber-500">
                                {{ __('Fuse events') }}
                              </button>
                            </form>
                          @endif
                        </div>
                      @endforeach
                    </div>
                  @endif

                  <!-- Evidence drawer -->
                  <div x-cloak x-show="openEvidence" class="mt-3 space-y-2 border-t border-gray-200 pt-3 text-xs dark:border-gray-700">
                    <p class="font-semibold text-gray-700 dark:text-gray-300">{{ __('Supporting sources & provenance') }}</p>
                    <div class="max-h-80 space-y-2 overflow-y-auto pr-1">
                      @foreach ($item['sources'] as $src)
                        <div class="rounded-lg border border-gray-100 bg-gray-50 p-2.5 dark:border-gray-800 dark:bg-gray-950">
                          <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-medium text-gray-800 dark:text-gray-200">
                              <span class="rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[10px] text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200">{{ $src['source_type'] }}</span>
                              @if ($src['source_title'])
                                <span class="ml-1">{{ $src['source_title'] }}</span>
                              @endif
                              @if ($src['source_identifier'])
                                <span class="text-[10px] text-gray-400">({{ $src['source_identifier'] }})</span>
                              @endif
                            </span>
                            <span class="text-[11px] text-gray-500 dark:text-gray-400">
                              {{ $src['source_timestamp'] ?? __('timestamp unknown') }}
                              @if ($src['reported_status']) &middot; {{ $src['reported_status'] }} @endif
                            </span>
                          </div>
                          @if ($src['evidence_excerpt'])
                            <p class="mt-1 whitespace-pre-wrap break-words text-gray-700 dark:text-gray-300">{{ $src['evidence_excerpt'] }}</p>
                          @else
                            <p class="mt-1 text-[11px] italic text-gray-400">{{ __('No text excerpt attached to this source.') }}</p>
                          @endif
                          @if (!empty($src['maps_url']))
                            <a href="{{ $src['maps_url'] }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-block text-[11px] font-medium text-teal-700 hover:underline dark:text-teal-300">
                              📍 {{ __('Open in Maps') }} &rarr;
                            </a>
                          @endif
                        </div>
                      @endforeach
                    </div>

                    @if ($item['attachments'] !== [])
                      <div class="pt-2">
                        <p class="font-semibold text-gray-700 dark:text-gray-300">{{ __('Attachments') }} ({{ count($item['attachments']) }})</p>
                        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                          @foreach ($item['attachments'] as $att)
                            <a href="{{ $att['url'] }}" target="_blank" rel="noopener noreferrer" class="group overflow-hidden rounded-lg border border-gray-200 bg-white hover:border-indigo-400 dark:border-gray-700 dark:bg-gray-900">
                              @if (str_starts_with((string) ($att['mime_type'] ?? ''), 'image/'))
                                <img src="{{ $att['url'] }}" alt="{{ $att['caption'] ?? $att['filename'] }}" loading="lazy" class="h-24 w-full object-cover transition-transform group-hover:scale-105" />
                              @else
                                <div class="flex h-24 items-center justify-center bg-gray-100 text-2xl dark:bg-gray-800">📎</div>
                              @endif
                              <div class="truncate px-2 py-1 text-[11px] text-indigo-700 dark:text-indigo-300">
                                {{ $att['caption'] ?? $att['filename'] }}
                              </div>
                            </a>
                          @endforeach
                        </div>
                      </div>
                    @endif
                  </div>
                </article>
              @endforeach
            </div>
          </section>
        @endforeach
      </div>

      @if (($timeline['last_page'] ?? 1) > 1)
        <nav class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-xs dark:border-gray-700 dark:bg-gray-900">
          <span class="text-gray-500 dark:text-gray-400">
            {{ __('Showing :from–:to', ['from' => $timeline['showing_from'], 'to' => $timeline['showing_to']]) }}
            / {{ $timeline['total_items'] }} {{ __('items') }}
            &middot; {{ __('Page :page of :last', ['page' => $timeline['page'], 'last' => $timeline['last_page']]) }}
          </span>
          <div class="flex items-center gap-2">
            @if ($timeline['page'] > 1)
              <a href="{{ route('journal.timeline.index', array_merge(request()->query(), ['slug' => $journal->slug, 'page' => $timeline['page'] - 1])) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200 dark:hover:bg-gray-800">
                &larr; {{ __('Previous') }}
              </a>
            @endif
            @if ($timeline['page'] < $timeline['last_page'])
              <a href="{{ route('journal.timeline.index', array_merge(request()->query(), ['slug' => $journal->slug, 'page' => $timeline['page'] + 1])) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200 dark:hover:bg-gray-800">
                {{ __('Next') }} &rarr;
              </a>
            @endif
          </div>
        </nav>
      @endif
    @endif
  </div>
</x-app-layout>
