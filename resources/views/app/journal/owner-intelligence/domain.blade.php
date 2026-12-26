<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $detail
 * @var array<int, array<string, mixed>> $allDomains
 */
$domainKey = $detail['domain_key'];
$def = $detail['definition'];
$record = $detail['record'];
$items = $detail['items'];
$patterns = $detail['patterns'];

$badgeClass = [
    'observed' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    'declared' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200',
    'inferred' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    'calculated' => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    'validated' => 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-200',
    'unknown' => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
];
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __($def['label']) }} — {{ __('Owner Intelligence') }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Breadcrumb & Header -->
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="space-y-1">
        <a href="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
          ← {{ __('Back to Owner Intelligence') }}
        </a>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __($def['label']) }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">{{ __($def['short_description']) }}</p>
      </div>
      <div class="flex items-center gap-2">
        <a href="{{ $detail['analytics_url'] }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
          {{ __('Open in Analytics →') }}
        </a>
      </div>
    </div>

    <!-- Domain switcher pills -->
    <div class="flex flex-wrap gap-1.5">
      @foreach ($allDomains as $d)
        <a href="{{ $d['url'] }}" class="rounded-md px-2.5 py-1 text-[11px] font-medium transition {{ $d['domain_key'] === $domainKey ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700' }}">
          {{ __($d['label']) }}
        </a>
      @endforeach
    </div>

    <!-- Disclaimer Banner -->
    @if (!empty($def['disclaimer']))
      <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
        <strong>{{ __('Methodology Note') }}:</strong> {{ __($def['disclaimer']) }}
      </div>
    @endif

    <!-- Coverage Summary -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium text-gray-500">{{ __('Data Coverage') }}</p>
        <p class="mt-1 text-lg font-semibold text-indigo-600 dark:text-indigo-400">{{ number_format((float) ($record?->data_coverage_pct ?? 0), 1) }}%</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium text-gray-500">{{ __('Observed / Declared') }}</p>
        <p class="mt-1 text-lg font-semibold text-emerald-600 dark:text-emerald-400">{{ (int) ($record?->observed_count ?? 0) + (int) ($record?->declared_count ?? 0) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium text-gray-500">{{ __('Calculated') }}</p>
        <p class="mt-1 text-lg font-semibold text-sky-600 dark:text-sky-400">{{ (int) ($record?->calculated_count ?? 0) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium text-gray-500">{{ __('Inferred') }}</p>
        <p class="mt-1 text-lg font-semibold text-amber-600 dark:text-amber-400">{{ (int) ($record?->inferred_count ?? 0) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium text-gray-500">{{ __('Validated') }}</p>
        <p class="mt-1 text-lg font-semibold text-teal-600 dark:text-teal-400">{{ (int) ($record?->validated_count ?? 0) }}</p>
      </div>
    </div>

    <!-- Identity self-declaration form -->
    @if ($domainKey === 'identity')
      <section class="rounded-xl border border-indigo-200 bg-indigo-50/40 p-4 dark:border-indigo-900 dark:bg-indigo-950/20">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Self-Declared Identity Attribute') }}</h2>
        <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('Declarations are stored with provenance = DECLARED and preserved across automated re-runs.') }}</p>
        <form method="POST" action="{{ route('journal.owner-intelligence.identity.store', ['slug' => $journal->slug]) }}" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-4">
          @csrf
          <div>
            <label class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">{{ __('Category') }}</label>
            <select name="category" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
              <option value="value">{{ __('Personal Value') }}</option>
              <option value="principle">{{ __('Principle / Belief') }}</option>
              <option value="profession">{{ __('Profession') }}</option>
              <option value="interest">{{ __('Interest / Hobby') }}</option>
              <option value="aspiration">{{ __('Aspiration') }}</option>
              <option value="self_perception">{{ __('Self-Perception') }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">{{ __('Title') }}</label>
            <input type="text" name="title" required placeholder="{{ __('e.g. Core value: Autonomy') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
          <div>
            <label class="mb-1 block text-[11px] font-medium text-gray-700 dark:text-gray-300">{{ __('Declaration') }}</label>
            <input type="text" name="value_text" required placeholder="{{ __('State clearly in your own words...') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
          <div class="flex items-end">
            <button type="submit" class="w-full cursor-pointer rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Save Declaration') }}</button>
          </div>
        </form>
      </section>
    @endif

    <!-- Items with provenance, evidence, version history, and owner validation controls -->
    <section class="space-y-3">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Knowledge Items') }} ({{ $items->count() }})</h2>
      @forelse ($items as $item)
        <article x-data="{ showEvidence: false, showCorrect: false, showHistory: false }" class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900 {{ $item->is_hidden ? 'opacity-60' : '' }}">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-1.5">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $item->title }}</h3>
                <span class="rounded-full px-2 py-0.5 font-mono text-[10px] font-semibold uppercase {{ $badgeClass[$item->classification] ?? $badgeClass['unknown'] }}">
                  {{ __($item->classification) }}
                </span>
                <span class="rounded-full border border-gray-200 px-2 py-0.5 font-mono text-[10px] text-gray-600 dark:border-gray-700 dark:text-gray-300">
                  {{ __($item->verification_status) }} · v{{ $item->version }}
                </span>
                @if ($item->is_hidden)
                  <span class="rounded bg-gray-200 px-1.5 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ __('hidden') }}</span>
                @endif
              </div>
              <p class="text-xs text-gray-600 dark:text-gray-300">{{ $item->summary }}</p>
              <p class="text-[10px] text-gray-400">
                n={{ $item->sample_size }}
                @if ($item->confidence !== null) · conf={{ number_format((float) $item->confidence, 2) }} @endif
                · {{ __('status') }}={{ __($item->missing_state) }}
                @if ($item->last_observed_at) · {{ __('last') }}={{ $item->last_observed_at->toDateString() }} @endif
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-1">
              @if ($item->evidence->isNotEmpty())
                <button type="button" @click="showEvidence = !showEvidence" class="cursor-pointer rounded border border-gray-200 px-2 py-1 text-[10px] font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                  {{ __('Evidence') }} ({{ $item->evidence->count() }})
                </button>
              @endif
              @if ($item->previousVersions->isNotEmpty())
                <button type="button" @click="showHistory = !showHistory" class="cursor-pointer rounded border border-gray-200 px-2 py-1 text-[10px] font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                  {{ __('Version History') }} ({{ $item->previousVersions->count() }})
                </button>
              @endif
            </div>
          </div>

          <!-- Inline Validation Controls -->
          <div class="mt-3 flex flex-wrap items-center gap-1.5 border-t border-gray-100 pt-2.5 dark:border-gray-800">
            @foreach (['confirm' => __('Confirm'), 'reject' => __('Reject'), 'mark_outdated' => __('Mark Outdated'), 'request_evidence' => __('Request Evidence'), 'hide' => __('Hide')] as $act => $lbl)
              <form method="POST" action="{{ route('journal.owner-intelligence.items.feedback', ['slug' => $journal->slug, 'item' => $item->id]) }}">
                @csrf
                <input type="hidden" name="action" value="{{ $act }}" />
                <button type="submit" class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2 py-0.5 text-[10px] font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                  {{ $lbl }}
                </button>
              </form>
            @endforeach
            <button type="button" @click="showCorrect = !showCorrect" class="cursor-pointer rounded border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[10px] font-medium text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
              {{ __('Correct') }}
            </button>
            <form method="POST" action="{{ route('journal.owner-intelligence.items.destroy', ['slug' => $journal->slug, 'item' => $item->id]) }}" onsubmit="return confirm('{{ __('Delete this intelligence item and its evidence?') }}');">
              @csrf
              @method('DELETE')
              <button type="submit" class="cursor-pointer rounded border border-rose-200 bg-rose-50 px-2 py-0.5 text-[10px] font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300">
                {{ __('Delete') }}
              </button>
            </form>
          </div>

          <!-- Correct Form -->
          <div x-cloak x-show="showCorrect" class="mt-3 rounded-lg bg-indigo-50/50 p-3 dark:bg-indigo-950/20">
            <form method="POST" action="{{ route('journal.owner-intelligence.items.feedback', ['slug' => $journal->slug, 'item' => $item->id]) }}" class="space-y-2">
              @csrf
              <input type="hidden" name="action" value="correct" />
              <input type="text" name="corrected_title" value="{{ $item->title }}" class="w-full rounded border border-gray-200 bg-white px-2.5 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
              <textarea name="corrected_summary" rows="2" class="w-full rounded border border-gray-200 bg-white px-2.5 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ $item->summary }}</textarea>
              <input type="text" name="note" placeholder="{{ __('Optional reason for correction...') }}" class="w-full rounded border border-gray-200 bg-white px-2.5 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
              <button type="submit" class="cursor-pointer rounded bg-indigo-600 px-3 py-1 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Save Correction (creates new version)') }}</button>
            </form>
          </div>

          <!-- Supporting Evidence -->
          <div x-cloak x-show="showEvidence" class="mt-3 space-y-1.5 rounded-lg bg-gray-50 p-3 dark:bg-gray-950/60">
            @foreach ($item->evidence as $ev)
              <div class="text-[11px] text-gray-700 dark:text-gray-300">
                <span class="font-mono text-[10px] uppercase text-gray-500">[{{ __($ev->stance) }} · {{ __(str_replace('_', ' ', $ev->reference_type)) }}@if ($ev->reference_date) · {{ $ev->reference_date->toDateString() }}@endif]</span>
                {{ $ev->source_label }} @if ($ev->excerpt)— “{{ $ev->excerpt }}”@endif
              </div>
            @endforeach
          </div>

          <!-- Version History -->
          <div x-cloak x-show="showHistory" class="mt-3 space-y-1.5 rounded-lg bg-gray-50 p-3 dark:bg-gray-950/60">
            @foreach ($item->previousVersions as $pv)
              <div class="text-[11px] text-gray-600 dark:text-gray-400">
                <span class="font-mono text-[10px]">v{{ $pv->version }} ({{ __($pv->classification) }}):</span> {{ $pv->summary }}
              </div>
            @endforeach
          </div>
        </article>
      @empty
        <p class="rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900">
          {{ __('No intelligence items generated for this domain yet. Run an analysis from the Owner Intelligence overview.') }}
        </p>
      @endforelse
    </section>

    <!-- Related Patterns -->
    @if ($patterns->isNotEmpty())
      <section class="space-y-2.5">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Related Cross-Domain Patterns') }}</h2>
        @foreach ($patterns as $p)
          <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ $p->title }}</span>
              <span class="rounded bg-gray-100 px-2 py-0.5 font-mono text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ __(str_replace('_', ' ', $p->pattern_type)) }}</span>
            </div>
            <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ $p->description }}</p>
          </div>
        @endforeach
      </section>
    @endif
  </div>
</x-app-layout>
