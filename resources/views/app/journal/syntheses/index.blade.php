<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Support\Collection<int, \App\Models\JournalDaySynthesis> $pendingReviews
 * @var \Illuminate\Support\Collection<int, \App\Models\JournalDaySynthesis> $recentHistory
 * @var array<int, array{date: string, unsynthesized_count: int, collectors: array<int, string>}> $pendingRawDates
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('AI Daily Synthesis & Review Inbox') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <!-- Top Header & Controls -->
    <div class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="max-w-2xl">
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">
          {{ __('AI Daily Synthesis & Review Inbox') }}
        </h1>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
          {{ __('Transform raw smartphone signals into structured 1st-person diary narratives, deduced modules, fused life events, decisions, and media without overwriting your manual notes.') }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('journal.syntheses.mode', ['slug' => $journal->slug]) }}" class="flex items-center gap-1.5">
          @csrf
          @method('PUT')
          <label for="mobile_synthesis_mode" class="sr-only">{{ __('Synthesis mode') }}</label>
          <select
            id="mobile_synthesis_mode"
            name="mobile_synthesis_mode"
            class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-800 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
          >
            <option value="review_required" @selected(($journal->mobile_synthesis_mode ?? 'review_required') === 'review_required')>
              {{ __('Mode: Review Inbox') }}
            </option>
            <option value="auto_apply" @selected(($journal->mobile_synthesis_mode ?? 'review_required') === 'auto_apply')>
              {{ __('Mode: Auto-Apply') }}
            </option>
          </select>
          <button type="submit" class="cursor-pointer rounded-lg border border-gray-300 bg-gray-50 px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
            {{ __('Save Mode') }}
          </button>
        </form>

        <form method="POST" action="{{ route('journal.syntheses.purge-noise', ['slug' => $journal->slug]) }}">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200">
            🧹 {{ __('Purge Spam & OTP Noise') }}
          </button>
        </form>

        <form method="POST" action="{{ route('journal.syntheses.generate', ['slug' => $journal->slug]) }}">
          @csrf
          <input type="hidden" name="batch_pending" value="1" />
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            ✨ {{ __('Synthesize Pending Days') }}
          </button>
        </form>
      </div>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Section 1: Pending Review Drafts -->
    <section class="space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
          {{ __('Pending Review Drafts') }} ({{ $pendingReviews->count() }})
        </h2>
        @if ($pendingReviews->isNotEmpty())
          <form method="POST" action="{{ route('journal.syntheses.approve-all', ['slug' => $journal->slug]) }}">
            @csrf
            <button type="submit" class="cursor-pointer rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">
              ✅ {{ __('Approve All Drafts') }} ({{ $pendingReviews->count() }})
            </button>
          </form>
        @endif
      </div>

      @forelse ($pendingReviews as $draft)
        @php
          $d = $draft->synthesis_date;
          $entryUrl = route('journal.entry.show', ['slug' => $journal->slug, 'year' => $d->year, 'month' => $d->month, 'day' => $d->day]);
          $mods = is_array($draft->proposed_modules) ? $draft->proposed_modules : [];
          $evts = is_array($draft->proposed_events) ? $draft->proposed_events : [];
          $decs = is_array($draft->proposed_decisions) ? $draft->proposed_decisions : [];
          $meds = is_array($draft->proposed_media) ? $draft->proposed_media : [];
        @endphp
        <div class="rounded-xl border border-amber-200 bg-white p-5 shadow-xs dark:border-amber-900/60 dark:bg-gray-900">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
              <a href="{{ $entryUrl }}" class="text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300">
                {{ $d->format('Y-m-d') }} &rarr;
              </a>
              <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-900 dark:bg-amber-900/50 dark:text-amber-200">
                {{ __('Pending Review') }}
              </span>
              <span class="rounded bg-gray-100 px-2 py-0.5 font-mono text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                {{ $draft->source_engine }}@if ($draft->ai_model) · {{ $draft->ai_model }}@endif
              </span>
              @if ($draft->confidence !== null)
                <span class="text-[11px] text-gray-500">
                  {{ __('Confidence:') }} {{ number_format($draft->confidence * 100, 0) }}%
                </span>
              @endif
            </div>

            <form method="POST" action="{{ route('journal.syntheses.reject', ['slug' => $journal->slug, 'synthesis' => $draft->id]) }}">
              @csrf
              <button type="submit" class="cursor-pointer rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                🗑️ {{ __('Discard') }}
              </button>
            </form>
          </div>

          <form method="POST" action="{{ route('journal.syntheses.approve', ['slug' => $journal->slug, 'synthesis' => $draft->id]) }}" class="mt-3 space-y-3">
            @csrf
            <textarea
              name="notes"
              rows="4"
              class="w-full rounded-lg border border-gray-200 bg-gray-50/70 p-3 text-sm text-gray-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
            >{{ $draft->proposed_notes }}</textarea>

            @if ($mods !== [] || $evts !== [] || $decs !== [] || $meds !== [])
              <div class="flex flex-wrap gap-1.5 text-[11px]">
                @foreach ($mods as $modKey => $modData)
                  @php
                    $modPreview = '';
                    if (is_array($modData)) {
                        if ($modKey === 'sleep') {
                            $modPreview = trim(($modData['bedtime'] ?? '?') . ' → ' . ($modData['wake_up_time'] ?? '?'));
                        } elseif ($modKey === 'weather') {
                            $modPreview = trim(($modData['condition'] ?? '') . ' ' . ($modData['temperature_range'] ?? ''));
                        } elseif ($modKey === 'people_tags') {
                            $tagList = is_array($modData['tags'] ?? null) ? array_map(static fn ($t): string => '#' . $t, array_slice($modData['tags'], 0, 5)) : [];
                            $pList = is_array($modData['people'] ?? null) ? array_slice($modData['people'], 0, 4) : [];
                            $modPreview = trim(implode(', ', $pList) . ($tagList !== [] ? ' ' . implode(' ', $tagList) : ''));
                        } elseif ($modKey === 'physical_activity') {
                            $types = is_array($modData['activity_types'] ?? null) ? implode(',', $modData['activity_types']) : '';
                            $dur = isset($modData['duration_minutes']) ? $modData['duration_minutes'] . 'm' : '';
                            $modPreview = trim($types . ' ' . $dur);
                        } else {
                            $flat = array_filter($modData, static fn ($v): bool => is_scalar($v));
                            $modPreview = implode(', ', array_slice(array_map('strval', $flat), 0, 2));
                        }
                    }
                  @endphp
                  <span class="rounded border border-indigo-200 bg-indigo-50 px-2 py-0.5 font-medium text-indigo-800 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
                    {{ $modKey }}@if ($modPreview !== ''): <span class="font-normal">{{ \Illuminate\Support\Str::limit($modPreview, 65) }}</span>@endif
                  </span>
                @endforeach
                @foreach ($evts as $ev)
                  <span class="rounded border border-amber-200 bg-amber-50 px-2 py-0.5 font-medium text-amber-800 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                    {{ __('Event:') }} {{ is_array($ev) ? ($ev['name'] ?? 'Event') : 'Event' }}
                  </span>
                @endforeach
                @foreach ($decs as $dec)
                  <span class="rounded border border-rose-200 bg-rose-50 px-2 py-0.5 font-medium text-rose-800 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
                    {{ __('Decision:') }} {{ is_array($dec) ? ($dec['title'] ?? 'Decision') : 'Decision' }}
                  </span>
                @endforeach
                @foreach ($meds as $med)
                  <span class="rounded border border-purple-200 bg-purple-50 px-2 py-0.5 font-medium text-purple-800 dark:border-purple-800 dark:bg-purple-950/60 dark:text-purple-200">
                    {{ __('Media:') }} {{ is_array($med) ? ($med['title'] ?? 'Media') : 'Media' }}
                  </span>
                @endforeach
              </div>
            @endif

            <div class="flex items-center justify-end gap-2">
              <button type="submit" class="cursor-pointer rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">
                ✅ {{ __('Approve & Apply') }}
              </button>
            </div>
          </form>
        </div>
      @empty
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-6 text-center text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
          {{ __('No AI synthesis drafts waiting for review.') }}
        </div>
      @endforelse
    </section>

    <!-- Section 2: Unsynthesized Raw Smartphone Days -->
    <section class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
        {{ __('Unsynthesized Raw Smartphone Days') }} ({{ count($pendingRawDates) }})
      </h2>

      @if ($pendingRawDates !== [])
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
          @foreach ($pendingRawDates as $row)
            <div class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 bg-gray-50/70 px-3 py-2 text-xs dark:border-gray-700 dark:bg-gray-800/50">
              <div class="min-w-0">
                <strong class="block text-gray-900 dark:text-gray-100">{{ $row['date'] }}</strong>
                <span class="block truncate text-[11px] text-gray-500 dark:text-gray-400">
                  {{ $row['unsynthesized_count'] }} {{ __('signals') }} &middot; {{ implode(', ', $row['collectors']) }}
                </span>
              </div>
              <form method="POST" action="{{ route('journal.syntheses.generate', ['slug' => $journal->slug]) }}">
                @csrf
                <input type="hidden" name="date" value="{{ $row['date'] }}" />
                <button type="submit" class="cursor-pointer rounded-md bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500">
                  {{ __('Synthesize Day') }}
                </button>
              </form>
            </div>
          @endforeach
        </div>
      @else
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('All clean smartphone signals have been synthesized.') }}</p>
      @endif
    </section>

    <!-- Section 3: Recent History -->
    <section class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
          {{ __('Recent Synthesis History') }}
        </h2>
        @if ($recentHistory->contains(fn ($h): bool => $h->source_engine === 'rule_assisted_fallback'))
          <form method="POST" action="{{ route('journal.syntheses.resynthesize-all', ['slug' => $journal->slug]) }}">
            @csrf
            <button type="submit" class="cursor-pointer rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
              🔄 {{ __('Re-enrich Fallback History') }}
            </button>
          </form>
        @endif
      </div>

      <div class="divide-y divide-gray-100 text-xs dark:divide-gray-800">
        @forelse ($recentHistory as $hist)
          @php
            $hd = $hist->synthesis_date;
            $statusBadge = match ($hist->status) {
                'approved' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
                'auto_applied' => 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300',
                default => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400',
            };
          @endphp
          <div class="flex flex-wrap items-center justify-between gap-2 py-2.5">
            <div class="flex min-w-0 flex-1 items-center gap-2">
              <a href="{{ route('journal.entry.show', ['slug' => $journal->slug, 'year' => $hd->year, 'month' => $hd->month, 'day' => $hd->day]) }}" class="font-semibold text-indigo-700 hover:underline dark:text-indigo-300">
                {{ $hd->format('Y-m-d') }}
              </a>
              <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase {{ $statusBadge }}">
                {{ str_replace('_', ' ', $hist->status) }}
              </span>
              <span class="truncate text-gray-600 dark:text-gray-300">
                {{ \Illuminate\Support\Str::limit((string) ($hist->proposed_notes ?? ''), 120) }}
              </span>
            </div>
            <div class="flex items-center gap-2">
              <span class="font-mono text-[10px] text-gray-400">
                {{ $hist->source_engine }}
              </span>
              <form method="POST" action="{{ route('journal.syntheses.generate', ['slug' => $journal->slug]) }}">
                @csrf
                <input type="hidden" name="date" value="{{ $hd->format('Y-m-d') }}" />
                <button type="submit" class="cursor-pointer rounded border border-gray-200 px-2 py-0.5 text-[10px] font-medium text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                  {{ __('Regenerate') }}
                </button>
              </form>
            </div>
          </div>
        @empty
          <p class="py-2 text-gray-500 dark:text-gray-400">{{ __('No completed syntheses yet.') }}</p>
        @endforelse
      </div>
    </section>
  </div>
</x-app-layout>
