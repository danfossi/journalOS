<?php
/**
 * @var \App\Models\JournalEntry $entry
 */

$entry->loadMissing([
    'mobileEvidenceItems' => static fn ($q) => $q->orderByDesc('occurred_at')->limit(50),
    'attachments' => static fn ($q) => $q->orderByDesc('taken_at')->orderByDesc('id'),
    'moduleDigitalActivity',
    'healthMetrics' => static fn ($q) => $q->orderByDesc('measured_at')->limit(20),
    'lifeEvents' => static fn ($q) => $q->whereNull('merged_into_event_id')->orderBy('started_at'),
]);

$mobileItems = $entry->mobileEvidenceItems;
$entryAttachments = $entry->attachments;
$digital = $entry->moduleDigitalActivity;
$healthMetrics = $entry->healthMetrics;
$dayEvents = $entry->lifeEvents;

$dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
$pendingDraft = \App\Models\JournalDaySynthesis::query()
    ->where('journal_id', $entry->journal_id)
    ->whereDate('synthesis_date', $dateStr)
    ->where('status', \App\Models\JournalDaySynthesis::STATUS_PENDING_REVIEW)
    ->latest('id')
    ->first();

$unsynthesizedCount = $mobileItems->whereNull('synthesized_at')->count();

$hasAnyAutoData = $pendingDraft !== null
    || $mobileItems->isNotEmpty()
    || $entryAttachments->isNotEmpty()
    || ($digital !== null && $digital->screen_time_minutes !== null)
    || $healthMetrics->isNotEmpty()
    || $dayEvents->isNotEmpty();
?>

