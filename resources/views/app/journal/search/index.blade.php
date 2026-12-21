<?php

/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $search
 * @var array<string, string> $input
 * @var array<string, array<int, mixed>> $options
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Search') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Search journal') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ trans_choice('{0} No entries matched|{1} :count entry matched|[2,*] :count entries matched', $search['total'], ['count' => $search['total']]) }}
        </p>
      </div>

      @if ($search['filters'] !== [])
        <a href="{{ route('journal.search.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
          {{ __('Clear all filters') }}
        </a>
      @endif
    </div>

    <form method="GET" action="{{ route('journal.search.index', ['slug' => $journal->slug]) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900" x-data="{ showFilters: {{ count(array_diff_key($search['filters'], ['q' => true])) > 0 ? 'true' : 'false' }} }">
      <div class="flex flex-col gap-2 sm:flex-row">
        <div class="relative flex-1">
          <input type="text" name="q" value="{{ $input['q'] }}" placeholder="{{ __('Search in notes (full-text, e.g. concerto, pista, progetto)...') }}" class="w-full rounded-lg border border-gray-200 bg-white px-3.5 py-2 text-sm text-gray-900 placeholder:text-gray-400 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 focus:outline-none dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>

        <select name="sort" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-900 focus:border-indigo-500 focus:outline-none dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="newest" @selected($input['sort'] === 'newest')>{{ __('Newest first') }}</option>
          <option value="oldest" @selected($input['sort'] === 'oldest')>{{ __('Oldest first') }}</option>
        </select>

        <button type="button" @click="showFilters = !showFilters" class="cursor-pointer rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
          <span x-text="showFilters ? '{{ __('Hide filters') }}' : '{{ __('Filters') }}'"></span>
        </button>

        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">
          {{ __('Search') }}
        </button>
      </div>

      @if ($options['years'] !== [])
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
          <span class="text-gray-500 dark:text-gray-400">{{ __('Quick year:') }}</span>
          @foreach ($options['years'] as $year)
            @php
              $isYearSelected = $input['from'] === sprintf('%04d-01-01', $year) && $input['to'] === sprintf('%04d-12-31', $year);
            @endphp
            <a href="{{ route('journal.search.index', array_merge(request()->except(['from', 'to', 'page']), ['slug' => $journal->slug, 'from' => sprintf('%04d-01-01', $year), 'to' => sprintf('%04d-12-31', $year)])) }}" class="{{ $isYearSelected ? 'border-indigo-400 bg-indigo-50 font-semibold text-indigo-700 dark:border-indigo-400 dark:bg-indigo-900/50 dark:text-indigo-200' : 'border-gray-200 text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800' }} rounded-full border px-2.5 py-0.5 transition-colors">
              {{ $year }}
            </a>
          @endforeach
        </div>
      @endif

      <div x-show="showFilters" x-cloak class="grid grid-cols-1 gap-3 border-t border-gray-200 pt-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 dark:border-gray-700">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('From date') }}</label>
          <input type="date" name="from" value="{{ $input['from'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('To date') }}</label>
          <input type="date" name="to" value="{{ $input['to'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Mood') }}</label>
          <select name="mood" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['moods'] as $val)
              <option value="{{ $val }}" @selected($input['mood'] === $val)>{{ ucfirst($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Energy') }}</label>
          <select name="energy" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['energies'] as $val)
              <option value="{{ $val }}" @selected($input['energy'] === $val)>{{ ucfirst($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Health') }}</label>
          <select name="health" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['healths'] as $val)
              <option value="{{ $val }}" @selected($input['health'] === $val)>{{ ucfirst($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Day type') }}</label>
          <select name="day_type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['day_types'] as $val)
              <option value="{{ $val }}" @selected($input['day_type'] === $val)>{{ ucfirst($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Work mode') }}</label>
          <select name="work_mode" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['work_modes'] as $val)
              <option value="{{ $val }}" @selected($input['work_mode'] === $val)>{{ ucfirst($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Work load') }}</label>
          <select name="work_load" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['work_loads'] as $val)
              <option value="{{ $val }}" @selected($input['work_load'] === $val)>{{ ucfirst($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Procrastinated') }}</label>
          <select name="work_procrastinated" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            <option value="yes" @selected($input['work_procrastinated'] === 'yes')>{{ __('Yes') }}</option>
            <option value="no" @selected($input['work_procrastinated'] === 'no')>{{ __('No') }}</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Physical Activity') }}</label>
          <select name="physical_activity" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['physical_activities'] as $val)
              <option value="{{ $val }}" @selected($input['physical_activity'] === $val)>{{ \Illuminate\Support\Str::headline($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Sexual activity') }}</label>
          <select name="sexual_activity" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['sexual_activities'] as $val)
              <option value="{{ $val }}" @selected($input['sexual_activity'] === $val)>{{ \Illuminate\Support\Str::headline($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Hobbies & Leisure') }}</label>
          <select name="hobbies" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['hobbies'] as $val)
              <option value="{{ $val }}" @selected($input['hobbies'] === $val)>{{ \Illuminate\Support\Str::headline($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Weather') }}</label>
          <select name="weather" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Any') }}</option>
            @foreach ($options['weathers'] as $val)
              <option value="{{ $val }}" @selected($input['weather'] === $val)>{{ \Illuminate\Support\Str::headline($val) }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('People') }}</label>
          <input type="text" name="people" value="{{ $input['people'] }}" list="search-people-list" placeholder="{{ __('e.g. Marco, Sara') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          <datalist id="search-people-list">
            @foreach ($options['people'] as $person)
              <option value="{{ $person }}"></option>
            @endforeach
          </datalist>
        </div>

        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Tags') }}</label>
          <input type="text" name="tags" value="{{ $input['tags'] }}" list="search-tags-list" placeholder="{{ __('e.g. concerto, pista') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          <datalist id="search-tags-list">
            @foreach ($options['tags'] as $tag)
              <option value="{{ $tag }}"></option>
            @endforeach
          </datalist>
        </div>
      </div>
    </form>

    @if ($errors->any())
      <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300">
        <ul class="list-disc pl-4">
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    <div class="space-y-3">
      @forelse ($search['results'] as $item)
        <a href="{{ $item['url'] }}" class="block rounded-xl border border-gray-200 bg-white p-4 transition-colors hover:border-indigo-300 hover:bg-indigo-50/30 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-indigo-500/60 dark:hover:bg-indigo-950/30">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span class="font-mono text-xs font-semibold text-indigo-600 dark:text-indigo-400">{{ $item['date'] }}</span>
              <span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $item['formatted_date'] }}</span>
            </div>

            <div class="flex flex-wrap gap-1.5 text-xs">
              @if ($item['badges']['mood'])
                <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-200">🙂 {{ $item['badges']['mood'] }}</span>
              @endif
              @if ($item['badges']['energy'])
                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-amber-700 dark:bg-amber-900/40 dark:text-amber-200">⚡ {{ $item['badges']['energy'] }}</span>
              @endif
              @if ($item['badges']['health'])
                <span class="rounded-full bg-rose-50 px-2 py-0.5 text-rose-700 dark:bg-rose-900/40 dark:text-rose-200">❤️ {{ $item['badges']['health'] }}</span>
              @endif
              @if ($item['badges']['day_type'])
                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700 dark:bg-gray-800 dark:text-gray-300">📅 {{ $item['badges']['day_type'] }}</span>
              @endif
              @if ($item['badges']['work_mode'])
                <span class="rounded-full bg-sky-50 px-2 py-0.5 text-sky-700 dark:bg-sky-900/40 dark:text-sky-200">💼 {{ $item['badges']['work_mode'] }}</span>
              @endif
              @if ($item['badges']['weather'])
                <span class="rounded-full bg-cyan-50 px-2 py-0.5 text-cyan-700 dark:bg-cyan-900/40 dark:text-cyan-200">🌦️ {{ $item['badges']['weather'] }}</span>
              @endif
              @if ($item['badges']['physical_activity'] !== [])
                <span class="rounded-full bg-green-50 px-2 py-0.5 text-green-700 dark:bg-green-900/40 dark:text-green-200">🏃 {{ implode(', ', $item['badges']['physical_activity']) }}</span>
              @endif
              @if ($item['badges']['hobbies'] !== [])
                <span class="rounded-full bg-purple-50 px-2 py-0.5 text-purple-700 dark:bg-purple-900/40 dark:text-purple-200">🎮 {{ implode(', ', $item['badges']['hobbies']) }}</span>
              @endif
            </div>
          </div>

          @if ($item['snippet_html'])
            <p class="mt-2 text-sm leading-relaxed text-gray-700 dark:text-gray-300">{!! $item['snippet_html'] !!}</p>
          @endif

          @if ($item['badges']['people'] !== [] || $item['badges']['tags'] !== [])
            <div class="mt-2 flex flex-wrap gap-1.5 text-xs">
              @foreach ($item['badges']['people'] as $person)
                <span class="rounded-full border border-indigo-200 bg-indigo-50/70 px-2 py-0.5 text-indigo-700 dark:border-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-200">{{ $person }}</span>
              @endforeach
              @foreach ($item['badges']['tags'] as $tag)
                <span class="rounded-full border border-emerald-200 bg-emerald-50/70 px-2 py-0.5 text-emerald-700 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-200">#{{ $tag }}</span>
              @endforeach
            </div>
          @endif
        </a>
      @empty
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
          {{ __('No journal entries match your current search filters.') }}
        </div>
      @endforelse
    </div>

    @if ($search['last_page'] > 1)
      <div class="flex items-center justify-between pt-2 text-sm">
        <div class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Page :page of :last', ['page' => $search['page'], 'last' => $search['last_page']]) }}
        </div>
        <div class="flex gap-2">
          @if ($search['page'] > 1)
            <a href="{{ route('journal.search.index', array_merge(request()->query(), ['slug' => $journal->slug, 'page' => $search['page'] - 1])) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
              {{ __('Previous') }}
            </a>
          @endif
          @if ($search['page'] < $search['last_page'])
            <a href="{{ route('journal.search.index', array_merge(request()->query(), ['slug' => $journal->slug, 'page' => $search['page'] + 1])) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
              {{ __('Next') }}
            </a>
          @endif
        </div>
      </div>
    @endif

    @php
      $hasCrossDomain = !empty($crossDomain) && (
        !empty($crossDomain['events']) ||
        !empty($crossDomain['decisions']) ||
        !empty($crossDomain['goals']) ||
        !empty($crossDomain['media']) ||
        !empty($crossDomain['memories']) ||
        !empty($crossDomain['entities'])
      );
    @endphp
    @if ($hasCrossDomain)
      <section class="space-y-3 rounded-xl border border-indigo-200 bg-white p-5 text-xs shadow-xs dark:border-indigo-900/60 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Cross-Domain Knowledge Matches (Events, Decisions, Goals, Media & AI Memory)') }}</h2>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
          @foreach ($crossDomain['events'] as $ev)
            <div class="rounded-lg border border-gray-100 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-950">
              <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('Event') }}</span>
              <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $ev->name }}</strong>
              <p class="mt-0.5 text-gray-500">{{ $ev->event_date?->format('Y-m-d') }}</p>
            </div>
          @endforeach
          @foreach ($crossDomain['decisions'] as $dec)
            <a href="{{ route('journal.decisions.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-100 bg-gray-50 p-3 hover:border-indigo-300 dark:border-gray-800 dark:bg-gray-950">
              <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-rose-800 dark:bg-rose-950 dark:text-rose-200">{{ __('Decision') }}</span>
              <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $dec->title }}</strong>
              <p class="mt-0.5 text-gray-500">{{ $dec->decided_at->format('Y-m-d') }} &middot; {{ $dec->domain }}</p>
            </a>
          @endforeach
          @foreach ($crossDomain['goals'] as $g)
            <a href="{{ route('journal.goals.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-100 bg-gray-50 p-3 hover:border-indigo-300 dark:border-gray-800 dark:bg-gray-950">
              <span class="rounded bg-purple-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-purple-800 dark:bg-purple-950 dark:text-purple-200">{{ __('Goal') }}</span>
              <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $g->title }}</strong>
              <p class="mt-0.5 text-gray-500">{{ $g->status }} &middot; {{ $g->category }}</p>
            </a>
          @endforeach
          @foreach ($crossDomain['media'] as $m)
            <a href="{{ route('journal.media.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-100 bg-gray-50 p-3 hover:border-indigo-300 dark:border-gray-800 dark:bg-gray-950">
              <span class="rounded bg-indigo-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200">{{ $m->media_type }}</span>
              <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $m->title }}</strong>
            </a>
          @endforeach
          @foreach (array_slice($crossDomain['memories'], 0, 6) as $mem)
            <div class="rounded-lg border border-gray-100 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-950">
              <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ $mem['evidence_tier'] }}</span>
              <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $mem['title'] }}</strong>
              <p class="mt-0.5 text-gray-500">{{ \Illuminate\Support\Str::limit($mem['content'], 110) }}</p>
            </div>
          @endforeach
        </div>
      </section>
    @endif
  </div>
</x-app-layout>
