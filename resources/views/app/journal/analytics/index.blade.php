<?php

/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $analytics
 */
?>

@php
  $period = $analytics['period'];
  $summary = $analytics['summary'];
  $prev = $analytics['previous_period'];
  $dayDetail = $analytics['day_detail'];
  $heatmap = $analytics['heatmap'];
  $trends = $analytics['trends'];
  $dist = $analytics['distributions'];
  $streaks = $analytics['streaks'];
  $multiYear = $analytics['multi_year'];
  $corr = $analytics['correlations'];

  $ranges = [
      'day' => __('Day'),
      'week' => __('Week'),
      'month' => __('Month'),
      'year' => __('Year'),
      'all' => __('All-Time'),
      'custom' => __('Custom'),
  ];

  $monthNames = [
      1 => __('January'), 2 => __('February'), 3 => __('March'), 4 => __('April'),
      5 => __('May'), 6 => __('June'), 7 => __('July'), 8 => __('August'),
      9 => __('September'), 10 => __('October'), 11 => __('November'), 12 => __('December'),
  ];
@endphp

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Analytics') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6">
    <!-- Header & Time Horizon Selector -->
    <div class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Analytics & Insights') }}</h1>
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ $period['label'] }}
            @if ($period['from'] && $period['to'])
              · {{ $period['from'] }} → {{ $period['to'] }}
            @endif
            · {{ trans_choice('{0} No entries|{1} :count entry|[2,*] :count entries', $period['entries_count'], ['count' => $period['entries_count']]) }}
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1 dark:border-gray-700 dark:bg-gray-950">
          @foreach ($ranges as $key => $label)
            <a href="{{ route('journal.analytics.index', ['slug' => $journal->slug, 'range' => $key, 'year' => $period['selected_year'], 'month' => $period['selected_month'], 'date' => $period['selected_date']]) }}" class="{{ $period['range'] === $key ? 'bg-indigo-600 text-white shadow-xs dark:bg-indigo-500' : 'text-gray-700 hover:bg-gray-200/70 dark:text-gray-300 dark:hover:bg-gray-800' }} rounded-md px-3 py-1.5 text-xs font-medium transition-colors">
              {{ $label }}
            </a>
          @endforeach
        </div>
      </div>

      <!-- Contextual Period Picker -->
      <form method="GET" action="{{ route('journal.analytics.index', ['slug' => $journal->slug]) }}" class="flex flex-wrap items-end gap-3 border-t border-gray-200 pt-3 text-xs dark:border-gray-700">
        <input type="hidden" name="range" value="{{ $period['range'] }}" />

        @if (in_array($period['range'], ['day', 'week'], true))
          <div>
            <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ $period['range'] === 'day' ? __('Date') : __('Week ending') }}</label>
            <input type="date" name="date" value="{{ $period['selected_date'] }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
        @elseif ($period['range'] === 'month')
          <div>
            <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ __('Month') }}</label>
            <select name="month" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
              @foreach ($monthNames as $mNum => $mLabel)
                <option value="{{ $mNum }}" @selected($period['selected_month'] === $mNum)>{{ $mLabel }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ __('Year') }}</label>
            <select name="year" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
              @foreach ($period['available_years'] ?: [$period['selected_year']] as $yr)
                <option value="{{ $yr }}" @selected($period['selected_year'] === $yr)>{{ $yr }}</option>
              @endforeach
            </select>
          </div>
        @elseif ($period['range'] === 'year' || $period['range'] === 'all')
          <div>
            <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ $period['range'] === 'all' ? __('Heatmap year') : __('Year') }}</label>
            <select name="year" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
              @foreach ($period['available_years'] ?: [$period['selected_year']] as $yr)
                <option value="{{ $yr }}" @selected($period['heatmap_year'] === $yr)>{{ $yr }}</option>
              @endforeach
            </select>
          </div>
        @elseif ($period['range'] === 'custom')
          <div>
            <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ __('From date') }}</label>
            <input type="date" name="from" value="{{ $period['from'] }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
          <div>
            <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ __('To date') }}</label>
            <input type="date" name="to" value="{{ $period['to'] }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
        @endif

        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-medium text-white hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">
          {{ __('Apply') }}
        </button>
      </form>
    </div>

    <!-- Single-Day Detail Card -->
    @if ($dayDetail !== null)
      <div class="rounded-xl border border-indigo-200 bg-white p-5 shadow-xs dark:border-indigo-800/60 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $dayDetail['formatted_date'] }}</h2>
            <p class="font-mono text-xs text-gray-500 dark:text-gray-400">{{ $dayDetail['date'] }}</p>
          </div>
          <a href="{{ $dayDetail['url'] }}" class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100 dark:border-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200 dark:hover:bg-indigo-900/60">
            {{ __('Open journal entry') }} →
          </a>
        </div>

        @if ($dayDetail['exists'])
          <div class="mt-4 grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
            <div class="rounded-lg bg-gray-50 p-2.5 dark:bg-gray-800/70">
              <div class="text-gray-500 dark:text-gray-400">{{ __('Mood') }}</div>
              <div class="mt-0.5 font-semibold text-gray-900 dark:text-gray-100">{{ $dayDetail['mood'] ?? '—' }}</div>
            </div>
            <div class="rounded-lg bg-gray-50 p-2.5 dark:bg-gray-800/70">
              <div class="text-gray-500 dark:text-gray-400">{{ __('Energy') }}</div>
              <div class="mt-0.5 font-semibold text-gray-900 dark:text-gray-100">{{ $dayDetail['energy'] ?? '—' }}</div>
            </div>
            <div class="rounded-lg bg-gray-50 p-2.5 dark:bg-gray-800/70">
              <div class="text-gray-500 dark:text-gray-400">{{ __('Sleep') }}</div>
              <div class="mt-0.5 font-semibold text-gray-900 dark:text-gray-100">
                {{ $dayDetail['sleep_hours'] !== null ? $dayDetail['sleep_hours'] . 'h' : '—' }}
                @if ($dayDetail['sleep_quality']) ({{ $dayDetail['sleep_quality'] }}) @endif
              </div>
            </div>
            <div class="rounded-lg bg-gray-50 p-2.5 dark:bg-gray-800/70">
              <div class="text-gray-500 dark:text-gray-400">{{ __('Physical Activity') }}</div>
              <div class="mt-0.5 font-semibold text-gray-900 dark:text-gray-100">
                {{ $dayDetail['workout_types'] !== [] ? implode(', ', $dayDetail['workout_types']) : '—' }}
                @if ($dayDetail['workout_minutes']) ({{ $dayDetail['workout_minutes'] }}m) @endif
              </div>
            </div>
          </div>
          @if ($dayDetail['notes_excerpt'])
            <p class="mt-3 rounded-lg border border-gray-100 bg-gray-50 p-3 text-sm text-gray-700 dark:border-gray-800 dark:bg-gray-950 dark:text-gray-300">{{ $dayDetail['notes_excerpt'] }}</p>
          @endif
        @else
          <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ __('No entry recorded for this day.') }}</p>
        @endif
      </div>
    @endif

    <!-- KPI Cards (+ Week-over-Week Comparison Deltas) -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Avg Mood') }}</div>
        <div class="mt-1 flex items-baseline gap-1.5">
          <span class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ $summary['avg_mood'] !== null ? number_format($summary['avg_mood'], 2) : '—' }}</span>
          <span class="text-xs text-gray-400">/5</span>
        </div>
        @if ($prev && $prev['deltas']['mood'] !== null)
          <div class="mt-1 text-xs font-medium {{ $prev['deltas']['mood'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
            {{ sprintf('%+.2f', $prev['deltas']['mood']) }} {{ __('vs prev wk') }}
          </div>
        @endif
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Avg Energy') }}</div>
        <div class="mt-1 flex items-baseline gap-1.5">
          <span class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ $summary['avg_energy'] !== null ? number_format($summary['avg_energy'], 2) : '—' }}</span>
          <span class="text-xs text-gray-400">/5</span>
        </div>
        @if ($prev && $prev['deltas']['energy'] !== null)
          <div class="mt-1 text-xs font-medium {{ $prev['deltas']['energy'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
            {{ sprintf('%+.2f', $prev['deltas']['energy']) }} {{ __('vs prev wk') }}
          </div>
        @endif
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Avg Sleep') }}</div>
        <div class="mt-1 flex items-baseline gap-1.5">
          <span class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ $summary['avg_sleep_hours'] !== null ? number_format($summary['avg_sleep_hours'], 1) . 'h' : '—' }}</span>
        </div>
        @if ($prev && $prev['deltas']['sleep_hours'] !== null)
          <div class="mt-1 text-xs font-medium {{ $prev['deltas']['sleep_hours'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
            {{ sprintf('%+.1fh', $prev['deltas']['sleep_hours']) }} {{ __('vs prev wk') }}
          </div>
        @elseif ($summary['avg_sleep_quality'] !== null)
          <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Quality:') }} {{ number_format($summary['avg_sleep_quality'], 1) }}/5</div>
        @endif
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Workouts') }}</div>
        <div class="mt-1 flex items-baseline gap-1.5">
          <span class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ $summary['workout_days'] }}</span>
          <span class="text-xs text-gray-400">({{ $summary['workout_rate_pct'] }}%)</span>
        </div>
        @if ($prev)
          <div class="mt-1 text-xs font-medium {{ $prev['deltas']['workout_days'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
            {{ sprintf('%+d', $prev['deltas']['workout_days']) }} {{ __('vs prev wk') }}
          </div>
        @elseif ($summary['total_workout_minutes'] > 0)
          <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ round($summary['total_workout_minutes'] / 60, 1) }}h {{ __('total') }}</div>
        @endif
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Work Split') }}</div>
        <div class="mt-1 text-sm font-semibold text-gray-900 dark:text-gray-100">
          {{ $summary['remote_days'] }}R / {{ $summary['onsite_days'] }}O / {{ $summary['hybrid_days'] }}H
        </div>
        <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
          {{ __('Procrast.:') }} {{ $summary['procrastination_rate_pct'] !== null ? $summary['procrastination_rate_pct'] . '%' : '—' }}
        </div>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Hobbies & Notes') }}</div>
        <div class="mt-1 flex items-baseline gap-1.5">
          <span class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ $summary['hobbies_days'] }}</span>
          <span class="text-xs text-gray-400">{{ __('hobby days') }}</span>
        </div>
        <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $summary['days_with_notes'] }} {{ __('days w/ notes') }}</div>
      </div>
    </div>

    <!-- Annual GitHub-Style Heatmap (Interactive Metric Switcher) -->
    <div
      class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900"
      x-data="{
        metric: 'mood',
        tooltip: '',
        cellClass(level) {
          if (level === 0) return 'bg-gray-100 dark:bg-gray-800';
          if (this.metric === 'work_load') {
            return ['', 'bg-sky-200 dark:bg-sky-900', 'bg-amber-200 dark:bg-amber-800', 'bg-orange-400 dark:bg-orange-600', 'bg-rose-500 dark:bg-rose-500', 'bg-rose-600 dark:bg-rose-400'][level] || 'bg-gray-100 dark:bg-gray-800';
          }
          return ['', 'bg-rose-300 dark:bg-rose-800', 'bg-amber-300 dark:bg-amber-700', 'bg-emerald-200 dark:bg-emerald-900', 'bg-emerald-400 dark:bg-emerald-600', 'bg-emerald-600 dark:bg-emerald-400'][level] || 'bg-gray-100 dark:bg-gray-800';
        }
      }"
    >
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Annual Heatmap') }} ({{ $heatmap['year'] }})</h2>
          <p class="h-4 text-xs text-gray-500 dark:text-gray-400" x-text="tooltip || '{{ __('Hover a day for details · click to open entry') }}'"></p>
        </div>

        <div class="flex flex-wrap gap-1">
          @foreach ([
            'mood' => __('Mood'),
            'energy' => __('Energy'),
            'health' => __('Health'),
            'physical_activity' => __('Activity'),
            'sleep_duration' => __('Sleep'),
            'work_load' => __('Work load'),
          ] as $mKey => $mLabel)
            <button type="button" @click="metric = '{{ $mKey }}'" :class="metric === '{{ $mKey }}' ? 'bg-indigo-600 text-white dark:bg-indigo-500' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'" class="cursor-pointer rounded-md px-2.5 py-1 text-xs font-medium transition-colors">
              {{ $mLabel }}
            </button>
          @endforeach
        </div>
      </div>

      <div class="overflow-x-auto pb-2">
        <div class="inline-flex flex-col gap-1">
          <div class="flex gap-[3px] pl-6 text-[10px] text-gray-400">
            @php
              $monthByWeek = collect($heatmap['month_labels'])->pluck('label', 'week')->all();
            @endphp
            @foreach ($heatmap['weeks'] as $wIdx => $week)
              <div class="w-3 shrink-0">{{ $monthByWeek[$wIdx] ?? '' }}</div>
            @endforeach
          </div>

          <div class="flex gap-[3px]">
            <div class="mr-1 flex flex-col justify-between py-0.5 text-[10px] text-gray-400">
              <span>M</span>
              <span>W</span>
              <span>F</span>
              <span>S</span>
            </div>

            @foreach ($heatmap['weeks'] as $week)
              <div class="flex flex-col gap-[3px]">
                @foreach ($week as $day)
                  @if (! $day['in_year'])
                    <div class="size-3 rounded-[2px] bg-transparent"></div>
                  @else
                    @php
                      $mJson = $day['metrics'] !== null ? json_encode($day['metrics'], JSON_HEX_APOS | JSON_HEX_QUOT) : 'null';
                    @endphp
                    <a
                      href="{{ $day['url'] }}"
                      class="size-3 rounded-[2px] transition-transform hover:scale-125"
                      :class="cellClass(({{ $mJson }})?.[metric]?.level ?? 0)"
                      @mouseenter="tooltip = '{{ $day['date'] }} — ' + (({{ $mJson }})?.[metric]?.label ?? 'No data')"
                      @mouseleave="tooltip = ''"
                      aria-label="{{ $day['date'] }}"
                    ></a>
                  @endif
                @endforeach
              </div>
            @endforeach
          </div>
        </div>
      </div>
    </div>

    <!-- Time-Series Trends (SVG Line/Area with 7d & 30d Moving Averages) -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      @foreach ([
        ['key' => 'mood_chart', 'title' => __('Mood trend (1–5)'), 'stroke' => '#6366f1', 'fill' => 'rgba(99,102,241,0.12)'],
        ['key' => 'energy_chart', 'title' => __('Energy trend (1–5)'), 'stroke' => '#f59e0b', 'fill' => 'rgba(245,158,11,0.12)'],
        ['key' => 'sleep_chart', 'title' => __('Sleep duration trend (hours)'), 'stroke' => '#0ea5e9', 'fill' => 'rgba(14,165,233,0.12)'],
        ['key' => 'sleep_quality_chart', 'title' => __('Sleep quality trend (1–5)'), 'stroke' => '#10b981', 'fill' => 'rgba(16,185,129,0.12)'],
      ] as $chartSpec)
        @php $c = $trends[$chartSpec['key']]; @endphp
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <div class="mb-2 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $chartSpec['title'] }}</h3>
            <div class="flex items-center gap-3 text-[11px] text-gray-500 dark:text-gray-400">
              <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-3 rounded" style="background: {{ $chartSpec['stroke'] }}"></span>{{ __('Raw') }}</span>
              <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-3 rounded bg-indigo-500"></span>7d MA</span>
              @if ($c['ma30_path'])
                <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-3 rounded bg-rose-500"></span>30d MA</span>
              @endif
            </div>
          </div>

          @if ($c['has_data'])
            <svg viewBox="0 0 600 170" class="h-44 w-full" preserveAspectRatio="none">
              <line x1="8" y1="12" x2="592" y2="12" stroke="currentColor" stroke-opacity="0.1" />
              <line x1="8" y1="85" x2="592" y2="85" stroke="currentColor" stroke-opacity="0.1" stroke-dasharray="4 4" />
              <line x1="8" y1="158" x2="592" y2="158" stroke="currentColor" stroke-opacity="0.1" />
              <path d="{{ $c['area_path'] }}" fill="{{ $chartSpec['fill'] }}" />
              <path d="{{ $c['raw_path'] }}" fill="none" stroke="{{ $chartSpec['stroke'] }}" stroke-opacity="0.45" stroke-width="1.5" />
              @if ($c['ma7_path'])
                <path d="{{ $c['ma7_path'] }}" fill="none" stroke="#6366f1" stroke-width="2" />
              @endif
              @if ($c['ma30_path'])
                <path d="{{ $c['ma30_path'] }}" fill="none" stroke="#f43f5e" stroke-width="2" stroke-dasharray="5 3" />
              @endif
            </svg>
            <div class="mt-1 flex justify-between text-[11px] text-gray-400">
              <span>{{ $c['start_date'] }}</span>
              <span>{{ $c['count'] }} {{ __('data points') }}</span>
              <span>{{ $c['end_date'] }}</span>
            </div>
          @else
            <div class="flex h-44 items-center justify-center text-xs text-gray-400">{{ __('No data in selected period') }}</div>
          @endif
        </div>
      @endforeach
    </div>

    <!-- Monthly Workout & Work Mode Breakdown -->
    @if ($trends['monthly'] !== [])
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Monthly Workouts, Work Mode & Procrastination') }}</h2>
          <div class="flex flex-wrap gap-3 text-[11px] text-gray-500 dark:text-gray-400">
            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-sm bg-emerald-500"></span>{{ __('Workouts') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-sm bg-sky-500"></span>{{ __('Remote') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-sm bg-indigo-500"></span>{{ __('On-site') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-sm bg-purple-500"></span>{{ __('Hybrid') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-sm bg-rose-500"></span>{{ __('Procrastinated') }}</span>
          </div>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-xs">
            <thead>
              <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                <th class="py-1.5 pr-3">{{ __('Month') }}</th>
                <th class="py-1.5 pr-3">{{ __('Workouts') }}</th>
                <th class="py-1.5 pr-3">{{ __('Remote / On-site / Hybrid') }}</th>
                <th class="py-1.5 text-right">{{ __('Procrast.') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
              @foreach (array_slice($trends['monthly'], -12) as $mRow)
                @php
                  $workTotal = max(1, $mRow['remote_days'] + $mRow['onsite_days'] + $mRow['hybrid_days']);
                  $workoutPct = min(100, round(($mRow['workout_days'] / max(1, $mRow['entries'])) * 100));
                @endphp
                <tr>
                  <td class="py-2 pr-3 font-mono font-medium text-gray-800 dark:text-gray-200">{{ $mRow['month'] }}</td>
                  <td class="w-44 py-2 pr-3">
                    <div class="flex items-center gap-2">
                      <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ $workoutPct }}%"></div>
                      </div>
                      <span class="w-8 text-right text-gray-600 dark:text-gray-300">{{ $mRow['workout_days'] }}d</span>
                    </div>
                  </td>
                  <td class="w-56 py-2 pr-3">
                    @if ($mRow['remote_days'] + $mRow['onsite_days'] + $mRow['hybrid_days'] > 0)
                      <div class="flex h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" title="R:{{ $mRow['remote_days'] }} O:{{ $mRow['onsite_days'] }} H:{{ $mRow['hybrid_days'] }}">
                        <div class="bg-sky-500" style="width: {{ round(($mRow['remote_days'] / $workTotal) * 100) }}%"></div>
                        <div class="bg-indigo-500" style="width: {{ round(($mRow['onsite_days'] / $workTotal) * 100) }}%"></div>
                        <div class="bg-purple-500" style="width: {{ round(($mRow['hybrid_days'] / $workTotal) * 100) }}%"></div>
                      </div>
                    @else
                      <span class="text-gray-400">—</span>
                    @endif
                  </td>
                  <td class="py-2 text-right font-medium {{ $mRow['procrastinated_days'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-400' }}">
                    {{ $mRow['procrastinated_days'] }}d
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif

    <!-- Streaks & Records -->
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <h2 class="mb-3 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Streaks & Records') }}</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
          ['key' => 'workout', 'emoji' => '🏃', 'label' => __('Consecutive Workouts')],
          ['key' => 'sleep_7h', 'emoji' => '😴', 'label' => __('Sleep ≥ 7h')],
          ['key' => 'good_mood', 'emoji' => '🙂', 'label' => __('Good / Great Mood')],
          ['key' => 'logging', 'emoji' => '📓', 'label' => __('Daily Journaling')],
        ] as $st)
          @php $s = $streaks[$st['key']]; @endphp
          <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5 dark:border-gray-700 dark:bg-gray-950">
            <div class="text-xs font-medium text-gray-600 dark:text-gray-300">{{ $st['emoji'] }} {{ $st['label'] }}</div>
            <div class="mt-2 flex items-baseline justify-between">
              <div>
                <div class="text-xl font-bold text-indigo-600 dark:text-indigo-400">{{ $s['best'] }}d</div>
                <div class="text-[11px] text-gray-400">{{ __('Best record') }}</div>
              </div>
              <div class="text-right">
                <div class="text-base font-semibold text-gray-800 dark:text-gray-200">{{ $s['current'] }}d</div>
                <div class="text-[11px] text-gray-400">{{ __('Latest streak') }}</div>
              </div>
            </div>
            @if ($s['best_from'] && $s['best_to'])
              <div class="mt-2 font-mono text-[10px] text-gray-400">{{ $s['best_from'] }} → {{ $s['best_to'] }}</div>
            @endif
          </div>
        @endforeach
      </div>
    </div>

    <!-- Automatic Correlations & Insights -->
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <h2 class="mb-3 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Automatic Correlations & Insights') }}</h2>

      @if ($corr['insights'] !== [])
        <div class="mb-5 grid grid-cols-1 gap-3 md:grid-cols-2">
          @foreach ($corr['insights'] as $insight)
            <div class="{{ $insight['tone'] === 'positive' ? 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-800 dark:bg-emerald-950/30' : ($insight['tone'] === 'negative' ? 'border-rose-200 bg-rose-50/60 dark:border-rose-800 dark:bg-rose-950/30' : 'border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800/60') }} rounded-lg border p-3.5">
              <div class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ $insight['title'] }}</div>
              <p class="mt-1 text-xs text-gray-700 dark:text-gray-300">{{ $insight['detail'] }}</p>
            </div>
          @endforeach
        </div>
      @else
        <p class="mb-4 text-xs text-gray-500 dark:text-gray-400">{{ __('Log at least 2 days per category with mood/energy to unlock automatic correlation insights.') }}</p>
      @endif

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        <!-- Workout vs Rest -->
        <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
          <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Workout vs No Workout') }}</h3>
          <table class="w-full text-xs">
            <thead>
              <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                <th class="pb-1">{{ __('Group') }}</th>
                <th class="pb-1 text-right">n</th>
                <th class="pb-1 text-right">{{ __('Mood') }}</th>
                <th class="pb-1 text-right">{{ __('Energy') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
              @foreach ([$corr['workout_vs_rest']['workout'], $corr['workout_vs_rest']['rest']] as $row)
                <tr>
                  <td class="py-1.5 font-medium text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                  <td class="py-1.5 text-right text-gray-500">{{ $row['n'] }}</td>
                  <td class="py-1.5 text-right font-semibold text-gray-900 dark:text-gray-100">{{ $row['avg_mood'] !== null ? number_format($row['avg_mood'], 2) : '—' }}</td>
                  <td class="py-1.5 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_energy'] !== null ? number_format($row['avg_energy'], 2) : '—' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        <!-- Sleep Buckets -->
        <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
          <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Sleep Hours Impact') }}</h3>
          <table class="w-full text-xs">
            <thead>
              <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                <th class="pb-1">{{ __('Hours') }}</th>
                <th class="pb-1 text-right">n</th>
                <th class="pb-1 text-right">{{ __('Mood') }}</th>
                <th class="pb-1 text-right">{{ __('Energy') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
              @foreach ($corr['sleep_buckets'] as $row)
                <tr>
                  <td class="py-1.5 font-medium text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                  <td class="py-1.5 text-right text-gray-500">{{ $row['n'] }}</td>
                  <td class="py-1.5 text-right font-semibold text-gray-900 dark:text-gray-100">{{ $row['avg_mood'] !== null ? number_format($row['avg_mood'], 2) : '—' }}</td>
                  <td class="py-1.5 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_energy'] !== null ? number_format($row['avg_energy'], 2) : '—' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        @foreach ([
          'work_load' => __('Work Load Impact'),
          'work_mode' => __('Work Mode Impact'),
          'weather' => __('Weather Impact'),
          'social_density' => __('Social Density Impact'),
          'alcohol' => __('Alcohol Impact'),
        ] as $cKey => $cTitle)
          <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $cTitle }}</h3>
            <table class="w-full text-xs">
              <thead>
                <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                  <th class="pb-1">{{ __('Category') }}</th>
                  <th class="pb-1 text-right">n</th>
                  <th class="pb-1 text-right">{{ __('Mood') }}</th>
                  <th class="pb-1 text-right">{{ __('Energy') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($corr[$cKey] as $row)
                  <tr>
                    <td class="py-1.5 font-medium text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                    <td class="py-1.5 text-right text-gray-500">{{ $row['n'] }}</td>
                    <td class="py-1.5 text-right font-semibold text-gray-900 dark:text-gray-100">{{ $row['avg_mood'] !== null ? number_format($row['avg_mood'], 2) : '—' }}</td>
                    <td class="py-1.5 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_energy'] !== null ? number_format($row['avg_energy'], 2) : '—' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endforeach
      </div>
    </div>

    <!-- Distributions + Top People & Top Tags -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
      @foreach ([
        'mood' => __('Mood distribution'),
        'day_type' => __('Day types'),
        'hobbies' => __('Hobbies'),
        'physical_activity' => __('Physical activities'),
        'shopping_types' => __('Shopping types'),
        'travel_modes' => __('Travel modes'),
      ] as $dKey => $dTitle)
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $dTitle }}</h3>
          @if ($dist[$dKey] !== [])
            <div class="space-y-2">
              @foreach ($dist[$dKey] as $row)
                <div>
                  <div class="mb-0.5 flex justify-between text-xs">
                    <span class="text-gray-700 dark:text-gray-300">{{ $row['label'] }}</span>
                    <span class="font-medium text-gray-900 dark:text-gray-100">{{ $row['count'] }} ({{ $row['pct'] }}%)</span>
                  </div>
                  <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                    <div class="h-full rounded-full bg-indigo-500 dark:bg-indigo-400" style="width: {{ min(100, $row['pct']) }}%"></div>
                  </div>
                </div>
              @endforeach
            </div>
          @else
            <p class="text-xs text-gray-400">{{ __('No data in selected period') }}</p>
          @endif
        </div>
      @endforeach

      <!-- Top People -->
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Top People') }}</h3>
        @if ($dist['top_people'] !== [])
          <div class="flex flex-wrap gap-1.5">
            @foreach ($dist['top_people'] as $person)
              <a href="{{ route('journal.search.index', ['slug' => $journal->slug, 'people' => $person['name']]) }}" class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-800 hover:bg-indigo-100 dark:border-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200 dark:hover:bg-indigo-900/60">
                <span>{{ $person['name'] }}</span>
                <span class="rounded-full bg-indigo-200/70 px-1.5 text-[10px] dark:bg-indigo-800">{{ $person['count'] }}</span>
              </a>
            @endforeach
          </div>
        @else
          <p class="text-xs text-gray-400">{{ __('No people tagged in selected period') }}</p>
        @endif
      </div>

      <!-- Top Tags -->
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Top Tags') }}</h3>
        @if ($dist['top_tags'] !== [])
          <div class="flex flex-wrap gap-1.5">
            @foreach ($dist['top_tags'] as $tag)
              <a href="{{ route('journal.search.index', ['slug' => $journal->slug, 'tags' => $tag['name']]) }}" class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-800 hover:bg-emerald-100 dark:border-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200 dark:hover:bg-emerald-900/60">
                <span>#{{ $tag['name'] }}</span>
                <span class="rounded-full bg-emerald-200/70 px-1.5 text-[10px] dark:bg-emerald-800">{{ $tag['count'] }}</span>
              </a>
            @endforeach
          </div>
        @else
          <p class="text-xs text-gray-400">{{ __('No tags in selected period') }}</p>
        @endif
      </div>
    </div>

    <!-- Multi-Year Comparison Table -->
    @if ($multiYear !== [])
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="mb-3 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Multi-Year Comparison') }}</h2>
        <div class="overflow-x-auto">
          <table class="w-full text-xs">
            <thead>
              <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-gray-700 dark:text-gray-400">
                <th class="py-2 pr-3">{{ __('Year') }}</th>
                <th class="py-2 pr-3 text-right">{{ __('Entries') }}</th>
                <th class="py-2 pr-3 text-right">{{ __('Avg Mood') }}</th>
                <th class="py-2 pr-3 text-right">{{ __('Avg Energy') }}</th>
                <th class="py-2 pr-3 text-right">{{ __('Avg Sleep') }}</th>
                <th class="py-2 pr-3 text-right">{{ __('Workouts') }}</th>
                <th class="py-2 pr-3 text-right">{{ __('Remote / On-site / Hybrid') }}</th>
                <th class="py-2 pr-3 text-right">{{ __('Procrast.') }}</th>
                <th class="py-2 text-right">{{ __('Top Tag') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
              @foreach ($multiYear as $row)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                  <td class="py-2 pr-3 font-semibold">
                    <a href="{{ route('journal.analytics.index', ['slug' => $journal->slug, 'range' => 'year', 'year' => $row['year']]) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ $row['year'] }}</a>
                  </td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $row['entries_count'] }}</td>
                  <td class="py-2 pr-3 text-right font-medium text-gray-900 dark:text-gray-100">{{ $row['avg_mood'] !== null ? number_format($row['avg_mood'], 2) : '—' }}</td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_energy'] !== null ? number_format($row['avg_energy'], 2) : '—' }}</td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_sleep_hours'] !== null ? number_format($row['avg_sleep_hours'], 1) . 'h' : '—' }}</td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $row['workout_days'] }} ({{ $row['workout_rate_pct'] }}%)</td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $row['remote_days'] }} / {{ $row['onsite_days'] }} / {{ $row['hybrid_days'] }}</td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $row['procrastination_rate_pct'] !== null ? $row['procrastination_rate_pct'] . '%' : '—' }}</td>
                  <td class="py-2 text-right font-mono text-emerald-700 dark:text-emerald-300">{{ $row['top_tag'] ? '#' . $row['top_tag'] : '—' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif

    <!-- Phase 8: Advanced Statistical & Temporal Intelligence -->
    @if (isset($analytics['advanced']) && is_array($analytics['advanced']))
      @php
        $adv = $analytics['advanced'];
        $cov = $adv['data_coverage'];
      @endphp
      <div class="space-y-4 rounded-xl border border-indigo-200/70 bg-white p-5 shadow-xs dark:border-indigo-900/70 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Advanced Statistical & Temporal Intelligence') }}</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              {{ __('Observed days:') }} <strong>{{ $cov['observed_days'] }}/{{ $cov['days_in_period'] }}</strong> ({{ $cov['coverage_pct'] }}% &middot; {{ $cov['missing_days'] }} {{ __('missing days') }})
            </p>
          </div>
          <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[11px] text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
            {{ $adv['causation_disclaimer'] }}
          </span>
        </div>

        <!-- Correlation Matrix (Pearson / Spearman + 95% CI) -->
        @php
          $validCorrRows = array_values(array_filter($adv['correlation_matrix'], static fn (array $r): bool => $r['n'] > 0));
        @endphp
        @if ($validCorrRows !== [])
          <div>
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Cross-Module Correlation Matrix') }}</h3>
            <div class="overflow-x-auto">
              <table class="w-full text-xs">
                <thead>
                  <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-gray-700 dark:text-gray-400">
                    <th class="py-1.5 pr-3">{{ __('Pair') }}</th>
                    <th class="py-1.5 pr-3 text-right">n</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Missing') }}</th>
                    <th class="py-1.5 pr-3 text-right">Pearson r</th>
                    <th class="py-1.5 pr-3 text-right">Spearman &rho;</th>
                    <th class="py-1.5 text-right">95% CI</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                  @foreach ($validCorrRows as $row)
                    <tr>
                      <td class="py-1.5 pr-3 font-medium text-gray-800 dark:text-gray-200">{{ str_replace('_', ' ', $row['metric_x']) }} &harr; {{ str_replace('_', ' ', $row['metric_y']) }}</td>
                      <td class="py-1.5 pr-3 text-right text-gray-600 dark:text-gray-400">{{ $row['n'] }}</td>
                      <td class="py-1.5 pr-3 text-right text-gray-400">{{ $row['missing_pairs'] }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono {{ $row['sufficient_sample'] ? 'text-gray-900 dark:text-gray-100' : 'text-gray-400' }}">
                        {{ $row['sufficient_sample'] && $row['pearson_r'] !== null ? number_format((float) $row['pearson_r'], 2) : __('low n') }}
                      </td>
                      <td class="py-1.5 pr-3 text-right font-mono {{ $row['sufficient_sample'] ? 'text-gray-900 dark:text-gray-100' : 'text-gray-400' }}">
                        {{ $row['sufficient_sample'] && $row['spearman_rho'] !== null ? number_format((float) $row['spearman_rho'], 2) : '—' }}
                      </td>
                      <td class="py-1.5 text-right font-mono text-gray-500 dark:text-gray-400">
                        @if ($row['ci_95_low'] !== null && $row['ci_95_high'] !== null)
                          [{{ number_format((float) $row['ci_95_low'], 2) }}, {{ number_format((float) $row['ci_95_high'], 2) }}]
                        @else
                          —
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        @endif

        <!-- Personal Rolling Baselines & Anomalies -->
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Personal Rolling Baselines (7d / 30d / 90d / 365d)') }}</h3>
            @if ($adv['personal_baselines'] !== [])
              <table class="w-full text-xs">
                <thead>
                  <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                    <th class="pb-1">{{ __('Metric') }}</th>
                    <th class="pb-1 text-right">7d</th>
                    <th class="pb-1 text-right">30d</th>
                    <th class="pb-1 text-right">90d</th>
                    <th class="pb-1 text-right">365d</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                  @foreach ($adv['personal_baselines'] as $mKey => $wins)
                    <tr>
                      <td class="py-1 font-medium text-gray-800 dark:text-gray-200">{{ str_replace('_', ' ', ucfirst($mKey)) }}</td>
                      @foreach (['7d', '30d', '90d', '365d'] as $w)
                        <td class="py-1 text-right font-mono text-gray-700 dark:text-gray-300">
                          {{ $wins[$w]['mean'] !== null ? number_format((float) $wins[$w]['mean'], 2) : '—' }}
                        </td>
                      @endforeach
                    </tr>
                  @endforeach
                </tbody>
              </table>
            @else
              <p class="text-xs text-gray-400">{{ __('Not enough observations yet.') }}</p>
            @endif
          </div>

          <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Detected Baseline Anomalies & Change Points') }}</h3>
            @if ($adv['anomalies'] !== [] || $adv['change_points'] !== [])
              <ul class="space-y-1.5 text-xs">
                @foreach ($adv['change_points'] as $cp)
                  <li class="rounded bg-indigo-50 px-2 py-1 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
                    <strong>{{ __('Shift:') }} {{ str_replace('_', ' ', $cp['metric']) }}</strong> {{ __('around') }} {{ $cp['change_date'] }} ({{ $cp['before_mean'] }} &rarr; {{ $cp['after_mean'] }}, d={{ $cp['effect_size'] }})
                  </li>
                @endforeach
                @foreach (array_slice($adv['anomalies'], 0, 5) as $an)
                  <li class="rounded bg-amber-50 px-2 py-1 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                    {{ $an['date'] }} &middot; <strong>{{ str_replace('_', ' ', $an['metric']) }}</strong>: {{ $an['observed_value'] }} ({{ __('baseline') }} {{ $an['baseline_mean'] }}, z={{ $an['z_score'] }})
                  </li>
                @endforeach
              </ul>
            @else
              <p class="text-xs text-gray-400">{{ __('No statistically significant anomalies or shifts detected in this window.') }}</p>
            @endif
          </div>
        </div>
      </div>
    @endif
  </div>
</x-app-layout>