@if ($hasAnyAutoData)
  <div class="space-y-3 text-xs">
    @if ($pendingDraft !== null)
      @php
        $draftMods = is_array($pendingDraft->proposed_modules) ? $pendingDraft->proposed_modules : [];
        $draftEvts = is_array($pendingDraft->proposed_events) ? $pendingDraft->proposed_events : [];
      @endphp
      <div class="rounded-xl border border-amber-300 bg-amber-50/70 p-4 shadow-2xs dark:border-amber-800/80 dark:bg-amber-950/35">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span class="text-base">✨</span>
            <strong class="text-sm font-semibold text-amber-950 dark:text-amber-100">
              {{ __('AI Daily Synthesis Proposal (Pending Review)') }}
            </strong>
            <span class="rounded bg-amber-200/80 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-amber-900 dark:bg-amber-900 dark:text-amber-100">
              {{ $pendingDraft->source_engine }}
            </span>
          </div>

          <div class="flex items-center gap-2">
            <form method="POST" action="{{ route('journal.syntheses.generate', ['slug' => $entry->journal->slug]) }}">
              @csrf
              <input type="hidden" name="date" value="{{ $dateStr }}" />
              <button type="submit" class="cursor-pointer rounded-md border border-indigo-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-50 dark:border-indigo-800 dark:bg-gray-900 dark:text-indigo-300">
                🔄 {{ __('Regenerate') }}
              </button>
            </form>
            <form method="POST" action="{{ route('journal.syntheses.reject', ['slug' => $entry->journal->slug, 'synthesis' => $pendingDraft->id]) }}">
              @csrf
              <button type="submit" class="cursor-pointer rounded-md border border-gray-300 bg-white px-2.5 py-1 text-[11px] font-medium text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                🗑️ {{ __('Discard') }}
              </button>
            </form>
          </div>
        </div>

        <form method="POST" action="{{ route('journal.syntheses.approve', ['slug' => $entry->journal->slug, 'synthesis' => $pendingDraft->id]) }}" class="mt-3 space-y-2.5">
          @csrf
          <textarea
            name="notes"
            rows="3"
            class="w-full rounded-lg border border-amber-200 bg-white p-2.5 text-sm text-gray-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-amber-800/70 dark:bg-gray-950 dark:text-gray-100"
          >{{ $pendingDraft->proposed_notes }}</textarea>

          @if ($draftMods !== [] || $draftEvts !== [])
            <div class="flex flex-wrap gap-1.5 text-[11px]">
              @foreach (array_keys($draftMods) as $modKey)
                <span class="rounded border border-indigo-200 bg-white px-2 py-0.5 font-medium text-indigo-800 dark:border-indigo-800 dark:bg-gray-900 dark:text-indigo-200">
                  {{ __('Module:') }} {{ $modKey }}
                </span>
              @endforeach
              @foreach ($draftEvts as $ev)
                <span class="rounded border border-amber-200 bg-white px-2 py-0.5 font-medium text-amber-800 dark:border-amber-800 dark:bg-gray-900 dark:text-amber-200">
                  {{ __('Event:') }} {{ is_array($ev) ? ($ev['name'] ?? 'Event') : 'Event' }}
                </span>
              @endforeach
            </div>
          @endif

          <div class="flex items-center justify-between gap-2">
            <a href="{{ route('journal.syntheses.index', ['slug' => $entry->journal->slug]) }}" class="text-[11px] font-medium text-amber-900 hover:underline dark:text-amber-200">
              {{ __('Open Review Inbox') }} &rarr;
            </a>
            <button type="submit" class="cursor-pointer rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">
              ✅ {{ __('Approve & Apply') }}
            </button>
          </div>
        </form>
      </div>
    @elseif ($unsynthesizedCount > 0)
      <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-indigo-200 bg-indigo-50/70 px-3.5 py-2.5 dark:border-indigo-900/70 dark:bg-indigo-950/35">
        <div class="flex items-center gap-2 text-indigo-950 dark:text-indigo-100">
          <span>📱</span>
          <span>
            <strong>{{ $unsynthesizedCount }}</strong> {{ __('raw smartphone signals ready for AI rationalization') }}
          </span>
        </div>
        <div class="flex items-center gap-2">
          <a href="{{ route('journal.syntheses.index', ['slug' => $entry->journal->slug]) }}" class="text-[11px] font-medium text-indigo-700 hover:underline dark:text-indigo-300">
            {{ __('Review Inbox') }}
          </a>
          <form method="POST" action="{{ route('journal.syntheses.generate', ['slug' => $entry->journal->slug]) }}">
            @csrf
            <input type="hidden" name="date" value="{{ $dateStr }}" />
            <button type="submit" class="cursor-pointer rounded-md bg-indigo-600 px-3 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500">
              ✨ {{ __('Synthesize Day') }}
            </button>
          </form>
        </div>
      </div>
    @endif

    @if ($entryAttachments->isNotEmpty())
      <div class="rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
        <div class="mb-2 flex items-center justify-between">
          <span class="font-semibold text-gray-800 dark:text-gray-200">
            🖼️ {{ __('Photos & Attachments') }} ({{ $entryAttachments->count() }})
          </span>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
          @foreach ($entryAttachments as $att)
            @php
              $attUrl = route('journal.attachments.show', ['slug' => $entry->journal->slug, 'attachment' => $att->id]);
            @endphp
            <a href="{{ $attUrl }}" target="_blank" rel="noopener noreferrer" class="group overflow-hidden rounded-lg border border-gray-200 bg-gray-50 hover:border-indigo-400 dark:border-gray-700 dark:bg-gray-950">
              @if (str_starts_with((string) $att->mime_type, 'image/'))
                <img src="{{ $attUrl }}" alt="{{ $att->caption ?? $att->original_filename }}" loading="lazy" class="h-28 w-full object-cover transition-transform group-hover:scale-105" />
              @else
                <div class="flex h-28 items-center justify-center text-2xl">📎</div>
              @endif
              <div class="truncate px-2 py-1 text-[11px] text-gray-700 dark:text-gray-300">
                {{ $att->caption ?? $att->original_filename }}
              </div>
            </a>
          @endforeach
        </div>
      </div>
    @endif

    @if ($mobileItems->isNotEmpty() || ($digital !== null && $digital->screen_time_minutes !== null) || $healthMetrics->isNotEmpty() || $dayEvents->isNotEmpty())
      <details class="mt-2 rounded-lg border border-gray-200 bg-white/80 dark:border-gray-800 dark:bg-gray-900/70">
        <summary class="flex cursor-pointer items-center justify-between gap-2 px-3.5 py-2 font-medium text-gray-700 select-none hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800/60">
          <span>
            🔍 {{ __('Verified Raw Smartphone Sources') }} ({{ $mobileItems->count() }})
          </span>
          <a
            href="{{ route('journal.settings.mobile.index', ['slug' => $entry->journal->slug]) }}"
            class="text-[11px] font-medium text-indigo-700 hover:underline dark:text-indigo-300"
            onclick="event.stopPropagation();"
          >
            {{ __('Mobile Agent Settings') }} &rarr;
          </a>
        </summary>

        <div class="grid grid-cols-1 gap-3 border-t border-gray-100 p-3 sm:grid-cols-2 dark:border-gray-800">
          @if ($digital !== null && $digital->screen_time_minutes !== null)
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 dark:border-gray-800 dark:bg-gray-950/60">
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
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 dark:border-gray-800 dark:bg-gray-950/60">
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
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 dark:border-gray-800 dark:bg-gray-950/60">
              <div class="font-semibold text-gray-800 dark:text-gray-200">❤️ {{ __('Health Connect & Biometrics') }}</div>
              <ul class="mt-1 space-y-0.5 text-gray-600 dark:text-gray-300">
                @foreach ($healthMetrics->take(6) as $hm)
                  <li><strong>{{ ucfirst(str_replace('_', ' ', $hm->metric_type)) }}:</strong> {{ $hm->value }} {{ $hm->unit }}</li>
                @endforeach
              </ul>
            </div>
          @endif

          @foreach ($mobileItems->groupBy('collector_id') as $collectorId => $items)
            <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 dark:border-gray-800 dark:bg-gray-950/60">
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

              <ul class="mt-1 space-y-1.5 text-gray-600 dark:text-gray-300">
                @foreach ($items->take(10) as $item)
                  @php
                    $p = is_array($item->payload) ? $item->payload : [];
                    $timeLabel = $item->occurred_at?->format('H:i');
                    $speaker = $p['contact_name'] ?? $p['sender'] ?? null;
                    $lineText = (is_string($speaker) && isset($p['message_excerpt']) ? ($speaker . ': ' . (string) $p['message_excerpt']) : null)
                        ?? $p['message_excerpt']
                        ?? $p['summary']
                        ?? $p['title']
                        ?? $speaker
                        ?? $p['place_name']
                        ?? (isset($p['latitude'], $p['longitude']) ? sprintf('GPS %.4f, %.4f', (float) $p['latitude'], (float) $p['longitude']) : null)
                        ?? $p['filename']
                        ?? $p['description']
                        ?? $item->event_id;
                    $mapsUrl = isset($p['latitude'], $p['longitude']) && is_numeric($p['latitude']) && is_numeric($p['longitude'])
                        ? sprintf('https://maps.google.com/?q=%s,%s', (string) $p['latitude'], (string) $p['longitude'])
                        : null;
                  @endphp
                  <li class="break-words rounded border border-gray-100 bg-white/70 px-2 py-1 dark:border-gray-800 dark:bg-gray-900/60">
                    @if ($timeLabel)
                      <span class="mr-1 font-mono text-[10px] text-gray-400">{{ $timeLabel }}</span>
                    @endif
                    <span class="whitespace-pre-wrap">{{ $lineText }}</span>
                    @if ($mapsUrl)
                      <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="ml-1 inline-block text-[10px] font-medium text-teal-700 hover:underline dark:text-teal-300">📍 Map</a>
                    @endif
                  </li>
                @endforeach
                @if ($items->count() > 10)
                  <li class="text-[11px] italic text-gray-400">+{{ $items->count() - 10 }} {{ __('more records') }}</li>
                @endif
              </ul>
            </div>
          @endforeach
        </div>
      </details>
    @endif
  </div>
@endif
