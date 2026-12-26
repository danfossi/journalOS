<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Support\Collection<int, \App\Models\MobileDevice> $devices
 * @var array<string, array<string, mixed>> $collectors
 * @var string $apiBaseUrl
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Android Mobile Agent') }}
  </x-slot>

  <x-breadcrumb :items="[
    ['label' => __('Dashboard'), 'route' => route('journal.index')],
    ['label' => $journal->name, 'route' => route('journal.show', ['slug' => $journal->slug])],
    ['label' => __('Settings'), 'route' => route('journal.settings.modules.index', ['slug' => $journal->slug])],
    ['label' => __('Android Mobile Agent')]
  ]" />

  <div class="grid grow bg-gray-50 sm:grid-cols-[220px_1fr] dark:bg-gray-950">
    @include('app.journal.settings.partials.sidebar', ['journal' => $journal])

    <section class="p-4 sm:p-8">
      <div class="mx-auto max-w-4xl space-y-6 rounded-lg border border-gray-200 bg-white p-6 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div>
          <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('Android Mobile Agent & Native Collectors') }}</h1>
          <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __('Pair Android devices, control per-collector permissions and AI processing consent, inspect offline sync checkpoints, or revoke access immediately.') }}
          </p>
          <p class="mt-2 font-mono text-xs text-indigo-700 dark:text-indigo-300">
            {{ __('Mobile API Base URL:') }} {{ $apiBaseUrl }}
          </p>
        </div>

        @if (session('status'))
          <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
            {{ session('status') }}
          </div>
        @endif

        @if (session('paired_device_token'))
          <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950/70 dark:text-amber-100">
            <p class="font-semibold">{{ __('Device Token Issued (Copy to Android App Now — Shown Once)') }}</p>
            <p class="mt-1 text-xs">{{ __('Device UID:') }} <code class="font-mono">{{ session('paired_device_uid') }}</code></p>
            <code class="mt-2 block break-all rounded bg-white px-3 py-2 font-mono text-xs text-gray-900 ring-1 ring-amber-300 select-all dark:bg-gray-900 dark:text-amber-100 dark:ring-amber-700">{{ session('paired_device_token') }}</code>
          </div>
        @endif

        <!-- AI Daily Synthesis Mode & Noise Control -->
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-900/70 dark:bg-indigo-950/30">
          <div>
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('AI Daily Synthesis Mode') }}</h2>
            <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
              {{ __('Choose whether daily smartphone rationalization creates drafts for review or auto-applies non-destructively.') }}
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('journal.syntheses.mode', ['slug' => $journal->slug]) }}" class="flex items-center gap-1.5">
              @csrf
              @method('PUT')
              <select name="mobile_synthesis_mode" class="rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">
                <option value="review_required" @selected(($journal->mobile_synthesis_mode ?? 'review_required') === 'review_required')>{{ __('Mode: Review Inbox') }}</option>
                <option value="auto_apply" @selected(($journal->mobile_synthesis_mode ?? 'review_required') === 'auto_apply')>{{ __('Mode: Auto-Apply') }}</option>
              </select>
              <button type="submit" class="cursor-pointer rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
                {{ __('Save Mode') }}
              </button>
            </form>
            <form method="POST" action="{{ route('journal.syntheses.purge-noise', ['slug' => $journal->slug]) }}">
              @csrf
              <button type="submit" class="cursor-pointer rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/60 dark:text-rose-200">
                🧹 {{ __('Purge Spam & OTP Noise') }}
              </button>
            </form>
            <a href="{{ route('journal.syntheses.index', ['slug' => $journal->slug]) }}" class="rounded-md border border-indigo-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50 dark:border-indigo-700 dark:bg-gray-900 dark:text-indigo-300">
              {{ __('Open Review Inbox') }} &rarr;
            </a>
          </div>
        </div>

        <!-- Pair New Android Device -->
        <form method="POST" action="{{ route('journal.settings.mobile.store', ['slug' => $journal->slug]) }}" class="space-y-4 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
          @csrf
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Pair New Android Device') }}</h2>
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Device Name') }}</label>
              <input type="text" name="name" required placeholder="Pixel 9 Pro" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Device UID (optional)') }}</label>
              <input type="text" name="device_uid" placeholder="{{ __('Auto-generated if blank') }}" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Retention Days (optional)') }}</label>
              <input type="number" name="retention_days" min="7" placeholder="{{ __('Keep indefinitely') }}" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            </div>
          </div>

          <div>
            <p class="mb-2 text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Authorized Collectors (Least-Privilege)') }}</p>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
              @foreach ($collectors as $cid => $meta)
                <label class="flex items-start gap-2 rounded border border-gray-200 p-2 text-xs dark:border-gray-700">
                  <input type="checkbox" name="enabled_collectors[]" value="{{ $cid }}" checked class="mt-0.5 rounded border-gray-300 text-indigo-600" />
                  <span>
                    <strong class="font-medium text-gray-900 dark:text-gray-100">{{ __((string) $meta['name']) }}</strong>
                    <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ __((string) $meta['description']) }}</span>
                  </span>
                </label>
              @endforeach
            </div>
          </div>

          <label class="flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300">
            <input type="checkbox" name="ai_processing_consent" value="1" checked class="rounded border-gray-300 text-indigo-600" />
            {{ __('Allow AI Memory & Intelligence Engine processing on evidence from this device') }}
          </label>

          <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Register Device & Generate Token') }}
          </button>
        </form>

        <!-- Registered Devices -->
        <div class="space-y-4">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Registered Devices (:count)', ['count' => $devices->count()]) }}</h2>

          @forelse ($devices as $dev)
            <div class="space-y-3 rounded-lg border border-gray-200 p-4 text-xs dark:border-gray-700">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <span class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $dev->name }}</span>
                  <code class="ml-1.5 rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-gray-800">{{ $dev->device_uid }}</code>
                  <span class="ml-1.5 rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase {{ $dev->isRevoked() ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' }}">
                    {{ $dev->status }}
                  </span>
                  <p class="mt-0.5 text-gray-500 dark:text-gray-400">
                    {{ __('Evidence items:') }} <strong>{{ $dev->evidence_items_count ?? 0 }}</strong>
                    &middot; {{ __('Last sync:') }} {{ $dev->last_synced_at?->format('Y-m-d H:i') ?? __('Never') }}
                    &middot; {{ __('OS / App:') }} {{ $dev->os_version ?? 'Android' }} / {{ $dev->app_version ?? 'v1' }}
                  </p>
                </div>

                <div class="flex items-center gap-2">
                  @if (!$dev->isRevoked())
                    <form method="POST" action="{{ route('journal.settings.mobile.revoke', ['slug' => $journal->slug, 'device' => $dev->id]) }}" onsubmit="return confirm('{{ __('Revoke this device token immediately?') }}')">
                      @csrf
                      <button type="submit" class="cursor-pointer rounded border border-rose-300 bg-rose-50 px-2.5 py-1 font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
                        {{ __('Revoke Device') }}
                      </button>
                    </form>
                  @endif

                  <form method="POST" action="{{ route('journal.settings.mobile.purge', ['slug' => $journal->slug, 'device' => $dev->id]) }}" onsubmit="return confirm('{{ __('Delete all mobile evidence collected by this device and invalidate derived assertions?') }}')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="cursor-pointer rounded border border-gray-300 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300">
                      {{ __('Purge Evidence') }}
                    </button>
                  </form>
                </div>
              </div>

              @if (!$dev->isRevoked())
                <form method="POST" action="{{ route('journal.settings.mobile.collectors', ['slug' => $journal->slug, 'device' => $dev->id]) }}" class="space-y-2 border-t border-gray-100 pt-3 dark:border-gray-800">
                  @csrf
                  @method('PUT')
                  <div class="flex flex-wrap gap-2">
                    @foreach ($collectors as $cid => $meta)
                      <label class="inline-flex items-center gap-1.5 rounded bg-gray-50 px-2 py-1 dark:bg-gray-800">
                        <input type="checkbox" name="enabled_collectors[]" value="{{ $cid }}" @checked($dev->isCollectorEnabled($cid)) class="rounded border-gray-300 text-indigo-600" />
                        <span>{{ __((string) $meta['name']) }}</span>
                      </label>
                    @endforeach
                  </div>
                  <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <label class="inline-flex items-center gap-1.5">
                      <input type="checkbox" name="ai_processing_consent" value="1" @checked($dev->ai_processing_consent) class="rounded border-gray-300 text-indigo-600" />
                      <span>{{ __('AI Processing Consent') }}</span>
                    </label>
                    <button type="submit" class="cursor-pointer rounded bg-gray-900 px-2.5 py-1 font-medium text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">
                      {{ __('Save Collector Rules') }}
                    </button>
                  </div>
                </form>
              @endif
            </div>
            @empty
              <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('No mobile devices paired yet.') }}</p>
            @endforelse
          </div>

          @if (! empty($collectorCounts))
            <div class="space-y-3 border-t border-gray-200 pt-5 dark:border-gray-700">
              <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Synced Evidence by Collector') }}</h2>
              <div class="flex flex-wrap gap-2 text-xs">
                @foreach ($collectorCounts as $cid => $cnt)
                  <span class="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1 font-medium text-indigo-900 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
                    {{ isset($collectors[$cid]['name']) ? __((string) $collectors[$cid]['name']) : $cid }}: <strong>{{ $cnt }}</strong>
                  </span>
                @endforeach
              </div>

              @if ($recentEvidence->isNotEmpty())
                <h3 class="pt-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Latest 20 Synced Smartphone Records') }}</h3>
                <div class="divide-y divide-gray-100 rounded-lg border border-gray-200 text-xs dark:divide-gray-800 dark:border-gray-700">
                  @foreach ($recentEvidence as $ev)
                    @php
                      $p = is_array($ev->payload) ? $ev->payload : [];
                      $speaker = $p['contact_name'] ?? $p['sender'] ?? null;
                      $summary = $p['summary']
                          ?? $p['title']
                          ?? (is_string($speaker) && isset($p['message_excerpt']) ? ($speaker.': '.\Illuminate\Support\Str::limit((string) $p['message_excerpt'], 80)) : null)
                          ?? $p['place_name']
                          ?? $speaker
                          ?? $p['filename']
                          ?? $ev->event_id;
                      $entry = $ev->journalEntry;
                    @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                      <div class="min-w-0 flex-1 truncate">
                        <span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[10px] dark:bg-gray-800">{{ $ev->collector_id }}</span>
                        <span class="ml-1.5 text-gray-800 dark:text-gray-200">{{ $summary }}</span>
                      </div>
                      <div class="flex items-center gap-2 text-[11px] text-gray-500">
                        <span>{{ $ev->occurred_at?->format('Y-m-d H:i') }}</span>
                        @if ($entry)
                          <a href="{{ route('journal.entry.show', ['slug' => $journal->slug, 'year' => $entry->year, 'month' => $entry->month, 'day' => $entry->day]) }}" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">
                            {{ __('Open Day') }} &rarr;
                          </a>
                        @endif
                      </div>
                    </div>
                  @endforeach
                </div>
              @endif
            </div>
          @endif
        </div>
    </section>
  </div>
</x-app-layout>
