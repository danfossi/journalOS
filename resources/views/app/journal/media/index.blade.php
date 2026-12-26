<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $analysis
 * @var string $selectedType
 * @var array<int, string> $mediaTypes
 * @var array<int, string> $statuses
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Media & Cultural Intelligence') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div>
      <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Media & Cultural Intelligence') }}</h1>
      <p class="text-xs text-gray-500 dark:text-gray-400">
        {{ __('Track movies, series, music, albums, books, audiobooks, podcasts, videogames, documentaries, courses, articles, and tech — and observe how your interests evolve over the years.') }}
      </p>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- Filter Pills (always show unfiltered totals) -->
    <div class="flex flex-wrap gap-1.5 text-xs">
      <a href="{{ route('journal.media.index', ['slug' => $journal->slug]) }}" class="rounded-full px-3 py-1 font-medium {{ $selectedType === 'all' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">{{ __('All (:count)', ['count' => $analysis['total_items']]) }}</a>
      @foreach ($mediaTypes as $mt)
        <a href="{{ route('journal.media.index', ['slug' => $journal->slug, 'media_type' => $mt]) }}" class="rounded-full px-3 py-1 font-medium {{ $selectedType === $mt ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">{{ __(ucfirst($mt)) }} ({{ $analysis['by_type'][$mt] ?? 0 }})</a>
      @endforeach
    </div>
    @if ($selectedType !== 'all' || !empty($selectedTopic))
      <p class="text-[11px] text-gray-500 dark:text-gray-400">
        {{ __('Showing :filtered of :total items', ['filtered' => $analysis['filtered_total'], 'total' => $analysis['total_items']]) }}
        @if (!empty($selectedTopic)) · {{ __('Topic') }}: <span class="font-semibold">{{ $selectedTopic }}</span> @endif
      </p>
    @endif

    <!-- Log Cultural Item -->
    <form method="POST" action="{{ route('journal.media.store', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 text-xs shadow-xs dark:border-gray-700 dark:bg-gray-900">
      @csrf
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Log Cultural Experience') }}</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
        <select name="media_type" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($mediaTypes as $mt)
            <option value="{{ $mt }}">{{ __(ucfirst($mt)) }}</option>
          @endforeach
        </select>
        <input type="text" name="title" required placeholder="{{ __('Title') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 sm:col-span-2 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <input type="text" name="creator" placeholder="{{ __('Author / Director / Artist') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
        <input type="date" name="consumed_at" value="{{ now()->toDateString() }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <select name="completion_status" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($statuses as $st)
            <option value="{{ $st }}">{{ __(ucfirst(str_replace('_', ' ', $st))) }}</option>
          @endforeach
        </select>
        <input type="number" name="rating" min="1" max="10" placeholder="{{ __('Rating (1-10)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <input type="text" name="interests_text" placeholder="{{ __('Interests / themes (comma sep)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <input type="text" name="related_people_text" placeholder="{{ __('Shared with people (comma sep)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <input type="text" name="notes" placeholder="{{ __('Personal takeaway or notes') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-1.5 font-semibold text-white hover:bg-indigo-500">{{ __('Save Cultural Entry') }}</button>
    </form>

    <!-- List -->
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      @forelse ($analysis['items'] as $item)
        <div class="flex items-start justify-between rounded-xl border border-gray-200 bg-white p-4 text-xs shadow-xs dark:border-gray-700 dark:bg-gray-900">
          <div class="space-y-1">
            <div>
              <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-200">{{ __(ucfirst($item->media_type)) }}</span>
              <strong class="ml-1 text-sm text-gray-900 dark:text-gray-100">{{ $item->title }}</strong>
              @if ($item->rating)
                <span class="ml-1 font-semibold text-amber-600">&starf; {{ $item->rating }}/10</span>
              @endif
            </div>
            <p class="text-gray-500">
              {{ $item->creator ? $item->creator . ' · ' : '' }}
              {{ $item->consumed_at?->format('Y-m-d') ?? '' }}
              &middot; {{ __(ucfirst(str_replace('_', ' ', $item->completion_status))) }}
            </p>
            @if ($item->notes)
              <p class="text-gray-700 dark:text-gray-300">{{ $item->notes }}</p>
            @endif
          </div>
          <form method="POST" action="{{ route('journal.media.destroy', ['slug' => $journal->slug, 'media' => $item->id]) }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="cursor-pointer text-rose-500 hover:underline">{{ __('Delete') }}</button>
          </form>
        </div>
      @empty
        <p class="text-xs text-gray-500">{{ __('No cultural media items logged yet.') }}</p>
      @endforelse
    </div>
  </div>
</x-app-layout>
