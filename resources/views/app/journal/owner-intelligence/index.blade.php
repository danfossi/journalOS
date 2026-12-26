<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $overview
 * @var array<string, mixed>|null $comparison
 * @var array{from_a: string, to_a: string, from_b: string, to_b: string} $compareInputs
 */
$kpis = $overview['kpis'];
$dna = $overview['personal_dna'];
$lastRun = $overview['last_run'];
$domains = $overview['domains'];
$patterns = $overview['patterns'];
$correlations = $overview['correlations'];
$anomalies = $overview['anomalies'];
$predictions = $overview['predictions'];
$latestMirror = $overview['latest_mirror'];

$colorBorder = [
    'indigo' => 'border-l-indigo-500',
    'violet' => 'border-l-violet-500',
    'sky' => 'border-l-sky-500',
    'rose' => 'border-l-rose-500',
    'cyan' => 'border-l-cyan-500',
    'blue' => 'border-l-blue-500',
    'emerald' => 'border-l-emerald-500',
    'amber' => 'border-l-amber-500',
    'teal' => 'border-l-teal-500',
    'fuchsia' => 'border-l-fuchsia-500',
    'orange' => 'border-l-orange-500',
    'slate' => 'border-l-slate-500',
];

$behavioralPatterns = $patterns->whereIn('pattern_type', ['behavioral_chain', 'emotional_sequence', 'life_cycle', 'life_phase'])->values();
$cognitiveBiases = $patterns->whereIn('pattern_type', ['cognitive_bias', 'cognitive_bias_hypothesis'])->values();
$contradictionsAndBlindSpots = $patterns->whereIn('pattern_type', ['self_contradiction', 'blind_spot'])->values();
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Owner Intelligence') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6" x-data="{ tab: 'patterns' }">
    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Header -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="space-y-1">
        <div class="flex items-center gap-2">
          <x-phosphor-fingerprint class="size-6 text-indigo-600 dark:text-indigo-400" />
          <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Owner Intelligence') }}</h1>
        </div>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Qualitative, evidence-based, versioned representation of you across 12 interconnected domains. Consumes quantitative metrics from Analytics without duplicating statistical formulas.') }}
        </p>
        <p class="text-[11px] font-medium text-amber-700 dark:text-amber-300">
          {{ __('Data Coverage ≠ Personality Score') }} — {{ __('Coverage percentages measure how much journal evidence exists, never innate ability or clinical traits.') }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('journal.analytics.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
          {{ __('Open in Analytics →') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.validation', ['slug' => $journal->slug]) }}" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200 dark:hover:bg-amber-900/60">
          {{ __('Knowledge Validation') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.patterns', ['slug' => $journal->slug]) }}" class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-800 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-200 dark:hover:bg-sky-900/60">
          {{ __('Life Patterns') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.evolution', ['slug' => $journal->slug]) }}" class="rounded-lg border border-fuchsia-200 bg-fuchsia-50 px-3 py-1.5 text-xs font-semibold text-fuchsia-800 hover:bg-fuchsia-100 dark:border-fuchsia-800 dark:bg-fuchsia-950/60 dark:text-fuchsia-200 dark:hover:bg-fuchsia-900/60">
          {{ __('Evolution') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.predictions', ['slug' => $journal->slug]) }}" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200 dark:hover:bg-emerald-900/60">
          {{ __('Predictions') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.behavioral', ['slug' => $journal->slug]) }}" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-800 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200 dark:hover:bg-rose-900/60">
          {{ __('Behavioral') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.simulations', ['slug' => $journal->slug]) }}" class="rounded-lg border border-teal-200 bg-teal-50 px-3 py-1.5 text-xs font-semibold text-teal-800 hover:bg-teal-100 dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-200 dark:hover:bg-teal-900/60">
          {{ __('Simulations') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.ml', ['slug' => $journal->slug]) }}" class="rounded-lg border border-purple-200 bg-purple-50 px-3 py-1.5 text-xs font-semibold text-purple-800 hover:bg-purple-100 dark:border-purple-800 dark:bg-purple-950/60 dark:text-purple-200 dark:hover:bg-purple-900/60">
          {{ __('ML Engine') }}
        </a>
        <a href="{{ route('journal.owner-intelligence.mirror', ['slug' => $journal->slug]) }}" class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200 dark:hover:bg-indigo-900/60">
          {{ __('Self-Analysis Report') }} @if ($latestMirror) <span class="ml-1 font-mono text-[10px]">v{{ $latestMirror->version }}</span> @endif
        </a>
        <form method="POST" action="{{ route('journal.owner-intelligence.analyze', ['slug' => $journal->slug]) }}">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Run Analysis') }}
          </button>
        </form>
        <form method="POST" action="{{ route('journal.owner-intelligence.analyze', ['slug' => $journal->slug]) }}">
          @csrf
          <input type="hidden" name="force" value="1" />
          <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
            {{ __('Force Recalculate') }}
          </button>
        </form>
      </div>
    </div>

    <!-- KPI Strip -->
    @php($pulse = $overview['predictive_summary'] ?? null)
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Data Coverage') }}</p>
        <p class="mt-1 text-xl font-semibold text-indigo-600 dark:text-indigo-400">{{ number_format((float) $kpis['overall_coverage_pct'], 1) }}%</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Knowledge Items') }}</p>
        <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ $kpis['items_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Pending Review') }}</p>
        <p class="mt-1 text-xl font-semibold text-amber-600 dark:text-amber-400">{{ $kpis['pending_hypotheses_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Patterns') }}</p>
        <p class="mt-1 text-xl font-semibold text-sky-600 dark:text-sky-400">{{ $kpis['patterns_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Correlations') }}</p>
        <p class="mt-1 text-xl font-semibold text-emerald-600 dark:text-emerald-400">{{ $kpis['correlations_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Anomalies') }}</p>
        <p class="mt-1 text-xl font-semibold text-rose-600 dark:text-rose-400">{{ $kpis['anomalies_count'] }}</p>
      </div>
    </div>

    @if ($pulse)
      <!-- Predictive Intelligence & Data Quality Pulse -->
      <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <a href="{{ route('journal.owner-intelligence.validation', ['slug' => $journal->slug]) }}" class="rounded-xl border border-amber-200/80 bg-amber-50/40 p-3.5 transition hover:border-amber-400 dark:border-amber-900/60 dark:bg-amber-950/20">
          <p class="text-[11px] font-medium text-amber-800 dark:text-amber-300">{{ __('Data Quality & Validation') }}</p>
          <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">
            {{ $pulse['quality_overall_score'] !== null ? number_format((float) $pulse['quality_overall_score'], 1) . '%' : '—' }}
          </p>
          <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pulse['open_validation_issues_count'] }} {{ __('open issues') }}</p>
        </a>
        <a href="{{ route('journal.owner-intelligence.patterns', ['slug' => $journal->slug]) }}" class="rounded-xl border border-sky-200/80 bg-sky-50/40 p-3.5 transition hover:border-sky-400 dark:border-sky-900/60 dark:bg-sky-950/20">
          <p class="text-[11px] font-medium text-sky-800 dark:text-sky-300">{{ __('Life Patterns Discovery') }}</p>
          <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $pulse['discovered_patterns_count'] }} {{ __('new') }}</p>
          <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pulse['validated_patterns_count'] }} {{ __('validated / active') }}</p>
        </a>
        <a href="{{ route('journal.owner-intelligence.predictions', ['slug' => $journal->slug]) }}" class="rounded-xl border border-emerald-200/80 bg-emerald-50/40 p-3.5 transition hover:border-emerald-400 dark:border-emerald-900/60 dark:bg-emerald-950/20">
          <p class="text-[11px] font-medium text-emerald-800 dark:text-emerald-300">{{ __('Predictive Forecasts') }}</p>
          <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $pulse['active_predictions_count'] }} {{ __('active') }}</p>
          <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pulse['evaluated_predictions_count'] }} {{ __('evaluated') }}</p>
        </a>
        <a href="{{ route('journal.owner-intelligence.simulations', ['slug' => $journal->slug]) }}" class="rounded-xl border border-teal-200/80 bg-teal-50/40 p-3.5 transition hover:border-teal-400 dark:border-teal-900/60 dark:bg-teal-950/20">
          <p class="text-[11px] font-medium text-teal-800 dark:text-teal-300">{{ __('Experiments & Scenarios') }}</p>
          <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $pulse['saved_scenarios_count'] }} {{ __('scenarios') }}</p>
          <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pulse['active_experiments_count'] }} {{ __('experiments') }}</p>
        </a>
      </section>
    @endif

    <!-- Personal DNA Snapshot -->
    @if ($dna)
      <section class="rounded-xl border border-indigo-200/80 bg-linear-to-br from-indigo-50/70 via-white to-white p-5 shadow-xs dark:border-indigo-900/60 dark:from-indigo-950/30 dark:via-gray-900 dark:to-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
              {{ __('Personal DNA') }} <span class="ml-1 rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[10px] text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-200">v{{ $dna->version }}</span>
            </h2>
            <p class="text-[11px] text-gray-500 dark:text-gray-400">
              {{ $dna->period_label === 'All-time' ? __('All-time') : $dna->period_label }}
              @if ($lastRun)
                · {{ __('Last run') }}: {{ $lastRun->completed_at?->diffForHumans() ?? '—' }} ({{ (int) $lastRun->duration_ms }} ms, {{ $lastRun->model_identifier }})
              @endif
            </p>
          </div>
              @if (!empty($dna->behavioral_tendencies['life_phase']))
            <span class="rounded-full border border-indigo-200 bg-white px-3 py-1 text-xs font-semibold text-indigo-700 dark:border-indigo-800 dark:bg-gray-950 dark:text-indigo-300">
              {{ __('Phase') }}: {{ __($dna->behavioral_tendencies['life_phase']) }}
            </span>
          @endif
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
          <div class="rounded-lg bg-white/80 p-3 ring-1 ring-gray-200/70 dark:bg-gray-950/60 dark:ring-gray-800">
            <h3 class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-400">{{ __('Observed Strengths') }}</h3>
            <ul class="mt-2 space-y-1 text-xs text-gray-700 dark:text-gray-300">
              @forelse ((array) ($dna->strengths ?? []) as $s)
                <li>• {{ $s }}</li>
              @empty
                <li class="text-gray-400">{{ __('Insufficient evidence yet.') }}</li>
              @endforelse
            </ul>
          </div>
          <div class="rounded-lg bg-white/80 p-3 ring-1 ring-gray-200/70 dark:bg-gray-950/60 dark:ring-gray-800">
            <h3 class="text-[11px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-400">{{ __('Watchlist Vulnerabilities') }}</h3>
            <ul class="mt-2 space-y-1 text-xs text-gray-700 dark:text-gray-300">
              @forelse ((array) ($dna->vulnerabilities ?? []) as $v)
                <li>• {{ $v }}</li>
              @empty
                <li class="text-gray-400">{{ __('No persistent vulnerability flagged.') }}</li>
              @endforelse
            </ul>
          </div>
          <div class="rounded-lg bg-white/80 p-3 ring-1 ring-gray-200/70 dark:bg-gray-950/60 dark:ring-gray-800">
            <h3 class="text-[11px] font-semibold uppercase tracking-wide text-indigo-700 dark:text-indigo-400">{{ __('Key Recurring Patterns') }}</h3>
            <ul class="mt-2 space-y-1 text-xs text-gray-700 dark:text-gray-300">
              @forelse (array_slice((array) ($dna->recurring_patterns ?? []), 0, 4) as $rp)
                <li>• {{ $rp }}</li>
              @empty
                <li class="text-gray-400">{{ __('No recurring patterns surfaced yet.') }}</li>
              @endforelse
            </ul>
          </div>
        </div>
      </section>
    @else
      <div class="rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center dark:border-gray-700 dark:bg-gray-900">
        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('Owner Intelligence has not been generated yet for this journal.') }}</p>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Click "Run Analysis" to build your versioned Personal DNA across all 12 domains using your existing Analytics data.') }}</p>
      </div>
    @endif

    <!-- 12 Functional Domains Grid -->
    <section class="space-y-3">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('12 Functional Domains') }}</h2>
      <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2 lg:grid-cols-3">
        @foreach ($domains as $d)
          <div class="flex flex-col justify-between rounded-xl border border-l-4 border-gray-200 {{ $colorBorder[$d['color']] ?? 'border-l-gray-400' }} bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
            <div class="space-y-2">
              <div class="flex items-start justify-between gap-2">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __($d['label']) }}</h3>
                @if ($d['pending_review_count'] > 0)
                  <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    {{ $d['pending_review_count'] }} {{ __('review') }}
                  </span>
                @endif
              </div>
              <p class="line-clamp-3 text-xs text-gray-600 dark:text-gray-300">{{ __($d['summary_text']) }}</p>

              <div class="space-y-1 pt-1">
                <div class="flex items-center justify-between text-[10px] text-gray-500">
                  <span>{{ __('Data Coverage') }} ({{ $d['item_count'] }} {{ __('items') }})</span>
                  <span class="font-mono font-semibold">{{ number_format((float) $d['data_coverage_pct'], 0) }}%</span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                  <div class="h-full rounded-full bg-indigo-500" style="width: {{ min(100, max(0, (float) $d['data_coverage_pct'])) }}%"></div>
                </div>
              </div>
            </div>

            <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px] dark:border-gray-800">
              <a href="{{ $d['url'] }}" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ __('View domain →') }}</a>
              <a href="{{ $d['analytics_url'] }}" class="text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200">{{ __('Analytics') }} ↗</a>
            </div>
          </div>
        @endforeach
      </div>
    </section>

    <!-- Cross-Domain Intelligence Tabs -->
    <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3 dark:border-gray-800">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Cross-Domain Intelligence') }}</h2>
        <div class="flex flex-wrap gap-1.5 text-xs">
          @foreach ([
              'patterns' => __('Behavioral Patterns') . ' (' . $behavioralPatterns->count() . ')',
              'correlations' => __('Hidden Correlations') . ' (' . $correlations->count() . ')',
              'contradictions' => __('Contradictions & Blind Spots') . ' (' . $contradictionsAndBlindSpots->count() . ')',
              'biases' => __('Cognitive Biases') . ' (' . $cognitiveBiases->count() . ')',
              'anomalies' => __('Personal Anomalies') . ' (' . $anomalies->count() . ')',
              'predictions' => __('Predictive Intelligence') . ' (' . $predictions->count() . ')',
          ] as $tKey => $tLabel)
            <button type="button" @click="tab = '{{ $tKey }}'" :class="tab === '{{ $tKey }}' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'" class="cursor-pointer rounded-md px-2.5 py-1 font-medium transition">
              {{ $tLabel }}
            </button>
          @endforeach
        </div>
      </div>

      <div class="mt-4">
        <!-- Patterns -->
        <div x-show="tab === 'patterns'" class="space-y-2.5">
          @forelse ($behavioralPatterns as $p)
            <div class="rounded-lg border border-gray-100 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-950/60">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ $p->title }}</span>
                <span class="rounded bg-sky-100 px-1.5 py-0.5 font-mono text-[10px] text-sky-800 dark:bg-sky-950 dark:text-sky-200">
                  {{ __(str_replace('_', ' ', $p->pattern_type)) }} · n={{ $p->occurrences_count }}
                  @if ($p->confidence !== null) · conf {{ number_format((float) $p->confidence, 2) }} @endif
                </span>
              </div>
              <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ $p->description }}</p>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No behavioral chains or life cycles detected yet.') }}</p>
          @endforelse
        </div>

        <!-- Correlations -->
        <div x-show="tab === 'correlations'" x-cloak class="grid grid-cols-1 gap-2.5 md:grid-cols-2">
          @forelse ($correlations as $c)
            <div class="rounded-lg border border-gray-100 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-950/60">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ __($c->metric_x) }} ↔ {{ __($c->metric_y) }}</span>
                <span class="font-mono text-[11px] font-semibold {{ ($c->coefficient ?? 0) >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                  r={{ $c->coefficient !== null ? sprintf('%+.2f', $c->coefficient) : '—' }} · n={{ $c->sample_size }}
                </span>
              </div>
              @if ($c->interpretation)
                <p class="mt-1 text-[11px] text-gray-600 dark:text-gray-300">{{ $c->interpretation }}</p>
              @endif
              <div class="mt-1.5 flex items-center justify-between text-[10px] text-gray-500">
                <span>{{ __('Observational association — not causation.') }}</span>
                <a href="{{ route('journal.analytics.index', ['slug' => $journal->slug]) }}#correlations" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Analytics') }} ↗</a>
              </div>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No cross-domain correlations stored yet.') }}</p>
          @endforelse
        </div>

        <!-- Contradictions & Blind Spots -->
        <div x-show="tab === 'contradictions'" x-cloak class="space-y-2.5">
          @forelse ($contradictionsAndBlindSpots as $p)
            <div class="rounded-lg border border-amber-200/70 bg-amber-50/50 p-3 dark:border-amber-900/50 dark:bg-amber-950/20">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ $p->title }}</span>
                <span class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] uppercase text-amber-800 dark:bg-amber-900/60 dark:text-amber-200">{{ __(str_replace('_', ' ', $p->pattern_type)) }}</span>
              </div>
              <p class="mt-1 text-xs text-gray-700 dark:text-gray-300">{{ $p->description }}</p>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No self-contradictions or blind spots flagged in the current evidence window.') }}</p>
          @endforelse
        </div>

        <!-- Cognitive Biases -->
        <div x-show="tab === 'biases'" x-cloak class="space-y-2.5">
          @forelse ($cognitiveBiases as $p)
            <div class="rounded-lg border border-violet-200/70 bg-violet-50/50 p-3 dark:border-violet-900/50 dark:bg-violet-950/20">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ $p->title }}</span>
            <span class="rounded bg-violet-100 px-1.5 py-0.5 font-mono text-[10px] text-violet-800 dark:bg-violet-900/60 dark:text-violet-200">{{ __('hypothesis') }}</span>
              </div>
              <p class="mt-1 text-xs text-gray-700 dark:text-gray-300">{{ $p->description }}</p>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No cognitive bias hypotheses triggered.') }}</p>
          @endforelse
        </div>

        <!-- Anomalies -->
        <div x-show="tab === 'anomalies'" x-cloak class="grid grid-cols-1 gap-2.5 md:grid-cols-2">
          @forelse ($anomalies as $a)
            <div class="rounded-lg border border-rose-200/70 bg-rose-50/40 p-3 dark:border-rose-900/50 dark:bg-rose-950/20">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ __($a->metric) }} ({{ $a->detected_date?->toDateString() }})</span>
                <span class="font-mono text-[10px] font-semibold text-rose-700 dark:text-rose-300">z={{ $a->z_score !== null ? sprintf('%+.2f', $a->z_score) : '—' }}</span>
              </div>
              <p class="mt-1 text-[11px] text-gray-600 dark:text-gray-300">{{ $a->description }}</p>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No significant personal baseline anomalies detected.') }}</p>
          @endforelse
        </div>

        <!-- Predictions -->
        <div x-show="tab === 'predictions'" x-cloak class="space-y-2.5">
          @forelse ($predictions as $pr)
            <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-950/60">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ $pr->title }}</span>
                @if ($pr->is_sufficient_evidence && $pr->estimated_probability !== null)
                  <span class="rounded bg-indigo-100 px-2 py-0.5 font-mono text-[10px] font-semibold text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200">
                    {{ number_format((float) $pr->estimated_probability * 100, 0) }}% ({{ $pr->horizon_days }}{{ __('d') }}, n={{ $pr->sample_size }})
                  </span>
                @else
                  <span class="rounded bg-gray-200 px-2 py-0.5 font-mono text-[10px] font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    {{ __('Insufficient evidence') }} (n={{ $pr->sample_size }})
                  </span>
                @endif
              </div>
              <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ $pr->description }}</p>
              @if ($pr->limitations)
                <p class="mt-1 text-[10px] text-gray-500">{{ __('Limitations') }}: {{ $pr->limitations }}</p>
              @endif
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No predictive models evaluated yet.') }}</p>
          @endforelse
        </div>
      </div>
    </section>

    <!-- Then vs. Now Period Comparator -->
    <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Then vs. Now') }}</h2>
      <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ __('Compare any two historical periods using the shared Analytics Engine. Missing periods are never imputed as zero.') }}</p>

      <form method="GET" action="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div>
          <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Then — From') }}</label>
          <input type="date" name="from_a" value="{{ $compareInputs['from_a'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Then — To') }}</label>
          <input type="date" name="to_a" value="{{ $compareInputs['to_a'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Now — From') }}</label>
          <input type="date" name="from_b" value="{{ $compareInputs['from_b'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Now — To') }}</label>
          <input type="date" name="to_b" value="{{ $compareInputs['to_b'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div class="flex items-end">
          <button type="submit" class="w-full cursor-pointer rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Compare Periods') }}</button>
        </div>
      </form>

      @if ($comparison)
        @if (!empty($comparison['missing_data_note']))
          <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">{{ $comparison['missing_data_note'] }}</p>
        @endif
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          @foreach ([
              [__('Mood Δ'), $comparison['deltas']['mood'] ?? null],
              [__('Energy Δ'), $comparison['deltas']['energy'] ?? null],
              [__('Sleep (h) Δ'), $comparison['deltas']['sleep_hours'] ?? null],
              [__('Workouts Δ'), $comparison['deltas']['workout_days'] ?? null],
              [__('Hobbies Δ'), $comparison['deltas']['hobbies_days'] ?? null],
              [__('Procrast. % Δ'), $comparison['deltas']['procrastination_rate_pct'] ?? null],
          ] as [$lbl, $val])
            <div class="rounded-lg bg-gray-50 p-3 text-center dark:bg-gray-950/60">
              <p class="text-[10px] font-medium text-gray-500">{{ $lbl }}</p>
              <p class="mt-1 font-mono text-sm font-semibold {{ is_numeric($val) && $val > 0 ? 'text-emerald-600 dark:text-emerald-400' : (is_numeric($val) && $val < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-700 dark:text-gray-300') }}">
                {{ $val !== null ? sprintf('%+s', $val) : '—' }}
              </p>
            </div>
          @endforeach
        </div>
      @endif
    </section>
  </div>
</x-app-layout>
