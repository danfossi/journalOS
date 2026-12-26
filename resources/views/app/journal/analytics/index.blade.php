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
  $heatmaps = $analytics['heatmaps'] ?? [$analytics['heatmap']];
  $trends = $analytics['trends'];
  $dist = $analytics['distributions'];
  $streaks = $analytics['streaks'];
  $multiYear = $analytics['multi_year'];
  $corr = $analytics['correlations'];
  $enabledModules = $analytics['enabled_modules'] ?? \App\Helpers\ModuleCatalog::moduleKeys();
  $isModEnabled = static fn (string $mod): bool => in_array($mod, $enabledModules, true);

  $ranges = [
      'day' => __('Day'),
      'week' => __('Week'),
      'month' => __('Month'),
      'quarter' => __('Quarter'),
      'year' => __('Year'),
      'all' => __('All-Time'),
      'custom' => __('Custom'),
  ];

  $monthNames = [
      1 => __('January'), 2 => __('February'), 3 => __('March'), 4 => __('April'),
      5 => __('May'), 6 => __('June'), 7 => __('July'), 8 => __('August'),
      9 => __('September'), 10 => __('October'), 11 => __('November'), 12 => __('December'),
  ];

  $heatmapLookup = [];
  foreach ($heatmaps as $hm) {
      foreach ($hm['weeks'] as $wk) {
          foreach ($wk as $hmDay) {
              if ($hmDay['metrics'] !== null) {
                  $heatmapLookup[$hmDay['date']] = [
                      'm' => $hmDay['metrics'],
                      'h' => $hmDay['event_hint'] ?? null,
                  ];
              }
          }
      }
  }

  $allHeatmapMetrics = [
      'mood' => ['module' => 'mood', 'label' => __('Mood')],
      'energy' => ['module' => 'energy', 'label' => __('Energy')],
      'health' => ['module' => 'health', 'label' => __('Health')],
      'physical_activity' => ['module' => 'physical_activity', 'label' => __('Physical Activity')],
      'sleep_duration' => ['module' => 'sleep', 'label' => __('Sleep')],
      'work_load' => ['module' => 'work', 'label' => __('Work load')],
      'hobbies' => ['module' => 'hobbies', 'label' => __('Hobbies')],
      'sexual_activity' => ['module' => 'sexual_activity', 'label' => __('Sexual Activity')],
      'hygiene' => ['module' => 'hygiene', 'label' => __('Hygiene')],
      'social_density' => ['module' => 'social_density', 'label' => __('Social Density')],
      'cognitive_load' => ['module' => 'cognitive_load', 'label' => __('Cognitive Load')],
      'reading' => ['module' => 'reading', 'label' => __('Reading')],
      'alcohol' => ['module' => 'substances_habits', 'label' => __('Alcohol')],
  ];
  $heatmapMetrics = [];
  foreach ($allHeatmapMetrics as $hmKey => $hmSpec) {
      if ($isModEnabled($hmSpec['module'])) {
          $heatmapMetrics[$hmKey] = $hmSpec['label'];
      }
  }
  $defaultHeatmapMetric = array_key_exists('mood', $heatmapMetrics)
      ? 'mood'
      : (array_key_first($heatmapMetrics) ?? 'mood');

  $rawChartGroups = [
      'core' => [
          'label' => __('Core Wellbeing'),
          'charts' => [
              ['module' => 'mood', 'key' => 'mood_chart', 'title' => __('Mood trend (1–5)'), 'unit' => '/5', 'stroke' => '#6366f1', 'fill' => 'rgba(99,102,241,0.12)'],
              ['module' => 'energy', 'key' => 'energy_chart', 'title' => __('Energy trend (1–5)'), 'unit' => '/5', 'stroke' => '#f59e0b', 'fill' => 'rgba(245,158,11,0.12)'],
              ['module' => 'health', 'key' => 'health_chart', 'title' => __('Health trend (1–3)'), 'unit' => '/3', 'stroke' => '#22c55e', 'fill' => 'rgba(34,197,94,0.12)'],
              ['module' => 'sleep', 'key' => 'sleep_chart', 'title' => __('Sleep duration trend (hours)'), 'unit' => 'h', 'stroke' => '#0ea5e9', 'fill' => 'rgba(14,165,233,0.12)'],
              ['module' => 'sleep', 'key' => 'sleep_quality_chart', 'title' => __('Sleep quality trend (1–5)'), 'unit' => '/5', 'stroke' => '#10b981', 'fill' => 'rgba(16,185,129,0.12)'],
          ],
      ],
      'work_rhythm' => [
          'label' => __('Work, Activity & Rhythm'),
          'charts' => [
              ['module' => 'physical_activity', 'key' => 'physical_activity_chart', 'title' => __('Physical activity intensity (0–3)'), 'unit' => '/3', 'stroke' => '#059669', 'fill' => 'rgba(5,150,105,0.12)'],
              ['module' => 'work', 'key' => 'work_load_chart', 'title' => __('Work load trend (0–3)'), 'unit' => '/3', 'stroke' => '#4f46e5', 'fill' => 'rgba(79,70,229,0.12)'],
              ['module' => 'day_type', 'key' => 'day_type_chart', 'title' => __('Day type rhythm (1–5)'), 'unit' => '', 'stroke' => '#0284c7', 'fill' => 'rgba(2,132,199,0.12)'],
              ['module' => 'primary_obligation', 'key' => 'primary_obligation_chart', 'title' => __('Primary obligation focus'), 'unit' => '', 'stroke' => '#7c3aed', 'fill' => 'rgba(124,58,237,0.12)'],
              ['module' => 'cognitive_load', 'key' => 'cognitive_load_chart', 'title' => __('Cognitive load trend (1–4)'), 'unit' => '/4', 'stroke' => '#f97316', 'fill' => 'rgba(249,115,22,0.12)'],
          ],
      ],
      'lifestyle' => [
          'label' => __('Lifestyle & Body'),
          'charts' => [
              ['module' => 'hobbies', 'key' => 'hobbies_chart', 'title' => __('Hobbies enjoyment trend (0–3)'), 'unit' => '/3', 'stroke' => '#8b5cf6', 'fill' => 'rgba(139,92,246,0.12)'],
              ['module' => 'sexual_activity', 'key' => 'sexual_activity_chart', 'title' => __('Sexual activity trend (0–1)'), 'unit' => '', 'stroke' => '#ec4899', 'fill' => 'rgba(236,72,153,0.12)'],
              ['module' => 'hygiene', 'key' => 'hygiene_chart', 'title' => __('Hygiene score trend (0–3)'), 'unit' => '/3', 'stroke' => '#14b8a6', 'fill' => 'rgba(20,184,166,0.12)'],
              ['module' => 'reading', 'key' => 'reading_chart', 'title' => __('Reading intensity trend (0–4)'), 'unit' => '/4', 'stroke' => '#3b82f6', 'fill' => 'rgba(59,130,246,0.12)'],
              ['module' => 'meals', 'key' => 'meals_chart', 'title' => __('Meals logged trend (0–4)'), 'unit' => '', 'stroke' => '#ea580c', 'fill' => 'rgba(234,88,12,0.12)'],
              ['module' => 'substances_habits', 'key' => 'caffeine_chart', 'title' => __('Caffeine intake trend (cups)'), 'unit' => ' cups', 'stroke' => '#a16207', 'fill' => 'rgba(161,98,7,0.12)'],
              ['module' => 'substances_habits', 'key' => 'alcohol_chart', 'title' => __('Alcohol level trend (0–3)'), 'unit' => '/3', 'stroke' => '#e11d48', 'fill' => 'rgba(225,29,72,0.12)'],
          ],
      ],
      'social_world' => [
          'label' => __('Social, Travel & Environment'),
          'charts' => [
              ['module' => 'social_density', 'key' => 'social_density_chart', 'title' => __('Social density trend (1–4)'), 'unit' => '/4', 'stroke' => '#06b6d4', 'fill' => 'rgba(6,182,212,0.12)'],
              ['module' => 'social_events', 'key' => 'social_events_chart', 'title' => __('Social events tone (1–3)'), 'unit' => '/3', 'stroke' => '#db2777', 'fill' => 'rgba(219,39,119,0.12)'],
              ['module' => 'travel', 'key' => 'travel_chart', 'title' => __('Travel frequency (0–1)'), 'unit' => '', 'stroke' => '#0d9488', 'fill' => 'rgba(13,148,136,0.12)'],
              ['module' => 'shopping', 'key' => 'shopping_chart', 'title' => __('Shopping days (0–1)'), 'unit' => '', 'stroke' => '#d97706', 'fill' => 'rgba(217,119,6,0.12)'],
              ['module' => 'weather', 'key' => 'weather_chart', 'title' => __('Weather temperature trend (1–5)'), 'unit' => '/5', 'stroke' => '#38bdf8', 'fill' => 'rgba(56,189,248,0.12)'],
              ['module' => 'weather_influence', 'key' => 'weather_influence_chart', 'title' => __('Weather mood effect (1–4)'), 'unit' => '/4', 'stroke' => '#60a5fa', 'fill' => 'rgba(96,165,250,0.12)'],
              ['module' => 'kids', 'key' => 'kids_chart', 'title' => __('Kids today (0–1)'), 'unit' => '', 'stroke' => '#f472b6', 'fill' => 'rgba(244,114,182,0.12)'],
              ['module' => 'people_tags', 'key' => 'people_tags_chart', 'title' => __('People & tags logged per day'), 'unit' => '', 'stroke' => '#6366f1', 'fill' => 'rgba(99,102,241,0.12)'],
          ],
      ],
  ];

  $chartGroups = [];
  $enabledChartsCount = 0;
  foreach ($rawChartGroups as $gKey => $group) {
      $filteredCharts = array_values(array_filter(
          $group['charts'],
          static fn (array $ch): bool => $isModEnabled($ch['module']) && isset($trends[$ch['key']]),
      ));
      if ($filteredCharts !== []) {
          $chartGroups[$gKey] = [
              'label' => $group['label'],
              'charts' => $filteredCharts,
          ];
          $enabledChartsCount += count($filteredCharts);
      }
  }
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
      @if ($period['range'] !== 'all')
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
          @elseif ($period['range'] === 'quarter')
            @php
              $selectedQuarterStart = (int) (floor(($period['selected_month'] - 1) / 3) * 3) + 1;
            @endphp
            <div>
              <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ __('Quarter') }}</label>
              <select name="month" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
                <option value="1" @selected($selectedQuarterStart === 1)>Q1 ({{ __('Jan–Mar') }})</option>
                <option value="4" @selected($selectedQuarterStart === 4)>Q2 ({{ __('Apr–Jun') }})</option>
                <option value="7" @selected($selectedQuarterStart === 7)>Q3 ({{ __('Jul–Sep') }})</option>
                <option value="10" @selected($selectedQuarterStart === 10)>Q4 ({{ __('Oct–Dec') }})</option>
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
          @elseif ($period['range'] === 'year')
            <div>
              <label class="mb-1 block font-medium text-gray-600 dark:text-gray-300">{{ __('Year') }}</label>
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
      @endif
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

    <!-- Multi-Year GitHub-Style Activity Heatmap (Enabled Modules Only) -->
    @if ($heatmapMetrics !== [])
    <div
      class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900"
      x-data="{
        metric: @js($defaultHeatmapMetric),
        tooltip: '',
        data: @js($heatmapLookup),
        noDataLabel: @js(__('No data')),
        reverseMetrics: ['work_load', 'cognitive_load', 'alcohol'],
        cellClass(dateStr, inRange) {
          if (!inRange) return 'bg-gray-100/40 dark:bg-gray-800/30 opacity-30';
          const level = this.data[dateStr]?.m?.[this.metric]?.level ?? 0;
          if (level === 0) return 'bg-gray-100 dark:bg-gray-800';
          if (this.reverseMetrics.includes(this.metric)) {
            return ['', 'bg-sky-200 dark:bg-sky-900', 'bg-amber-200 dark:bg-amber-800', 'bg-orange-400 dark:bg-orange-600', 'bg-rose-500 dark:bg-rose-500', 'bg-rose-600 dark:bg-rose-400'][level] || 'bg-gray-100 dark:bg-gray-800';
          }
          return ['', 'bg-rose-300 dark:bg-rose-800', 'bg-amber-300 dark:bg-amber-700', 'bg-emerald-200 dark:bg-emerald-900', 'bg-emerald-400 dark:bg-emerald-600', 'bg-emerald-600 dark:bg-emerald-400'][level] || 'bg-gray-100 dark:bg-gray-800';
        },
        hoverDay(dateStr) {
          const item = this.data[dateStr];
          const valLabel = item?.m?.[this.metric]?.label ?? this.noDataLabel;
          const hint = item?.h ? (' · ' + item.h) : '';
          this.tooltip = dateStr + ' — ' + valLabel + hint;
        }
      }"
    >
      <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">
            @if (count($heatmaps) > 1)
              {{ __('Multi-Year Heatmap') }} ({{ $heatmaps[count($heatmaps) - 1]['year'] }}–{{ $heatmaps[0]['year'] }})
            @else
              {{ __('Annual Heatmap') }} ({{ $heatmaps[0]['year'] }})
            @endif
          </h2>
          <p class="min-h-4 text-xs text-gray-500 dark:text-gray-400" x-text="tooltip || '{{ __('Hover a day for details & events · click to open entry') }}'"></p>
        </div>

        <div class="flex flex-wrap gap-1">
          @foreach ($heatmapMetrics as $mKey => $mLabel)
            <button type="button" @click="metric = '{{ $mKey }}'" :class="metric === '{{ $mKey }}' ? 'bg-indigo-600 text-white dark:bg-indigo-500' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'" class="cursor-pointer rounded-md px-2.5 py-1 text-xs font-medium transition-colors">
              {{ $mLabel }}
            </button>
          @endforeach
        </div>
      </div>

      <div class="space-y-5">
        @foreach ($heatmaps as $hm)
          <div>
            @if (count($heatmaps) > 1 || ($hm['clipped'] ?? false))
              <div class="mb-1.5 flex items-center gap-2 text-xs">
                <span class="font-semibold text-gray-800 dark:text-gray-200">{{ $hm['year'] }}</span>
                @if ($hm['clipped'] ?? false)
                  <span class="rounded bg-indigo-50 px-1.5 py-0.5 font-mono text-[10px] text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                    {{ $hm['from'] }} → {{ $hm['to'] }}
                  </span>
                @endif
              </div>
            @endif

            <div class="overflow-x-auto pb-1">
              <div class="inline-flex flex-col gap-1">
                <div class="flex gap-[3px] pl-6 text-[10px] text-gray-400">
                  @php
                    $monthByWeek = collect($hm['month_labels'])->pluck('label', 'week')->all();
                  @endphp
                  @foreach ($hm['weeks'] as $wIdx => $week)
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

                  @foreach ($hm['weeks'] as $week)
                    <div class="flex flex-col gap-[3px]">
                      @foreach ($week as $day)
                        @if (! $day['in_year'])
                          <div class="size-3 rounded-[2px] bg-transparent"></div>
                        @elseif (! ($day['in_range'] ?? true))
                          <div class="size-3 rounded-[2px] bg-gray-100/40 opacity-30 dark:bg-gray-800/30" title="{{ $day['date'] }} ({{ __('outside selected range') }})"></div>
                        @else
                          <a
                            href="{{ $day['url'] }}"
                            class="size-3 rounded-[2px] transition-transform hover:scale-125"
                            :class="cellClass('{{ $day['date'] }}', true)"
                            @mouseenter="hoverDay('{{ $day['date'] }}')"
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
        @endforeach
      </div>
    </div>
    @endif

    <!-- Interactive Time-Series Trends across Enabled Modules (Hover for Events & Anomalous Spikes) -->
    <div
      class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900"
      x-data="{ trendTab: 'all' }"
    >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Module Trends & Interactive Event Explorer') }}</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ __('Hover any point or red anomaly spike to inspect associated events & notes · click to open the journal entry') }}
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1 dark:border-gray-700 dark:bg-gray-950">
          <button type="button" @click="trendTab = 'all'" :class="trendTab === 'all' ? 'bg-indigo-600 text-white dark:bg-indigo-500' : 'text-gray-700 hover:bg-gray-200/70 dark:text-gray-300 dark:hover:bg-gray-800'" class="cursor-pointer rounded-md px-2.5 py-1 text-xs font-medium transition-colors">
            {{ __('All') }} ({{ $enabledChartsCount }})
          </button>
          @foreach ($chartGroups as $gKey => $group)
            <button type="button" @click="trendTab = '{{ $gKey }}'" :class="trendTab === '{{ $gKey }}' ? 'bg-indigo-600 text-white dark:bg-indigo-500' : 'text-gray-700 hover:bg-gray-200/70 dark:text-gray-300 dark:hover:bg-gray-800'" class="cursor-pointer rounded-md px-2.5 py-1 text-xs font-medium transition-colors">
              {{ $group['label'] }}
            </button>
          @endforeach
        </div>
      </div>

      @foreach ($chartGroups as $gKey => $group)
        <div x-show="trendTab === 'all' || trendTab === '{{ $gKey }}'" class="space-y-3">
          <h3 class="text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ $group['label'] }}</h3>
          <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ($group['charts'] as $chartSpec)
              @php $c = $trends[$chartSpec['key']] ?? ['has_data' => false, 'points' => [], 'count' => 0]; @endphp
              <div
                class="rounded-xl border border-gray-200 bg-gray-50/40 p-4 dark:border-gray-800 dark:bg-gray-950/40"
                x-data="{
                  pts: @js($c['points'] ?? []),
                  active: null,
                  unit: @js($chartSpec['unit']),
                  pick(e) {
                    if (!this.pts || this.pts.length === 0) return;
                    const rect = e.currentTarget.getBoundingClientRect();
                    if (rect.width <= 0) return;
                    const svgX = ((e.clientX - rect.left) / rect.width) * 600;
                    let best = this.pts[0];
                    let bestDist = Math.abs(best.x - svgX);
                    for (let i = 1; i < this.pts.length; i++) {
                      const d = Math.abs(this.pts[i].x - svgX);
                      if (d < bestDist) { bestDist = d; best = this.pts[i]; }
                    }
                    this.active = best;
                  },
                  openActive() {
                    if (this.active && this.active.url) {
                      window.location.href = this.active.url;
                    }
                  }
                }"
              >
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                  <h4 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $chartSpec['title'] }}</h4>
                  <div class="flex items-center gap-2.5 text-[11px] text-gray-500 dark:text-gray-400">
                    <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-3 rounded" style="background: {{ $chartSpec['stroke'] }}"></span>{{ __('Raw') }}</span>
                    <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-3 rounded bg-indigo-500"></span>7d</span>
                    @if (! empty($c['ma30_path']))
                      <span class="inline-flex items-center gap-1"><span class="inline-block h-0.5 w-3 rounded bg-rose-500"></span>30d</span>
                    @endif
                  </div>
                </div>

                @if ($c['has_data'])
                  <div
                    class="relative h-44 w-full cursor-crosshair select-none"
                    @mousemove="pick($event)"
                    @mouseleave="active = null"
                    @click="openActive()"
                  >
                    <svg viewBox="0 0 600 170" class="h-full w-full" preserveAspectRatio="none">
                      <line x1="8" y1="12" x2="592" y2="12" stroke="currentColor" stroke-opacity="0.1" />
                      <line x1="8" y1="85" x2="592" y2="85" stroke="currentColor" stroke-opacity="0.1" stroke-dasharray="4 4" />
                      <line x1="8" y1="158" x2="592" y2="158" stroke="currentColor" stroke-opacity="0.1" />
                      <path d="{{ $c['area_path'] }}" fill="{{ $chartSpec['fill'] }}" />
                      <path d="{{ $c['raw_path'] }}" fill="none" stroke="{{ $chartSpec['stroke'] }}" stroke-opacity="0.5" stroke-width="1.5" />
                      @if ($c['ma7_path'])
                        <path d="{{ $c['ma7_path'] }}" fill="none" stroke="#6366f1" stroke-width="2" />
                      @endif
                      @if ($c['ma30_path'])
                        <path d="{{ $c['ma30_path'] }}" fill="none" stroke="#f43f5e" stroke-width="2" stroke-dasharray="5 3" />
                      @endif
                      <template x-if="active">
                        <line :x1="active.x" y1="8" :x2="active.x" y2="162" stroke="#6366f1" stroke-opacity="0.6" stroke-width="1.2" stroke-dasharray="3 3" />
                      </template>
                    </svg>

                    <!-- Highlighted Anomaly Spike Dots (Always crisp circles) -->
                    <template x-for="pt in pts.filter(p => p.is_anomaly)" :key="pt.date">
                      <div
                        class="pointer-events-auto absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-rose-500 ring-2 ring-white dark:ring-gray-900"
                        :style="`left: ${(pt.x / 600) * 100}%; top: ${(pt.y / 170) * 100}%;`"
                        @mouseenter.stop="active = pt"
                      ></div>
                    </template>

                    <!-- Active Hovered Point Indicator -->
                    <template x-if="active">
                      <div
                        class="pointer-events-none absolute size-3 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white dark:ring-gray-900"
                        :class="active.is_anomaly ? 'bg-rose-600' : 'bg-indigo-600'"
                        :style="`left: ${(active.x / 600) * 100}%; top: ${(active.y / 170) * 100}%;`"
                      ></div>
                    </template>

                    <!-- Floating Rich Event & Spike Context Tooltip -->
                    <template x-if="active">
                      <div
                        class="pointer-events-none absolute top-1 z-30 w-64 rounded-lg border border-gray-200 bg-white/95 p-2.5 text-xs shadow-lg backdrop-blur-xs dark:border-gray-700 dark:bg-gray-900/95"
                        :style="active.x > 330 ? 'left: 6px;' : 'right: 6px;'"
                      >
                        <div class="flex items-center justify-between gap-2">
                          <span class="font-mono font-semibold text-gray-900 dark:text-gray-100" x-text="active.date"></span>
                          <template x-if="active.is_anomaly">
                            <span class="rounded bg-rose-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-rose-700 dark:bg-rose-900/60 dark:text-rose-200" x-text="'⚡ z=' + active.z_score"></span>
                          </template>
                        </div>

                        <div class="mt-1 flex flex-wrap items-baseline gap-2 text-gray-700 dark:text-gray-300">
                          <span class="font-semibold text-indigo-600 dark:text-indigo-400" x-text="active.label + (active.label != String(active.val) ? ' (' + active.val + unit + ')' : unit)"></span>
                          <template x-if="active.ma7 !== null">
                            <span class="text-[10px] text-gray-400" x-text="'7d: ' + active.ma7"></span>
                          </template>
                          <template x-if="active.ma30 !== null">
                            <span class="text-[10px] text-gray-400" x-text="'30d: ' + active.ma30"></span>
                          </template>
                        </div>

                        <template x-if="active.events && active.events.length > 0">
                          <div class="mt-1.5 space-y-0.5 border-t border-gray-100 pt-1.5 dark:border-gray-800">
                            <div class="text-[10px] font-semibold tracking-wide text-amber-600 uppercase dark:text-amber-400">{{ __('Events') }}</div>
                            <template x-for="ev in active.events" :key="ev">
                              <div class="truncate text-[11px] font-medium text-gray-800 dark:text-gray-200" x-text="'• ' + ev"></div>
                            </template>
                          </div>
                        </template>

                        <template x-if="active.note">
                          <p class="mt-1.5 line-clamp-2 border-t border-gray-100 pt-1.5 text-[11px] text-gray-600 italic dark:border-gray-800 dark:text-gray-400" x-text="active.note"></p>
                        </template>

                        <template x-if="(active.people && active.people.length > 0) || (active.tags && active.tags.length > 0)">
                          <div class="mt-1.5 flex flex-wrap gap-1 border-t border-gray-100 pt-1.5 dark:border-gray-800">
                            <template x-for="p in (active.people || [])" :key="'p-' + p">
                              <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300" x-text="p"></span>
                            </template>
                            <template x-for="t in (active.tags || [])" :key="'t-' + t">
                              <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300" x-text="'#' + t"></span>
                            </template>
                          </div>
                        </template>

                        <div class="mt-1.5 text-[10px] text-indigo-500 dark:text-indigo-400">{{ __('Click to open entry →') }}</div>
                      </div>
                    </template>
                  </div>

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
        </div>
      @endforeach
    </div>

    <!-- Monthly Activity & Module Breakdown -->
    @if ($trends['monthly'] !== [])
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('Monthly Multi-Module Breakdown') }}</h2>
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
                <th class="py-1.5 pr-3 text-right">{{ __('Hobbies') }}</th>
                <th class="py-1.5 pr-3 text-right">{{ __('Intimacy') }}</th>
                <th class="py-1.5 pr-3 text-right">{{ __('Reading') }}</th>
                <th class="py-1.5 pr-3 text-right">{{ __('Hygiene') }}</th>
                <th class="py-1.5 pr-3 text-right">{{ __('Cog. Load') }}</th>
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
                  <td class="w-36 py-2 pr-3">
                    <div class="flex items-center gap-2">
                      <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ $workoutPct }}%"></div>
                      </div>
                      <span class="w-8 text-right text-gray-600 dark:text-gray-300">{{ $mRow['workout_days'] }}d</span>
                    </div>
                  </td>
                  <td class="w-44 py-2 pr-3">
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
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $mRow['hobbies_days'] ?? 0 }}d</td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $mRow['sexual_activity_days'] ?? 0 }}d</td>
                  <td class="py-2 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $mRow['reading_days'] ?? 0 }}d</td>
                  <td class="py-2 pr-3 text-right font-mono text-gray-700 dark:text-gray-300">{{ ($mRow['avg_hygiene'] ?? null) !== null ? number_format((float) $mRow['avg_hygiene'], 1) : '—' }}</td>
                  <td class="py-2 pr-3 text-right font-mono text-gray-700 dark:text-gray-300">{{ ($mRow['avg_cognitive_load'] ?? null) !== null ? number_format((float) $mRow['avg_cognitive_load'], 1) : '—' }}</td>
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
        @if ($isModEnabled('physical_activity'))
        <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
          <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Workout vs No Workout') }}</h3>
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
                  <td class="py-1.5 font-medium text-gray-800 dark:text-gray-200">{{ __($row['label']) }}</td>
                  <td class="py-1.5 text-right text-gray-500">{{ $row['n'] }}</td>
                  <td class="py-1.5 text-right font-semibold text-gray-900 dark:text-gray-100">{{ $row['avg_mood'] !== null ? number_format($row['avg_mood'], 2) : '—' }}</td>
                  <td class="py-1.5 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_energy'] !== null ? number_format($row['avg_energy'], 2) : '—' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @endif

        <!-- Sleep Buckets -->
        @if ($isModEnabled('sleep'))
        <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
          <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Sleep Hours Impact') }}</h3>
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
                  <td class="py-1.5 font-medium text-gray-800 dark:text-gray-200">{{ __($row['label']) }}</td>
                  <td class="py-1.5 text-right text-gray-500">{{ $row['n'] }}</td>
                  <td class="py-1.5 text-right font-semibold text-gray-900 dark:text-gray-100">{{ $row['avg_mood'] !== null ? number_format($row['avg_mood'], 2) : '—' }}</td>
                  <td class="py-1.5 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_energy'] !== null ? number_format($row['avg_energy'], 2) : '—' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @endif

        @foreach ([
          'work_load' => ['module' => 'work', 'title' => __('Work Load Impact')],
          'work_mode' => ['module' => 'work', 'title' => __('Work Mode Impact')],
          'weather' => ['module' => 'weather', 'title' => __('Weather Impact')],
          'social_density' => ['module' => 'social_density', 'title' => __('Social Density Impact')],
          'alcohol' => ['module' => 'substances_habits', 'title' => __('Alcohol Impact')],
          'cognitive_load' => ['module' => 'cognitive_load', 'title' => __('Cognitive Load Impact')],
          'hobbies' => ['module' => 'hobbies', 'title' => __('Hobbies Impact')],
          'sexual_activity' => ['module' => 'sexual_activity', 'title' => __('Sexual Activity Impact')],
          'reading' => ['module' => 'reading', 'title' => __('Reading Impact')],
        ] as $cKey => $cMeta)
          @if ($isModEnabled($cMeta['module']) && isset($corr[$cKey]) && $corr[$cKey] !== [])
            <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
              <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ $cMeta['title'] }}</h3>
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
                      <td class="py-1.5 font-medium text-gray-800 dark:text-gray-200">{{ __($row['label']) }}</td>
                      <td class="py-1.5 text-right text-gray-500">{{ $row['n'] }}</td>
                      <td class="py-1.5 text-right font-semibold text-gray-900 dark:text-gray-100">{{ $row['avg_mood'] !== null ? number_format($row['avg_mood'], 2) : '—' }}</td>
                      <td class="py-1.5 text-right text-gray-700 dark:text-gray-300">{{ $row['avg_energy'] !== null ? number_format($row['avg_energy'], 2) : '—' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        @endforeach
      </div>
    </div>

    <!-- Distributions + Top People & Top Tags (Enabled Modules Only) -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
      @foreach ([
        'mood' => ['module' => 'mood', 'title' => __('Mood distribution')],
        'day_type' => ['module' => 'day_type', 'title' => __('Day types')],
        'hobbies' => ['module' => 'hobbies', 'title' => __('Hobbies')],
        'physical_activity' => ['module' => 'physical_activity', 'title' => __('Physical activities')],
        'sexual_activity' => ['module' => 'sexual_activity', 'title' => __('Sexual activity')],
        'social_density' => ['module' => 'social_density', 'title' => __('Social density')],
        'cognitive_load' => ['module' => 'cognitive_load', 'title' => __('Cognitive load')],
        'reading' => ['module' => 'reading', 'title' => __('Reading')],
        'shopping_types' => ['module' => 'shopping', 'title' => __('Shopping types')],
        'travel_modes' => ['module' => 'travel', 'title' => __('Travel modes')],
      ] as $dKey => $dMeta)
        @if ($isModEnabled($dMeta['module']))
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <h3 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $dMeta['title'] }}</h3>
          @if (($dist[$dKey] ?? []) !== [])
            <div class="space-y-2">
              @foreach ($dist[$dKey] as $row)
                <div>
                  <div class="mb-0.5 flex justify-between text-xs">
                    <span class="text-gray-700 dark:text-gray-300">{{ __($row['label']) }}</span>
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
        @endif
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
        $descRows = array_filter($adv['descriptive_stats'] ?? [], static fn (array $s): bool => ($s['count'] ?? 0) > 0);
        $validCorrRows = array_values(array_filter($adv['correlation_matrix'] ?? [], static fn (array $r): bool => $r['n'] > 0));
      @endphp
      <div class="space-y-6 rounded-xl border border-indigo-200/70 bg-white p-5 shadow-xs dark:border-indigo-900/70 dark:bg-gray-900">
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

        <!-- 1. Descriptive Statistics Matrix -->
        @if ($descRows !== [])
          <div>
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Descriptive Statistics Matrix (Mean, Median, Std Dev & Percentiles)') }}</h3>
            <div class="overflow-x-auto">
              <table class="w-full text-xs">
                <thead>
                  <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-gray-700 dark:text-gray-400">
                    <th class="py-1.5 pr-3">{{ __('Metric') }}</th>
                    <th class="py-1.5 pr-3 text-right">n</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Completeness') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Mean') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Median') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Std Dev') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Min – Max') }}</th>
                    <th class="py-1.5 text-right">P25 / P75 / P90</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                  @foreach ($descRows as $s)
                    <tr>
                      <td class="py-1.5 pr-3 font-medium text-gray-800 dark:text-gray-200">{{ $s['label'] }}</td>
                      <td class="py-1.5 pr-3 text-right text-gray-600 dark:text-gray-400">{{ $s['count'] }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-500 dark:text-gray-400">{{ $s['completeness_pct'] }}%</td>
                      <td class="py-1.5 pr-3 text-right font-mono font-semibold text-gray-900 dark:text-gray-100">{{ $s['mean'] !== null ? number_format((float) $s['mean'], 2) : '—' }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-700 dark:text-gray-300">{{ $s['median'] !== null ? number_format((float) $s['median'], 2) : '—' }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-500 dark:text-gray-400">{{ $s['std_dev'] !== null ? number_format((float) $s['std_dev'], 2) : '—' }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-600 dark:text-gray-400">{{ $s['min'] }} – {{ $s['max'] }}</td>
                      <td class="py-1.5 text-right font-mono text-gray-500 dark:text-gray-400">{{ $s['p25'] }} / {{ $s['p75'] }} / {{ $s['p90'] }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        @endif

        <!-- 2. Quarterly Summaries -->
        @if (($adv['quarterly_summaries'] ?? []) !== [])
          <div>
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Quarterly Performance Summaries') }}</h3>
            <div class="overflow-x-auto">
              <table class="w-full text-xs">
                <thead>
                  <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-gray-700 dark:text-gray-400">
                    <th class="py-1.5 pr-3">{{ __('Quarter') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Days') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Avg Mood') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Avg Energy') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Avg Sleep') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Workouts') }}</th>
                    <th class="py-1.5 pr-3 text-right">{{ __('Focus (h)') }}</th>
                    <th class="py-1.5 text-right">{{ __('Expenses') }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                  @foreach (array_slice($adv['quarterly_summaries'], -12) as $qRow)
                    <tr>
                      <td class="py-1.5 pr-3 font-mono font-semibold text-gray-800 dark:text-gray-200">{{ $qRow['quarter'] }}</td>
                      <td class="py-1.5 pr-3 text-right text-gray-600 dark:text-gray-400">{{ $qRow['days_logged'] }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-900 dark:text-gray-100">{{ $qRow['avg_mood'] !== null ? number_format((float) $qRow['avg_mood'], 2) : '—' }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-700 dark:text-gray-300">{{ $qRow['avg_energy'] !== null ? number_format((float) $qRow['avg_energy'], 2) : '—' }}</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-700 dark:text-gray-300">{{ $qRow['avg_sleep_hours'] !== null ? number_format((float) $qRow['avg_sleep_hours'], 1) . 'h' : '—' }}</td>
                      <td class="py-1.5 pr-3 text-right text-gray-700 dark:text-gray-300">{{ $qRow['workout_days'] }}d</td>
                      <td class="py-1.5 pr-3 text-right font-mono text-gray-600 dark:text-gray-400">{{ $qRow['focus_hours'] > 0 ? $qRow['focus_hours'] . 'h' : '—' }}</td>
                      <td class="py-1.5 text-right font-mono text-gray-600 dark:text-gray-400">{{ $qRow['confirmed_expenses'] > 0 ? number_format((float) $qRow['confirmed_expenses'], 2) : '—' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        @endif

        <!-- 3. Correlation Matrix (Pearson / Spearman + 95% CI) -->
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

        <!-- 4. Lagged Correlations (0 / +24 / +48 / +72h) & Partial Correlations -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
          @if (($adv['lagged_correlations'] ?? []) !== [])
            <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
              <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Lagged Correlations (Same Day → +72h)') }}</h3>
              <div class="overflow-x-auto">
                <table class="w-full text-xs">
                  <thead>
                    <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                      <th class="pb-1">{{ __('Predictor → Outcome') }}</th>
                      <th class="pb-1 text-right">+0h</th>
                      <th class="pb-1 text-right">+24h</th>
                      <th class="pb-1 text-right">+48h</th>
                      <th class="pb-1 text-right">+72h</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($adv['lagged_correlations'] as $lc)
                      <tr>
                        <td class="py-1.5 pr-2 font-medium text-gray-800 dark:text-gray-200">{{ str_replace('_', ' ', $lc['predictor']) }} &rarr; {{ str_replace('_', ' ', $lc['outcome']) }}</td>
                        @foreach (['+0h', '+24h', '+48h', '+72h'] as $win)
                          @php $cell = $lc['windows'][$win] ?? null; @endphp
                          <td class="py-1.5 text-right font-mono {{ ($cell['sufficient_sample'] ?? false) && ($cell['pearson_r'] ?? null) !== null ? 'text-gray-900 dark:text-gray-100' : 'text-gray-400' }}" title="n={{ $cell['n'] ?? 0 }}">
                            {{ ($cell['sufficient_sample'] ?? false) && ($cell['pearson_r'] ?? null) !== null ? number_format((float) $cell['pearson_r'], 2) : '—' }}
                          </td>
                        @endforeach
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            </div>
          @endif

          @if (($adv['partial_correlations'] ?? []) !== [])
            <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
              <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Partial Correlations (Controlled for Confounders)') }}</h3>
              <div class="overflow-x-auto">
                <table class="w-full text-xs">
                  <thead>
                    <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                      <th class="pb-1">{{ __('Pair') }}</th>
                      <th class="pb-1">{{ __('Controlled for') }}</th>
                      <th class="pb-1 text-right">n</th>
                      <th class="pb-1 text-right">{{ __('Partial r') }}</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($adv['partial_correlations'] as $pc)
                      <tr>
                        <td class="py-1.5 pr-2 font-medium text-gray-800 dark:text-gray-200">{{ str_replace('_', ' ', $pc['metric_x']) }} &harr; {{ str_replace('_', ' ', $pc['metric_y']) }}</td>
                        <td class="py-1.5 pr-2 text-gray-500 dark:text-gray-400">{{ str_replace('_', ' ', $pc['controlled_for']) }}</td>
                        <td class="py-1.5 text-right text-gray-500">{{ $pc['n'] }}</td>
                        <td class="py-1.5 text-right font-mono {{ $pc['sufficient_sample'] && $pc['partial_r'] !== null ? 'font-semibold text-gray-900 dark:text-gray-100' : 'text-gray-400' }}">
                          {{ $pc['sufficient_sample'] && $pc['partial_r'] !== null ? number_format((float) $pc['partial_r'], 2) : __('low n') }}
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            </div>
          @endif
        </div>

        <!-- 5. Seasonality: Day of Week & Seasons -->
        @if (isset($adv['seasonality']))
          <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
              <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Day-of-Week Seasonality') }}</h3>
              <table class="w-full text-xs">
                <thead>
                  <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                    <th class="pb-1">{{ __('Day') }}</th>
                    <th class="pb-1 text-right">n</th>
                    <th class="pb-1 text-right">{{ __('Mood') }}</th>
                    <th class="pb-1 text-right">{{ __('Energy') }}</th>
                    <th class="pb-1 text-right">{{ __('Sleep') }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                  @foreach ($adv['seasonality']['weekdays'] as $wd)
                    <tr>
                      <td class="py-1 font-medium text-gray-800 dark:text-gray-200">{{ __($wd['day']) }}</td>
                      <td class="py-1 text-right text-gray-500">{{ $wd['n'] }}</td>
                      <td class="py-1 text-right font-mono font-semibold text-gray-900 dark:text-gray-100">{{ $wd['avg_mood'] !== null ? number_format((float) $wd['avg_mood'], 2) : '—' }}</td>
                      <td class="py-1 text-right font-mono text-gray-700 dark:text-gray-300">{{ $wd['avg_energy'] !== null ? number_format((float) $wd['avg_energy'], 2) : '—' }}</td>
                      <td class="py-1 text-right font-mono text-gray-700 dark:text-gray-300">{{ $wd['avg_sleep_hours'] !== null ? number_format((float) $wd['avg_sleep_hours'], 1) . 'h' : '—' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>

            <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
              <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Seasonal Patterns') }}</h3>
              <table class="w-full text-xs">
                <thead>
                  <tr class="border-b border-gray-200 text-left text-gray-400 dark:border-gray-700">
                    <th class="pb-1">{{ __('Season') }}</th>
                    <th class="pb-1 text-right">n</th>
                    <th class="pb-1 text-right">{{ __('Mood') }}</th>
                    <th class="pb-1 text-right">{{ __('Energy') }}</th>
                    <th class="pb-1 text-right">{{ __('Sleep') }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                  @foreach ($adv['seasonality']['seasons'] as $sn)
                    <tr>
                      <td class="py-1.5 font-medium text-gray-800 dark:text-gray-200">{{ __($sn['season']) }}</td>
                      <td class="py-1.5 text-right text-gray-500">{{ $sn['n'] }}</td>
                      <td class="py-1.5 text-right font-mono font-semibold text-gray-900 dark:text-gray-100">{{ $sn['avg_mood'] !== null ? number_format((float) $sn['avg_mood'], 2) : '—' }}</td>
                      <td class="py-1.5 text-right font-mono text-gray-700 dark:text-gray-300">{{ $sn['avg_energy'] !== null ? number_format((float) $sn['avg_energy'], 2) : '—' }}</td>
                      <td class="py-1.5 text-right font-mono text-gray-700 dark:text-gray-300">{{ $sn['avg_sleep_hours'] !== null ? number_format((float) $sn['avg_sleep_hours'], 1) . 'h' : '—' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        @endif

        <!-- 6. Behavioral Patterns (Lift) & Post-Load Recovery Trajectory -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Recurring Behavioral Patterns (Lift vs Baseline)') }}</h3>
            @if (($adv['patterns'] ?? []) !== [])
              <div class="space-y-2">
                @foreach ($adv['patterns'] as $pat)
                  <div class="flex items-center justify-between gap-2 rounded-md bg-gray-50 px-2.5 py-2 text-xs dark:bg-gray-800/60">
                    <div>
                      <div class="font-medium text-gray-800 dark:text-gray-200">{{ __($pat['label']) }}</div>
                      <div class="text-[11px] text-gray-500 dark:text-gray-400">
                        n={{ $pat['sample_size'] }} &middot; {{ $pat['high_mood_rate_pct'] }}% {{ __('vs baseline') }} {{ $pat['baseline_rate_pct'] }}%
                      </div>
                    </div>
                    @if ($pat['lift'] !== null)
                      <span class="shrink-0 rounded-full px-2 py-0.5 font-mono text-xs font-semibold {{ $pat['lift'] >= 1.1 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200' : ($pat['lift'] <= 0.9 ? 'bg-rose-100 text-rose-800 dark:bg-rose-900/50 dark:text-rose-200' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200') }}">
                        {{ number_format((float) $pat['lift'], 2) }}x
                      </span>
                    @endif
                  </div>
                @endforeach
              </div>
            @else
              <p class="text-xs text-gray-400">{{ __('Not enough multi-module observations to detect statistically stable patterns yet.') }}</p>
            @endif
          </div>

          <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Recovery Analysis (Day 0 → +3d)') }}</h3>
            @php
              $rec = $adv['recovery_analysis'] ?? [];
            @endphp
            <div class="space-y-3">
              @foreach ([
                'after_heavy_work' => __('After Heavy Workload'),
                'after_intense_workout' => __('After Intense Workout'),
              ] as $rKey => $rLabel)
                @php $rBlock = $rec[$rKey] ?? null; @endphp
                @if ($rBlock && $rBlock['trigger_days_count'] > 0)
                  <div>
                    <div class="mb-1 flex items-center justify-between text-[11px]">
                      <span class="font-medium text-gray-700 dark:text-gray-300">{{ $rLabel }}</span>
                      <span class="text-gray-400">{{ $rBlock['trigger_days_count'] }} {{ __('trigger days') }}</span>
                    </div>
                    <div class="grid grid-cols-4 gap-1.5 text-center text-[11px]">
                      @foreach (['day_+0' => 'D0', 'day_+1' => '+1d', 'day_+2' => '+2d', 'day_+3' => '+3d'] as $dKey => $dTag)
                        @php $step = $rBlock['trajectory'][$dKey] ?? null; @endphp
                        <div class="rounded bg-gray-50 p-1.5 dark:bg-gray-800/60">
                          <div class="font-mono text-[10px] text-gray-400">{{ $dTag }}</div>
                          <div class="font-semibold text-gray-900 dark:text-gray-100">{{ ($step['avg_mood'] ?? null) !== null ? number_format((float) $step['avg_mood'], 2) : '—' }}</div>
                          <div class="text-[10px] text-gray-500">E:{{ ($step['avg_energy'] ?? null) !== null ? number_format((float) $step['avg_energy'], 1) : '—' }}</div>
                        </div>
                      @endforeach
                    </div>
                  </div>
                @endif
              @endforeach
              @if (($rec['after_heavy_work']['trigger_days_count'] ?? 0) === 0 && ($rec['after_intense_workout']['trigger_days_count'] ?? 0) === 0)
                <p class="text-xs text-gray-400">{{ __('No heavy-workload or intense-workout trigger days logged in this window.') }}</p>
              @endif
            </div>
          </div>
        </div>

        <!-- 7. Personal Rolling Baselines & Clickable Anomalies -->
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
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

          <div class="rounded-lg border border-gray-200 p-3.5 dark:border-gray-700">
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Detected Baseline Anomalies & Change Points') }}</h3>
            @if ($adv['anomalies'] !== [] || $adv['change_points'] !== [])
              <ul class="space-y-1.5 text-xs">
                @foreach ($adv['change_points'] as $cp)
                  @php
                    $cpParts = explode('-', $cp['change_date']);
                    $cpUrl = count($cpParts) === 3 ? route('journal.entry.show', ['slug' => $journal->slug, 'year' => (int) $cpParts[0], 'month' => (int) $cpParts[1], 'day' => (int) $cpParts[2]]) : null;
                  @endphp
                  <li class="rounded bg-indigo-50 px-2.5 py-1.5 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
                    @if ($cpUrl)
                      <a href="{{ $cpUrl }}" class="hover:underline">
                        <strong>{{ __('Shift:') }} {{ str_replace('_', ' ', $cp['metric']) }}</strong> {{ __('around') }} {{ $cp['change_date'] }} ({{ $cp['before_mean'] }} &rarr; {{ $cp['after_mean'] }}, d={{ $cp['effect_size'] }})
                      </a>
                    @else
                      <strong>{{ __('Shift:') }} {{ str_replace('_', ' ', $cp['metric']) }}</strong> {{ __('around') }} {{ $cp['change_date'] }} ({{ $cp['before_mean'] }} &rarr; {{ $cp['after_mean'] }}, d={{ $cp['effect_size'] }})
                    @endif
                  </li>
                @endforeach
                @foreach (array_slice($adv['anomalies'], 0, 8) as $an)
                  @php
                    $anParts = explode('-', $an['date']);
                    $anUrl = count($anParts) === 3 ? route('journal.entry.show', ['slug' => $journal->slug, 'year' => (int) $anParts[0], 'month' => (int) $anParts[1], 'day' => (int) $anParts[2]]) : null;
                  @endphp
                  <li class="rounded bg-amber-50 px-2.5 py-1.5 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                    @if ($anUrl)
                      <a href="{{ $anUrl }}" class="flex items-center justify-between gap-2 hover:underline">
                        <span>
                          <span class="font-mono">{{ $an['date'] }}</span> &middot; <strong>{{ str_replace('_', ' ', $an['metric']) }}</strong>: {{ $an['observed_value'] }} ({{ __('baseline') }} {{ $an['baseline_mean'] }}, z={{ $an['z_score'] }})
                        </span>
                        <span class="shrink-0 text-[10px] text-amber-600 dark:text-amber-300">→</span>
                      </a>
                    @else
                      {{ $an['date'] }} &middot; <strong>{{ str_replace('_', ' ', $an['metric']) }}</strong>: {{ $an['observed_value'] }} ({{ __('baseline') }} {{ $an['baseline_mean'] }}, z={{ $an['z_score'] }})
                    @endif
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
