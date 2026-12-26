<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $comparison
 * @var array<string, mixed> $beliefs
 * @var \Illuminate\Support\Collection<int, \App\Models\OwnerIntelligenceSnapshot> $snapshots
 * @var array{from_a: string, to_a: string, from_b: string, to_b: string, as_of: string|null} $inputs
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Personal Evolution') }} — {{ $journal->name }}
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
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Personal Evolution & Belief Tracking') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Track how your habits, priorities, values, social ties, and lifestyle evolve across periods — distinguishing genuine life shifts from tracking gaps.') }}
        </p>
      </div>

      <form method="POST" action="{{ route('journal.owner-intelligence.evolution.snapshot', ['slug' => $journal->slug]) }}">
        @csrf
        <input type="hidden" name="from" value="{{ $inputs['from_b'] }}" />
        <input type="hidden" name="to" value="{{ $inputs['to_b'] }}" />
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
          {{ __('Capture Evolution Snapshot') }}
        </button>
      </form>
    </div>

    <!-- Period Comparison Controls -->
    <form method="GET" action="{{ route('journal.owner-intelligence.evolution', ['slug' => $journal->slug]) }}" class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 sm:grid-cols-5 dark:border-gray-800 dark:bg-gray-900">
      <div>
        <label class="mb-1 block text-[10px] font-semibold text-gray-500 uppercase">{{ __('Period A From') }}</label>
        <input type="date" name="from_a" value="{{ $inputs['from_a'] }}" class="w-full rounded-lg border border-gray-300 px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
      </div>
      <div>
        <label class="mb-1 block text-[10px] font-semibold text-gray-500 uppercase">{{ __('Period A To') }}</label>
        <input type="date" name="to_a" value="{{ $inputs['to_a'] }}" class="w-full rounded-lg border border-gray-300 px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
      </div>
      <div>
        <label class="mb-1 block text-[10px] font-semibold text-gray-500 uppercase">{{ __('Period B From') }}</label>
        <input type="date" name="from_b" value="{{ $inputs['from_b'] }}" class="w-full rounded-lg border border-gray-300 px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
      </div>
      <div>
        <label class="mb-1 block text-[10px] font-semibold text-gray-500 uppercase">{{ __('Period B To') }}</label>
        <input type="date" name="to_b" value="{{ $inputs['to_b'] }}" class="w-full rounded-lg border border-gray-300 px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
      </div>
      <div class="flex items-end">
        <button type="submit" class="w-full cursor-pointer rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white dark:bg-gray-100 dark:text-gray-900">
          {{ __('Compare Periods') }}
        </button>
      </div>
    </form>

    @if (! empty($comparison['tracking_methodology_warning']))
      <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
        <strong>{{ __('Tracking methodology warning') }}:</strong> {{ $comparison['tracking_methodology_explanation'] }}
      </div>
    @endif

    <!-- Numeric Comparison Table -->
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
      <table class="w-full text-left text-xs">
        <thead class="border-b border-gray-200 bg-gray-50 text-gray-500 dark:border-gray-800 dark:bg-gray-800/70 dark:text-gray-400">
          <tr>
            <th class="px-4 py-2.5">{{ __('Dimension') }}</th>
            <th class="px-4 py-2.5">{{ __('Metric') }}</th>
            <th class="px-4 py-2.5">{{ __('Period A') }}</th>
            <th class="px-4 py-2.5">{{ __('Period B') }}</th>
            <th class="px-4 py-2.5">{{ __('Delta') }}</th>
            <th class="px-4 py-2.5">{{ __('Confidence') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
          @foreach ($comparison['changes'] ?? [] as $chg)
            <tr>
              <td class="px-4 py-2 text-gray-500 dark:text-gray-400">{{ str_replace('_', ' ', $chg['dimension']) }}</td>
              <td class="px-4 py-2 font-medium text-gray-900 dark:text-gray-100">{{ str_replace('_', ' ', $chg['metric']) }}</td>
              <td class="px-4 py-2">{{ $chg['value_a'] !== null ? $chg['value_a'] . $chg['unit'] : '—' }}</td>
              <td class="px-4 py-2">{{ $chg['value_b'] !== null ? $chg['value_b'] . $chg['unit'] : '—' }}</td>
              <td class="px-4 py-2 font-semibold {{ ($chg['delta'] ?? 0) > 0 ? 'text-emerald-700 dark:text-emerald-400' : (($chg['delta'] ?? 0) < 0 ? 'text-rose-700 dark:text-rose-400' : 'text-gray-500') }}">
                {{ $chg['delta'] !== null ? (($chg['delta'] > 0 ? '+' : '') . $chg['delta'] . $chg['unit']) : '—' }}
              </td>
              <td class="px-4 py-2 text-gray-600 dark:text-gray-400">{{ number_format($chg['confidence'] * 100, 0) }}%</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    <!-- Personal Values & Belief Evolution -->
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
      <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Personal Values, Principles & Beliefs') }}</h2>
          <form method="GET" action="{{ route('journal.owner-intelligence.evolution', ['slug' => $journal->slug]) }}" class="flex items-center gap-1.5">
            <input type="hidden" name="from_a" value="{{ $inputs['from_a'] }}" />
            <input type="hidden" name="to_a" value="{{ $inputs['to_a'] }}" />
            <input type="hidden" name="from_b" value="{{ $inputs['from_b'] }}" />
            <input type="hidden" name="to_b" value="{{ $inputs['to_b'] }}" />
            <input type="date" name="as_of" value="{{ $inputs['as_of'] ?? '' }}" class="rounded border border-gray-300 px-2 py-0.5 text-[11px] dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            <button type="submit" class="cursor-pointer rounded bg-gray-800 px-2 py-0.5 text-[11px] text-white dark:bg-gray-200 dark:text-gray-900">{{ __('As of') }}</button>
          </form>
        </div>

        <div class="space-y-2.5">
          @forelse ($beliefs['active_or_as_of'] ?? [] as $item)
            <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/60">
              <div class="flex items-center justify-between gap-2">
                <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $item->title }}</span>
                <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-medium text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">{{ $item->category }} · {{ $item->classification }}</span>
              </div>
              <p class="mt-1 text-gray-700 dark:text-gray-300">{{ $item->summary }}</p>
              <div class="mt-1 text-[10px] text-gray-500">v{{ $item->version }} · {{ $item->valid_from?->toDateString() ?? '—' }}</div>
            </div>
          @empty
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('No declared values or beliefs recorded yet.') }}</p>
          @endforelse
        </div>
      </section>

      <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
        <h2 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Declare Value, Principle, Belief or Priority') }}</h2>
        <form method="POST" action="{{ route('journal.owner-intelligence.evolution.beliefs.store', ['slug' => $journal->slug]) }}" class="space-y-3 text-xs">
          @csrf
          <div>
            <label class="mb-1 block font-medium text-gray-700 dark:text-gray-300">{{ __('Category') }}</label>
            <select name="category" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
              @foreach (\App\Services\OwnerIntelligence\PersonalEvolutionService::KNOWLEDGE_CATEGORIES as $cat)
                <option value="{{ $cat }}">{{ str_replace('_', ' ', $cat) }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="mb-1 block font-medium text-gray-700 dark:text-gray-300">{{ __('Title') }}</label>
            <input type="text" name="title" required maxlength="200" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
          </div>
          <div>
            <label class="mb-1 block font-medium text-gray-700 dark:text-gray-300">{{ __('Statement') }}</label>
            <textarea name="statement" required rows="3" maxlength="2000" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100"></textarea>
          </div>
          <div>
            <label class="mb-1 block font-medium text-gray-700 dark:text-gray-300">{{ __('Valid from') }}</label>
            <input type="date" name="valid_from" value="{{ now()->toDateString() }}" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
          </div>
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 font-semibold text-white hover:bg-indigo-500">
            {{ __('Save Declaration') }}
          </button>
        </form>
      </section>
    </div>

    <!-- Snapshots History -->
    @if ($snapshots->isNotEmpty())
      <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
        <h2 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Evolution Snapshots (also integrated on Timeline)') }}</h2>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
          @foreach ($snapshots as $snap)
            <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/60">
              <div class="font-semibold text-gray-900 dark:text-gray-100">v{{ $snap->version }} — {{ $snap->period_label }}</div>
              <div class="mt-1 text-[11px] text-gray-500">{{ __('Coverage') }}: {{ number_format((float) $snap->overall_coverage_pct, 1) }}%</div>
            </div>
          @endforeach
        </div>
      </section>
    @endif
  </div>
</x-app-layout>
