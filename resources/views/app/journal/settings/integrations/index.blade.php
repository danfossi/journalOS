<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Support\Collection<int, \App\Models\JournalConnector> $connectors
 * @var array<string, array<string, mixed>> $providers
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Data Connectors & Imports') }}
  </x-slot>

  <x-breadcrumb :items="[
    ['label' => __('Dashboard'), 'route' => route('journal.index')],
    ['label' => $journal->name, 'route' => route('journal.show', ['slug' => $journal->slug])],
    ['label' => __('Settings'), 'route' => route('journal.settings.modules.index', ['slug' => $journal->slug])],
    ['label' => __('Integrations & Imports')]
  ]" />

  <div class="grid grow bg-gray-50 sm:grid-cols-[220px_1fr] dark:bg-gray-950">
    @include('app.journal.settings.partials.sidebar', ['journal' => $journal])

    <section class="p-4 sm:p-8">
      <div class="mx-auto max-w-4xl space-y-6 rounded-lg border border-gray-200 bg-white p-6 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div>
          <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('Modular Data Ingestion & Connectors') }}</h1>
          <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __('Ingest historical personal data from WhatsApp (.zip / .txt), CSV, JSON, Apple Health / Health Connect XML, PDF documents, Google Maps Timeline JSON, Calendar .ics exports, or signed Webhooks with SHA-256 deduplication and full provenance.') }}
          </p>
        </div>

        @if (session('status'))
          <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
            {{ session('status') }}
          </div>
        @endif

        @if (session('webhook_secret_created'))
          <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950 dark:border-amber-700 dark:bg-amber-950/70 dark:text-amber-100">
            <strong>{{ __('Webhook Secret (Save Now — Shown Once):') }}</strong>
            <code class="mt-1 block break-all font-mono select-all">{{ session('webhook_secret_created') }}</code>
          </div>
        @endif

        <!-- Create Connector -->
        <form method="POST" action="{{ route('journal.settings.integrations.store', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-lg border border-gray-200 p-4 text-xs dark:border-gray-700">
          @csrf
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Configure New Connector') }}</h2>
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <select name="provider_key" class="rounded-md border border-gray-300 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
              @foreach ($providers as $pk => $pmeta)
                <option value="{{ $pk }}">{{ __($pmeta['name']) }}</option>
              @endforeach
            </select>
            <input type="text" name="name" required placeholder="{{ __('Connector label (e.g. Google Maps Archive)') }}" class="rounded-md border border-gray-300 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 font-semibold text-white hover:bg-indigo-500">{{ __('Add Connector') }}</button>
          </div>
        </form>

        <!-- Configured Connectors -->
        <div class="space-y-3">
          @forelse ($connectors as $conn)
            <div class="space-y-3 rounded-lg border border-gray-200 p-4 text-xs dark:border-gray-700">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <strong class="text-sm text-gray-900 dark:text-gray-100">{{ $conn->name }}</strong>
                  <span class="ml-1.5 rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[10px] dark:bg-gray-800">{{ $conn->provider_key }}</span>
                  <p class="mt-0.5 text-gray-500">
                    {{ __('Total imported:') }} <strong>{{ $conn->items_imported_total }}</strong>
                    &middot; {{ __('Last sync:') }} {{ $conn->last_synced_at?->format('Y-m-d H:i') ?? __('Never') }}
                  </p>
                  @if ($conn->provider_key === 'incoming_webhook')
                    <p class="mt-1 font-mono text-[11px] text-indigo-600 dark:text-indigo-300">
                      POST {{ url('/api/webhooks/connectors/' . $conn->id) }} (Header: <code>X-Webhook-Secret</code>)
                    </p>
                  @endif
                </div>

                <form method="POST" action="{{ route('journal.settings.integrations.destroy', ['slug' => $journal->slug, 'connector' => $conn->id]) }}">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="cursor-pointer rounded border border-rose-200 px-2.5 py-1 text-rose-600 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300">{{ __('Delete') }}</button>
                </form>
              </div>

              @if ($conn->provider_key !== 'incoming_webhook')
                <form method="POST" action="{{ route('journal.settings.integrations.ingest', ['slug' => $journal->slug, 'connector' => $conn->id]) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 pt-2 dark:border-gray-800">
                  @csrf
                  <div class="flex flex-wrap items-center gap-2">
                    <input type="file" name="import_file" @if ($conn->provider_key === 'whatsapp_zip') accept=".zip,.txt,application/zip,text/plain" @endif required class="text-xs" />
                    <button type="submit" class="cursor-pointer rounded bg-gray-900 px-3 py-1 font-medium text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">{{ __('Upload & Ingest') }}</button>
                  </div>
                  @if ($conn->provider_key === 'whatsapp_zip')
                    <label class="flex items-start gap-2 text-[11px] text-gray-600 dark:text-gray-300">
                      <input type="checkbox" name="run_ai_synthesis" value="1" checked class="mt-0.5 rounded border-gray-300 text-indigo-600" />
                      <span>
                        {{ __('Analyze with AI & generate Review Inbox drafts (safe — never overwrites existing notes without approval)') }}
                        · <a href="{{ route('journal.syntheses.index', ['slug' => $journal->slug]) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Open Review Inbox →') }}</a>
                      </span>
                    </label>
                    <p class="text-[10px] text-gray-500 dark:text-gray-400">
                      {{ __('Exported WhatsApp .zip/.txt chats are saved verbatim into Raw Evidence with SHA-256 deduplication so both the internal AI synthesizer and external LLM/MCP agents can read and verify every message.') }}
                    </p>
                  @endif
                </form>
              @endif
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No connectors configured yet.') }}</p>
          @endforelse
        </div>
      </div>
    </section>
  </div>
</x-app-layout>
