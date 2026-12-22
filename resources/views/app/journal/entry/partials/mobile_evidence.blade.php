<?php
/**
 * @var \App\Models\JournalEntry $entry
 */

$entry->loadMissing([
    'mobileEvidenceItems' => static fn ($q) => $q->orderByDesc('occurred_at')->limit(50),
    'moduleDigitalActivity',
    'healthMetrics' => static fn ($q) => $q->orderByDesc('measured_at')->limit(20),
    'lifeEvents' => static fn ($q) => $q->whereNull('merged_into_event_id')->orderBy('started_at'),
]);

$mobileItems = $entry->mobileEvidenceItems;
$digital = $entry->moduleDigitalActivity;
$healthMetrics = $entry->healthMetrics;
$dayEvents = $entry->lifeEvents;

$hasAnyAutoData = $mobileItems->isNotEmpty()
    || ($digital !== null && $digital->screen_time_minutes !== null)
    || $healthMetrics->isNotEmpty()
    || $dayEvents->isNotEmpty();
?>

@if ($hasAnyAutoData)
  <div class="rounded-xl border border-indigo-200/80 bg-indigo-50/40 p-4 text-xs shadow-2xs dark:border-indigo-900/60 dark:bg-indigo-950/25">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-2">
        <span class="text-base">📱</span>
        <strong class="text-sm font-semibold text-gray-900 dark:text-gray-100">
          {{ __('Smartphone & Automatic Evidence') }}
        </strong>
        @if ($mobileItems->isNotEmpty())
          <span class="rounded-full bg-indigo-600 px-2 py-0.5 text-[10px] font-semibold text-white">
            {{ $mobileItems->count() }} {{ __('records') }}
          </span>
        @endif
      </div>

      <a
        href="{{ route('journal.settings.mobile.index', ['slug' => $entry->journal->slug]) }}"
        class="text-[11px] font-medium text-indigo-700 hover:underline dark:text-indigo-300"
      >
        {{ __('Mobile Agent Settings') }} &rarr;
      </a>
    </div>

    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
      @if ($digital !== null && $digital->screen_time_minutes !== null)
        <div class="rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
          <div class="font-semibold text-gray-800 dark:text-gray-200">⏱️ {{ __('Screen Time & Digital Activity') }}</div>
          <p class="mt-1 text-gray-600 dark:text-gray-300">
            {{ __('Total screen time:') }} <strong>{{ $digital->screen_time_minutes }} min</strong>
            @if ($digital->social_media_minutes) &middot; Social: {{ $digital->social_media_minutes }}m @endif
            @if ($digital->video_minutes) &middot; Video: {{ $digital->video_minutes }}m @endif
            @if ($digital->music_minutes) &middot; Music: {{ $digital->music_minutes }}m @endif
            @if ($digital->gaming_minutes) &middot; Gaming: {{ $digital->gaming_minutes }}m @endif
          </p>
        </div>
      @endif

      @if ($dayEvents->isNotEmpty())
        <div class="rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
          <div class="font-semibold text-gray-800 dark:text-gray-200">📅 {{ __('Events & Appointments') }} ({{ $dayEvents->count() }})</div>
          <ul class="mt-1 space-y-0.5 text-gray-600 dark:text-gray-300">
            @foreach ($dayEvents->take(5) as $ev)
              <li>
                <strong>{{ $ev->name }}</strong>
                @if ($ev->duration_minutes) ({{ $ev->duration_minutes }}m) @endif
              </li>
            @endforeach
          </ul>
        </div>
      @endif

      @if ($healthMetrics->isNotEmpty())
        <div class="rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
          <div class="font-semibold text-gray-800 dark:text-gray-200">❤️ {{ __('Health Connect & Biometrics') }}</div>
          <ul class="mt-1 space-y-0.5 text-gray-600 dark:text-gray-300">
            @foreach ($healthMetrics->take(6) as $hm)
              <li><strong>{{ ucfirst(str_replace('_', ' ', $hm->metric_type)) }}:</strong> {{ $hm->value }} {{ $hm->unit }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      @foreach ($mobileItems->groupBy('collector_id') as $collectorId => $items)
        <div class="rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
          <div class="font-semibold text-gray-800 dark:text-gray-200">
            @switch($collectorId)
              @case('call_logs') 📞 {{ __('Phone Calls') }} @break
              @case('sms_messages') 💬 {{ __('SMS Messages') }} @break
              @case('whatsapp_communications') 🟢 {{ __('WhatsApp') }} @break
              @case('messaging_notifications') 🔔 {{ __('Messaging & Email') }} @break
              @case('gps_location') 📍 {{ __('Locations & GPS') }} @break
              @case('personal_media') 🖼️ {{ __('Photos & Media (EXIF)') }} @break
              @case('financial_notifications') 💳 {{ __('Payment Alerts') }} @break
              @case('calendar_events') 🗓️ {{ __('Device Calendar') }} @break
              @default 📱 {{ ucfirst(str_replace('_', ' ', (string) $collectorId)) }}
            @endswitch
            <span class="ml-1 text-gray-500">({{ $items->count() }})</span>
          </div>

          <ul class="mt-1 space-y-1 text-gray-600 dark:text-gray-300">
            @foreach ($items->take(6) as $item)
              @php
                $p = is_array($item->payload) ? $item->payload : [];
                $timeLabel = $item->occurred_at?->format('H:i');
                $speaker = $p['contact_name'] ?? $p['sender'] ?? null;
                $lineText = $p['summary']
                    ?? $p['title']
                    ?? (is_string($speaker) && isset($p['message_excerpt']) ? ($speaker.': '.\Illuminate\Support\Str::limit((string) $p['message_excerpt'], 80)) : null)
                    ?? (isset($p['message_excerpt']) ? \Illuminate\Support\Str::limit((string) $p['message_excerpt'], 80) : null)
                    ?? $speaker
                    ?? $p['place_name']
                    ?? (isset($p['latitude'], $p['longitude']) ? sprintf('GPS %.4f, %.4f', (float) $p['latitude'], (float) $p['longitude']) : null)
                    ?? $p['filename']
                    ?? $p['description']
                    ?? $item->event_id;
              @endphp
              <li class="truncate">
                @if ($timeLabel)
                  <span class="font-mono text-[11px] text-gray-400">{{ $timeLabel }}</span>
                @endif
                <span>{{ $lineText }}</span>
              </li>
            @endforeach
            @if ($items->count() > 6)
              <li class="text-[11px] italic text-gray-400">+{{ $items->count() - 6 }} {{ __('more records') }}</li>
            @endif
          </ul>
        </div>
      @endforeach
    </div>
  </div>
@endif
