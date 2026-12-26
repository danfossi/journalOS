<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $report
 */
$ctx = $report['context'];
$buckets = $report['buckets'];
$horizon = (int) $report['horizon_days'];
$aiResult = $report['ai_synthesis'] ?? null;

$bucketMeta = [
    'adopt_habits' => [
        'title' => __('Good Habits to Adopt & Reinforce'),
        'border' => 'border-emerald-200 dark:border-emerald-900/60',
        'badge' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200',
    ],
    'reduce_habits' => [
        'title' => __('Habits & Patterns to Reduce or Drop'),
        'border' => 'border-rose-200 dark:border-rose-900/60',
        'badge' => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200',
    ],
    'lifestyle_adjustments' => [
        'title' => __('Lifestyle Adjustments (Patterns & ML Signals)'),
        'border' => 'border-indigo-200 dark:border-indigo-900/60',
        'badge' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200',
    ],
    'social_and_environment' => [
        'title' => __('Social & Environment'),
        'border' => 'border-cyan-200 dark:border-cyan-900/60',
        'badge' => 'bg-cyan-100 text-cyan-800 dark:bg-cyan-950/60 dark:text-cyan-200',
    ],
];

$priorityBadge = [
    'high' => 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200',
    'medium' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    'low' => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
];
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Recommendations Hub') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="space-y-1">
        <a href="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
          ← {{ __('Back to Owner Intelligence') }}
        </a>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Recommendations Hub (ML & ML+AI)') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Actionable suggestions for the next :days days grounded in your recorded mood, sleep, habits, workload, life patterns, ML forecasts, and raw evidence.', ['days' => $horizon]) }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="flex rounded-lg border border-gray-200 bg-white p-0.5 text-xs dark:border-gray-700 dark:bg-gray-900">
          @foreach ([7, 30, 90] as $h)
            <a href="{{ route('journal.owner-intelligence.recommendations', ['slug' => $journal->slug, 'horizon' => $h]) }}" class="rounded-md px-3 py-1 font-medium transition {{ $horizon === $h ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white' }}">
              {{ $h }}{{ __('d') }}
            </a>
          @endforeach
        </div>

        <form method="POST" action="{{ route('journal.owner-intelligence.recommendations.synthesize', ['slug' => $journal->slug]) }}">
          @csrf
          <input type="hidden" name="horizon" value="{{ $horizon }}" />
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Synthesize with Local AI (ML + AI)') }}
          </button>
        </form>
      </div>
    </div>

    <div class="rounded-lg border border-amber-200 bg-amber-50/70 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
      {{ $report['disclaimer'] }}
    </div>

    <!-- Context Strip -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Recommendations') }}</p>
        <p class="mt-1 text-xl font-semibold text-indigo-600 dark:text-indigo-400">{{ $report['total_recommendations'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Entries Analyzed') }}</p>
        <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ number_format($ctx['entries_total'], 0, ',', '.') }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Active ML Models') }}</p>
        <p class="mt-1 text-xl font-semibold text-emerald-600 dark:text-emerald-400">{{ $ctx['ml_models_active'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Life Patterns Used') }}</p>
        <p class="mt-1 text-xl font-semibold text-sky-600 dark:text-sky-400">{{ $ctx['patterns_used'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Raw Evidence Records') }}</p>
        <p class="mt-1 text-xl font-semibold text-amber-600 dark:text-amber-400">{{ number_format($ctx['raw_evidence_total'], 0, ',', '.') }}</p>
      </div>
    </div>

    <!-- Optional Local AI Synthesis -->
    @if (is_array($aiResult))
      <section class="rounded-xl border {{ !empty($aiResult['ok']) ? 'border-indigo-200 bg-indigo-50/50 dark:border-indigo-900 dark:bg-indigo-950/30' : 'border-rose-200 bg-rose-50/50 dark:border-rose-900 dark:bg-rose-950/30' }} p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Local AI Action Plan Synthesis (ML + AI)') }}</h2>
          @if (!empty($aiResult['model']))
            <span class="font-mono text-[11px] text-gray-500">{{ $aiResult['provider'] }} · {{ $aiResult['model'] }}</span>
          @endif
        </div>
        @if (!empty($aiResult['ok']) && !empty($aiResult['text']))
          <div class="prose prose-sm mt-3 max-w-none whitespace-pre-line text-xs leading-relaxed text-gray-800 dark:prose-invert dark:text-gray-200">{{ $aiResult['text'] }}</div>
        @else
          <p class="mt-2 text-xs text-rose-700 dark:text-rose-300">{{ $aiResult['error'] ?? __('AI synthesis is not available. Configure a local LLM in Journal Settings → LLM access.') }}</p>
        @endif
      </section>
    @endif

    <!-- 4 Recommendation Buckets -->
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
      @foreach ($bucketMeta as $bKey => $meta)
        @php($items = $buckets[$bKey] ?? [])
        <section class="rounded-xl border {{ $meta['border'] }} bg-white p-5 shadow-xs dark:bg-gray-900">
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $meta['title'] }}</h2>
            <span class="rounded-full px-2 py-0.5 font-mono text-[10px] font-semibold {{ $meta['badge'] }}">{{ count($items) }}</span>
          </div>

          <div class="mt-3 space-y-3">
            @forelse ($items as $item)
              <article class="rounded-lg border border-gray-100 bg-gray-50/70 p-3.5 text-xs dark:border-gray-800 dark:bg-gray-950/60">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ $item['title'] }}</h3>
                  <span class="rounded px-1.5 py-0.5 font-mono text-[10px] uppercase {{ $priorityBadge[$item['priority']] ?? $priorityBadge['low'] }}">
                    {{ __($item['priority']) }}
                  </span>
                </div>
                <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $item['rationale'] }}</p>
                <p class="mt-1.5 font-medium text-indigo-700 dark:text-indigo-300">→ {{ $item['suggested_action'] }}</p>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[10px] text-gray-500">
                  <span>n={{ $item['sample_size'] }} · conf {{ number_format((float) $item['confidence'] * 100, 0) }}% · {{ implode(', ', $item['sources']) }}</span>
                  @if (!empty($item['evidence_dates']))
                    <div class="flex flex-wrap gap-1">
                      @foreach (array_slice($item['evidence_dates'], -4) as $ed)
                        @if (is_string($ed) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ed) === 1)
                          @php([$yy, $mm, $dd] = array_map('intval', explode('-', $ed)))
                          <a href="{{ route('journal.entry.show', ['slug' => $journal->slug, 'year' => $yy, 'month' => $mm, 'day' => $dd]) }}" class="rounded bg-white px-1.5 py-0.5 font-mono text-indigo-600 underline dark:bg-gray-900 dark:text-indigo-400">{{ $ed }}</a>
                        @endif
                      @endforeach
                    </div>
                  @endif
                </div>
              </article>
            @empty
              <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Insufficient evidence for this bucket yet. Keep logging to unlock tailored suggestions.') }}</p>
            @endforelse
          </div>
        </section>
      @endforeach
    </div>
  </div>
</x-app-layout>
