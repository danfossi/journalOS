<div id="months-listing" class="bg-white dark:bg-gray-900">
  <div x-data x-init="$nextTick(() => $el.querySelector('[data-selected=true]')?.scrollIntoView({ inline: 'center', block: 'nearest' }))" class="no-scrollbar mx-auto flex divide-x divide-gray-200 overflow-x-auto border-b border-gray-200 lg:grid lg:grid-cols-12 dark:divide-gray-700 dark:border-gray-700">
    @foreach ($months as $month)
      <a href="{{ $month->url }}" data-selected="{{ $month->is_selected ? 'true' : 'false' }}" class="group {{ $month->is_selected ? 'border-indigo-200 bg-indigo-50 dark:border-indigo-400/60 dark:bg-indigo-900/40' : '' }} relative min-w-[88px] shrink-0 cursor-pointer px-2 py-2 text-center transition-colors hover:bg-indigo-50 lg:min-w-0 lg:py-1 dark:hover:bg-indigo-900/40">
        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $month->month_name }}</div>
        <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ trans_choice('{0} No entries|{1} :count entry|[2,*] :count entries', $month->entries_count, ['count' => $month->entries_count]) }}</div>
        <div class="{{ $month->is_selected ? 'scale-x-100' : '' }} absolute bottom-0 left-0 h-0.5 w-full scale-x-0 bg-indigo-600 transition-transform group-hover:scale-x-100"></div>
      </a>
    @endforeach
  </div>
</div>
