<?php

/**
 * No view data.
 */
?>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />

    @include('components.meta', ['title' => config('app.name')])

    @vite(['resources/css/app.css', 'resources/js/app.js'])
  </head>
  <body class="min-h-screen bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-950 dark:text-gray-100">
    <div class="flex min-h-screen flex-col">
      <!-- Clean Application Bar -->
      <header class="border-b border-gray-200/80 bg-white/80 backdrop-blur-sm dark:border-gray-800/80 dark:bg-gray-900/80">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-5 py-3.5 sm:px-6">
          <div class="flex items-center gap-2.5">
            <a href="{{ route('marketing.index') }}" class="flex items-center gap-2.5">
              <x-image src="{{ asset('logo/30x30.webp') }}" srcset="{{ asset('logo/30x30.webp') }} 1x, {{ asset('logo/30x30@2x.webp') }} 2x" width="24" height="24" alt="JournalOS logo" class="rounded-md" />
              <span class="text-base font-semibold tracking-tight text-gray-900 dark:text-gray-100">{{ config('app.name', 'JournalOS') }}</span>
            </a>
            <span class="hidden rounded-full border border-gray-200 bg-gray-100 px-2.5 py-0.5 text-[11px] font-medium text-gray-600 sm:inline-flex dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
              {{ __('Personal Intelligence Workspace') }}
            </span>
          </div>

          <div class="flex items-center gap-2 sm:gap-3">
            <!-- Free Language Switcher (PUT /locale via fetch, keeping markup form-free) -->
            <div
              class="inline-flex items-center gap-0.5 rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-xs dark:border-gray-700 dark:bg-gray-950"
              x-data="{
                switching: false,
                async setLocale(code) {
                  if (this.switching) return;
                  this.switching = true;
                  try {
                    await fetch('{{ route('locale.update') }}', {
                      method: 'PUT',
                      headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '{{ csrf_token() }}',
                      },
                      body: JSON.stringify({ locale: code }),
                    });
                    window.location.reload();
                  } finally {
                    this.switching = false;
                  }
                }
              }"
            >
              @foreach (['it' => 'IT', 'en' => 'EN', 'fr' => 'FR'] as $locCode => $locLabel)
                <button
                  type="button"
                  @click="setLocale('{{ $locCode }}')"
                  class="cursor-pointer rounded-md px-2 py-1 text-[11px] font-semibold transition-colors {{ app()->getLocale() === $locCode ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-200/70 dark:text-gray-300 dark:hover:bg-gray-800' }}"
                >
                  {{ $locLabel }}
                </button>
              @endforeach
            </div>

            <a href="{{ route('marketing.docs.index') }}" class="hidden rounded-lg px-2.5 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 sm:inline-flex dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-gray-100">
              {{ __('Docs') }}
            </a>

            @auth
              <a href="{{ route('journal.index') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                {{ __('Open Journals') }}
                <span aria-hidden="true">→</span>
              </a>
            @else
              <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                {{ __('Sign in') }}
              </a>
            @endauth
          </div>
        </div>
      </header>

      <!-- Main Application Portal Content -->
      <main class="mx-auto flex w-full max-w-5xl flex-1 flex-col justify-center px-5 py-10 sm:px-6 sm:py-14">
        <!-- Workspace Entry Card -->
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-xs sm:p-10 dark:border-gray-800 dark:bg-gray-900">
          <div class="max-w-2xl">
            <div class="mb-4 inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50/70 px-3 py-1 text-xs font-medium text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/40 dark:text-emerald-300">
              <span class="size-2 rounded-full bg-emerald-500"></span>
              {{ __('Private · Local-First · Evidence-Based') }}
            </div>

            <h1 class="text-2xl font-semibold tracking-tight text-gray-900 sm:text-4xl dark:text-gray-100">
              {{ __('Your personal journal, timeline, and life intelligence.') }}
            </h1>

            <p class="mt-3 text-sm leading-relaxed text-gray-600 sm:text-base dark:text-gray-400">
              {{ __('Record structured daily entries, search years of notes instantaneously, analyze multi-year patterns, and generate archival PDF reports.') }}
            </p>

            <div class="mt-7 flex flex-wrap items-center gap-3">
              @auth
                <a href="{{ route('journal.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                  {{ __('Open your Journals') }}
                  <span aria-hidden="true">→</span>
                </a>
              @else
                <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">
                  {{ __('Sign in') }}
                  <span aria-hidden="true">→</span>
                </a>
                <a href="{{ route('register') }}" class="inline-flex items-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200 dark:hover:bg-gray-800">
                  {{ __('Create an account') }}
                </a>
                <a href="{{ route('demo.index') }}" data-turbo="true" class="px-2 py-2 text-xs font-medium text-gray-500 hover:text-indigo-600 hover:underline dark:text-gray-400 dark:hover:text-indigo-400">
                  {{ __('Try a demo journal') }}
                </a>
              @endauth
            </div>
          </div>
        </section>

        <!-- Workspace Capabilities Overview (Compact 2x2 Application Grid) -->
        <section class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex items-center gap-2.5">
              <span class="flex size-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-400">
                <x-phosphor-notebook class="size-4" />
              </span>
              <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Structured Daily Journal') }}</h2>
            </div>
            <p class="mt-2.5 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
              {{ __('Modular daily tracking for sleep, mood, energy, workouts, hobbies, habits, people, tags, and rich notes.') }}
            </p>
          </div>

          <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex items-center gap-2.5">
              <span class="flex size-8 items-center justify-center rounded-lg bg-sky-50 text-sky-600 dark:bg-sky-950/60 dark:text-sky-400">
                <x-phosphor-clock-counter-clockwise class="size-4" />
              </span>
              <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Unified Life Timeline & Search') }}</h2>
            </div>
            <p class="mt-2.5 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
              {{ __('Full-text FTS5 search across years of entries and a unified chronological timeline with provenance and event fusion.') }}
            </p>
          </div>

          <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex items-center gap-2.5">
              <span class="flex size-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400">
                <x-phosphor-chart-line-up class="size-4" />
              </span>
              <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Multi-Horizon Analytics') }}</h2>
            </div>
            <p class="mt-2.5 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
              {{ __('Multi-year heatmaps, interactive module trends, correlations, rolling baselines, anomaly detection, and seasonality.') }}
            </p>
          </div>

          <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex items-center gap-2.5">
              <span class="flex size-8 items-center justify-center rounded-lg bg-violet-50 text-violet-600 dark:bg-violet-950/60 dark:text-violet-400">
                <x-phosphor-sparkle class="size-4" />
              </span>
              <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Life Intelligence & Archival Reports') }}</h2>
            </div>
            <p class="mt-2.5 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
              {{ __('Evidence-backed queries with optional local LLM synthesis, MCP/REST API access, and immutable A4 PDF archives.') }}
            </p>
          </div>
        </section>
      </main>

      <!-- Minimal Application Footer -->
      <footer class="border-t border-gray-200/80 bg-white/60 dark:border-gray-800/80 dark:bg-gray-900/60">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-5 py-4 text-xs text-gray-500 sm:px-6 dark:text-gray-400">
          <span>{{ config('app.name', 'JournalOS') }}</span>
          <div class="flex flex-wrap items-center gap-4">
            <a href="{{ route('marketing.docs.index') }}" class="hover:text-gray-900 hover:underline dark:hover:text-gray-200">{{ __('Documentation') }}</a>
            <a href="{{ route('marketing.docs.concepts.llm') }}" class="hover:text-gray-900 hover:underline dark:hover:text-gray-200">{{ __('LLM & MCP API') }}</a>
            <a href="{{ route('marketing.features.modules') }}" class="hover:text-gray-900 hover:underline dark:hover:text-gray-200">{{ __('Modules') }}</a>
          </div>
        </div>
      </footer>
    </div>
  </body>
</html>
