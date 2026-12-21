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

        <!-- Local LLM for Life Intelligence (Ollama / OpenAI-compatible) -->
        <div
          id="local-llm-settings"
          x-data="{
            provider: @js(old('local_llm_provider', $journal->local_llm_provider ?: 'ollama')),
            endpoint: @js(old('local_llm_endpoint', $journal->local_llm_endpoint ?? 'http://127.0.0.1:11434')),
            model: @js(old('local_llm_model', $journal->local_llm_model ?? '')),
            apiKey: '',
            testing: false,
            testOk: null,
            testMsg: '',
            models: [],
            async testConnection() {
              this.testing = true;
              this.testOk = null;
              this.testMsg = '';
              try {
                const res = await fetch('{{ route('journal.settings.llm.local.test', ['slug' => $journal->slug]) }}', {
                  method: 'POST',
                  headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '{{ csrf_token() }}',
                  },
                  body: JSON.stringify({
                    local_llm_provider: this.provider,
                    local_llm_endpoint: this.endpoint,
                    local_llm_api_key: this.apiKey || null,
                  }),
                });
                const data = await res.json();
                this.testOk = Boolean(data.ok);
                this.testMsg = data.message || (res.ok ? '{{ __('Connected') }}' : '{{ __('Connection failed') }}');
                this.models = Array.isArray(data.models) ? data.models : [];
                if (this.testOk && !this.model && this.models.length > 0) {
                  this.model = this.models[0];
                }
              } catch (e) {
                this.testOk = false;
                this.testMsg = '{{ __('Request error while testing local LLM connection.') }}';
              } finally {
                this.testing = false;
              }
            }
          }"
        >
          <x-box padding="p-0">
            <x-slot:title>
              {{ __('Local LLM for Life Intelligence') }}
            </x-slot>

            <x-slot:description>
              {{ __('Connect a local inference server (Ollama, LM Studio, llama.cpp, vLLM, or Open WebUI) to synthesize deeper natural-language answers in Life Intelligence grounded strictly in your deterministic database evidence. All data stays on your own network.') }}
            </x-slot>

            <form method="POST" action="{{ route('journal.settings.llm.local.update', ['slug' => $journal->slug]) }}" class="divide-y divide-gray-200 dark:divide-gray-700">
              @csrf
              @method('PUT')

              <div class="flex items-center justify-between gap-4 p-4">
                <div>
                  <label for="local_llm_enabled" class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('Enable local LLM synthesis') }}</label>
                  <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Adds a Local LLM + Evidence mode alongside deterministic queries on the Intelligence page.') }}</p>
                </div>
                <input
                  id="local_llm_enabled"
                  type="checkbox"
                  name="local_llm_enabled"
                  value="1"
                  @checked((bool) old('local_llm_enabled', $journal->local_llm_enabled))
                  class="size-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-900"
                />
              </div>

              <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2">
                <div>
                  <label for="local_llm_provider" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Provider API') }}</label>
                  <select
                    id="local_llm_provider"
                    name="local_llm_provider"
                    x-model="provider"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
                  >
                    <option value="ollama">Ollama (/api/chat)</option>
                    <option value="openai_compatible">{{ __('OpenAI-compatible (LM Studio / llama.cpp / vLLM)') }}</option>
                    <option value="openai">OpenAI (https://api.openai.com)</option>
                    <option value="anthropic">Anthropic Claude (https://api.anthropic.com)</option>
                    <option value="gemini">Google Gemini (https://generativelanguage.googleapis.com)</option>
                  </select>
                </div>

                <div>
                  <label for="local_llm_timeout" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Timeout (seconds)') }}</label>
                  <input
                    id="local_llm_timeout"
                    type="number"
                    min="5"
                    max="300"
                    name="local_llm_timeout"
                    value="{{ old('local_llm_timeout', $journal->local_llm_timeout ?: 60) }}"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
                  />
                </div>

                <div class="sm:col-span-2">
                  <label for="local_llm_endpoint" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Endpoint URL') }}</label>
                  <input
                    id="local_llm_endpoint"
                    type="url"
                    name="local_llm_endpoint"
                    x-model="endpoint"
                    placeholder="http://127.0.0.1:11434"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 font-mono text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
                  />
                  @error('local_llm_endpoint')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                  @enderror
                </div>

                <div class="sm:col-span-2">
                  <label for="local_llm_model" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Model name') }}</label>
                  <input
                    id="local_llm_model"
                    type="text"
                    name="local_llm_model"
                    x-model="model"
                    placeholder="llama3.1:8b"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 font-mono text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
                  />
                  @error('local_llm_model')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                  @enderror

                  <template x-if="models.length > 0">
                    <div class="mt-2 flex flex-wrap gap-1.5">
                      <template x-for="m in models" :key="m">
                        <button
                          type="button"
                          @click="model = m"
                          :class="model === m ? 'border-indigo-500 bg-indigo-600 text-white' : 'border-gray-200 bg-gray-100 text-gray-700 hover:bg-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300'"
                          class="cursor-pointer rounded-full border px-2.5 py-0.5 font-mono text-[11px] transition-colors"
                          x-text="m"
                        ></button>
                      </template>
                    </div>
                  </template>
                </div>

                <div class="sm:col-span-2">
                  <label for="local_llm_api_key" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">
                    {{ __('API key (optional)') }}
                    @if ($journal->local_llm_api_key)
                      <span class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">{{ __('Saved & encrypted') }}</span>
                    @endif
                  </label>
                  <input
                    id="local_llm_api_key"
                    type="password"
                    name="local_llm_api_key"
                    x-model="apiKey"
                    autocomplete="off"
                    placeholder="{{ $journal->local_llm_api_key ? __('Leave blank to keep existing key') : __('Optional bearer token') }}"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 font-mono text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100"
                  />
                  @if ($journal->local_llm_api_key)
                    <label class="mt-1.5 inline-flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                      <input type="checkbox" name="clear_local_llm_api_key" value="1" class="rounded border-gray-300 text-rose-600 dark:border-gray-600" />
                      {{ __('Remove saved API key') }}
                    </label>
                  @endif

                  <label class="mt-2.5 flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                    <input type="checkbox" name="allow_finance_in_external_ai" value="1" @checked($journal->allow_finance_in_external_ai) class="rounded border-gray-300 text-indigo-600 dark:border-gray-600" />
                    {{ __('Allow financial context when using external cloud AI providers (OpenAI / Anthropic / Gemini)') }}
                  </label>
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div class="flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    @click="testConnection()"
                    :disabled="testing || !endpoint"
                    class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800"
                  >
                    <span x-show="!testing">{{ __('Test connection & list models') }}</span>
                    <span x-show="testing">{{ __('Testing...') }}</span>
                  </button>

                  <template x-if="testMsg">
                    <span
                      class="rounded-md px-2 py-1 text-xs font-medium"
                      :class="testOk ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300'"
                      x-text="testMsg"
                    ></span>
                  </template>
                </div>

                <x-button>{{ __('Save Local LLM') }}</x-button>
              </div>
            </form>
          </x-box>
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
