<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $status
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\MlModel> $models
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\MlTrainingRun> $trainingRuns
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\MlPrediction> $predictions
 * @var array<string, mixed> $overlay
 * @var array{enabled: bool, candidates: array<int, array<string, mixed>>} $duplicates
 * @var array{enabled: bool, candidates: array<int, array<string, mixed>>} $aliases
 * @var array<string, mixed> $domains
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('ML Engine') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="space-y-1">
        <a href="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
          ← {{ __('Back to Owner Intelligence') }}
        </a>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Unified ML Engine') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Local-first, CPU-only native PHP 8.4 ML engine with HMAC-signed JSON artifacts, strict temporal validation, baseline gating, and explainable outputs.') }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('journal.owner-intelligence.recommendations', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
          {{ __('Recommendations Hub') }} →
        </a>
        <a href="{{ route('journal.settings.llm.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
          {{ __('LLM access') }}
        </a>
        <form method="POST" action="{{ route('journal.owner-intelligence.ml.settings', ['slug' => $journal->slug]) }}">
          @csrf
          <input type="hidden" name="ml_enabled" value="{{ $status['journal_enabled'] ? 0 : 1 }}" />
          <button type="submit" class="cursor-pointer rounded-lg border px-3 py-1.5 text-xs font-semibold {{ $status['journal_enabled'] ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200' : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' }}">
            {{ $status['journal_enabled'] ? __('Disable ML') : __('Enable ML') }}
          </button>
        </form>
        <form method="POST" action="{{ route('journal.owner-intelligence.ml.maintenance', ['slug' => $journal->slug]) }}">
          @csrf
          <input type="hidden" name="retrain" value="1" />
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Run Maintenance Cycle') }}
          </button>
        </form>
      </div>
    </div>

    <div class="rounded-lg border border-amber-200 bg-amber-50/70 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
      {{ __('ML outputs are observational estimates and hypotheses grounded in personal historical patterns — never established facts, causal proof, or medical diagnoses.') }}
    </div>

    <!-- Status KPI Strip -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Status') }}</p>
        <p class="mt-1 text-lg font-semibold {{ $status['enabled'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500' }}">
          {{ $status['enabled'] ? __('Active') : __('Disabled') }}
        </p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Active Models') }}</p>
        <p class="mt-1 text-lg font-semibold text-indigo-600 dark:text-indigo-400">{{ $status['active_models_count'] }} / {{ $status['models_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Runtime') }}</p>
        <p class="mt-1 font-mono text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $status['hardware']['runtime'] }} (CPU)</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Training Runs') }}</p>
        <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $status['recent_runs_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] text-gray-500">{{ __('Predictions') }}</p>
        <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $status['predictions_count'] }}</p>
      </div>
    </div>

    <!-- Registered Models -->
    <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Registered Models & Versions') }}</h2>
      <div class="mt-3 overflow-x-auto">
        <table class="w-full min-w-[680px] border-collapse text-left text-xs">
          <thead>
            <tr class="border-b border-gray-200 text-[11px] uppercase text-gray-500 dark:border-gray-700">
              <th class="py-2 pr-3">{{ __('Model') }}</th>
              <th class="py-2 pr-3">{{ __('Algorithm') }}</th>
              <th class="py-2 pr-3">{{ __('Status') }}</th>
              <th class="py-2 pr-3">{{ __('Active Version') }}</th>
              <th class="py-2 pr-3">{{ __('Metrics') }}</th>
              <th class="py-2">{{ __('Actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
            @foreach ($models as $mlModel)
              <tr>
                <td class="py-2.5 pr-3">
                  <p class="font-semibold text-gray-900 dark:text-gray-100">{{ __($mlModel->name) }}</p>
                  <p class="font-mono text-[10px] text-gray-500">{{ $mlModel->model_key }} · {{ $mlModel->domain }}</p>
                </td>
                <td class="py-2.5 pr-3 font-mono text-[11px]">{{ $mlModel->algorithm }}</td>
                <td class="py-2.5 pr-3">
                  <span class="rounded px-2 py-0.5 font-mono text-[10px] font-semibold {{ $mlModel->status === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">
                    {{ __($mlModel->status) }}
                  </span>
                </td>
                <td class="py-2.5 pr-3 font-mono text-[11px]">
                  @if ($mlModel->activeVersion)
                    v{{ $mlModel->activeVersion->version }}
                    @if ($mlModel->activeVersion->beats_baseline)
                      <span class="ml-1 text-emerald-600">✓</span>
                    @endif
                  @else
                    —
                  @endif
                </td>
                <td class="py-2.5 pr-3 font-mono text-[10px] text-gray-600 dark:text-gray-300">
                  @if ($mlModel->activeVersion && $mlModel->activeVersion->evaluation_metrics)
                    {{ json_encode($mlModel->activeVersion->evaluation_metrics) }}
                  @else
                    —
                  @endif
                </td>
                <td class="py-2.5">
                  <div class="flex flex-wrap items-center gap-1.5">
                    <form method="POST" action="{{ route('journal.owner-intelligence.ml.train', ['slug' => $journal->slug, 'modelKey' => $mlModel->model_key]) }}">
                      @csrf
                      <button type="submit" class="cursor-pointer rounded bg-indigo-600 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-indigo-500">
                        {{ __('Train Model') }}
                      </button>
                    </form>
                    @if ($mlModel->versions->count() >= 2)
                      <form method="POST" action="{{ route('journal.owner-intelligence.ml.rollback', ['slug' => $journal->slug, 'model' => $mlModel->id]) }}" class="flex items-center gap-1">
                        @csrf
                        <select name="version" class="rounded border border-gray-300 bg-white px-1.5 py-0.5 font-mono text-[10px] dark:border-gray-700 dark:bg-gray-950">
                          @foreach ($mlModel->versions as $ver)
                            <option value="{{ $ver->version }}">v{{ $ver->version }}</option>
                          @endforeach
                        </select>
                        <button type="submit" class="cursor-pointer rounded border border-gray-300 px-2 py-0.5 text-[10px] hover:bg-gray-50 dark:border-gray-700">
                          {{ __('Rollback') }}
                        </button>
                      </form>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>

    <!-- Domain Readiness & Abstention Gates -->
    @if (!empty($domains['domains']))
      <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Domain Readiness & Abstention Gates') }}</h2>
        <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-5">
          @foreach ($domains['domains'] as $domKey => $domInfo)
            <div class="rounded-lg border border-gray-200 p-2.5 text-xs dark:border-gray-700">
              <p class="font-mono text-[10px] font-semibold uppercase text-gray-500">{{ __(ucfirst(str_replace('_', ' ', (string) $domKey))) }}</p>
              <p class="mt-1 font-semibold {{ in_array($domInfo['status'] ?? '', ['active', 'ready', 'ready_for_patterns'], true) ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                {{ __((string) ($domInfo['status'] ?? 'unknown')) }}
              </p>
              <p class="text-[10px] text-gray-500">n={{ (int) ($domInfo['sample_count'] ?? 0) }}</p>
            </div>
          @endforeach
        </div>
      </section>
    @endif

    <!-- Recent Predictions & Feedback -->
    <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Recent ML Predictions') }}</h2>
      <div class="mt-3 space-y-2.5">
        @forelse ($predictions as $pred)
          <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 p-3 text-xs dark:border-gray-700">
            <div class="space-y-0.5">
              <p class="font-semibold text-gray-900 dark:text-gray-100">
                {{ $pred->model?->name ? __($pred->model->name) : __(ucfirst(str_replace('_', ' ', $pred->domain))) }}
                @if ($pred->target_date)
                  <span class="ml-1 font-mono text-[11px] text-gray-500">{{ $pred->target_date->format('Y-m-d') }}</span>
                @endif
              </p>
              <p class="text-[11px] text-gray-600 dark:text-gray-300">{{ $pred->explanation_text }}</p>
            </div>
            <div class="flex items-center gap-1.5">
              <span class="rounded bg-gray-100 px-2 py-0.5 font-mono text-[10px] dark:bg-gray-800">{{ __($pred->validation_status) }}</span>
              <form method="POST" action="{{ route('journal.owner-intelligence.ml.feedback', ['slug' => $journal->slug]) }}">
                @csrf
                <input type="hidden" name="feedback_type" value="confirm" />
                <input type="hidden" name="prediction_id" value="{{ $pred->id }}" />
                <input type="hidden" name="model_id" value="{{ $pred->ml_model_id }}" />
                <button type="submit" class="cursor-pointer rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700">{{ __('Confirm') }}</button>
              </form>
              <form method="POST" action="{{ route('journal.owner-intelligence.ml.feedback', ['slug' => $journal->slug]) }}">
                @csrf
                <input type="hidden" name="feedback_type" value="reject" />
                <input type="hidden" name="prediction_id" value="{{ $pred->id }}" />
                <input type="hidden" name="model_id" value="{{ $pred->ml_model_id }}" />
                <button type="submit" class="cursor-pointer rounded border border-rose-200 bg-rose-50 px-2 py-0.5 text-[10px] font-medium text-rose-700">{{ __('Reject') }}</button>
              </form>
            </div>
          </div>
        @empty
          <p class="text-xs text-gray-500">{{ __('No ML predictions recorded yet. Train a model above to begin generating traceable forecasts.') }}</p>
        @endforelse
      </div>
    </section>

    <!-- Knowledge Suggestions (Suggest-Only) -->
    @if (!empty($duplicates['candidates']) || !empty($aliases['candidates']))
      <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
          <h3 class="text-xs font-semibold uppercase text-gray-500">{{ __('Duplicate Event Candidates (review only)') }}</h3>
          <ul class="mt-2 space-y-1.5 text-xs">
            @foreach (array_slice($duplicates['candidates'], 0, 8) as $dup)
              <li class="rounded bg-gray-50 p-2 dark:bg-gray-950/60">
                {{ $dup['event_a_name'] }} ({{ $dup['event_a_date'] }}) ↔ {{ $dup['event_b_name'] }} ({{ $dup['event_b_date'] }}) · <span class="font-mono">{{ $dup['similarity_score'] }}</span>
              </li>
            @endforeach
          </ul>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
          <h3 class="text-xs font-semibold uppercase text-gray-500">{{ __('Entity Alias Candidates (review only)') }}</h3>
          <ul class="mt-2 space-y-1.5 text-xs">
            @foreach (array_slice($aliases['candidates'], 0, 8) as $al)
              <li class="rounded bg-gray-50 p-2 dark:bg-gray-950/60">
                [{{ $al['entity_type'] }}] {{ $al['entity_a_name'] }} ↔ {{ $al['entity_b_name'] }} · <span class="font-mono">{{ $al['similarity_score'] }}</span>
              </li>
            @endforeach
          </ul>
        </div>
      </section>
    @endif
  </div>
</x-app-layout>
