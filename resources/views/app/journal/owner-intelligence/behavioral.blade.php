<?php
/**
 * @var \App\Models\Journal $journal
 * @var array{
 *   loops: \Illuminate\Support\Collection<int, \App\Models\IntelligenceBehavioralLoop>,
 *   habits: array<int, array<string, mixed>>,
 *   experiments: \Illuminate\Support\Collection<int, \App\Models\IntelligenceBehavioralExperiment>
 * } $behavioral
 * @var array<string, mixed> $decisionAnalysis
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Behavioral & Decision Intelligence') }} — {{ $journal->name }}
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
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Behavioral Loops & Decision Intelligence') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Explicit TRIGGER → CONTEXT → BEHAVIOR → CONSEQUENCE loops, habit lifecycle tracking, user-controlled experiments, and decision bias hypotheses (never diagnoses).') }}
        </p>
      </div>

      <form method="POST" action="{{ route('journal.owner-intelligence.behavioral.analyze', ['slug' => $journal->slug]) }}">
        @csrf
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
          {{ __('Refresh Behavioral Analysis') }}
        </button>
      </form>
    </div>

    <!-- Habit Lifecycle Summary -->
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
      @foreach ($behavioral['habits'] as $habit)
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ $habit['label'] }}</span>
            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-medium text-gray-700 uppercase dark:bg-gray-800 dark:text-gray-300">{{ str_replace('_', ' ', $habit['status']) }}</span>
          </div>
          <div class="mt-2 text-2xl font-bold text-gray-900 dark:text-gray-100">{{ number_format((float) $habit['adherence_pct'], 1) }}%</div>
          <div class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ $habit['days_logged'] }} {{ __('days logged') }}</div>
        </div>
      @endforeach
    </div>

    <!-- Behavioral Loops -->
    <section class="space-y-3">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Behavioral Loops') }}</h2>
      @forelse ($behavioral['loops'] as $behavioralLoop)
        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $behavioralLoop->title }}</h3>
            <span class="text-[11px] text-gray-500">{{ $behavioralLoop->frequency_count }}× · {{ $behavioralLoop->habit_status }}</span>
          </div>
          <div class="mt-3 flex flex-wrap items-center gap-1.5 text-[11px]">
            <span class="rounded border border-amber-200 bg-amber-50 px-2 py-1 text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"><strong>{{ __('Trigger') }}:</strong> {{ $behavioralLoop->trigger_description }}</span>
            <span class="text-gray-400">→</span>
            <span class="rounded border border-indigo-200 bg-indigo-50 px-2 py-1 text-indigo-900 dark:border-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-200"><strong>{{ __('Behavior') }}:</strong> {{ $behavioralLoop->behavior_description }}</span>
            <span class="text-gray-400">→</span>
            <span class="rounded border border-sky-200 bg-sky-50 px-2 py-1 text-sky-900 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-200"><strong>{{ __('Immediate') }}:</strong> {{ $behavioralLoop->immediate_consequence }}</span>
            <span class="text-gray-400">→</span>
            <span class="rounded border border-rose-200 bg-rose-50 px-2 py-1 text-rose-900 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200"><strong>{{ __('Long-term') }}:</strong> {{ $behavioralLoop->long_term_consequence }}</span>
          </div>
          @if ($behavioralLoop->limitations)
            <p class="mt-2 text-[11px] text-gray-500 dark:text-gray-400">{{ $behavioralLoop->limitations }}</p>
          @endif
        </article>
      @empty
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900">
          {{ __('No recurring behavioral loops detected yet. Click Refresh Behavioral Analysis to scan.') }}
        </div>
      @endforelse
    </section>

    <!-- User-Controlled Experiments -->
    <section class="space-y-3">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Suggested Behavioral Experiments') }}</h2>
      @forelse ($behavioral['experiments'] as $exp)
        <article class="rounded-xl border border-gray-200 bg-white p-4 text-xs dark:border-gray-800 dark:bg-gray-900">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $exp->title }}</span>
            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-semibold uppercase dark:bg-gray-800">{{ $exp->status }}</span>
          </div>
          <p class="mt-1 text-gray-700 dark:text-gray-300">{{ $exp->proposed_intervention }}</p>
          <p class="mt-1 text-[11px] text-gray-500">{{ __('Criteria') }}: {{ $exp->measurement_criteria }}</p>
          @if (in_array($exp->status, ['suggested', 'adopted'], true))
            <div class="mt-3 flex flex-wrap gap-2">
              @if ($exp->status === 'suggested')
                <form method="POST" action="{{ route('journal.owner-intelligence.behavioral.experiments.update', ['slug' => $journal->slug, 'experiment' => $exp->id]) }}">
                  @csrf
                  <input type="hidden" name="status" value="adopted" />
                  <button type="submit" class="cursor-pointer rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-500">{{ __('Adopt') }}</button>
                </form>
              @else
                <form method="POST" action="{{ route('journal.owner-intelligence.behavioral.experiments.update', ['slug' => $journal->slug, 'experiment' => $exp->id]) }}">
                  @csrf
                  <input type="hidden" name="status" value="completed" />
                  <button type="submit" class="cursor-pointer rounded-md bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500">{{ __('Mark Completed') }}</button>
                </form>
              @endif
              <form method="POST" action="{{ route('journal.owner-intelligence.behavioral.experiments.update', ['slug' => $journal->slug, 'experiment' => $exp->id]) }}">
                @csrf
                <input type="hidden" name="status" value="dismissed" />
                <button type="submit" class="cursor-pointer rounded-md border border-gray-300 bg-white px-2.5 py-1 text-[11px] text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">{{ __('Dismiss') }}</button>
              </form>
            </div>
          @endif
        </article>
      @empty
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900">
          {{ __('No intervention experiments suggested yet.') }}
        </div>
      @endforelse
    </section>

    <!-- Decision Quality & Cognitive Bias Hypotheses -->
    <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
      <h2 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Decision Quality & Cognitive Bias Hypotheses') }}</h2>
      <div class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-800/60">
          <div class="text-gray-500">{{ __('Reviewed decisions') }}</div>
          <div class="mt-1 text-lg font-bold">{{ $decisionAnalysis['reviewed_count'] ?? 0 }}</div>
        </div>
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-800/60">
          <div class="text-gray-500">{{ __('Expectation accuracy') }}</div>
          <div class="mt-1 text-lg font-bold">{{ isset($decisionAnalysis['expectation_accuracy_pct']) && $decisionAnalysis['expectation_accuracy_pct'] !== null ? $decisionAnalysis['expectation_accuracy_pct'] . '%' : '—' }}</div>
        </div>
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-800/60">
          <div class="text-gray-500">{{ __('Avg outcome score') }}</div>
          <div class="mt-1 text-lg font-bold">{{ $decisionAnalysis['avg_outcome_score'] ?? '—' }}</div>
        </div>
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-800/60">
          <div class="text-gray-500">{{ __('Overdue reviews') }}</div>
          <div class="mt-1 text-lg font-bold">{{ $decisionAnalysis['overdue_reviews_count'] ?? 0 }}</div>
        </div>
      </div>

      <div class="mt-4 space-y-2">
        @forelse ($decisionAnalysis['bias_hypotheses'] ?? [] as $bias)
          <div class="rounded-lg border border-amber-200 bg-amber-50/70 p-3 text-xs dark:border-amber-800 dark:bg-amber-950/40">
            <div class="font-semibold text-amber-900 dark:text-amber-200">{{ $bias['title'] }} ({{ $bias['evidence_count'] }} {{ __('decisions') }})</div>
            <p class="mt-1 text-amber-800 dark:text-amber-300">{{ $bias['hypothesis_statement'] }}</p>
            <p class="mt-1 text-[10px] text-amber-700/80 dark:text-amber-400">{{ $bias['disclaimer'] }}</p>
          </div>
        @empty
          <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Insufficient reviewed decision evidence to flag recurring cognitive bias hypotheses.') }}</p>
        @endforelse
      </div>
    </section>
  </div>
</x-app-layout>
