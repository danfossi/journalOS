<?php
/**
 * @var \App\Models\Journal $journal
 * @var string $dbPath
 * @var int $dbSizeBytes
 * @var array<string, array{files: int, bytes: int}> $storageBreakdown
 * @var int $totalStorageBytes
 * @var array<string, int> $tableCounts
 * @var array<string, mixed> $cohesion
 * @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $attachments
 * @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $rawEvidences
 * @var array{att_filter: string, att_q: string, ev_type: string, ev_q: string} $filters
 */
$formatBytes = static function (int $bytes): string {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    }
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }

    return $bytes . ' B';
};
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Statistics & Storage') }} — {{ $journal->name }}
  </x-slot>

  <x-breadcrumb :items="[
    ['label' => __('Dashboard'), 'route' => route('journal.index')],
    ['label' => $journal->name, 'route' => route('journal.show', ['slug' => $journal->slug])],
    ['label' => __('Settings'), 'route' => route('journal.settings.modules.index', ['slug' => $journal->slug])],
    ['label' => __('Statistics & Storage')]
  ]" />

  <div class="grid grow bg-gray-50 sm:grid-cols-[220px_1fr] dark:bg-gray-950">
    @include('app.journal.settings.partials.sidebar', ['journal' => $journal])

    <section class="p-4 sm:p-8">
      <div class="mx-auto max-w-5xl space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('Database Overview, Storage Breakdown & Evidence Explorer') }}</h1>
          <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __('Inspect SQLite size, table row counts, disk storage breakdown, AI/ML/MCP readiness, and browse/download every attachment and raw verbatim evidence record.') }}
          </p>

          <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 dark:border-gray-700 dark:bg-gray-950/60">
              <p class="text-[11px] font-medium text-gray-500">{{ __('SQLite Database Size') }}</p>
              <p class="mt-1 text-xl font-semibold text-indigo-600 dark:text-indigo-400">{{ $formatBytes($dbSizeBytes) }}</p>
              <p class="font-mono text-[10px] text-gray-400">{{ $dbPath }}</p>
            </div>
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 dark:border-gray-700 dark:bg-gray-950/60">
              <p class="text-[11px] font-medium text-gray-500">{{ __('Private Storage Size') }}</p>
              <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ $formatBytes($totalStorageBytes) }}</p>
              <p class="text-[10px] text-gray-400">{{ array_sum(array_column($storageBreakdown, 'files')) }} {{ __('files') }}</p>
            </div>
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 dark:border-gray-700 dark:bg-gray-950/60">
              <p class="text-[11px] font-medium text-gray-500">{{ __('Attachments Stored') }}</p>
              <p class="mt-1 text-xl font-semibold text-emerald-600 dark:text-emerald-400">{{ number_format($tableCounts['journal_attachments'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 dark:border-gray-700 dark:bg-gray-950/60">
              <p class="text-[11px] font-medium text-gray-500">{{ __('Raw Evidence Records') }}</p>
              <p class="mt-1 text-xl font-semibold text-amber-600 dark:text-amber-400">{{ number_format($tableCounts['raw_evidence'] ?? 0, 0, ',', '.') }}</p>
            </div>
          </div>
        </div>

        <!-- Storage Breakdown & System Cohesion -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Storage Directory Breakdown') }}</h2>
            <table class="mt-3 w-full text-left text-xs">
              <thead class="border-b border-gray-100 text-[10px] uppercase text-gray-500 dark:border-gray-800">
                <tr>
                  <th class="py-1.5">{{ __('Directory') }}</th>
                  <th class="py-1.5 text-right">{{ __('Files') }}</th>
                  <th class="py-1.5 text-right">{{ __('Size') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($storageBreakdown as $dirKey => $info)
                  <tr>
                    <td class="py-2 font-mono text-gray-800 dark:text-gray-200">{{ $dirKey }}</td>
                    <td class="py-2 text-right font-mono text-gray-600 dark:text-gray-400">{{ $info['files'] }}</td>
                    <td class="py-2 text-right font-mono font-semibold text-gray-900 dark:text-gray-100">{{ $formatBytes($info['bytes']) }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

          <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('System Cohesion Summary') }}</h2>
            <ul class="mt-3 space-y-2 text-xs">
              <li class="flex items-center justify-between">
                <span class="text-gray-600 dark:text-gray-400">{{ __('LLM API & MCP Server') }}</span>
                <span class="rounded px-2 py-0.5 font-mono text-[10px] font-semibold {{ $cohesion['llm_access_enabled'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400' }}">
                  {{ $cohesion['llm_access_enabled'] ? ($cohesion['llm_can_write'] ? 'R/W' : 'RO') : __('Disabled') }}
                </span>
              </li>
              <li class="flex items-center justify-between">
                <span class="text-gray-600 dark:text-gray-400">{{ __('ML Engine') }}</span>
                <span class="font-mono font-semibold text-gray-900 dark:text-gray-100">
                  {{ $cohesion['ml_models_active'] }} / {{ $cohesion['ml_models_total'] }} {{ __('active') }} · {{ $cohesion['ml_predictions_total'] }} {{ __('Predictions') }}
                </span>
              </li>
              <li class="flex items-center justify-between">
                <span class="text-gray-600 dark:text-gray-400">{{ __('Android Mobile Agent') }}</span>
                <span class="font-mono font-semibold text-gray-900 dark:text-gray-100">{{ $cohesion['mobile_devices_active'] }} {{ __('active') }}</span>
              </li>
              <li class="flex items-center justify-between">
                <span class="text-gray-600 dark:text-gray-400">{{ __('Integrations') }}</span>
                <span class="font-mono font-semibold text-gray-900 dark:text-gray-100">{{ $cohesion['connectors_count'] }}</span>
              </li>
            </ul>
            <div class="mt-4 flex flex-wrap gap-2 border-t border-gray-100 pt-3 text-[11px] dark:border-gray-800">
              <a href="{{ route('journal.settings.llm.index', ['slug' => $journal->slug]) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('LLM access') }} →</a>
              <a href="{{ route('journal.owner-intelligence.ml', ['slug' => $journal->slug]) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('ML Engine') }} →</a>
              <a href="{{ route('journal.owner-intelligence.recommendations', ['slug' => $journal->slug]) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Recommendations Hub') }} →</a>
              <a href="{{ route('journal.settings.backups.index', ['slug' => $journal->slug]) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Backups & Export') }} →</a>
            </div>
          </div>
        </div>

        <!-- Table Row Counts -->
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Table Row Counts') }}</h2>
          <div class="mt-3 grid grid-cols-2 gap-2 text-xs sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($tableCounts as $tbl => $cnt)
              <div class="flex items-center justify-between rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-950/60">
                <span class="truncate font-mono text-[11px] text-gray-600 dark:text-gray-400">{{ $tbl }}</span>
                <span class="ml-2 font-mono font-semibold text-gray-900 dark:text-gray-100">{{ number_format($cnt, 0, ',', '.') }}</span>
              </div>
            @endforeach
          </div>
        </div>

        <!-- Attachments Explorer -->
        <div id="attachments-explorer" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Attachments Explorer') }} ({{ $attachments->total() }})</h2>
            <form method="GET" action="{{ route('journal.settings.stats.index', ['slug' => $journal->slug]) }}#attachments-explorer" class="flex flex-wrap items-center gap-2 text-xs">
              <input type="text" name="att_q" value="{{ $filters['att_q'] }}" placeholder="{{ __('Search') }}..." class="rounded border border-gray-300 bg-white px-2.5 py-1 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
              <select name="att_filter" class="rounded border border-gray-300 bg-white px-2 py-1 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
                <option value="all" @selected($filters['att_filter'] === 'all')>{{ __('All files') }}</option>
                <option value="raw" @selected($filters['att_filter'] === 'raw')>{{ __('Raw sources only') }}</option>
                <option value="attachments" @selected($filters['att_filter'] === 'attachments')>{{ __('Attachments') }}</option>
              </select>
              <button type="submit" class="cursor-pointer rounded bg-gray-900 px-3 py-1 font-medium text-white dark:bg-gray-100 dark:text-gray-900">{{ __('Filter') }}</button>
            </form>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] border-collapse text-left text-xs">
              <thead class="border-b border-gray-200 text-[10px] uppercase text-gray-500 dark:border-gray-700">
                <tr>
                  <th class="py-2 pr-3">{{ __('File') }}</th>
                  <th class="py-2 pr-3">{{ __('Type') }}</th>
                  <th class="py-2 pr-3">{{ __('Size') }}</th>
                  <th class="py-2 pr-3">{{ __('Linked To') }}</th>
                  <th class="py-2 text-right">{{ __('Actions') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($attachments as $att)
                  <tr>
                    <td class="py-2 pr-3">
                      <p class="font-medium text-gray-900 dark:text-gray-100">{{ $att->original_filename }}</p>
                      <p class="font-mono text-[10px] text-gray-400">
                        @if ($att->is_raw_source)
                          <span class="mr-1 rounded bg-amber-100 px-1 py-0.5 text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('Raw Source') }}</span>
                        @endif
                        {{ $att->created_at?->format('Y-m-d H:i') }}
                      </p>
                    </td>
                    <td class="py-2 pr-3 font-mono text-[10px] text-gray-600 dark:text-gray-400">{{ $att->mime_type }}</td>
                    <td class="py-2 pr-3 font-mono text-gray-700 dark:text-gray-300">{{ $formatBytes((int) $att->size_bytes) }}</td>
                    <td class="py-2 pr-3 text-[11px]">
                      @if ($att->person)
                        <a href="{{ route('journal.people.show', ['slug' => $journal->slug, 'person' => $att->person->id]) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ $att->person->name }}</a>
                      @elseif ($att->entry)
                        <a href="{{ route('journal.entry.show', ['slug' => $journal->slug, 'year' => $att->entry->year, 'month' => $att->entry->month, 'day' => $att->entry->day]) }}" class="font-mono text-indigo-600 hover:underline dark:text-indigo-400">{{ sprintf('%04d-%02d-%02d', $att->entry->year, $att->entry->month, $att->entry->day) }}</a>
                      @elseif ($att->lifeEvent)
                        <span>{{ $att->lifeEvent->name }}</span>
                      @else
                        <span class="text-gray-400">{{ $att->source_reference ?: __('Unlinked') }}</span>
                      @endif
                    </td>
                    <td class="py-2 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <a href="{{ route('journal.attachments.show', ['slug' => $journal->slug, 'attachment' => $att->id]) }}" target="_blank" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ $att->isImage() ? __('Preview') : __('Download') }}</a>
                        <form method="POST" action="{{ route('journal.attachments.destroy', ['slug' => $journal->slug, 'attachment' => $att->id]) }}" onsubmit="return confirm('{{ __('Delete this file permanently?') }}');">
                          @csrf
                          @method('DELETE')
                          <button type="submit" class="cursor-pointer text-rose-600 hover:underline dark:text-rose-400">{{ __('Delete') }}</button>
                        </form>
                      </div>
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="5" class="py-6 text-center text-gray-500">{{ __('No attachments found matching your filter.') }}</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <div>{{ $attachments->links() }}</div>
        </div>

        <!-- Raw Evidence Explorer -->
        <div id="raw-evidence-explorer" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Raw Evidence Explorer') }} ({{ $rawEvidences->total() }})</h2>
            <form method="GET" action="{{ route('journal.settings.stats.index', ['slug' => $journal->slug]) }}#raw-evidence-explorer" class="flex flex-wrap items-center gap-2 text-xs">
              <input type="text" name="ev_q" value="{{ $filters['ev_q'] }}" placeholder="{{ __('Search') }}..." class="rounded border border-gray-300 bg-white px-2.5 py-1 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
              <select name="ev_type" class="rounded border border-gray-300 bg-white px-2 py-1 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
                <option value="all" @selected($filters['ev_type'] === 'all')>{{ __('All') }}</option>
                @foreach (\App\Models\RawEvidence::SOURCE_TYPES as $srcType)
                  <option value="{{ $srcType }}" @selected($filters['ev_type'] === $srcType)>{{ $srcType }}</option>
                @endforeach
              </select>
              <button type="submit" class="cursor-pointer rounded bg-gray-900 px-3 py-1 font-medium text-white dark:bg-gray-100 dark:text-gray-900">{{ __('Filter') }}</button>
            </form>
          </div>

          <div class="space-y-2">
            @forelse ($rawEvidences as $rev)
              <details class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 text-xs dark:border-gray-700 dark:bg-gray-950/60">
                <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2">
                  <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <span class="rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200">{{ $rev->source_type }}</span>
                    <span class="truncate font-semibold text-gray-900 dark:text-gray-100">{{ $rev->source_identifier }}</span>
                    @if ($rev->person)
                      <span class="rounded bg-cyan-100 px-1.5 py-0.5 text-[10px] text-cyan-800 dark:bg-cyan-950 dark:text-cyan-200">{{ $rev->person->name }}</span>
                    @endif
                  </div>
                  <div class="flex items-center gap-3 font-mono text-[10px] text-gray-500">
                    <span>{{ $rev->entry_date?->toDateString() }}</span>
                    <span>{{ $formatBytes(mb_strlen((string) $rev->raw_excerpt_or_transcript, '8bit')) }}</span>
                  </div>
                </summary>
                <div class="mt-2 space-y-2">
                  <pre class="max-h-72 overflow-auto whitespace-pre-wrap rounded bg-white p-3 font-mono text-[11px] leading-relaxed text-gray-800 dark:bg-gray-900 dark:text-gray-200">{{ $rev->raw_excerpt_or_transcript }}</pre>
                  <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <span class="font-mono text-gray-400">sha256: {{ mb_substr($rev->sha256, 0, 16) }}…</span>
                    <div class="flex items-center gap-3">
                      @if ($rev->journalEntry)
                        <a href="{{ route('journal.entry.show', ['slug' => $journal->slug, 'year' => $rev->journalEntry->year, 'month' => $rev->journalEntry->month, 'day' => $rev->journalEntry->day]) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Open Day') }} &rarr;</a>
                      @endif
                      @if ($rev->person)
                        <a href="{{ route('journal.people.show', ['slug' => $journal->slug, 'person' => $rev->person->id]) }}" class="font-medium text-cyan-600 hover:underline dark:text-cyan-400">{{ $rev->person->name }}</a>
                      @endif
                      <a href="{{ route('journal.settings.stats.evidence.download', ['slug' => $journal->slug, 'evidence' => $rev->id]) }}" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Export .txt') }}</a>
                    </div>
                  </div>
                </div>
              </details>
            @empty
              <p class="py-6 text-center text-xs text-gray-500">{{ __('No raw evidence records found matching your filter.') }}</p>
            @endforelse
          </div>
          <div>{{ $rawEvidences->links() }}</div>
        </div>
      </div>
    </section>
  </div>
</x-app-layout>
