<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $summary
 * @var array<int, string> $domains
 * @var array<int, string> $alignments
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Decision Intelligence') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div>
      <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Decision Intelligence & Retrospective Reviews') }}</h1>
      <p class="text-xs text-gray-500 dark:text-gray-400">
        {{ __('Record important decisions, alternatives, reasoning, and expected outcomes — with automatic 30/90/180-day reviews comparing expectations against actual life outcomes.') }}
      </p>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    @if ($summary['due_for_review_count'] > 0)
      <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-100">
        <strong>{{ __(':count decision(s) are due for retrospective outcome review!', ['count' => $summary['due_for_review_count']]) }}</strong>
      </div>
    @endif

    <!-- Log New Decision -->
    <form method="POST" action="{{ route('journal.decisions.store', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      @csrf
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Log Important Decision') }}</h2>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Title') }}</label>
          <input type="text" name="title" required placeholder="{{ __('e.g. Switch to 4-day hybrid engineering schedule') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Date Decided') }}</label>
          <input type="date" name="decided_at" value="{{ now()->toDateString() }}" required class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Domain') }}</label>
          <select name="domain" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach ($domains as $dom)
              <option value="{{ $dom }}">{{ __(ucfirst($dom)) }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Problem & Context') }}</label>
          <textarea name="problem" rows="2" placeholder="{{ __('What problem or crossroads triggered this decision?') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Available Alternatives (comma or line separated)') }}</label>
          <textarea name="alternatives_text" rows="2" placeholder="{{ __('Option A, Option B, Status quo') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Selected Option & Reasoning') }}</label>
          <textarea name="reasoning" rows="2" placeholder="{{ __('Why this option?') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Expected Outcomes') }}</label>
          <textarea name="expected_outcomes" rows="2" placeholder="{{ __('What do you expect in 30 / 90 / 180 days?') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Known Risks') }}</label>
          <textarea name="risks" rows="2" placeholder="{{ __('Downsides & mitigation') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <input type="text" name="related_people_text" placeholder="{{ __('Related people (comma separated)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <input type="text" name="related_project" placeholder="{{ __('Related project (optional)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>

      <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
        {{ __('Record Decision & Schedule 30/90/180d Reviews') }}
      </button>
    </form>

    <!-- Decision History -->
    <div class="space-y-4">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Decision Log (:count)', ['count' => $summary['total_decisions']]) }}</h2>

      @forelse ($summary['decisions'] as $dec)
        <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 text-xs shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <span class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $dec->title }}</span>
              <span class="ml-1.5 rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-200">{{ __(ucfirst($dec->domain)) }}</span>
              @if ($dec->outcome_alignment)
                <span class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-200">{{ __(ucfirst($dec->outcome_alignment)) }}</span>
              @endif
              <p class="mt-0.5 text-gray-500">
                {{ __('Decided:') }} {{ $dec->decided_at->format('Y-m-d') }}
                @if ($dec->next_review_date)
                  &middot; {{ __('Next review:') }} {{ $dec->next_review_date->format('Y-m-d') }}
                @endif
              </p>
            </div>

            <form method="POST" action="{{ route('journal.decisions.destroy', ['slug' => $journal->slug, 'decision' => $dec->id]) }}" onsubmit="return confirm('{{ __('Delete this decision?') }}')">
              @csrf
              @method('DELETE')
              <button type="submit" class="cursor-pointer rounded border border-rose-200 px-2.5 py-1 text-rose-600 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300">{{ __('Delete') }}</button>
            </form>
          </div>

          <div class="grid grid-cols-1 gap-2 text-gray-700 sm:grid-cols-2 dark:text-gray-300">
            @if ($dec->expected_outcomes)
              <p><strong>{{ __('Expected:') }}</strong> {{ $dec->expected_outcomes }}</p>
            @endif
            @if ($dec->actual_outcomes)
              <p><strong>{{ __('Actual Outcome:') }}</strong> {{ $dec->actual_outcomes }}</p>
            @endif
            @if ($dec->reasoning)
              <p><strong>{{ __('Reasoning:') }}</strong> {{ $dec->reasoning }}</p>
            @endif
            @if ($dec->lessons_learned)
              <p><strong>{{ __('Lessons Learned:') }}</strong> {{ $dec->lessons_learned }}</p>
            @endif
          </div>

          <!-- Retrospective Review Form -->
          <form method="POST" action="{{ route('journal.decisions.review', ['slug' => $journal->slug, 'decision' => $dec->id]) }}" class="grid grid-cols-1 gap-2 border-t border-gray-100 pt-3 sm:grid-cols-5 dark:border-gray-800">
            @csrf
            <input type="text" name="actual_outcome" required placeholder="{{ __('Actual outcome observed...') }}" class="rounded border border-gray-200 bg-white px-2 py-1 sm:col-span-2 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
            <input type="text" name="lessons_learned" placeholder="{{ __('Key lesson learned') }}" class="rounded border border-gray-200 bg-white px-2 py-1 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
            <select name="outcome_alignment" class="rounded border border-gray-200 bg-white px-2 py-1 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
              @foreach ($alignments as $al)
                <option value="{{ $al }}">{{ __(ucfirst($al)) }}</option>
              @endforeach
            </select>
            <button type="submit" class="cursor-pointer rounded bg-gray-900 px-3 py-1 font-medium text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">{{ __('Log Review') }}</button>
          </form>
        </div>
      @empty
        <p class="text-xs text-gray-500">{{ __('No decisions logged yet.') }}</p>
      @endforelse
    </div>
  </div>
</x-app-layout>
