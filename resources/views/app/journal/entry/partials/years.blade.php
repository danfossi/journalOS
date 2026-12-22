@if (count($years) > 1)
  <div id="years-listing" class="rounded-tl-lg rounded-tr-lg bg-white dark:bg-gray-900">
    <div x-data x-init="$nextTick(() => $el.querySelector('[data-selected=true]')?.scrollIntoView({ inline: 'center', block: 'nearest' }))" class="years-grid-responsive no-scrollbar mx-auto flex divide-x divide-gray-200 overflow-x-auto border-b border-gray-200 sm:grid dark:divide-gray-700 dark:border-gray-700" style="--years-cols: {{ count($years) }}">
      @foreach ($years as $year)
        <a href="{{ $year->url }}" data-selected="{{ $year->is_selected ? 'true' : 'false' }}" class="group {{ $year->is_selected ? 'border-indigo-200 bg-indigo-50 dark:border-indigo-400/60 dark:bg-indigo-900/40' : '' }} relative min-w-[72px] shrink-0 cursor-pointer px-2 py-2 text-center transition-colors first:rounded-tl-lg last:rounded-tr-lg hover:bg-indigo-50 sm:min-w-0 sm:py-1 dark:hover:bg-indigo-900/40">
          <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $year->year }}</div>
          <div class="{{ $year->is_selected ? 'scale-x-100' : '' }} absolute bottom-0 left-0 h-0.5 w-full scale-x-0 bg-indigo-600 transition-transform group-hover:scale-x-100 dark:bg-indigo-400"></div>
        </a>
      @endforeach
    </div>
  </div>
@endif
