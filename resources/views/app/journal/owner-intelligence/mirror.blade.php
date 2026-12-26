<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\OwnerIntelligenceReport> $reports
 * @var \App\Models\OwnerIntelligenceReport|null $activeReport
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('The Mirror — Unfiltered Self') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6">
    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="space-y-1">
        <a href="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
          ← {{ __('Back to Owner Intelligence') }}
        </a>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('The Mirror — Unfiltered Self') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Immutable, honest, non-judgmental reports answering 10 core questions. Observations, Interpretations, Hypotheses, and Recommendations are kept strictly separate.') }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('journal.owner-intelligence.mirror.generate', ['slug' => $journal->slug]) }}">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Generate Mirror Report') }}
          </button>
        </form>
        @if ($journal->local_llm_enabled)
          <form method="POST" action="{{ route('journal.owner-intelligence.mirror.generate', ['slug' => $journal->slug]) }}">
            @csrf
            <input type="hidden" name="use_ai" value="1" />
            <button type="submit" class="cursor-pointer rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
              {{ __('Generate with Local AI') }}
            </button>
          </form>
        @endif
      </div>
    </div>

    <!-- Version History Selector -->
    @if ($reports->isNotEmpty())
      <div class="flex flex-wrap items-center gap-1.5">
        <span class="mr-1 text-xs font-medium text-gray-500">{{ __('Version History') }}:</span>
        @foreach ($reports as $rep)
          <a href="{{ route('journal.owner-intelligence.mirror', ['slug' => $journal->slug, 'version' => $rep->version]) }}" class="rounded-md px-2.5 py-1 font-mono text-[11px] font-medium {{ $activeReport?->id === $rep->id ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300' }}">
            v{{ $rep->version }} ({{ $rep->generated_at?->format('Y-m-d') }})
          </a>
        @endforeach
      </div>
    @endif

    @if ($activeReport)
      <section class="rounded-xl border border-indigo-200 bg-white p-5 shadow-xs dark:border-indigo-900 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3 dark:border-gray-800">
          <div>
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $activeReport->title }}</h2>
            <p class="text-[11px] text-gray-500 dark:text-gray-400">
              {{ $activeReport->generated_at?->toDayDateTimeString() }} · {{ __('mode') }}: <span class="font-mono">{{ __($activeReport->generation_mode) }}</span> · {{ __('model') }}: <span class="font-mono">{{ $activeReport->model_identifier }}</span>
            </p>
          </div>
          <span class="rounded-full bg-indigo-50 px-2.5 py-1 font-mono text-[10px] font-semibold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-200">
            {{ __('Coverage') }}: {{ number_format((float) ($activeReport->metadata['overall_coverage_pct'] ?? 0), 1) }}%
          </span>
        </div>

        @if ($activeReport->narrative_summary)
        <p class="mt-3 rounded-lg bg-gray-50 p-3.5 text-sm leading-relaxed text-gray-800 dark:bg-gray-950/60 dark:text-gray-200">
            {{ __($activeReport->narrative_summary) }}
          </p>
        @endif

        <div class="mt-5 space-y-4">
          @foreach ((array) ($activeReport->sections ?? []) as $sec)
            <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
              <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                <span class="mr-1.5 font-mono text-indigo-600 dark:text-indigo-400">{{ $sec['number'] ?? '' }}.</span>
                {{ __($sec['question'] ?? '') }}
              </h3>

              <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2">
                @foreach ([
                    'observations' => [__('Observations'), 'text-emerald-700 dark:text-emerald-400', 'bg-emerald-50/50 dark:bg-emerald-950/20'],
                    'interpretations' => [__('Interpretations'), 'text-sky-700 dark:text-sky-400', 'bg-sky-50/50 dark:bg-sky-950/20'],
                    'hypotheses' => [__('Hypotheses'), 'text-amber-700 dark:text-amber-400', 'bg-amber-50/50 dark:bg-amber-950/20'],
                    'recommendations' => [__('Recommendations'), 'text-indigo-700 dark:text-indigo-400', 'bg-indigo-50/50 dark:bg-indigo-950/20'],
                ] as $key => [$label, $titleCls, $bgCls])
                  @if (!empty($sec[$key]))
                    <div class="rounded-lg {{ $bgCls }} p-2.5">
                      <p class="text-[10px] font-semibold uppercase tracking-wide {{ $titleCls }}">{{ $label }}</p>
                      <ul class="mt-1 space-y-1 text-xs text-gray-700 dark:text-gray-300">
                        @foreach ((array) $sec[$key] as $line)
                          <li>• {{ __($line) }}</li>
                        @endforeach
                      </ul>
                    </div>
                  @endif
                @endforeach
              </div>
            </article>
          @endforeach
        </div>

        @if (!empty($activeReport->evidence_references))
          <div class="mt-5 border-t border-gray-100 pt-3 dark:border-gray-800">
            <p class="text-[11px] font-semibold text-gray-600 dark:text-gray-300">{{ __('Referenced Evidence Dates') }}</p>
            <div class="mt-1.5 flex flex-wrap gap-1">
              @foreach ((array) $activeReport->evidence_references as $dt)
                <span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[10px] text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $dt }}</span>
              @endforeach
            </div>
          </div>
        @endif
      </section>
    @else
      <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center dark:border-gray-700 dark:bg-gray-900">
        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('No The Mirror report generated yet.') }}</p>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Run an Owner Intelligence analysis first, then click "Generate Mirror Report" to create an immutable version v1.') }}</p>
      </div>
    @endif
  </div>
</x-app-layout>
