<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Support\Collection<int, \App\Models\IntelligencePredictionRecord> $records
 * @var \Illuminate\Support\Collection<int, \App\Models\IntelligenceModelEvaluation> $evaluations
 * @var string $horizon
 */
$methodBadge = [
    'statistical_forecast' => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-200 dark:border-indigo-800',
    'ml_prediction' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:border-emerald-800',
    'llm_hypothesis' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:border-amber-800',
    'scenario_simulation' => 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/60 dark:text-sky-200 dark:border-sky-800',
];
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Predictive Intelligence') }} — {{ $journal->name }}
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
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Predictive Personal Intelligence') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Immutable statistical forecasts across 7 life domains with uncertainty intervals, honest insufficient-evidence guards, and automated post-horizon outcome evaluation.') }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('journal.owner-intelligence.predictions.generate', ['slug' => $journal->slug]) }}" class="flex items-center gap-1.5">
          @csrf
          <select name="horizon_type" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
            <option value="short" @selected($horizon === 'short')>{{ __('Short (7d)') }}</option>
            <option value="medium" @selected($horizon === 'medium')>{{ __('Medium (30d)') }}</option>
            <option value="long" @selected($horizon === 'long')>{{ __('Long (90d)') }}</option>
          </select>
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Generate Forecasts') }}
          </button>
        </form>
        <form method="POST" action="{{ route('journal.owner-intelligence.predictions.evaluate', ['slug' => $journal->slug]) }}">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
            {{ __('Evaluate Matured') }}
          </button>
        </form>
      </div>
    </div>

    <!-- Model Evaluation & Drift Scorecards -->
    @if ($evaluations->isNotEmpty())
      <section class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
        <div class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900 dark:border-gray-800 dark:text-gray-100">
          {{ __('Model Validation & Drift Monitoring') }}
        </div>
        <table class="w-full text-left text-xs">
          <thead class="border-b border-gray-200 bg-gray-50 text-gray-500 dark:border-gray-800 dark:bg-gray-800/70 dark:text-gray-400">
            <tr>
              <th class="px-4 py-2">{{ __('Domain') }}</th>
              <th class="px-4 py-2">{{ __('Horizon') }}</th>
              <th class="px-4 py-2">{{ __('Evaluated') }}</th>
              <th class="px-4 py-2">{{ __('Accuracy') }}</th>
              <th class="px-4 py-2">MAE</th>
              <th class="px-4 py-2">Brier</th>
              <th class="px-4 py-2">FP / FN</th>
              <th class="px-4 py-2">{{ __('Drift') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
            @foreach ($evaluations as $ev)
              <tr>
                <td class="px-4 py-2 font-medium">{{ __(str_replace('_', ' ', $ev->domain_category)) }}</td>
                <td class="px-4 py-2">{{ __($ev->horizon_type) }}</td>
                <td class="px-4 py-2">{{ $ev->evaluated_count }}</td>
                <td class="px-4 py-2">{{ $ev->accuracy_rate !== null ? number_format($ev->accuracy_rate * 100, 1) . '%' : '—' }}</td>
                <td class="px-4 py-2">{{ $ev->mean_absolute_error !== null ? number_format($ev->mean_absolute_error, 3) : '—' }}</td>
                <td class="px-4 py-2">{{ $ev->mean_brier_score !== null ? number_format($ev->mean_brier_score, 4) : '—' }}</td>
                <td class="px-4 py-2">{{ $ev->false_positives }} / {{ $ev->false_negatives }}</td>
                <td class="px-4 py-2">
                  @if ($ev->drift_detected)
                    <span class="rounded bg-red-100 px-1.5 py-0.5 text-[10px] font-semibold text-red-800 dark:bg-red-950/60 dark:text-red-200">{{ __('Drift detected') }}</span>
                  @else
                    <span class="text-emerald-700 dark:text-emerald-400">{{ __('Stable') }}</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </section>
    @endif

    <!-- Immutable Forecast Records -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
      @forelse ($records as $rec)
        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="rounded-full border px-2 py-0.5 text-[10px] font-medium {{ $methodBadge[$rec->generation_method] ?? $methodBadge['statistical_forecast'] }}">
                {{ __(str_replace('_', ' ', $rec->generation_method)) }}
              </span>
              <code class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ __(str_replace('_', ' ', $rec->subject_metric)) }}</code>
              <span class="text-[10px] text-gray-500">{{ __($rec->horizon_type) }} ({{ $rec->horizon_days }}{{ __('d') }})</span>
            </div>
            <span class="text-[10px] text-gray-500">{{ __(str_replace('_', ' ', $rec->validation_status)) }}</span>
          </div>

          <p class="mt-2 text-sm font-medium text-gray-900 dark:text-gray-100">{{ __($rec->statement) }}</p>

          <div class="mt-2 flex flex-wrap gap-3 text-[11px] text-gray-600 dark:text-gray-400">
            <span>n={{ $rec->sample_size }}</span>
            <span>{{ __('Target') }}: {{ $rec->target_date->toDateString() }}</span>
            @if ($rec->confidence !== null)
              <span>{{ __('Confidence') }}: {{ number_format($rec->confidence * 100, 0) }}%</span>
            @endif
            <span>{{ $rec->model_identifier }} v{{ $rec->model_version }}</span>
          </div>

          @if ($rec->validation_status === 'evaluated')
            <div class="mt-2 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[11px] text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200">
              {{ __('Actual') }}: {{ $rec->actual_value !== null ? number_format($rec->actual_value, 2) : '—' }}
              @if ($rec->absolute_error !== null) · MAE: {{ number_format($rec->absolute_error, 3) }} @endif
              @if ($rec->brier_score !== null) · Brier: {{ number_format($rec->brier_score, 4) }} @endif
            </div>
          @endif

          @if ($rec->limitations)
            <p class="mt-2 text-[11px] text-gray-500 dark:text-gray-400">{{ __($rec->limitations) }}</p>
          @endif
        </article>
      @empty
        <div class="col-span-full rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
          {{ __('No predictions recorded yet. Click Generate Forecasts to create your first immutable baseline predictions.') }}
        </div>
      @endforelse
    </div>
  </div>
</x-app-layout>
