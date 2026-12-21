<?php

/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\HistoricalReport> $reports
 * @var array<string, string> $allSections
 * @var array<string, mixed> $defaults
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Historical Life Reports') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div>
      <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Complete Historical Life Reports') }}</h1>
      <p class="text-xs text-gray-500 dark:text-gray-400">
        {{ __('Generate archival, reproducible, immutable A4 PDF & JSON reports across any custom date range with all 13 sections, charts, photos, and full provenance.') }}
      </p>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Report Configuration Form -->
    <form method="POST" action="{{ route('journal.reports.store', ['slug' => $journal->slug]) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      @csrf
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Configure & Generate Historical Report') }}</h2>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Report title (optional)') }}</label>
          <input type="text" name="title" placeholder="{{ __('e.g. Complete Historical Life Archive 2026') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Report type') }}</label>
          <select name="report_type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach (\App\Models\HistoricalReport::REPORT_TYPES as $rt)
              <option value="{{ $rt }}" @selected(($defaults['report_type'] ?? 'historical') === $rt)>{{ ucfirst(str_replace('_', ' ', $rt)) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Period type') }}</label>
          <select name="period_type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach (\App\Models\HistoricalReport::PERIOD_TYPES as $pt)
              <option value="{{ $pt }}" @selected($defaults['period_type'] === $pt)>{{ ucfirst($pt) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Start date') }}</label>
          <input type="date" name="start_date" value="{{ $defaults['start_date'] }}" required class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('End date') }}</label>
          <input type="date" name="end_date" value="{{ $defaults['end_date'] }}" required class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Timezone') }}</label>
          <input type="text" name="timezone" value="{{ $defaults['timezone'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Output format') }}</label>
          <select name="output_format" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="both" @selected($defaults['output_format'] === 'both')>{{ __('PDF + JSON (Recommended)') }}</option>
            <option value="pdf" @selected($defaults['output_format'] === 'pdf')>{{ __('PDF (A4 Print Archive)') }}</option>
            <option value="json" @selected($defaults['output_format'] === 'json')>{{ __('JSON Dataset') }}</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Detail level') }}</label>
          <select name="detail_level" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="complete" @selected($defaults['detail_level'] === 'complete')>{{ __('Complete') }}</option>
            <option value="summary" @selected($defaults['detail_level'] === 'summary')>{{ __('Summary') }}</option>
          </select>
        </div>
      </div>

      <!-- Toggles -->
      <div class="flex flex-wrap gap-4 border-t border-gray-100 pt-3 text-xs text-gray-700 dark:border-gray-800 dark:text-gray-300">
        @foreach ([
          'include_evidence' => __('Include evidence'),
          'include_statistics' => __('Include statistics'),
          'include_charts' => __('Include vector charts'),
          'include_photos' => __('Include photographs'),
          'include_sources' => __('Include original source references'),
        ] as $toggleKey => $toggleLabel)
          <label class="inline-flex items-center gap-1.5">
            <input type="hidden" name="{{ $toggleKey }}" value="0" />
            <input type="checkbox" name="{{ $toggleKey }}" value="1" checked class="rounded border-gray-300 text-indigo-600" />
            <span>{{ $toggleLabel }}</span>
          </label>
        @endforeach
      </div>

      <!-- All 13 Sections (all checked by default) -->
      <div class="border-t border-gray-100 pt-3 dark:border-gray-800">
        <p class="mb-2 text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('Report sections (all 13 enabled by default)') }}</p>
        <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2 md:grid-cols-3 text-xs text-gray-700 dark:text-gray-300">
          @foreach ($allSections as $secKey => $secTitle)
            <label class="inline-flex items-center gap-1.5">
              <input type="checkbox" name="enabled_sections[]" value="{{ $secKey }}" checked class="rounded border-gray-300 text-indigo-600" />
              <span>{{ $secTitle }}</span>
            </label>
          @endforeach
        </div>
      </div>

      <div class="flex justify-end">
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">
          {{ __('Generate Historical Report') }}
        </button>
      </div>
    </form>

    <!-- Report History & Immutable Versions -->
    <section class="space-y-4">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Report History (Immutable Versions)') }}</h2>

      @if ($reports->isEmpty())
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
          {{ __('No historical reports generated yet.') }}
        </div>
      @else
        @foreach ($reports as $rep)
          <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <div class="flex items-center gap-2">
                  <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $rep->title }}</h3>
                  <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-medium uppercase text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-200">{{ str_replace('_', ' ', $rep->report_type ?? 'historical') }}</span>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                  {{ $rep->start_date->format('Y-m-d') }} &rarr; {{ $rep->end_date->format('Y-m-d') }}
                  &middot; {{ strtoupper($rep->output_format) }} &middot; {{ ucfirst($rep->detail_level) }}
                  &middot; {{ $rep->timezone }}
                </p>
              </div>
              <div class="flex items-center gap-2">
                <form method="POST" action="{{ route('journal.reports.regenerate', ['slug' => $journal->slug, 'report' => $rep->id]) }}">
                  @csrf
                  <button type="submit" class="cursor-pointer rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
                    {{ __('Regenerate new version') }}
                  </button>
                </form>
                <form method="POST" action="{{ route('journal.reports.destroy', ['slug' => $journal->slug, 'report' => $rep->id]) }}" onsubmit="return confirm('{{ __('Permanently delete this report and all its generated files?') }}')">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="cursor-pointer rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
                    {{ __('Delete report') }}
                  </button>
                </form>
              </div>
            </div>

            <div class="divide-y divide-gray-100 text-xs dark:divide-gray-800">
              @foreach ($rep->versions as $ver)
                <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded bg-gray-100 px-2 py-0.5 font-mono font-semibold text-gray-800 dark:bg-gray-800 dark:text-gray-200">v{{ $ver->version_number }}</span>
                    <span class="rounded-full px-2 py-0.5 font-medium {{ $ver->status === 'completed' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200' : ($ver->status === 'failed' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">
                      {{ ucfirst($ver->status) }} ({{ $ver->progress_pct }}%)
                    </span>
                    @if ($ver->generated_at)
                      <span class="text-gray-500 dark:text-gray-400">{{ $ver->generated_at->format('Y-m-d H:i') }}</span>
                    @endif
                    @if ($ver->dataset_snapshot_hash)
                      <span class="font-mono text-[11px] text-gray-400">sha256:{{ mb_substr($ver->dataset_snapshot_hash, 0, 12) }}</span>
                    @endif
                  </div>

                  <div class="flex items-center gap-2">
                    @if ($ver->status === 'completed')
                      @if ($ver->pdf_path)
                        <a href="{{ route('journal.reports.pdf', ['slug' => $journal->slug, 'report' => $rep->id, 'version' => $ver->version_number, 'inline' => 1]) }}" target="_blank" class="rounded border border-gray-200 px-2.5 py-1 text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800">
                          {{ __('Preview PDF') }}
                        </a>
                        <a href="{{ route('journal.reports.pdf', ['slug' => $journal->slug, 'report' => $rep->id, 'version' => $ver->version_number]) }}" class="rounded bg-indigo-600 px-2.5 py-1 font-medium text-white hover:bg-indigo-500">
                          {{ __('Download PDF') }}
                        </a>
                      @endif
                      @if ($ver->json_path)
                        <a href="{{ route('journal.reports.json', ['slug' => $journal->slug, 'report' => $rep->id, 'version' => $ver->version_number]) }}" class="rounded border border-gray-200 px-2.5 py-1 text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800">
                          {{ __('Download JSON') }}
                        </a>
                      @endif
                    @elseif ($ver->error_message)
                      <span class="text-rose-600">{{ $ver->error_message }}</span>
                    @endif
                    <form method="POST" action="{{ route('journal.reports.versions.destroy', ['slug' => $journal->slug, 'report' => $rep->id, 'version' => $ver->version_number]) }}" onsubmit="return confirm('{{ __('Delete this report version?') }}')">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="cursor-pointer rounded border border-rose-200 px-2 py-1 text-rose-600 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300 dark:hover:bg-rose-950/60" title="{{ __('Delete version') }}">
                        {{ __('Delete') }}
                      </button>
                    </form>
                  </div>
                </div>
              @endforeach
            </div>
          </div>
        @endforeach
      @endif
    </section>
  </div>
</x-app-layout>
