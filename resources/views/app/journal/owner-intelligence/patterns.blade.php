<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Support\Collection<int, \App\Models\OwnerIntelligencePattern> $patterns
 * @var \Illuminate\Support\Collection<string, int> $counts
 * @var array{category: string, lifecycle: string} $filters
 */
$statusBadge = [
    'discovered' => 'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-200 dark:border-sky-800',
    'under_review' => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:border-amber-800',
    'validated' => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:border-emerald-800',
    'active' => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-200 dark:border-indigo-800',
    'dormant' => 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
    'rejected' => 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950/60 dark:text-red-200 dark:border-red-800',
];
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Life Patterns') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Header -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="space-y-1">
        <a href="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="text-xs text-gray-500 hover:underline dark:text-gray-400">
          ← {{ __('Owner Intelligence') }}
        </a>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Life Patterns Discovery') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Recurring sequences, cross-domain relationships, and habit dynamics discovered from your actual journal data. Every pattern reports sample size, contradictory observations, and alternative explanations.') }}
        </p>
      </div>

      <form method="POST" action="{{ route('journal.owner-intelligence.patterns.discover', ['slug' => $journal->slug]) }}">
        @csrf
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
          {{ __('Run Pattern Discovery') }}
        </button>
      </form>
    </div>

    <!-- Lifecycle Summary -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
      @foreach (\App\Models\OwnerIntelligencePattern::LIFECYCLE_STATUSES as $st)
        <a href="{{ route('journal.owner-intelligence.patterns', ['slug' => $journal->slug, 'lifecycle' => $st, 'category' => $filters['category']]) }}" class="rounded-xl border border-gray-200 bg-white p-3 transition hover:border-indigo-400 dark:border-gray-800 dark:bg-gray-900">
          <div class="text-[11px] font-medium text-gray-500 uppercase dark:text-gray-400">{{ __(str_replace('_', ' ', $st)) }}</div>
          <div class="mt-1 text-xl font-bold text-gray-900 dark:text-gray-100">{{ (int) ($counts[$st] ?? 0) }}</div>
        </a>
      @endforeach
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('journal.owner-intelligence.patterns', ['slug' => $journal->slug]) }}" class="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
      <select name="category" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
        <option value="all" @selected($filters['category'] === 'all')>{{ __('All categories') }}</option>
        @foreach (\App\Models\OwnerIntelligencePattern::CATEGORIES as $cat)
          <option value="{{ $cat }}" @selected($filters['category'] === $cat)>{{ __(str_replace('_', ' ', $cat)) }}</option>
        @endforeach
      </select>
      <select name="lifecycle" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
        <option value="all" @selected($filters['lifecycle'] === 'all')>{{ __('All lifecycle statuses') }}</option>
        @foreach (\App\Models\OwnerIntelligencePattern::LIFECYCLE_STATUSES as $st)
          <option value="{{ $st }}" @selected($filters['lifecycle'] === $st)>{{ __(str_replace('_', ' ', $st)) }}</option>
        @endforeach
      </select>
      <button type="submit" class="cursor-pointer rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white dark:bg-gray-100 dark:text-gray-900">
        {{ __('Filter') }}
      </button>
    </form>

    <!-- Patterns List -->
    <div class="space-y-4">
      @forelse ($patterns as $pattern)
        @php
          $sig = is_array($pattern->statistical_significance) ? $pattern->statistical_significance : [];
          $contra = is_array($pattern->contradictory_observations) ? $pattern->contradictory_observations : [];
          $alts = is_array($pattern->alternative_explanations) ? $pattern->alternative_explanations : [];
          $steps = is_array($pattern->sequence_steps) ? $pattern->sequence_steps : [];
          $dates = is_array($pattern->evidence_dates) ? $pattern->evidence_dates : [];
        @endphp
        <article class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase {{ $statusBadge[$pattern->lifecycle_status] ?? $statusBadge['discovered'] }}">
                  {{ __(str_replace('_', ' ', $pattern->lifecycle_status)) }}
                </span>
                <code class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ __(str_replace('_', ' ', $pattern->pattern_category)) }}</code>
                <span class="text-[11px] text-gray-500 dark:text-gray-400">v{{ $pattern->version }}</span>
              </div>
              <h2 class="mt-1.5 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __($pattern->title) }}</h2>
              <p class="mt-1 text-xs text-gray-700 dark:text-gray-300">{{ __($pattern->description) }}</p>
            </div>
            <div class="text-right text-xs text-gray-600 dark:text-gray-400">
              <div><strong>n={{ $pattern->sample_size }}</strong> ({{ $pattern->occurrences_count }} hits)</div>
              <div>{{ __('Confidence') }}: {{ $pattern->confidence !== null ? number_format($pattern->confidence * 100, 0) . '%' : '—' }}</div>
              @if (isset($sig['lift']))
                <div>lift {{ $sig['lift'] }}x @if (isset($sig['z_score'])) · z={{ $sig['z_score'] }} @endif</div>
              @endif
            </div>
          </div>

          @if ($steps !== [])
            <div class="mt-3 flex flex-wrap items-center gap-1.5 text-xs">
              @foreach ($steps as $idx => $step)
                <span class="rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 font-medium text-indigo-800 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
                  {{ $step }}
                </span>
                @if ($idx < count($steps) - 1)
                  <span class="text-gray-400">→</span>
                @endif
              @endforeach
            </div>
          @endif

          <div class="mt-3 grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
            @if ($alts !== [])
              <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50">
                <div class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Alternative explanations') }}</div>
                <ul class="mt-1 list-disc space-y-0.5 pl-4 text-gray-600 dark:text-gray-300">
                  @foreach ($alts as $alt)
                    <li>{{ __($alt) }}</li>
                  @endforeach
                </ul>
              </div>
            @endif

            <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/50">
              <div class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Contradictory observations') }}</div>
              <p class="mt-1 text-gray-600 dark:text-gray-300">
                {{ __('Count') }}: {{ (int) ($contra['count'] ?? 0) }}
                @if (isset($contra['rate']))
                  ({{ number_format((float) $contra['rate'] * 100, 0) }}%)
                @endif
              </p>
              @if ($dates !== [])
                <div class="mt-2 flex flex-wrap gap-1">
                  @foreach (array_slice($dates, -8) as $ed)
                    @if (is_string($ed) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ed) === 1)
                      @php [$yy, $mm, $dd] = array_map('intval', explode('-', $ed)); @endphp
                      <a href="{{ route('journal.entry.show', ['slug' => $journal->slug, 'year' => $yy, 'month' => $mm, 'day' => $dd]) }}" class="rounded bg-white px-1.5 py-0.5 text-[10px] text-indigo-700 underline hover:bg-indigo-50 dark:bg-gray-900 dark:text-indigo-300">
                        {{ $ed }}
                      </a>
                    @endif
                  @endforeach
                </div>
              @endif
            </div>
          </div>

          <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3 dark:border-gray-800">
            @foreach (['under_review' => __('Under Review'), 'validated' => __('Validate'), 'active' => __('Mark Active'), 'rejected' => __('Reject')] as $targetStatus => $btnLabel)
              @if ($pattern->lifecycle_status !== $targetStatus)
                <form method="POST" action="{{ route('journal.owner-intelligence.patterns.status', ['slug' => $journal->slug, 'pattern' => $pattern->id]) }}">
                  @csrf
                  <input type="hidden" name="status" value="{{ $targetStatus }}" />
                  <button type="submit" class="cursor-pointer rounded-md border px-2.5 py-1 text-[11px] font-medium {{ $targetStatus === 'validated' ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : ($targetStatus === 'rejected' ? 'border-red-300 bg-white text-red-700 dark:border-red-800 dark:bg-gray-900 dark:text-red-300' : 'border-gray-300 bg-white text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300') }}">
                    {{ $btnLabel }}
                  </button>
                </form>
              @endif
            @endforeach
          </div>
        </article>
      @empty
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
          {{ __('No patterns discovered yet. Run Pattern Discovery once at least 14 days of journal entries are recorded.') }}
        </div>
      @endforelse
    </div>
  </div>
</x-app-layout>
