<?php

/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Support\Collection $accessLogs
 * @var bool $hasMoreAccessLogs
 * @var \Illuminate\Support\ViewErrorBag $errors
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('LLM access') }}
  </x-slot>

  <x-breadcrumb :items="[
    ['label' => __('Dashboard'), 'route' => route('journal.index')],
    ['label' => $journal->name, 'route' => route('journal.show', ['slug' => $journal->slug]) ],
    ['label' => __('Settings'), 'route' => route('journal.settings.modules.index', ['slug' => $journal->slug])],
    ['label' => __('LLM access')]
  ]" />

  <div class="grid grow bg-gray-50 sm:grid-cols-[220px_1fr] dark:bg-gray-950">
    @include('app.journal.settings.partials.sidebar', ['journal' => $journal])

    <section class="p-4 sm:p-8">
      <div id="llm-content" class="mx-auto flex max-w-2xl flex-col gap-y-8 sm:px-0">
        <x-box padding="p-0">
          <x-slot:title>
            {{ __('LLM access') }}
          </x-slot>

          <x-slot:description>
            {{ __('You can connect your journal to an LLM like ChatGPT or Claude via HTTP endpoints or MCP. Choose read-only mode to query entries in Markdown, or read and write mode to also let the LLM create and update notes and modules. Keep your access key private.') }}
          </x-slot>

          <x-form method="put" x-target="llm-access-form llm-access-key notifications" x-target.back="llm-access-form llm-access-key" id="llm-access-form" :action="route('journal.settings.llm.update', ['slug' => $journal->slug])">
            <div class="grid grid-cols-3 items-center rounded-t-lg border-b border-gray-200 p-3 last:rounded-b-lg hover:bg-blue-50 dark:border-gray-700 dark:hover:bg-gray-800">
              <p class="col-span-2 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('LLM access mode') }}</p>
              <div class="col-span-1 w-full justify-self-end">
                <x-select id="llm_access_mode" name="llm_access_mode" :options="[
                  \App\Enums\LlmAccessMode::NONE->value => __('Disabled'),
                  \App\Enums\LlmAccessMode::READ->value => __('Read-only'),
                  \App\Enums\LlmAccessMode::READ_WRITE->value => __('Read and write'),
                ]" :selected="old('llm_access_mode', $journal->llmAccessMode()->value)" required :error="$errors->get('llm_access_mode')" />
              </div>
            </div>

            <!-- actions -->
            <div class="flex items-center justify-end p-3">
              <x-button>{{ __('Save') }}</x-button>
            </div>
          </x-form>
        </x-box>

        <div id="llm-access-key">
          @if ($journal->canLlmRead() && $journal->llm_access_key)
            @php
              $llmBaseUrl = url('/llm');
              $llmInstructionsUrl = route('llm.journal.schema', ['accessKey' => $journal->llm_access_key]);
              $llmMcpUrl = route('llm.mcp', ['accessKey' => $journal->llm_access_key]);
            @endphp
            <x-box padding="p-0">
              <x-slot:title>
                {{ __('Access key') }}
              </x-slot>

              <x-slot:description>
                @if ($journal->canLlmWrite())
                  {{ __('Keep this key private. Anyone with it can read and modify your journal entries.') }}
                @else
                  {{ __('Keep this key private. Anyone with it can access your data in read-only mode.') }}
                @endif
              </x-slot>

              <div class="flex items-center gap-x-2 p-4" x-data="{
                copied: false,
                copyToClipboard() {
                  const el = document.createElement('textarea')
                  el.value = '{{ $journal->llm_access_key }}'
                  document.body.appendChild(el)
                  el.select()
                  document.execCommand('copy')
                  document.body.removeChild(el)

                  this.copied = true
                  setTimeout(() => {
                    this.copied = false
                  }, 2000)
                },
              }">
                <code class="flex-1 break-all">{{ $journal->llm_access_key }}</code>
                <button type="button" @click="copyToClipboard()" class="inline-flex items-center rounded-md border border-green-200 bg-white px-3 py-2 text-sm font-semibold text-green-600 shadow-sm hover:bg-green-50 focus:ring-2 focus:ring-green-500 focus:ring-offset-2 focus:outline-none dark:border-green-700 dark:bg-gray-900 dark:text-green-300 dark:hover:bg-gray-800">
                  <x-phosphor-check x-show="copied" class="mr-1 h-4 w-4" />
                  <x-phosphor-copy x-show="!copied" class="mr-1 h-4 w-4" />
                  <span x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy') }}'"></span>
                </button>
              </div>

              <div class="border-t border-gray-200 p-4 dark:border-gray-700">
                <p class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('LLM instructions URL') }}</p>
                <p class="mb-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Share this URL with your LLM so it immediately discovers your access mode, read/write endpoints, MCP tools, and allowed module values.') }}</p>
                <div class="flex items-center gap-x-2" x-data="{
                  copied: false,
                  copyGuideUrl() {
                    const el = document.createElement('textarea')
                    el.value = '{{ $llmInstructionsUrl }}'
                    document.body.appendChild(el)
                    el.select()
                    document.execCommand('copy')
                    document.body.removeChild(el)

                    this.copied = true
                    setTimeout(() => {
                      this.copied = false
                    }, 2000)
                  },
                }">
                  <code class="flex-1 rounded-lg border border-gray-200 p-2 text-xs break-all dark:border-gray-700">{{ $llmInstructionsUrl }}</code>
                  <button type="button" @click="copyGuideUrl()" class="inline-flex items-center rounded-md border border-green-200 bg-white px-3 py-2 text-sm font-semibold text-green-600 shadow-sm hover:bg-green-50 focus:ring-2 focus:ring-green-500 focus:ring-offset-2 focus:outline-none dark:border-green-700 dark:bg-gray-900 dark:text-green-300 dark:hover:bg-gray-800">
                    <x-phosphor-check x-show="copied" class="mr-1 h-4 w-4" />
                    <x-phosphor-copy x-show="!copied" class="mr-1 h-4 w-4" />
                    <span x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy') }}'"></span>
                  </button>
                </div>
              </div>

              <div class="border-t border-gray-200 p-4 dark:border-gray-700">
                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('MCP endpoint (Streamable HTTP)') }}</p>
                <div class="flex items-center gap-x-2" x-data="{
                  copied: false,
                  copyMcpUrl() {
                    const el = document.createElement('textarea')
                    el.value = '{{ $llmMcpUrl }}'
                    document.body.appendChild(el)
                    el.select()
                    document.execCommand('copy')
                    document.body.removeChild(el)

                    this.copied = true
                    setTimeout(() => {
                      this.copied = false
                    }, 2000)
                  },
                }">
                  <code class="flex-1 rounded-lg border border-gray-200 p-2 text-xs break-all dark:border-gray-700">{{ $llmMcpUrl }}</code>
                  <button type="button" @click="copyMcpUrl()" class="inline-flex items-center rounded-md border border-green-200 bg-white px-3 py-2 text-sm font-semibold text-green-600 shadow-sm hover:bg-green-50 focus:ring-2 focus:ring-green-500 focus:ring-offset-2 focus:outline-none dark:border-green-700 dark:bg-gray-900 dark:text-green-300 dark:hover:bg-gray-800">
                    <x-phosphor-check x-show="copied" class="mr-1 h-4 w-4" />
                    <x-phosphor-copy x-show="!copied" class="mr-1 h-4 w-4" />
                    <span x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy') }}'"></span>
                  </button>
                </div>
              </div>

              <div class="border-t border-gray-200 p-4 dark:border-gray-700">
                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Access your journal entries by using the following URL structure:') }}</p>

                <ul class="space-y-2 font-mono text-xs">
                  <li class="rounded-lg border border-gray-200 p-2 break-all dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}</li>
                  <li class="rounded-lg border border-gray-200 p-2 break-all dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}</li>
                  @if ($journal->canLlmWrite())
                    <li class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 break-all dark:border-amber-800 dark:bg-amber-950/30">PUT {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}</li>
                    <li class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 break-all dark:border-amber-800 dark:bg-amber-950/30">PUT {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}/notes</li>
                    <li class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 break-all dark:border-amber-800 dark:bg-amber-950/30">PUT {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}/modules/{module}</li>
                  @endif
                </ul>

                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                  <x-link href="{{ route('marketing.docs.concepts.llm') }}" target="_blank">{{ __('Read the full LLM & MCP documentation') }}</x-link>
                </p>
              </div>
            </x-box>
          @endif
        </div>

        <div class="mt-4">
          <x-box padding="p-0">
            <x-slot:title>
              {{ __('Access history') }}
            </x-slot>

            <x-slot:description>
              {{ __('We keep track of each LLM access to help you monitor usage.') }}
            </x-slot>

            @forelse ($accessLogs as $log)
              @php
                if ($log->requested_year !== null) {
                  $requestedDate = sprintf('%04d', $log->requested_year);
                  if ($log->requested_month !== null) {
                    $requestedDate .= '-' . sprintf('%02d', $log->requested_month);
                  }
                  if ($log->requested_day !== null) {
                    $requestedDate .= '-' . sprintf('%02d', $log->requested_day);
                  }
                } else {
                  $requestedDate = __('Schema');
                }
                $isWrite = $log->action === \App\Enums\LlmAccessAction::WRITE;
              @endphp

              <div class="flex items-center justify-between border-b border-gray-200 p-3 text-sm first:rounded-t-lg last:rounded-b-lg last:border-b-0 hover:bg-blue-50 dark:border-gray-700 dark:hover:bg-gray-800">
                <div class="flex items-center gap-3">
                  <x-phosphor-pulse class="size-3 min-w-3 text-zinc-600 dark:text-zinc-400" />
                  <div class="flex flex-col gap-y-2">
                    <div class="flex items-center gap-2">
                      @if ($isWrite)
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-900/40 dark:text-amber-200">{{ __('Write') }}</span>
                      @else
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ __('Read') }}</span>
                      @endif
                      <p class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $requestedDate }}</p>
                    </div>
                    <p class="font-mono text-xs break-all">{{ $log->request_url }}</p>
                  </div>
                </div>

                <x-tooltip text="{{ $log->created_at->format('Y-m-d H:i:s') }}">
                  <p class="font-mono text-xs">{{ $log->created_at->diffForHumans() }}</p>
                </x-tooltip>
              </div>
            @empty
              <p class="p-3 text-sm text-gray-600 dark:text-gray-300">{{ __('No LLM accesses yet.') }}</p>
            @endforelse

            @if ($hasMoreAccessLogs)
              <div class="flex justify-center rounded-b-lg p-3 text-sm">
                <x-link href="{{ route('journal.settings.llm.logs.index', ['slug' => $journal->slug]) }}" class="text-center">{{ __('View more') }}</x-link>
              </div>
            @endif
          </x-box>
        </div>
      </div>
    </section>
  </div>
</x-app-layout>
