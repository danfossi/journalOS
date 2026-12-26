<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\OwnerIntelligenceReport> $reports
 * @var \App\Models\OwnerIntelligenceReport|null $activeReport
 * @var array<string, mixed>|null $versionComparison
 * @var array<string, array{date: string, url: string, has_entry: bool, headline: string|null, excerpt: string|null, mood: string|null, patterns: array<int, string>}> $evidenceDetails
 */
$evidenceDetails = $evidenceDetails ?? [];
$versionComparison = $versionComparison ?? null;
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Self-Analysis Report') }} — {{ $journal->name }}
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
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Self-Analysis Report') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Immutable, honest, non-judgmental reports covering 20 structured sections. Observations, Interpretations, Hypotheses, and Recommendations are kept strictly separate.') }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('journal.owner-intelligence.mirror.generate', ['slug' => $journal->slug]) }}" class="flex flex-wrap items-center gap-1.5">
          @csrf
          <select name="period_type" class="rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="all_time">{{ __('All-time') }}</option>
            <option value="weekly">{{ __('Weekly') }}</option>
            <option value="monthly">{{ __('Monthly') }}</option>
            <option value="quarterly">{{ __('Quarterly') }}</option>
            <option value="annual">{{ __('Annual') }}</option>
            <option value="multi_year">{{ __('Multi-Year') }}</option>
          </select>
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Generate Report') }}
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

        @if ($reports->count() >= 2 && $activeReport)
          <form method="GET" action="{{ route('journal.owner-intelligence.mirror', ['slug' => $journal->slug]) }}" class="ml-auto flex items-center gap-1.5">
            <input type="hidden" name="version" value="{{ $activeReport->version }}" />
            <label class="text-[11px] text-gray-500">{{ __('Compare with') }}:</label>
            <select name="compare_version" onchange="this.form.submit()" class="rounded-md border border-gray-300 bg-white px-2 py-1 font-mono text-[11px] dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
              <option value="">—</option>
              @foreach ($reports->where('id', '!=', $activeReport->id) as $other)
                <option value="{{ $other->version }}" {{ ($versionComparison['from_version'] ?? null) === $other->version ? 'selected' : '' }}>
                  v{{ $other->version }} ({{ $other->generated_at?->format('Y-m-d') }})
                </option>
              @endforeach
            </select>
          </form>
        @endif
      </div>
    @endif

    @if ($versionComparison)
      <section class="rounded-xl border border-sky-200 bg-sky-50/60 p-4 text-xs dark:border-sky-800 dark:bg-sky-950/30">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-semibold text-sky-900 dark:text-sky-100">
            {{ __('Version Comparison') }}: v{{ $versionComparison['from_version'] }} → v{{ $versionComparison['to_version'] }}
          </h2>
          <span class="font-mono text-[11px] text-sky-800 dark:text-sky-200">
            {{ __('Coverage') }}: {{ number_format((float) $versionComparison['coverage_from'], 1) }}% → {{ number_format((float) $versionComparison['coverage_to'], 1) }}%
            ({{ $versionComparison['coverage_delta'] >= 0 ? '+' : '' }}{{ number_format((float) $versionComparison['coverage_delta'], 1) }}%)
            · {{ $versionComparison['changed_sections_count'] }} {{ __('changed sections') }}
          </span>
        </div>
        @if (!empty($versionComparison['changed_sections']))
          <div class="mt-3 space-y-2">
            @foreach ($versionComparison['changed_sections'] as $cs)
              <div class="rounded-lg bg-white/80 p-2.5 dark:bg-gray-900/70">
                <p class="font-semibold text-gray-900 dark:text-gray-100">{{ $cs['number'] }}. {{ __($cs['question']) }}</p>
                @if ($cs['confidence_from'] !== $cs['confidence_to'])
                  <p class="text-[11px] text-gray-500">{{ __('Confidence') }}: {{ __((string) ($cs['confidence_from'] ?? '—')) }} → {{ __((string) ($cs['confidence_to'] ?? '—')) }}</p>
                @endif
                @foreach ((array) $cs['added_observations'] as $add)
                  <p class="text-[11px] text-emerald-700 dark:text-emerald-400">+ {{ __($add) }}</p>
                @endforeach
                @foreach ((array) $cs['removed_observations'] as $rem)
                  <p class="text-[11px] text-rose-700 dark:text-rose-400">− {{ __($rem) }}</p>
                @endforeach
              </div>
            @endforeach
          </div>
        @endif
      </section>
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
          <div class="flex items-center gap-2">
            <span class="rounded-full bg-indigo-50 px-2.5 py-1 font-mono text-[10px] font-semibold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-200">
              {{ __('Coverage') }}: {{ number_format((float) ($activeReport->metadata['overall_coverage_pct'] ?? 0), 1) }}%
            </span>
            <form method="POST" action="{{ route('journal.owner-intelligence.mirror.destroy', ['slug' => $journal->slug, 'report' => $activeReport->id]) }}" onsubmit="return confirm('{{ __('Delete this Self-Analysis Report version?') }}');">
              @csrf
              @method('DELETE')
              <button type="submit" class="cursor-pointer rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-[11px] font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300 dark:hover:bg-rose-900/50">
                {{ __('Delete Report') }}
              </button>
            </form>
          </div>
        </div>

        @if ($activeReport->narrative_summary)
        <p class="mt-3 rounded-lg bg-gray-50 p-3.5 text-sm leading-relaxed text-gray-800 dark:bg-gray-950/60 dark:text-gray-200">
            {{ __($activeReport->narrative_summary) }}
          </p>
        @endif

        <div class="mt-5 space-y-4">
          @foreach ((array) ($activeReport->sections ?? []) as $sec)
            <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
              <h3 class="flex flex-wrap items-center justify-between gap-2 text-sm font-semibold text-gray-900 dark:text-gray-100">
                <span>
                  <span class="mr-1.5 font-mono text-indigo-600 dark:text-indigo-400">{{ $sec['number'] ?? '' }}.</span>
                  {{ __($sec['question'] ?? '') }}
                </span>
                @if (!empty($sec['confidence']))
                  <span class="rounded px-1.5 py-0.5 font-mono text-[10px] font-medium bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                    {{ __((string) $sec['confidence']) }}
                  </span>
                @endif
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
          <div class="mt-5 border-t border-gray-100 pt-3 dark:border-gray-800" x-data="{ selectedDate: null }">
            <p class="text-[11px] font-semibold text-gray-600 dark:text-gray-300">
              {{ __('Referenced Evidence Dates') }}
              <span class="ml-1 font-normal text-gray-400">({{ __('click a date to inspect what happened') }})</span>
            </p>
            <div class="mt-2 flex flex-wrap gap-1.5">
              @foreach ((array) $activeReport->evidence_references as $dt)
                <button
                  type="button"
                  @click="selectedDate = (selectedDate === '{{ $dt }}' ? null : '{{ $dt }}')"
                  :class="selectedDate === '{{ $dt }}' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-gray-100 text-gray-700 border-gray-200 hover:border-indigo-400 hover:bg-indigo-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-700'"
                  class="cursor-pointer rounded border px-2 py-0.5 font-mono text-[11px] font-medium transition"
                >
                  {{ $dt }}
                </button>
              @endforeach
            </div>

            @foreach ($evidenceDetails as $dt => $info)
              <div x-cloak x-show="selectedDate === '{{ $dt }}'" class="mt-3 rounded-lg border border-indigo-200 bg-indigo-50/60 p-3.5 text-xs dark:border-indigo-800/70 dark:bg-indigo-950/40">
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <div class="min-w-0 flex-1 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="font-mono text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ $dt }}</span>
                      @if (!empty($info['mood']))
                        <span class="rounded bg-white/80 px-1.5 py-0.5 text-[10px] font-medium text-gray-700 dark:bg-gray-900 dark:text-gray-300">{{ __($info['mood']) }}</span>
                      @endif
                    </div>
                    <p class="font-semibold text-gray-900 dark:text-gray-100">{{ $info['headline'] ?: __('No diary entry text recorded for this day.') }}</p>
                    @if (!empty($info['excerpt']))
                      <p class="text-[11px] leading-relaxed text-gray-600 dark:text-gray-300">{{ $info['excerpt'] }}</p>
                    @endif
                    @if (!empty($info['patterns']))
                      <p class="text-[11px] text-amber-800 dark:text-amber-300">
                        <strong>{{ __('Cited by:') }}</strong>
                        {{ implode(' · ', $info['patterns']) }}
                      </p>
                    @endif
                  </div>
                  <div class="flex shrink-0 items-center gap-2">
                    <a href="{{ $info['url'] }}" class="rounded-md bg-indigo-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-indigo-500">
                      {{ __('Open journal day →') }}
                    </a>
                    <button type="button" @click="selectedDate = null" class="cursor-pointer rounded border border-gray-300 px-2 py-1 text-gray-600 hover:bg-white dark:border-gray-700 dark:text-gray-300">&times;</button>
                  </div>
                </div>
              </div>
            @endforeach
          </div>
        @endif
      </section>
    @else
      <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center dark:border-gray-700 dark:bg-gray-900">
        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('No Self-Analysis Report generated yet.') }}</p>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Run an Owner Intelligence analysis first, then click "Generate Report" to create an immutable version v1.') }}</p>
      </div>
    @endif
  </div>
</x-app-layout>
