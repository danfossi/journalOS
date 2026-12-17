<?php

/**
 * @var \App\Models\Journal $journal
 * @var string $question
 * @var string $from
 * @var string $to
 * @var string $mode
 * @var string $modelOverride
 * @var bool $hasLocalLlm
 * @var array<int, string> $presets
 * @var array<string, mixed>|null $answer
 * @var array<string, mixed>|null $llmResult
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Life Intelligence') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Life Intelligence') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Evidence-backed historical questions answered strictly from deterministic database records and analytics, with optional local LLM synthesis.') }}
        </p>
      </div>
      <a href="{{ route('journal.settings.llm.index', ['slug' => $journal->slug]) }}#local-llm-settings" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
        @if ($hasLocalLlm)
          <span class="size-2 rounded-full bg-emerald-500"></span>
          <span>{{ __('Local LLM:') }} {{ $journal->local_llm_model }}</span>
        @else
          <span class="size-2 rounded-full bg-gray-400"></span>
          <span>{{ __('Configure Local LLM') }}</span>
        @endif
      </a>
    </div>

    <form method="GET" action="{{ route('journal.intelligence.index', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-col gap-2 sm:flex-row">
        <input type="text" name="q" value="{{ $question }}" required placeholder="{{ __('Ask a question about your history, patterns, energy, sleep, goals...') }}" class="flex-1 rounded-lg border border-gray-200 bg-white px-3.5 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">
          {{ __('Analyze') }}
        </button>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-3">
          <div class="flex items-center gap-1.5">
            <label class="text-gray-500 dark:text-gray-400">{{ __('From:') }}</label>
            <input type="date" name="from" value="{{ $from }}" class="rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
          <div class="flex items-center gap-1.5">
            <label class="text-gray-500 dark:text-gray-400">{{ __('To:') }}</label>
            <input type="date" name="to" value="{{ $to }}" class="rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
        </div>

        <!-- Mode Selector: Deterministic vs Local LLM + Evidence -->
        <div class="flex flex-wrap items-center gap-2">
          <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-950">
            <label class="cursor-pointer">
              <input type="radio" name="mode" value="deterministic" class="peer sr-only" @checked($mode !== 'local_llm') />
              <span class="block rounded-md px-2.5 py-1 text-xs font-medium text-gray-600 peer-checked:bg-indigo-600 peer-checked:text-white dark:text-gray-300">
                {{ __('Deterministic (Fast)') }}
              </span>
            </label>
            <label class="{{ $hasLocalLlm ? 'cursor-pointer' : 'cursor-not-allowed opacity-60' }}">
              <input type="radio" name="mode" value="local_llm" class="peer sr-only" @checked($mode === 'local_llm') @disabled(! $hasLocalLlm) />
              <span class="block rounded-md px-2.5 py-1 text-xs font-medium text-gray-600 peer-checked:bg-violet-600 peer-checked:text-white dark:text-gray-300">
                {{ __('Local LLM + Evidence') }}
              </span>
            </label>
          </div>

          @if ($hasLocalLlm)
            <input
              type="text"
              name="model"
              value="{{ $modelOverride }}"
              placeholder="{{ $journal->local_llm_model }}"
              title="{{ __('Optional model override') }}"
              class="w-36 rounded-lg border border-gray-200 bg-white px-2 py-1 font-mono text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
            />
          @endif
        </div>
      </div>

      <div class="flex flex-wrap gap-1.5 pt-1">
        @foreach ($presets as $preset)
          <a href="{{ route('journal.intelligence.index', ['slug' => $journal->slug, 'q' => $preset, 'from' => $from ?: null, 'to' => $to ?: null, 'mode' => $mode]) }}" class="rounded-full border border-gray-200 bg-gray-50 px-2.5 py-1 text-[11px] text-gray-700 hover:border-indigo-300 hover:bg-indigo-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-indigo-950/50">
            {{ __($preset) }}
          </a>
        @endforeach
      </div>
    </form>

    @if ($llmResult !== null)
      @if ($llmResult['ok'])
        <section class="space-y-3 rounded-xl border border-violet-300 bg-gradient-to-br from-violet-50/70 via-white to-indigo-50/40 p-5 shadow-xs dark:border-violet-800 dark:from-violet-950/40 dark:via-gray-900 dark:to-indigo-950/30">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-violet-200/70 pb-3 dark:border-violet-800/60">
            <div class="flex items-center gap-2">
              <span class="rounded-md bg-violet-600 px-2 py-0.5 text-[11px] font-semibold text-white">{{ __('Local LLM Synthesis') }}</span>
              <span class="font-mono text-xs font-medium text-gray-700 dark:text-gray-300">{{ $llmResult['model'] }}</span>
              <span class="text-[11px] text-gray-500 dark:text-gray-400">({{ $llmResult['provider'] }})</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[11px] text-gray-500 dark:text-gray-400">
              <span>{{ $llmResult['evidence_counts']['entries'] }} {{ __('entries') }} · {{ $llmResult['evidence_counts']['events'] }} {{ __('events') }}</span>
              <span class="font-mono">{{ number_format($llmResult['duration_ms'] / 1000, 1) }}s</span>
            </div>
          </div>

          <div class="whitespace-pre-line text-sm leading-relaxed text-gray-800 dark:text-gray-200">{{ $llmResult['content'] }}</div>

          <p class="border-t border-violet-200/60 pt-2 text-[11px] text-gray-500 dark:border-violet-800/50 dark:text-gray-400">
            {{ __('Synthesized locally from deterministic evidence below. Authoritative numbers and dates remain in the deterministic report.') }}
          </p>
        </section>
      @else
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
          <strong class="font-semibold">{{ __('Local LLM unavailable — showing deterministic evidence:') }}</strong>
          <span class="ml-1">{{ $llmResult['error'] }}</span>
        </div>
      @endif
    @endif

    @if ($answer !== null)
      <section class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-xs dark:border-indigo-900 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3 dark:border-gray-800">
          <div>
            <p class="text-xs font-medium text-indigo-600 uppercase dark:text-indigo-400">{{ str_replace('_', ' ', $answer['intent']) }}</p>
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $answer['question'] }}</h2>
          </div>
          <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-gray-700 dark:bg-gray-800 dark:text-gray-300">
              {{ $answer['date_range']['from'] ?? __('start') }} &rarr; {{ $answer['date_range']['to'] ?? __('present') }}
            </span>
            <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 font-medium text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
              n={{ $answer['sample_size'] }}
            </span>
            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200">
              {{ __('Evidence:') }} {{ $answer['evidence_quality'] }}
            </span>
          </div>
        </div>

        <p class="text-sm text-gray-800 dark:text-gray-200">{{ $answer['answer_summary'] }}</p>

        @if ($answer['observed_patterns'] !== [])
          <div class="space-y-1.5">
            <h3 class="text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Observed Patterns (Deterministic)') }}</h3>
            <ul class="list-disc space-y-1 pl-5 text-sm text-gray-700 dark:text-gray-300">
              @foreach ($answer['observed_patterns'] as $obs)
                <li>{{ $obs }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        @if ($answer['hypotheses'] !== [])
          <div class="rounded-lg border border-amber-200 bg-amber-50/70 p-3 dark:border-amber-800/60 dark:bg-amber-950/30">
            <h3 class="text-xs font-semibold text-amber-900 uppercase dark:text-amber-200">{{ __('Exploratory Hypotheses (Not Established Causation)') }}</h3>
            <ul class="mt-1 list-disc space-y-1 pl-5 text-xs text-amber-800 dark:text-amber-300">
              @foreach ($answer['hypotheses'] as $hyp)
                <li>{{ $hyp }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        @if ($answer['supporting_observations'] !== [])
          <div class="space-y-1.5">
            <h3 class="text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ __('Supporting Observations') }}</h3>
            <div class="space-y-1.5">
              @foreach ($answer['supporting_observations'] as $obs)
                <div class="flex items-start gap-2 rounded-lg bg-gray-50 px-3 py-2 text-xs dark:bg-gray-950">
                  <span class="font-mono font-semibold text-indigo-700 dark:text-indigo-300">{{ $obs['date'] ?? 'n/a' }}</span>
                  <span class="text-gray-700 dark:text-gray-300">{{ $obs['summary'] ?? '' }}</span>
                </div>
              @endforeach
            </div>
          </div>
        @endif

        @if ($answer['limitations'] !== [])
          <div class="border-t border-gray-100 pt-3 dark:border-gray-800">
            <h3 class="text-xs font-semibold text-gray-500 uppercase dark:text-gray-400">{{ __('Limitations & Missing Data Disclosure') }}</h3>
            <ul class="mt-1 list-disc space-y-0.5 pl-5 text-xs text-gray-500 dark:text-gray-400">
              @foreach ($answer['limitations'] as $lim)
                <li>{{ $lim }}</li>
              @endforeach
            </ul>
          </div>
        @endif
      </section>
    @endif
  </div>
</x-app-layout>
