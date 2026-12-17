<?php

/**
 * @var \App\Models\Journal $journal
 * @var string $question
 * @var string $from
 * @var string $to
 * @var array<int, string> $presets
 * @var array<string, mixed>|null $answer
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Life Intelligence') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6">
    <div>
      <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Life Intelligence') }}</h1>
      <p class="text-xs text-gray-500 dark:text-gray-400">
        {{ __('Evidence-backed historical questions answered strictly from deterministic database records and analytics.') }}
      </p>
    </div>

    <form method="GET" action="{{ route('journal.intelligence.index', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-col gap-2 sm:flex-row">
        <input type="text" name="q" value="{{ $question }}" required placeholder="{{ __('Ask a question about your history, patterns, energy, sleep, goals...') }}" class="flex-1 rounded-lg border border-gray-200 bg-white px-3.5 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">
          {{ __('Analyze') }}
        </button>
      </div>
      <div class="flex flex-wrap items-center gap-3 text-xs">
        <div class="flex items-center gap-1.5">
          <label class="text-gray-500 dark:text-gray-400">{{ __('From:') }}</label>
          <input type="date" name="from" value="{{ $from }}" class="rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div class="flex items-center gap-1.5">
          <label class="text-gray-500 dark:text-gray-400">{{ __('To:') }}</label>
          <input type="date" name="to" value="{{ $to }}" class="rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
      </div>

      <div class="flex flex-wrap gap-1.5 pt-1">
        @foreach ($presets as $preset)
          <a href="{{ route('journal.intelligence.index', ['slug' => $journal->slug, 'q' => $preset, 'from' => $from ?: null, 'to' => $to ?: null]) }}" class="rounded-full border border-gray-200 bg-gray-50 px-2.5 py-1 text-[11px] text-gray-700 hover:border-indigo-300 hover:bg-indigo-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-indigo-950/50">
            {{ $preset }}
          </a>
        @endforeach
      </div>
    </form>

    @if ($answer !== null)
      <section class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-xs dark:border-indigo-900 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3 dark:border-gray-800">
          <div>
            <p class="text-xs font-medium text-indigo-600 uppercase dark:text-indigo-400">{{ str_replace('_', ' ', $answer['intent']) }}</p>
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $answer['question'] }}</h2>
          </div>
          <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-gray-700 dark:bg-gray-800 dark:text-gray-300">
              {{ $answer['date_range']['from'] ?? 'start' }} &rarr; {{ $answer['date_range']['to'] ?? 'present' }}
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
