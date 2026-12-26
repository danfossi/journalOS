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
 * @var array<int, string> $autobiographicalPresets
 * @var array<int, array{key: string, title: string, subtitle: string, query: string}> $qualitativeDimensions
 * @var array<string, mixed>|null $answer
 * @var array<string, mixed>|null $llmResult
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('AI Assistant & Insights') }} — {{ $journal->name }}
  </x-slot>

  <div
    class="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6"
    x-data="{
      activeSection: '{{ !empty($simulationResult) ? 'whatif' : (!empty($memoryQuery) ? 'memory' : 'ask') }}',
      recentQuestions: [],
      init() {
        try {
          this.recentQuestions = JSON.parse(localStorage.getItem('jos_ai_recent_{{ $journal->id }}') || '[]');
        } catch (e) { this.recentQuestions = []; }
        const curQ = @js($question);
        if (curQ && !this.recentQuestions.includes(curQ)) {
          this.recentQuestions.unshift(curQ);
          this.recentQuestions = this.recentQuestions.slice(0, 6);
          try { localStorage.setItem('jos_ai_recent_{{ $journal->id }}', JSON.stringify(this.recentQuestions)); } catch (e) {}
        }
      }
    }"
  >
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('AI Assistant & Insights') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Quantitative patterns and deep qualitative autobiographical reflection grounded strictly in your recorded entries, notes, events, and optional local LLM synthesis.') }}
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

    <!-- Workspace Tabs -->
    <div class="flex flex-wrap gap-1.5 border-b border-gray-200 pb-2 text-xs dark:border-gray-800">
      <button type="button" @click="activeSection = 'ask'" :class="activeSection === 'ask' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300'" class="cursor-pointer rounded-lg px-3.5 py-1.5 font-semibold transition">
        {{ __('Ask AI') }}
      </button>
      <button type="button" @click="activeSection = 'insights'" :class="activeSection === 'insights' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300'" class="cursor-pointer rounded-lg px-3.5 py-1.5 font-semibold transition">
        {{ __('Persistent Insights') }} ({{ count($insights ?? []) }})
      </button>
      <button type="button" @click="activeSection = 'whatif'" :class="activeSection === 'whatif' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300'" class="cursor-pointer rounded-lg px-3.5 py-1.5 font-semibold transition">
        {{ __('What-If Simulator') }}
      </button>
      <button type="button" @click="activeSection = 'memory'" :class="activeSection === 'memory' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300'" class="cursor-pointer rounded-lg px-3.5 py-1.5 font-semibold transition">
        {{ __('AI Memory') }}
      </button>
    </div>

    <div x-show="activeSection === 'ask'" class="space-y-6">
    <div
      class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900"
      x-data="{ promptTab: 'autobiographical' }"
    >
      <form method="GET" action="{{ route('journal.intelligence.index', ['slug' => $journal->slug]) }}" class="space-y-3">
        <div class="flex flex-col gap-2 sm:flex-row">
          <input type="text" name="q" value="{{ $question }}" required placeholder="{{ __('Ask about your story, emotions, relationships, turning points, patterns, or goals...') }}" class="flex-1 rounded-lg border border-gray-200 bg-white px-3.5 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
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
        <!-- Recent Questions (browser history) -->
        <div x-cloak x-show="recentQuestions.length > 0" class="flex flex-wrap items-center gap-1.5 text-[11px]">
          <span class="text-gray-400">{{ __('Recent:') }}</span>
          <template x-for="rq in recentQuestions" :key="rq">
            <a :href="'{{ route('journal.intelligence.index', ['slug' => $journal->slug]) }}?q=' + encodeURIComponent(rq) + '&mode={{ $mode }}'" class="rounded-full border border-gray-200 bg-gray-50 px-2.5 py-0.5 text-gray-700 hover:border-indigo-400 hover:bg-indigo-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300" x-text="rq"></a>
          </template>
        </div>
      </form>

      <!-- Curated Analytical & Autobiographical Launcher Tabs -->
      <div class="border-t border-gray-100 pt-3 dark:border-gray-800">
        <div class="mb-3 flex flex-wrap items-center gap-1.5 text-xs">
          <button type="button" @click="promptTab = 'autobiographical'" :class="promptTab === 'autobiographical' ? 'bg-violet-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'" class="cursor-pointer rounded-md px-3 py-1.5 font-medium transition-colors">
            {{ __('Autobiographical Reflections (10)') }}
          </button>
          <button type="button" @click="promptTab = 'qualitative'" :class="promptTab === 'qualitative' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'" class="cursor-pointer rounded-md px-3 py-1.5 font-medium transition-colors">
            {{ __('Qualitative Life Dimensions (8)') }}
          </button>
          <button type="button" @click="promptTab = 'quantitative'" :class="promptTab === 'quantitative' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'" class="cursor-pointer rounded-md px-3 py-1.5 font-medium transition-colors">
            {{ __('Behavioral Patterns & Metrics') }}
          </button>
        </div>

        <!-- Tab 1: 10 Signature 5-Year Autobiographical Questions -->
        <div x-show="promptTab === 'autobiographical'" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          @foreach ($autobiographicalPresets as $aq)
            @php $translatedAq = __($aq); @endphp
            <a
              href="{{ route('journal.intelligence.index', ['slug' => $journal->slug, 'q' => $translatedAq, 'from' => $from ?: null, 'to' => $to ?: null, 'mode' => $mode]) }}"
              class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 bg-gray-50/70 px-3 py-2 text-xs font-medium text-gray-800 transition-colors hover:border-violet-300 hover:bg-violet-50/70 dark:border-gray-700/80 dark:bg-gray-950/60 dark:text-gray-200 dark:hover:border-violet-700 dark:hover:bg-violet-950/40"
            >
              <span>{{ $translatedAq }}</span>
              <span class="shrink-0 text-violet-500">→</span>
            </a>
          @endforeach
        </div>

        <!-- Tab 2: 8 Qualitative Analytical Lenses -->
        <div x-cloak x-show="promptTab === 'qualitative'" class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
          @foreach ($qualitativeDimensions as $dim)
            <a
              href="{{ route('journal.intelligence.index', ['slug' => $journal->slug, 'q' => __($dim['query']), 'from' => $from ?: null, 'to' => $to ?: null, 'mode' => $mode]) }}"
              class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 transition-colors hover:border-indigo-300 hover:bg-indigo-50/60 dark:border-gray-700/80 dark:bg-gray-950/60 dark:hover:border-indigo-700 dark:hover:bg-indigo-950/40"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ __($dim['title']) }}</span>
                <span class="text-xs text-indigo-500">→</span>
              </div>
              <p class="mt-1 text-[11px] leading-relaxed text-gray-500 dark:text-gray-400">{{ __($dim['subtitle']) }}</p>
            </a>
          @endforeach
        </div>

        <!-- Tab 3: Quantitative Pattern Presets -->
        <div x-cloak x-show="promptTab === 'quantitative'" class="flex flex-wrap gap-1.5">
          @foreach ($presets as $preset)
            @php $translatedPreset = __($preset); @endphp
            <a href="{{ route('journal.intelligence.index', ['slug' => $journal->slug, 'q' => $translatedPreset, 'from' => $from ?: null, 'to' => $to ?: null, 'mode' => $mode]) }}" class="rounded-full border border-gray-200 bg-gray-50 px-2.5 py-1 text-[11px] text-gray-700 hover:border-indigo-300 hover:bg-indigo-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-indigo-950/50">
              {{ $translatedPreset }}
            </a>
          @endforeach
        </div>
      </div>
    </div>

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
      <section class="space-y-5 rounded-xl border border-indigo-200 bg-white p-5 shadow-xs dark:border-indigo-900 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3 dark:border-gray-800">
          <div>
            <p class="text-xs font-medium text-indigo-600 uppercase dark:text-indigo-400">{{ __(str_replace('_', ' ', $answer['intent'])) }}</p>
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
              {{ __('Evidence:') }} {{ __($answer['evidence_quality']) }}
            </span>
          </div>
        </div>

        <p class="text-sm leading-relaxed text-gray-800 dark:text-gray-200">{{ $answer['answer_summary'] }}</p>

        <!-- Structured Qualitative / Autobiographical Sections -->
        @if (! empty($answer['qualitative_sections']))
          <div class="space-y-4">
            @foreach ($answer['qualitative_sections'] as $qSec)
              <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-gray-950/50">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $qSec['title'] }}</h3>
                @if (! empty($qSec['subtitle']))
                  <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $qSec['subtitle'] }}</p>
                @endif

                @if (! empty($qSec['bullets']))
                  <ul class="mt-3 list-disc space-y-1 pl-5 text-xs leading-relaxed text-gray-700 dark:text-gray-300">
                    @foreach ($qSec['bullets'] as $b)
                      <li>{{ $b }}</li>
                    @endforeach
                  </ul>
                @endif

                @if (! empty($qSec['quotes']))
                  <div class="mt-3 space-y-2">
                    @foreach ($qSec['quotes'] as $qt)
                      @php
                        $qParts = explode('-', (string) ($qt['date'] ?? ''));
                        $qUrl = count($qParts) === 3 ? route('journal.entry.show', ['slug' => $journal->slug, 'year' => (int) $qParts[0], 'month' => (int) $qParts[1], 'day' => (int) $qParts[2]]) : null;
                      @endphp
                      <div class="rounded-lg border border-gray-200/80 bg-white p-3 text-xs dark:border-gray-800 dark:bg-gray-900">
                        <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                          @if ($qUrl)
                            <a href="{{ $qUrl }}" class="font-mono font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ $qt['date'] }} →</a>
                          @else
                            <span class="font-mono font-semibold text-indigo-600 dark:text-indigo-400">{{ $qt['date'] ?? 'n/a' }}</span>
                          @endif
                          @if (! empty($qt['label']))
                            <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ $qt['label'] }}</span>
                          @endif
                        </div>
                        <p class="italic text-gray-700 dark:text-gray-300">&ldquo;{{ $qt['text'] }}&rdquo;</p>
                      </div>
                    @endforeach
                  </div>
                @endif
              </div>
            @endforeach
          </div>
        @endif

        @if ($answer['observed_patterns'] !== [] && empty($answer['qualitative_sections']))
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
                @php
                  $obsDate = (string) ($obs['date'] ?? '');
                  $obsParts = explode('-', $obsDate);
                  $obsUrl = count($obsParts) === 3 ? route('journal.entry.show', ['slug' => $journal->slug, 'year' => (int) $obsParts[0], 'month' => (int) $obsParts[1], 'day' => (int) $obsParts[2]]) : null;
                @endphp
                <div class="flex items-start gap-2 rounded-lg bg-gray-50 px-3 py-2 text-xs dark:bg-gray-950">
                  @if ($obsUrl)
                    <a href="{{ $obsUrl }}" class="shrink-0 font-mono font-semibold text-indigo-700 hover:underline dark:text-indigo-300">{{ $obsDate }}</a>
                  @else
                    <span class="shrink-0 font-mono font-semibold text-indigo-700 dark:text-indigo-300">{{ $obsDate ?: 'n/a' }}</span>
                  @endif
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

    </div><!-- /activeSection === 'ask' -->

    <!-- Tab: Persistent Life Insights -->
    <section x-cloak x-show="activeSection === 'insights'" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="flex items-center justify-between gap-2">
          <div>
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Persistent Life Insights') }}</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Evidence-backed correlations, anomalies, and positive/negative impact factors.') }}</p>
          </div>
          <form method="POST" action="{{ route('journal.intelligence.insights.generate', ['slug' => $journal->slug]) }}">
            @csrf
            <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
              {{ __('Refresh Insights') }}
            </button>
          </form>
        </div>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
          @forelse ($insights ?? [] as $ins)
            <div class="rounded-lg border border-gray-100 bg-gray-50/70 p-3 text-xs dark:border-gray-800 dark:bg-gray-950">
              <div class="flex items-center justify-between gap-2">
                <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-200">{{ __(str_replace('_', ' ', $ins->category)) }}</span>
                <span class="text-[11px] text-gray-400">n={{ $ins->sample_size }}</span>
              </div>
              <p class="mt-1 font-semibold text-gray-900 dark:text-gray-100">{{ $ins->title }}</p>
              <p class="mt-0.5 text-gray-600 dark:text-gray-300">{{ $ins->description }}</p>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('Click "Refresh Insights" to compute persistent traceable insights from your historical data.') }}</p>
          @endforelse
        </div>
    </section>

    <!-- Tab: What-If Scenario Simulator -->
    <section x-cloak x-show="activeSection === 'whatif'" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Life Simulation & What-If Analysis') }}</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Explore hypothetical changes grounded in your historical baselines and explicit uncertainty.') }}</p>

          <form method="GET" action="{{ route('journal.intelligence.index', ['slug' => $journal->slug]) }}" class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-3">
            <select name="scenario" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 sm:col-span-2 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
              <option value="habit_or_workout_frequency">{{ __('What if I shift weekly workout/habit days?') }}</option>
              <option value="sleep_schedule">{{ __('What if I change average nightly sleep hours?') }}</option>
              <option value="work_schedule_load">{{ __('What if I cap heavy-workload days per week?') }}</option>
              <option value="recurring_expenses_reduction">{{ __('What if I reduce recurring expenses (%)?') }}</option>
              <option value="education_or_project_time">{{ __('What if I allocate weekly hours to education/project?') }}</option>
            </select>
            <button type="submit" class="cursor-pointer rounded-lg bg-gray-900 px-3 py-1.5 font-semibold text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">{{ __('Run What-If') }}</button>
          </form>

          @if (!empty($simulationResult))
            <div class="space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/50 p-4 text-xs dark:border-indigo-900 dark:bg-indigo-950/30">
              <p class="text-sm font-semibold text-indigo-950 dark:text-indigo-200">{{ $simulationResult['title'] }}</p>
              <p class="text-gray-600 dark:text-gray-300">{{ $simulationResult['methodology'] }}</p>
              <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ((array) ($simulationResult['estimated_outcomes'] ?? []) as $oKey => $oVal)
                  <div class="rounded-lg border border-indigo-100 bg-white p-3 dark:border-indigo-900/50 dark:bg-gray-900">
                    <p class="text-[10px] font-medium uppercase tracking-wide text-gray-500">{{ __(ucfirst(str_replace('_', ' ', (string) $oKey))) }}</p>
                    <p class="mt-1 font-mono text-sm font-semibold text-gray-900 dark:text-gray-100">
                      @if (is_array($oVal))
                        {{ implode(', ', array_map(static fn(mixed $v): string => is_scalar($v) ? (string) $v : (string) json_encode($v), $oVal)) }}
                      @elseif (is_bool($oVal))
                        {{ $oVal ? __('Yes') : __('No') }}
                      @elseif ($oVal === null)
                        —
                      @else
                        {{ $oVal }}
                      @endif
                    </p>
                  </div>
                @endforeach
              </div>
              <p class="text-[11px] text-amber-700 dark:text-amber-300">{{ $simulationResult['uncertainty']['disclaimer'] }} (n={{ $simulationResult['uncertainty']['sample_size'] }})</p>
            </div>
          @endif
    </section>

    <!-- Tab: Persistent Personal AI Memory -->
    <section x-cloak x-show="activeSection === 'memory'" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Persistent Personal AI Memory') }}</h2>
            <form method="POST" action="{{ route('journal.intelligence.memories.sync', ['slug' => $journal->slug]) }}">
              @csrf
              <button type="submit" class="cursor-pointer rounded border border-gray-300 px-2.5 py-1 text-xs font-medium hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">{{ __('Sync Memory Index') }}</button>
            </form>
          </div>
          <form method="GET" action="{{ route('journal.intelligence.index', ['slug' => $journal->slug]) }}" class="flex gap-2 text-xs">
            <input type="text" name="memory_q" value="{{ $memoryQuery ?? '' }}" placeholder="{{ __('Semantic + FTS5 memory retrieval...') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
            <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3 py-1.5 font-semibold text-white hover:bg-indigo-500">{{ __('Recall') }}</button>
          </form>

          @if (!empty($memoryResults))
            <div class="space-y-1.5 text-xs">
              @foreach ($memoryResults as $mem)
                <div class="rounded border border-gray-100 bg-gray-50 p-2.5 dark:border-gray-800 dark:bg-gray-950">
                  <div class="flex justify-between gap-2">
                    <strong>{{ $mem['title'] }}</strong>
                    <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">{{ __(str_replace('_', ' ', (string) $mem['evidence_tier'])) }}</span>
                  </div>
                  <p class="mt-0.5 text-gray-600 dark:text-gray-300">{{ \Illuminate\Support\Str::limit($mem['content'], 180) }}</p>
                </div>
              @endforeach
            </div>
          @endif
    </section>
  </div>
</x-app-layout>
