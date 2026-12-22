<?php

/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Goal> $goals
 * @var string $statusFilter
 * @var string $categoryFilter
 * @var array<int, string> $categories
 * @var array<int, string> $statuses
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Goals & Growth') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6" x-data="{ showCreate: false }">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Goals & Personal Growth') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ trans_choice('{0} No goals yet|{1} :count goal|[2,*] :count goals', $goals->count(), ['count' => $goals->count()]) }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('journal.goals.auto-populate', ['slug' => $journal->slug]) }}">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
            ✨ {{ __('Auto-populate from Journal') }}
          </button>
        </form>
        <form method="POST" action="{{ route('journal.goals.sync', ['slug' => $journal->slug]) }}">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
            🔄 {{ __('Sync Progress') }}
          </button>
        </form>
        <button type="button" @click="showCreate = !showCreate" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-medium text-white hover:bg-indigo-500">
          + {{ __('New goal') }}
        </button>
      </div>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Create Goal Form -->
    <form x-cloak x-show="showCreate" method="POST" action="{{ route('journal.goals.store', ['slug' => $journal->slug]) }}" class="space-y-4 rounded-xl border border-indigo-200 bg-white p-4 shadow-xs dark:border-indigo-800 dark:bg-gray-900">
      @csrf
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Create goal') }}</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="sm:col-span-2">
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Goal title') }}</label>
          <input type="text" name="title" required class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Category') }}</label>
          <select name="category" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach ($categories as $cat)
              <option value="{{ $cat }}">{{ str_replace('_', ' ', ucfirst($cat)) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Start date') }}</label>
          <input type="date" name="start_date" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Target date') }}</label>
          <input type="date" name="target_date" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Linked module (auto-sync)') }}</label>
          <select name="linked_module" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('None (manual tracking)') }}</option>
            @foreach ($linkedModules ?? [] as $mKey => $mLabel)
              <option value="{{ $mKey }}">{{ $mLabel }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Target value') }}</label>
          <input type="number" step="any" name="target_value" placeholder="100" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Current value') }}</label>
          <input type="number" step="any" name="current_value" value="0" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Unit') }}</label>
          <input type="text" name="unit" placeholder="km, sessions, EUR, books" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Description') }}</label>
        <textarea name="description" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Milestones (one per line)') }}</label>
        <textarea name="milestones_text" rows="2" placeholder="Run first 5K&#10;Run 10K under 50 min" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"></textarea>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" @click="showCreate = false" class="cursor-pointer rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 dark:border-gray-700 dark:text-gray-200">{{ __('Cancel') }}</button>
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-indigo-500">{{ __('Save goal') }}</button>
      </div>
    </form>

    <!-- Filters -->
    <form method="GET" action="{{ route('journal.goals.index', ['slug' => $journal->slug]) }}" class="flex flex-wrap items-center gap-2">
      <select name="status" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">
        <option value="">{{ __('All statuses') }}</option>
        @foreach ($statuses as $st)
          <option value="{{ $st }}" @selected($statusFilter === $st)>{{ ucfirst($st) }}</option>
        @endforeach
      </select>
      <select name="category" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">
        <option value="">{{ __('All categories') }}</option>
        @foreach ($categories as $cat)
          <option value="{{ $cat }}" @selected($categoryFilter === $cat)>{{ str_replace('_', ' ', ucfirst($cat)) }}</option>
        @endforeach
      </select>
      <button type="submit" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
        {{ __('Filter') }}
      </button>
    </form>

    <!-- Goals List -->
    @if ($goals->isEmpty())
      <div class="space-y-3 rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
        <p>{{ __('No goals configured yet. Create your first goal or auto-populate suggested goals directly from your journal history.') }}</p>
        <form method="POST" action="{{ route('journal.goals.auto-populate', ['slug' => $journal->slug]) }}" class="inline-block">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
            ✨ {{ __('Auto-populate from Journal') }}
          </button>
        </form>
      </div>
    @else
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        @foreach ($goals as $goal)
          @php
            $pct = $goal->progressPercent();
          @endphp
          <article class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
            <div class="flex items-start justify-between gap-2">
              <div>
                <div class="flex flex-wrap items-center gap-1.5">
                  <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                    {{ str_replace('_', ' ', ucfirst($goal->category)) }}
                  </span>
                  <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    {{ ucfirst($goal->status) }}
                  </span>
                  @if ($goal->linked_module)
                    <span class="rounded-full border border-gray-200 px-2 py-0.5 text-[11px] text-gray-500 dark:border-gray-700 dark:text-gray-400">
                      {{ $goal->linked_module }}
                    </span>
                  @endif
                </div>
                <h3 class="mt-1 text-base font-semibold text-gray-900 dark:text-gray-100">{{ $goal->title }}</h3>
              </div>

              <form method="POST" action="{{ route('journal.goals.status.update', ['slug' => $journal->slug, 'goal' => $goal->id]) }}">
                @csrf
                @method('PUT')
                <select name="status" onchange="this.form.submit()" class="rounded border border-gray-200 bg-white px-2 py-1 text-xs text-gray-700 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200">
                  @foreach ($statuses as $st)
                    <option value="{{ $st }}" @selected($goal->status === $st)>{{ ucfirst($st) }}</option>
                  @endforeach
                </select>
              </form>
            </div>

            @if ($goal->description)
              <p class="text-xs text-gray-600 dark:text-gray-300">{{ $goal->description }}</p>
            @endif

            @if ($pct !== null)
              <div class="space-y-1">
                <div class="flex justify-between text-xs text-gray-600 dark:text-gray-300">
                  <span>{{ number_format((float) ($goal->current_value ?? 0), 1) }} / {{ number_format((float) $goal->target_value, 1) }} {{ $goal->unit }}</span>
                  <span class="font-semibold">{{ $pct }}%</span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                  <div class="h-full rounded-full bg-indigo-600 dark:bg-indigo-400" style="width: {{ $pct }}%"></div>
                </div>
              </div>
            @endif

            @if ($goal->milestones->isNotEmpty())
              <div class="space-y-1.5 border-t border-gray-100 pt-2 dark:border-gray-800">
                <p class="text-[11px] font-semibold text-gray-500 uppercase">{{ __('Milestones') }}</p>
                @foreach ($goal->milestones as $ms)
                  <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="{{ $ms->completed_at !== null ? 'line-through text-gray-400' : 'text-gray-800 dark:text-gray-200' }}">
                      {{ $ms->title }}
                    </span>
                    @if ($ms->completed_at === null)
                      <form method="POST" action="{{ route('journal.goals.milestones.complete', ['slug' => $journal->slug, 'goal' => $goal->id, 'milestone' => $ms->id]) }}">
                        @csrf
                        <button type="submit" class="cursor-pointer rounded border border-emerald-300 px-2 py-0.5 text-[11px] text-emerald-700 hover:bg-emerald-50 dark:border-emerald-700 dark:text-emerald-300">
                          {{ __('Complete') }}
                        </button>
                      </form>
                    @else
                      <span class="text-[11px] text-emerald-600 dark:text-emerald-400">{{ $ms->completed_at->format('Y-m-d') }}</span>
                    @endif
                  </div>
                @endforeach
              </div>
            @endif

            <!-- Quick progress form -->
            <form method="POST" action="{{ route('journal.goals.progress.store', ['slug' => $journal->slug, 'goal' => $goal->id]) }}" class="flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3 dark:border-gray-800">
              @csrf
              <input type="number" step="any" name="value" required placeholder="+{{ __('value') }}" class="w-24 rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
              <input type="text" name="note" placeholder="{{ __('Progress note...') }}" class="flex-1 rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
              <button type="submit" class="cursor-pointer rounded-lg bg-gray-900 px-2.5 py-1 text-xs font-medium text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">
                {{ __('Log') }}
              </button>
            </form>
          </article>
        @endforeach
      </div>
    @endif
  </div>
</x-app-layout>
