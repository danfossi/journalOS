<?php
/**
 * @var \App\Models\Journal $journal
 * @var array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>, stats: array<string, mixed>} $snapshot
 * @var array<string, mixed> $impacts
 * @var array{visited_nodes: array<int, string>, paths: array<int, array<string, mixed>>}|null $traversal
 * @var array{type: string, as_of: string, q: string, focus: string} $filters
 * @var array<int, string> $nodeTypes
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Personal Knowledge Graph & Life Impact') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Personal Knowledge Graph & Life Impact') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Temporally aware relationships across people, places, events, projects, goals, decisions, and media — plus positive/negative wellbeing impact analysis.') }}
        </p>
      </div>

      <form method="POST" action="{{ route('journal.graph.sync', ['slug' => $journal->slug]) }}">
        @csrf
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
          {{ __('Rebuild Graph from Journal') }}
        </button>
      </form>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Filters -->
    <form method="GET" action="{{ route('journal.graph.index', ['slug' => $journal->slug]) }}" class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:grid-cols-4 dark:border-gray-700 dark:bg-gray-900">
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Search entity or relation') }}</label>
        <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Person, place, project...') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Entity Type') }}</label>
        <select name="type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="all">{{ __('All node types') }}</option>
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}" @selected($filters['type'] === $nt)>{{ ucfirst($nt) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Historical Snapshot Date') }}</label>
        <input type="date" name="as_of" value="{{ $filters['as_of'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div class="flex items-end gap-2">
        <button type="submit" class="cursor-pointer rounded-lg bg-gray-900 px-4 py-1.5 text-xs font-semibold text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">{{ __('Filter Graph') }}</button>
        <a href="{{ route('journal.graph.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-600 dark:border-gray-700 dark:text-gray-300">{{ __('Reset') }}</a>
      </div>
    </form>

    <!-- SVG Interactive Graph Canvas -->
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
        <span>
          <strong>{{ $snapshot['stats']['nodes_count'] }}</strong> {{ __('nodes') }} &middot;
          <strong>{{ $snapshot['stats']['edges_count'] }}</strong> {{ __('relationships') }}
          ({{ $snapshot['stats']['confirmed_edges'] }} {{ __('explicitly confirmed [solid line], others observed/inferred [dashed]') }})
        </span>
      </div>

      @if ($snapshot['nodes'] !== [])
        <div class="overflow-x-auto rounded-lg border border-gray-100 bg-slate-950 p-2 dark:border-gray-800">
          <svg viewBox="0 0 900 560" class="h-[460px] w-full min-w-[680px]">
            @foreach ($snapshot['edges'] as $edge)
              <line
                x1="{{ $edge['x1'] }}" y1="{{ $edge['y1'] }}"
                x2="{{ $edge['x2'] }}" y2="{{ $edge['y2'] }}"
                stroke="{{ $edge['is_confirmed'] ? '#6366f1' : '#475569' }}"
                stroke-width="{{ min(3.5, 1 + ($edge['weight'] * 0.25)) }}"
                @if (!$edge['is_confirmed']) stroke-dasharray="4 3" @endif
                opacity="0.7"
              >
                <title>{{ $edge['source_label'] }} —[{{ $edge['relation_type'] }}]→ {{ $edge['target_label'] }} ({{ $edge['verification_status'] }})</title>
              </line>
            @endforeach

            @foreach ($snapshot['nodes'] as $node)
              @php
                $fill = match ($node['type']) {
                  'person' => '#38bdf8',
                  'place' => '#34d399',
                  'event' => '#f59e0b',
                  'decision' => '#f43f5e',
                  'goal' => '#a78bfa',
                  'project' => '#fb923c',
                  default => '#94a3b8',
                };
              @endphp
              <a href="{{ route('journal.graph.index', ['slug' => $journal->slug, 'focus' => $node['key']]) }}">
                <g class="cursor-pointer">
                  <circle cx="{{ $node['x'] }}" cy="{{ $node['y'] }}" r="{{ min(16, 6 + $node['degree']) }}" fill="{{ $fill }}" stroke="#0f172a" stroke-width="2" />
                  <text x="{{ $node['x'] }}" y="{{ $node['y'] + min(16, 6 + $node['degree']) + 12 }}" text-anchor="middle" fill="#e2e8f0" font-size="10">
                    {{ \Illuminate\Support\Str::limit($node['label'], 20) }}
                  </text>
                  <title>{{ ucfirst($node['type']) }}: {{ $node['label'] }} ({{ $node['degree'] }} links)</title>
                </g>
              </a>
            @endforeach
          </svg>
        </div>
      @else
        <p class="py-8 text-center text-sm text-gray-500">{{ __('No graph relationships yet. Add journal entries, people, events, or manual relationships below.') }}</p>
      @endif

      @if ($traversal !== null)
        <div class="mt-4 rounded-lg border border-indigo-200 bg-indigo-50/70 p-3 text-xs dark:border-indigo-900 dark:bg-indigo-950/40">
          <div class="flex items-center justify-between">
            <strong class="text-indigo-900 dark:text-indigo-200">{{ __('2-Hop Graph Traversal from :node', ['node' => $filters['focus']]) }}</strong>
            <a href="{{ route('journal.graph.index', ['slug' => $journal->slug]) }}" class="text-indigo-700 underline dark:text-indigo-300">{{ __('Clear traversal') }}</a>
          </div>
          <ul class="mt-2 space-y-1 text-gray-700 dark:text-gray-300">
            @foreach (array_slice($traversal['paths'], 0, 15) as $p)
              <li>[Hop {{ $p['depth'] }}] <strong>{{ $p['from_label'] }}</strong> &rarr; <em>{{ $p['relation'] }}</em> &rarr; <strong>{{ $p['to_label'] }}</strong> ({{ $p['verification_status'] }})</li>
            @endforeach
          </ul>
        </div>
      @endif
    </div>

    <!-- Positive vs Negative Life Impact Analyzer (Mission #11) -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <div class="rounded-xl border border-emerald-200 bg-white p-5 shadow-xs dark:border-emerald-900/60 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-emerald-800 dark:text-emerald-300">{{ __('People, Places & Circumstances to Encourage') }}</h2>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
          {{ __('Factors consistently associated with higher mood & energy versus your personal baseline (:mood / :energy).', ['mood' => $impacts['baseline']['mood'] ?? 'n/a', 'energy' => $impacts['baseline']['energy'] ?? 'n/a']) }}
        </p>
        <div class="mt-3 space-y-2">
          @forelse ($impacts['encourage'] as $item)
            <div class="flex items-center justify-between rounded-lg bg-emerald-50/70 px-3 py-2 text-xs dark:bg-emerald-950/30">
              <div>
                <span class="rounded bg-emerald-200/70 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-emerald-900 dark:bg-emerald-900 dark:text-emerald-100">{{ $item['kind'] }}</span>
                <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $item['label'] }}</strong>
                <span class="ml-1 text-gray-500">(n={{ $item['sample_size'] }})</span>
              </div>
              <span class="font-mono font-semibold text-emerald-700 dark:text-emerald-300">+{{ number_format($item['composite_impact'], 2) }} (Mood {{ sprintf('%+.2f', $item['mood_delta']) }})</span>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('More multi-day observations needed (min n=3) to surface statistically meaningful positive factors.') }}</p>
          @endforelse
        </div>
      </div>

      <div class="rounded-xl border border-rose-200 bg-white p-5 shadow-xs dark:border-rose-900/60 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-rose-800 dark:text-rose-300">{{ __('Circumstances, Places & Friction to Review or Reduce') }}</h2>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
          {{ __('Observational associations with lower mood or energy compared to your personal baseline (correlation ≠ causation).') }}
        </p>
        <div class="mt-3 space-y-2">
          @forelse ($impacts['eliminate_or_review'] as $item)
            <div class="flex items-center justify-between rounded-lg bg-rose-50/70 px-3 py-2 text-xs dark:bg-rose-950/30">
              <div>
                <span class="rounded bg-rose-200/70 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-rose-900 dark:bg-rose-900 dark:text-rose-100">{{ $item['kind'] }}</span>
                <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $item['label'] }}</strong>
                <span class="ml-1 text-gray-500">(n={{ $item['sample_size'] }})</span>
              </div>
              <span class="font-mono font-semibold text-rose-700 dark:text-rose-300">{{ sprintf('%+.2f', $item['composite_impact']) }} (Mood {{ sprintf('%+.2f', $item['mood_delta']) }})</span>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No consistent negative impact factors detected above threshold.') }}</p>
          @endforelse
        </div>
      </div>
    </div>

    <!-- Manual Confirmed Relationship Editor -->
    <form method="POST" action="{{ route('journal.graph.edges.store', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      @csrf
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Add Confirmed Relationship') }}</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-5">
        <select name="source_node_type" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}">{{ ucfirst($nt) }}</option>
          @endforeach
        </select>
        <input type="text" name="source_label" required placeholder="{{ __('Source entity (e.g. Marco)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <input type="text" name="relation_type" required placeholder="{{ __('works_at / influenced / occurred_at') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <select name="target_node_type" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}" @selected($nt === 'organization')>{{ ucfirst($nt) }}</option>
          @endforeach
        </select>
        <input type="text" name="target_label" required placeholder="{{ __('Target entity (e.g. Torino Lab)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div class="flex flex-wrap items-center gap-3">
        <input type="date" name="valid_from" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <span class="text-xs text-gray-400">&rarr;</span>
        <input type="date" name="valid_until" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Save Confirmed Edge') }}</button>
      </div>
    </form>
  </div>
</x-app-layout>
