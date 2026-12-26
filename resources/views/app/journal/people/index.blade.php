<?php
/**
 * @var \App\Models\Journal $journal
 * @var array{
 *   baseline: array{mood: float|null, energy: float|null, sample_size: int},
 *   kpis: array{total_people: int, active_30d: int, positive_anchors: int, cooling_ties: int},
 *   people: array<int, array<string, mixed>>
 * } $directory
 * @var array{q: string, sort: string} $filters
 */
$statusMeta = [
    'close_active' => ['label' => __('Close & Active'), 'class' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'],
    'growing' => ['label' => __('Growing'), 'class' => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200'],
    'stable' => ['label' => __('Stable'), 'class' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200'],
    'cooling' => ['label' => __('Cooling'), 'class' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'],
    'dormant' => ['label' => __('Dormant'), 'class' => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'],
];
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('People Intelligence') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('People Intelligence') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Multi-year relationship dossiers: biographical facts, family & pets, writing style, behavioral patterns, words vs actions, external influences, and full paginated history.') }}
        </p>
      </div>
      <a href="{{ route('journal.graph.index', ['slug' => $journal->slug, 'type' => 'person']) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
        {{ __('View People Graph →') }}
      </a>
    </div>

    <!-- KPI strip -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Tracked People') }}</p>
        <p class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ $directory['kpis']['total_people'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Active (30d)') }}</p>
        <p class="mt-1 text-2xl font-semibold text-sky-600 dark:text-sky-400">{{ $directory['kpis']['active_30d'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Positive Anchors') }}</p>
        <p class="mt-1 text-2xl font-semibold text-emerald-600 dark:text-emerald-400">{{ $directory['kpis']['positive_anchors'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Cooling / Dormant Ties') }}</p>
        <p class="mt-1 text-2xl font-semibold text-amber-600 dark:text-amber-400">{{ $directory['kpis']['cooling_ties'] }}</p>
      </div>
    </div>

    <!-- Search & Sort -->
    <form method="GET" action="{{ route('journal.people.index', ['slug' => $journal->slug]) }}" class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:grid-cols-3 dark:border-gray-700 dark:bg-gray-900">
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Search person, role or context') }}</label>
        <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Name, lavoro, amici, #tag...') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Sort by') }}</label>
        <select name="sort" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="interactions" @selected($filters['sort'] === 'interactions')>{{ __('Most documented') }}</option>
          <option value="recent" @selected($filters['sort'] === 'recent')>{{ __('Most recent contact') }}</option>
          <option value="positive" @selected($filters['sort'] === 'positive')>{{ __('Highest mood impact') }}</option>
          <option value="friction" @selected($filters['sort'] === 'friction')>{{ __('Lowest mood / friction') }}</option>
          <option value="name" @selected($filters['sort'] === 'name')>{{ __('Name (A–Z)') }}</option>
        </select>
      </div>
      <div class="flex items-end gap-2">
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Apply') }}</button>
        <a href="{{ route('journal.people.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-600 dark:border-gray-700 dark:text-gray-300">{{ __('Reset') }}</a>
      </div>
    </form>

    <!-- People Cards Grid -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
      @forelse ($directory['people'] as $p)
        @php
          $sm = $statusMeta[$p['status']] ?? $statusMeta['dormant'];
          $mDelta = $p['mood_delta'];
          $pct = (int) ($p['completeness_pct'] ?? 0);
        @endphp
        <a href="{{ $p['url'] }}" class="group flex flex-col justify-between rounded-xl border border-gray-200 bg-white p-4 shadow-xs transition hover:border-indigo-400 hover:shadow-md dark:border-gray-700 dark:bg-gray-900 dark:hover:border-indigo-500">
          <div class="space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <h2 class="truncate text-sm font-semibold text-gray-900 group-hover:text-indigo-600 dark:text-gray-100 dark:group-hover:text-indigo-400">{{ $p['name'] }}</h2>
                <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $p['role'] }}</p>
              </div>
              <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $sm['class'] }}">{{ $sm['label'] }}</span>
            </div>

            <div class="grid grid-cols-3 gap-2 rounded-lg bg-gray-50 p-2 text-center text-[11px] dark:bg-gray-950/70">
              <div>
                <div class="font-semibold text-gray-900 dark:text-gray-100">{{ number_format($p['documented_days_count'], 0, ',', '.') }}</div>
                <div class="text-[10px] text-gray-500">{{ __('Days') }}</div>
              </div>
              <div>
                <div class="font-semibold text-gray-900 dark:text-gray-100">{{ number_format($p['total_interactions'], 0, ',', '.') }}</div>
                <div class="text-[10px] text-gray-500">{{ __('Total Traces') }}</div>
              </div>
              <div>
                <div class="font-semibold {{ $mDelta !== null && $mDelta >= 0.25 ? 'text-emerald-600 dark:text-emerald-400' : ($mDelta !== null && $mDelta <= -0.25 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-700 dark:text-gray-300') }}">
                  {{ $mDelta !== null ? sprintf('%+.2f', $mDelta) : '—' }}
                </div>
                <div class="text-[10px] text-gray-500">{{ __('Mood Δ') }}</div>
              </div>
            </div>

            <div class="space-y-1">
              <div class="flex items-center justify-between text-[10px] text-gray-500">
                <span>{{ __('Profile completeness') }}</span>
                <span class="font-mono font-semibold">{{ $pct }}%</span>
              </div>
              <div class="h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                <div class="h-full rounded-full {{ $pct >= 65 ? 'bg-emerald-500' : ($pct >= 30 ? 'bg-amber-500' : 'bg-gray-400') }}" style="width: {{ max(3, $pct) }}%"></div>
              </div>
            </div>

            @if ($p['top_tags'] !== [])
              <div class="flex flex-wrap gap-1">
                @foreach ($p['top_tags'] as $tag)
                  <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-600 dark:bg-gray-800 dark:text-gray-300">#{{ $tag }}</span>
                @endforeach
              </div>
            @endif
          </div>

          <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px] text-gray-500 dark:border-gray-800 dark:text-gray-400">
            <span class="font-mono text-[10px]">
              @if ($p['first_seen'] && $p['last_seen'])
                {{ substr($p['first_seen'], 0, 4) }} &rarr; {{ substr($p['last_seen'], 0, 4) }}
              @elseif ($p['last_seen'])
                {{ $p['last_seen'] }}
              @else
                {{ __('No dated trace') }}
              @endif
            </span>
            <span class="flex items-center gap-1.5 font-medium text-indigo-600 dark:text-indigo-400">
              @if ($p['has_ai_profile'])
                <span class="rounded bg-violet-100 px-1.5 py-0.5 text-[9px] font-semibold text-violet-700 dark:bg-violet-950 dark:text-violet-300">AI</span>
              @endif
              {{ __('Open dossier →') }}
            </span>
          </div>
        </a>
      @empty
        <div class="col-span-full rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
          {{ __('No people found matching your filter.') }}
        </div>
      @endforelse
    </div>
  </div>
</x-app-layout>
