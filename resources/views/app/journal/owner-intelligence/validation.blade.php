<?php
/**
 * @var \App\Models\Journal $journal
 * @var array{
 *   overall: \App\Models\KnowledgeQualitySnapshot|null,
 *   domains: \Illuminate\Support\Collection<int, \App\Models\KnowledgeQualitySnapshot>,
 *   periods: \Illuminate\Support\Collection<int, \App\Models\KnowledgeQualitySnapshot>,
 *   issues: \Illuminate\Support\Collection<int, \App\Models\KnowledgeValidationIssue>,
 *   counts: array<string, int>
 * } $data
 * @var array{status: string, type: string, severity: string} $filters
 */
$overall = $data['overall'];
$counts = $data['counts'];
$issues = $data['issues'];
$severityBadge = [
    'critical' => 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950/60 dark:text-red-200 dark:border-red-800',
    'high' => 'bg-orange-100 text-orange-800 border-orange-200 dark:bg-orange-950/60 dark:text-orange-200 dark:border-orange-800',
    'medium' => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:border-amber-800',
    'low' => 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
];
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Knowledge Validation') }} — {{ $journal->name }}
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
        <div class="flex items-center gap-2">
          <a href="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="text-xs text-gray-500 hover:underline dark:text-gray-400">
            ← {{ __('Owner Intelligence') }}
          </a>
        </div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Knowledge Validation & Data Quality') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Review conflicting assertions, duplicate events, suspicious values, stale entries, and low-confidence inferences. Original evidence is never destroyed.') }}
        </p>
      </div>

      <form method="POST" action="{{ route('journal.owner-intelligence.validation.scan', ['slug' => $journal->slug]) }}">
        @csrf
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
          {{ __('Run Quality Scan') }}
        </button>
      </form>
    </div>

    <!-- Explainable Quality Scorecards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Completeness Score') }}</div>
        <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-gray-100">
          {{ $overall !== null ? number_format($overall->completeness_score, 1) . '%' : '—' }}
        </div>
        <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ __('Data presence only (not factual correctness).') }}</p>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Validation Score') }}</div>
        <div class="mt-1 text-2xl font-bold text-emerald-700 dark:text-emerald-400">
          {{ $overall !== null ? number_format($overall->validation_score, 1) . '%' : '—' }}
        </div>
        <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ __('Share of verified or directly observed assertions.') }}</p>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Consistency Score') }}</div>
        <div class="mt-1 text-2xl font-bold text-indigo-700 dark:text-indigo-400">
          {{ $overall !== null ? number_format($overall->consistency_score, 1) . '%' : '—' }}
        </div>
        <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ __('Penalty for unresolved conflicts & impossible values.') }}</p>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Open Issues') }}</div>
        <div class="mt-1 text-2xl font-bold text-amber-700 dark:text-amber-400">
          {{ $counts['open'] ?? 0 }}
        </div>
        <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
          {{ __('Resolved') }}: {{ $counts['resolved'] ?? 0 }} · {{ __('Rejected') }}: {{ $counts['rejected'] ?? 0 }} · {{ __('Deferred') }}: {{ $counts['deferred'] ?? 0 }}
        </p>
      </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('journal.owner-intelligence.validation', ['slug' => $journal->slug]) }}" class="flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
      <select name="status" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
        @foreach (['open' => __('Open'), 'confirmed' => __('Confirmed'), 'resolved' => __('Resolved'), 'rejected' => __('Rejected'), 'deferred' => __('Deferred'), 'all' => __('All')] as $val => $label)
          <option value="{{ $val }}" @selected($filters['status'] === $val)>{{ $label }}</option>
        @endforeach
      </select>
      <select name="type" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
        <option value="all" @selected($filters['type'] === 'all')>{{ __('All issue types') }}</option>
        @foreach (\App\Models\KnowledgeValidationIssue::ISSUE_TYPES as $t)
          <option value="{{ $t }}" @selected($filters['type'] === $t)>{{ $t }}</option>
        @endforeach
      </select>
      <select name="severity" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
        <option value="all" @selected($filters['severity'] === 'all')>{{ __('All severities') }}</option>
        @foreach (\App\Models\KnowledgeValidationIssue::SEVERITIES as $sev)
          <option value="{{ $sev }}" @selected($filters['severity'] === $sev)>{{ $sev }}</option>
        @endforeach
      </select>
      <button type="submit" class="cursor-pointer rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white dark:bg-gray-100 dark:text-gray-900">
        {{ __('Filter') }}
      </button>
    </form>

    <!-- Domain Breakdown -->
    @if ($data['domains']->isNotEmpty())
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($data['domains'] as $ds)
          <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 text-xs dark:border-gray-800 dark:bg-gray-900/60">
            <div class="flex items-center justify-between font-semibold text-gray-900 dark:text-gray-100">
              <span>{{ $ds->scope_key }}</span>
              <span>{{ number_format($ds->overall_quality_score, 0) }}%</span>
            </div>
            <div class="mt-1.5 space-y-0.5 text-[11px] text-gray-600 dark:text-gray-400">
              <div>{{ __('Completeness') }}: {{ number_format($ds->completeness_score, 0) }}%</div>
              <div>{{ __('Validation') }}: {{ number_format($ds->validation_score, 0) }}%</div>
              <div>{{ __('Consistency') }}: {{ number_format($ds->consistency_score, 0) }}%</div>
            </div>
          </div>
        @endforeach
      </div>
    @endif

    <!-- Issues Queue -->
    <div class="space-y-3">
      @forelse ($issues as $issue)
        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase {{ $severityBadge[$issue->severity] ?? $severityBadge['low'] }}">
                  {{ $issue->severity }}
                </span>
                <code class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $issue->issue_type }}</code>
                <span class="text-[11px] text-gray-500 dark:text-gray-400">{{ $issue->status }}</span>
              </div>
              <h2 class="mt-1.5 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $issue->title }}</h2>
              <p class="mt-1 text-xs text-gray-700 dark:text-gray-300">{{ $issue->description }}</p>
              @if ($issue->proposed_resolution)
                <p class="mt-1 text-xs font-medium text-indigo-700 dark:text-indigo-300">
                  {{ __('Proposed resolution') }}: {{ $issue->proposed_resolution }}
                </p>
              @endif
            </div>
          </div>

          @if ($issue->issue_type === 'conflicting_assertions' && is_array($issue->evidence_snapshot))
            @php
              $snapA = $issue->evidence_snapshot['assertion_a'] ?? null;
              $snapB = $issue->evidence_snapshot['assertion_b'] ?? null;
            @endphp
            @if (is_array($snapA) && is_array($snapB))
              <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/60">
                  <div class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Assertion') }} #{{ $issue->subject_id }}</div>
                  <div class="mt-1 text-gray-700 dark:text-gray-300">{{ $snapA['value_text'] ?? json_encode($snapA['value_json'] ?? null) }}</div>
                  <div class="mt-1 text-[10px] text-gray-500 dark:text-gray-400">{{ $snapA['inference_level'] ?? '' }} · {{ $snapA['verification_status'] ?? '' }} · conf {{ $snapA['confidence'] ?? '—' }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/60">
                  <div class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Assertion') }} #{{ $issue->related_subject_id }}</div>
                  <div class="mt-1 text-gray-700 dark:text-gray-300">{{ $snapB['value_text'] ?? json_encode($snapB['value_json'] ?? null) }}</div>
                  <div class="mt-1 text-[10px] text-gray-500 dark:text-gray-400">{{ $snapB['inference_level'] ?? '' }} · {{ $snapB['verification_status'] ?? '' }} · conf {{ $snapB['confidence'] ?? '—' }}</div>
                </div>
              </div>
            @endif
          @endif

          @if (in_array($issue->status, ['open', 'deferred'], true))
            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3 dark:border-gray-800">
              @if ($issue->issue_type === 'conflicting_assertions' && $issue->subject_id && $issue->related_subject_id)
                <form method="POST" action="{{ route('journal.owner-intelligence.validation.resolve', ['slug' => $journal->slug, 'issue' => $issue->id]) }}">
                  @csrf
                  <input type="hidden" name="action" value="resolve" />
                  <input type="hidden" name="winning_assertion_id" value="{{ $issue->subject_id }}" />
                  <button type="submit" class="cursor-pointer rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-500">
                    {{ __('Keep #:id', ['id' => $issue->subject_id]) }}
                  </button>
                </form>
                <form method="POST" action="{{ route('journal.owner-intelligence.validation.resolve', ['slug' => $journal->slug, 'issue' => $issue->id]) }}">
                  @csrf
                  <input type="hidden" name="action" value="resolve" />
                  <input type="hidden" name="winning_assertion_id" value="{{ $issue->related_subject_id }}" />
                  <button type="submit" class="cursor-pointer rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-500">
                    {{ __('Keep #:id', ['id' => $issue->related_subject_id]) }}
                  </button>
                </form>
              @else
                <form method="POST" action="{{ route('journal.owner-intelligence.validation.resolve', ['slug' => $journal->slug, 'issue' => $issue->id]) }}">
                  @csrf
                  <input type="hidden" name="action" value="confirm" />
                  <button type="submit" class="cursor-pointer rounded-md bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-500">
                    {{ __('Confirm') }}
                  </button>
                </form>
                <form method="POST" action="{{ route('journal.owner-intelligence.validation.resolve', ['slug' => $journal->slug, 'issue' => $issue->id]) }}">
                  @csrf
                  <input type="hidden" name="action" value="resolve" />
                  <button type="submit" class="cursor-pointer rounded-md bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500">
                    {{ __('Resolve') }}
                  </button>
                </form>
              @endif
              <form method="POST" action="{{ route('journal.owner-intelligence.validation.resolve', ['slug' => $journal->slug, 'issue' => $issue->id]) }}">
                @csrf
                <input type="hidden" name="action" value="reject" />
                <button type="submit" class="cursor-pointer rounded-md border border-red-300 bg-white px-2.5 py-1 text-[11px] font-medium text-red-700 hover:bg-red-50 dark:border-red-800 dark:bg-gray-900 dark:text-red-300">
                  {{ __('Reject') }}
                </button>
              </form>
              <form method="POST" action="{{ route('journal.owner-intelligence.validation.resolve', ['slug' => $journal->slug, 'issue' => $issue->id]) }}">
                @csrf
                <input type="hidden" name="action" value="defer" />
                <button type="submit" class="cursor-pointer rounded-md border border-gray-300 bg-white px-2.5 py-1 text-[11px] font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                  {{ __('Defer') }}
                </button>
              </form>
            </div>
          @elseif ($issue->resolution_note)
            <div class="mt-2 text-[11px] text-gray-500 dark:text-gray-400">
              {{ __('Resolution note') }}: {{ $issue->resolution_note }}
            </div>
          @endif
        </article>
      @empty
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
          {{ __('No validation issues found for the current filters. Run a quality scan to check assertions, events, and entries.') }}
        </div>
      @endforelse
    </div>
  </div>
</x-app-layout>
