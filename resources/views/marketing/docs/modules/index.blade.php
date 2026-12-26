<?php

/**
 * @var array<int, array{key: string, name: string, emoji: string, represents: string, brings: string, count: int}> $categories
 * @var array<int, array{
 *   key: string,
 *   title: string,
 *   label: string,
 *   emoji: string,
 *   category_key: string,
 *   category_name: string,
 *   category_emoji: string,
 *   summary: string,
 *   encrypted: bool,
 *   fields: array<string, array{
 *     type: string,
 *     values?: array<int, string>,
 *     min?: int,
 *     max?: int,
 *     description: string
 *   }>
 * }> $modules
 */
?>

@php
  $allLabel = __('All');
  $filterCategories = array_merge(
      [[
          'key' => 'all',
          'name' => $allLabel,
          'emoji' => '📋',
          'count' => count($modules),
      ]],
      array_map(static fn (array $cat): array => [
          'key' => $cat['key'],
          'name' => $cat['name'],
          'emoji' => $cat['emoji'],
          'count' => $cat['count'],
      ], $categories),
  );

  $modulesByCategory = [];
  foreach ($modules as $mod) {
      $modulesByCategory[$mod['category_key']][] = $mod;
  }

  $structuredDomains = [
      [
          'emoji' => '📱',
          'title' => __('Digital Activity'),
          'endpoint' => 'POST /tracking/digital-activity',
          'table' => 'module_digital_activity',
          'description' => __('Tracks screen time, desktop minutes, social media, gaming, music, video, per-app usage, browser activity, and consumed content with measured vs estimated provenance.'),
      ],
      [
          'emoji' => '🫀',
          'title' => __('Health Biometrics'),
          'endpoint' => 'POST /tracking/health-metrics',
          'table' => 'health_metrics',
          'description' => __('Timestamped physiological logs: resting heart rate, HRV, SpO2, blood pressure, weight, body fat, muscle mass, body measurements, temperature, and respiratory rate with device metadata.'),
      ],
      [
          'emoji' => '🥗',
          'title' => __('Granular Nutrition'),
          'endpoint' => 'POST /tracking/nutrition',
          'table' => 'nutrition_logs',
          'description' => __('Meal-by-meal food items, calories, protein, carbs, fats, fiber, water intake, and supplements — explicitly separating measured label values from photo/text estimates.'),
      ],
      [
          'emoji' => '💬',
          'title' => __('Social Interactions'),
          'endpoint' => 'POST /tracking/social-interactions',
          'table' => 'social_interactions',
          'description' => __('Person-linked interaction records across in-person, WhatsApp, phone, and email channels with initiator, duration, context, and shared activity.'),
      ],
      [
          'emoji' => '💶',
          'title' => __('Personal Finance'),
          'endpoint' => 'POST /tracking/finance/transactions',
          'table' => 'financial_transactions',
          'description' => __('Confirmed ledger for income, expenses, and transfers with category, account, savings rate, cash-flow guardrails, and verified-only analytics.'),
      ],
      [
          'emoji' => '🏁',
          'title' => __('Goals & Milestones'),
          'endpoint' => 'POST /goals & /progress',
          'table' => 'life_goals',
          'description' => __('Short-, medium-, and long-term personal and professional goals with progress checkpoints, status lifecycle, and Intent vs Action Gap tracking.'),
      ],
  ];

  $platformFeatures = [
      [
          'emoji' => '📓',
          'title' => __('Structured Daily Journaling & Custom Layouts'),
          'badge' => __('Core'),
          'items' => [
              __('23 modular daily trackers (22 encrypted at rest + relational People & Tags)'),
              __('Per-journal Layout Manager to enable, disable, or reorder modules'),
              __('Markdown daily notes, reading books log, multi-journal support, and 7-day past-entry edit lock'),
          ],
      ],
      [
          'emoji' => '🔎',
          'title' => __('Full-Text Search (SQLite FTS5)'),
          'badge' => __('Core'),
          'items' => [
              __('Instant full-text search across years of notes with highlighted snippets'),
              __('Combinable filters: date range, mood, energy, health, day type, work mode/load, workouts, hobbies, weather, people, tags'),
              __('Chronological sorting plus direct REST/MCP search_entries access'),
          ],
      ],
      [
          'emoji' => '📊',
          'title' => __('Multi-Horizon Analytics'),
          'badge' => __('Quantitative'),
          'items' => [
              __('Flexible horizons: Day, Week, Month, Year, Multi-Year comparison, and Custom Date Range'),
              __('Multi-year switchable GitHub-style Heatmap (mood, energy, health, workouts, sleep, work load)'),
              __('Interactive per-module trend charts (only for enabled modules) with clickable event tooltips, 7d/30d moving averages, rolling baselines, z-score anomalies, seasonality, streaks, and automatic correlations'),
          ],
      ],
      [
          'emoji' => '🕰️',
          'title' => __('Unified Life Timeline & Provenance'),
          'badge' => __('PLIS'),
          'items' => [
              __('Chronological multi-domain feed across all years with module, people, tag, source, and confidence filters'),
              __('Multi-source LifeEvent fusion and bitemporal assertions (observed, extracted, inferred, calculated)'),
              __('Immutable raw_evidence store and SHA-256 deduplicated binary attachments (up to 25 MiB)'),
          ],
      ],
      [
          'emoji' => '🕸️',
          'title' => __('Personal Knowledge Graph'),
          'badge' => __('PLIS'),
          'items' => [
              __('Interactive force-directed graph with zoom, pan, and draggable nodes'),
              __('Strict entity-type and relation filters, temporal as_of snapshots, top hubs, and KPI strip'),
              __('Provenance inspector showing exact supporting events/evidence; clean structural and co-participation edges only'),
          ],
      ],
      [
          'emoji' => '🧬',
          'title' => __('People Intelligence (6D Dossiers)'),
          'badge' => __('Life OS'),
          'items' => [
              __('Structured biographical and 6D psychological/communication dossier for every human contact'),
              __('Writing style, behavioral patterns, dated words-vs-actions alignment, external influences, values/needs, and interaction playbook'),
              __('Auto-excludes the journal owner and filters non-human brand/OTP/merchant contacts via ContactNoiseFilter, with paginated multi-year history'),
          ],
      ],
      [
          'emoji' => '🪞',
          'title' => __('Owner Intelligence & Self-Analysis Reports'),
          'badge' => __('Life OS'),
          'items' => [
              __('12 qualitative interpretative domains (Identity, Psychological, Behavioral, Emotional, Social, Cognitive, Physical, Productivity, Goals, Evolution, Strengths, Blind Spots)'),
              __('Personal Predictive Intelligence Suite: Knowledge Validation & Quality Scores, Autonomous Life Patterns Discovery, Personal Evolution & Beliefs, Immutable 7-Domain Forecasts, Behavioral Loops, Persisted Life Simulations, and Unified ML Engine (CPU-only native PHP 8.4)'),
              __('Immutable 20-section Self-Analysis Reports with period selectors, version-to-version comparison diffs, clickable evidence dates, and delete support'),
          ],
      ],
      [
          'emoji' => '🧭',
          'title' => __('Decision, Media & Financial Intelligence'),
          'badge' => __('Life OS'),
          'items' => [
              __('Decision log with alternatives, reasoning, expected outcomes, risks, and scheduled 30/90/180-day retrospective reviews'),
              __('Media & Cultural Intelligence covering 12 types (including movie and tech) with unfiltered category counters'),
              __('Confirmed financial transaction ledger, spending categories, and cash-flow guardrails'),
          ],
      ],
      [
          'emoji' => '🤖',
          'title' => __('AI Life Assistant & Archival PDF Reports'),
          'badge' => __('AI & Archive'),
          'items' => [
              __('Evidence-backed Q&A over journal entries, raw_evidence, and Owner Intelligence summaries'),
              __('Supports optional local LLM providers (Ollama / OpenAI-compatible) plus deterministic fallback, persistent Insights, What-If Simulator, and AI Memory'),
              __('Versioned A4 archival PDF reports designed for long-term readability and reproducibility'),
          ],
      ],
      [
          'emoji' => '🔌',
          'title' => __('LLM REST API & MCP (Streamable HTTP)'),
          'badge' => __('Automation'),
          'items' => [
              __('Journal-scoped 64-character access key with none / read / read_write modes and full audit history'),
              __('Self-describing live schema (GET /llm/{key}), stateless JSON-RPC 2.0 MCP endpoint, and 75 read/write tools (38 read, 37 write)'),
              __('Batch updates (POST /bulk up to 100 days), immutable raw evidence (POST /evidence), and SHA-256 deduplicated attachments (POST /attachments)'),
          ],
      ],
      [
          'emoji' => '📲',
          'title' => __('Android Mobile Agent & Data Importers'),
          'badge' => __('Ingestion'),
          'items' => [
              __('JournalOS-Agent companion app with 16 collectors, hardware pedometer, photo upload, synthesis review, in-app SSO portal, and custom server URL/port'),
              __('Built-in WhatsApp .zip/.txt importer plus modular CSV, JSON, XML, and PDF connectors'),
              __('Full backup/export covering entries, modules, raw evidence, dossiers, graph edges, events, decisions, media, and assertions'),
          ],
      ],
      [
          'emoji' => '🔐',
          'title' => __('Privacy, Offline-First & Multi-Language'),
          'badge' => __('Security'),
          'items' => [
              __('Encrypted Eloquent columns for daily modules; zero cloud lock-in with local SQLite + FTS5 storage'),
              __('Offline-ready registration without mandatory internet email verification'),
              __('Full English, Italian, and French localization across app and analytics, plus Light & Dark themes'),
          ],
      ],
  ];
@endphp

<x-marketing-docs-layout>
  <div class="grid grid-cols-1 gap-x-12 lg:grid-cols-[1fr_240px]">
    <div class="min-w-0 py-16 sm:border-r sm:border-gray-200 sm:pr-10 dark:sm:border-gray-700">
      <div id="overview">
        <x-marketing.docs.h1 title="{{ __('Modules & Features') }}" />

        <p class="mb-6 text-gray-700 dark:text-gray-300">
          {{ __(':app combines modular daily journaling with a complete Personal Life Intelligence System (PLIS). Each journal entry uses a customizable layout built from 23 daily modules across 5 core categories, extended by 6 structured tracking domains, multi-horizon analytics, evidence-backed AI intelligence, and local-first archival storage.', ['app' => config('app.name')]) }}
        </p>

        <!-- Compact KPI Strip -->
        <div class="mb-10 grid grid-cols-2 gap-3 sm:grid-cols-4">
          <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/60">
            <div class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ count($modules) }}</div>
            <div class="text-xs text-gray-600 dark:text-gray-400">{{ __('Daily modules') }}</div>
          </div>
          <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/60">
            <div class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ count($structuredDomains) }}</div>
            <div class="text-xs text-gray-600 dark:text-gray-400">{{ __('PLIS domains') }}</div>
          </div>
          <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/60">
            <div class="text-2xl font-bold text-gray-900 dark:text-gray-100">75</div>
            <div class="text-xs text-gray-600 dark:text-gray-400">{{ __('MCP & LLM tools') }}</div>
          </div>
          <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/60">
            <div class="text-2xl font-bold text-gray-900 dark:text-gray-100">22</div>
            <div class="text-xs text-gray-600 dark:text-gray-400">{{ __('Encrypted modules') }}</div>
          </div>
        </div>
      </div>

      <!-- 5 Core Categories -->
      <div class="mb-14">
        <x-marketing.docs.h2 id="categories" title="{{ __('5 Core Categories') }}" />

        <p class="mb-6 text-gray-700 dark:text-gray-300">
          {{ __('Every daily module belongs to one of five core life categories, keeping layouts clear and analytical correlations meaningful.') }}
        </p>

        <div class="space-y-4">
          @foreach ($categories as $category)
            <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900/60">
              <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                  <span class="mr-1.5">{{ $category['emoji'] }}</span>{{ $category['name'] }}
                </h3>
                <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                  {{ __(':count modules', ['count' => $category['count']]) }}
                </span>
              </div>

              <div class="mb-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                <div>
                  <div class="mb-1 font-semibold text-gray-900 dark:text-gray-100">{{ __('What it represents') }}</div>
                  <p class="text-gray-700 dark:text-gray-300">{{ $category['represents'] }}</p>
                </div>
                <div>
                  <div class="mb-1 font-semibold text-gray-900 dark:text-gray-100">{{ __('What it brings') }}</div>
                  <p class="text-gray-700 dark:text-gray-300">{{ $category['brings'] }}</p>
                </div>
              </div>

              <div class="flex flex-wrap gap-1.5 pt-1">
                @foreach ($modulesByCategory[$category['key']] ?? [] as $catMod)
                  <a href="#module-{{ $catMod['key'] }}" class="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-gray-50 px-2 py-0.5 text-xs text-gray-700 transition-colors hover:border-blue-400 hover:text-blue-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:border-blue-500 dark:hover:text-blue-300">
                    <span>{{ $catMod['emoji'] }}</span>
                    <span>{{ $catMod['title'] }}</span>
                  </a>
                @endforeach
              </div>
            </div>
          @endforeach
        </div>
      </div>

      <!-- Complete 23-Module Reference -->
      <div
        class="mb-14"
        x-data="{
          selectedCategory: 'all',
          searchQuery: '',
          categories: @js($filterCategories),
          matches(categoryKey, haystack) {
            if (this.selectedCategory !== 'all' && this.selectedCategory !== categoryKey) {
              return false;
            }
            const q = this.searchQuery.trim().toLowerCase();
            if (q === '') {
              return true;
            }
            return haystack.includes(q);
          }
        }"
      >
        <x-marketing.docs.h2 id="all-modules" title="{{ __('Complete Module Reference (:count Modules)', ['count' => count($modules)]) }}" />

        <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
          {{ __('Every module below is dynamically read from the live ModuleCatalog and LLM schema. For full JSON payloads and MCP tool examples, see') }}
          <a href="{{ route('marketing.docs.concepts.llm') }}" class="font-medium text-blue-600 underline hover:text-blue-700 dark:text-blue-400">{{ __('LLM access & MCP') }}</a>.
        </p>

        <!-- Filter Bar -->
        <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex flex-wrap gap-1.5">
            <template x-for="category in categories" :key="category.key">
              <button
                type="button"
                @click="selectedCategory = category.key"
                :class="selectedCategory === category.key
                  ? 'bg-blue-600 text-white dark:bg-blue-500'
                  : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700'"
                class="cursor-pointer rounded-lg px-2.5 py-1.5 text-xs font-medium transition-colors"
              >
                <span x-text="category.emoji" class="mr-1"></span>
                <span x-text="category.name"></span>
                <span x-text="'(' + category.count + ')'" class="ml-0.5 opacity-75"></span>
              </button>
            </template>
          </div>

          <div class="relative w-full sm:w-64">
            <input
              type="text"
              x-model="searchQuery"
              placeholder="{{ __('Search modules or fields...') }}"
              class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 pl-9 text-xs focus:border-blue-500 focus:ring-1 focus:ring-blue-500 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:placeholder-gray-400"
            />
            <x-phosphor-magnifying-glass class="absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-gray-400" />
          </div>
        </div>

        <!-- Module Cards -->
        <div class="space-y-4">
          @foreach ($modules as $module)
            @php
              $searchTokens = mb_strtolower(implode(' ', [
                  $module['key'],
                  $module['title'],
                  $module['summary'],
                  $module['category_name'],
                  implode(' ', array_keys($module['fields'])),
              ]));
            @endphp
            <article
              id="module-{{ $module['key'] }}"
              x-show="matches(@js($module['category_key']), @js($searchTokens))"
              class="scroll-mt-20 overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900/60"
            >
              <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-700 dark:bg-gray-800/70">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-lg">{{ $module['emoji'] }}</span>
                  <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $module['title'] }}</h3>
                  <code class="rounded bg-gray-200/80 px-1.5 py-0.5 text-[11px] font-medium text-gray-800 dark:bg-gray-700 dark:text-gray-200">{{ $module['key'] }}</code>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                  <span class="rounded-full border border-gray-200 bg-white px-2 py-0.5 text-gray-700 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300">
                    {{ $module['category_emoji'] }} {{ $module['category_name'] }}
                  </span>
                  @if ($module['encrypted'])
                    <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
                      {{ __('Encrypted') }}
                    </span>
                  @else
                    <span class="rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 font-medium text-sky-700 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-300">
                      {{ __('Relational Index') }}
                    </span>
                  @endif
                </div>
              </div>

              <div class="p-4">
                <p class="mb-3 text-sm text-gray-700 dark:text-gray-300">{{ $module['summary'] }}</p>

                @if ($module['fields'] !== [])
                  <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                      <thead>
                        <tr class="border-b border-gray-200 text-gray-500 dark:border-gray-700 dark:text-gray-400">
                          <th class="py-1.5 pr-3 font-medium">{{ __('Field') }}</th>
                          <th class="py-1.5 pr-3 font-medium">{{ __('Type') }}</th>
                          <th class="py-1.5 font-medium">{{ __('Details / Allowed values') }}</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($module['fields'] as $fieldName => $fieldDef)
                          <tr>
                            <td class="py-2 pr-3 align-top whitespace-nowrap">
                              <code class="text-[11px] font-medium text-indigo-700 dark:text-indigo-300">{{ $fieldName }}</code>
                            </td>
                            <td class="py-2 pr-3 align-top whitespace-nowrap text-gray-600 dark:text-gray-400">
                              {{ $fieldDef['type'] }}
                            </td>
                            <td class="py-2 align-top text-gray-700 dark:text-gray-300">
                              <span>{{ $fieldDef['description'] }}</span>
                              @if (! empty($fieldDef['values']))
                                <div class="mt-1 flex flex-wrap gap-1">
                                  @foreach ($fieldDef['values'] as $enumVal)
                                    <code class="rounded bg-gray-100 px-1 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $enumVal }}</code>
                                  @endforeach
                                </div>
                              @elseif (isset($fieldDef['min']) || isset($fieldDef['max']))
                                <span class="ml-1 text-[11px] text-gray-500 dark:text-gray-400">
                                  ({{ $fieldDef['min'] ?? 0 }}–{{ $fieldDef['max'] ?? '∞' }})
                                </span>
                              @endif
                            </td>
                          </tr>
                        @endforeach
                      </tbody>
                    </table>
                  </div>
                @endif
              </div>
            </article>
          @endforeach
        </div>
      </div>

      <!-- 6 Extended PLIS Structured Tracking Domains -->
      <div class="mb-14">
        <x-marketing.docs.h2 id="structured-domains" title="{{ __('Extended PLIS Tracking Domains (6 Domains)') }}" />

        <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
          {{ __('Beyond the 23 daily journal cards, JournalOS provides 6 timestamped, provenance-aware tracking tables for granular multi-year intelligence.') }}
        </p>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          @foreach ($structuredDomains as $domain)
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900/60">
              <div class="mb-2 flex items-center gap-2">
                <span class="text-lg">{{ $domain['emoji'] }}</span>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $domain['title'] }}</h3>
              </div>
              <p class="mb-3 text-xs leading-relaxed text-gray-700 dark:text-gray-300">{{ $domain['description'] }}</p>
              <div class="flex flex-wrap gap-1.5 text-[10px]">
                <code class="rounded bg-indigo-50 px-1.5 py-0.5 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">{{ $domain['endpoint'] }}</code>
                <code class="rounded bg-gray-100 px-1.5 py-0.5 text-gray-600 dark:bg-gray-800 dark:text-gray-400">{{ $domain['table'] }}</code>
              </div>
            </div>
          @endforeach
        </div>
      </div>

      <!-- Detailed Platform Features -->
      <div class="mb-6">
        <x-marketing.docs.h2 id="features" title="{{ __('Detailed Platform Features') }}" />

        <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
          {{ __('A complete overview of every subsystem included in :app.', ['app' => config('app.name')]) }}
        </p>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          @foreach ($platformFeatures as $feature)
            <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900/60">
              <div class="mb-3 flex items-start justify-between gap-2">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                  <span class="mr-1.5">{{ $feature['emoji'] }}</span>{{ $feature['title'] }}
                </h3>
                <span class="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                  {{ $feature['badge'] }}
                </span>
              </div>
              <ul class="space-y-1.5 text-xs leading-relaxed text-gray-700 dark:text-gray-300">
                @foreach ($feature['items'] as $item)
                  <li class="flex items-start gap-2">
                    <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500"></span>
                    <span>{{ $item }}</span>
                  </li>
                @endforeach
              </ul>
            </div>
          @endforeach
        </div>
      </div>
    </div>

    <!-- Sidebar -->
    <div class="mb-10 hidden w-full flex-shrink-0 flex-col justify-self-end pt-16 lg:flex">
      <div class="sticky top-16 w-full">
        <div class="mb-4">
          <h4 class="mb-2 text-xs font-semibold text-gray-500 uppercase dark:text-gray-400">{{ __('Jump to') }}</h4>
          <nav class="space-y-1 text-sm">
            <a href="#overview" class="group flex items-center gap-x-2 rounded-sm border border-b-3 border-transparent px-2 py-1 text-gray-600 transition-colors duration-50 hover:border-gray-400 hover:bg-white dark:text-gray-400 dark:hover:border-gray-600 dark:hover:bg-gray-800">{{ __('Overview') }}</a>
            <a href="#categories" class="group flex items-center gap-x-2 rounded-sm border border-b-3 border-transparent px-2 py-1 text-gray-600 transition-colors duration-50 hover:border-gray-400 hover:bg-white dark:text-gray-400 dark:hover:border-gray-600 dark:hover:bg-gray-800">{{ __('5 Core Categories') }}</a>
            <a href="#all-modules" class="group flex items-center gap-x-2 rounded-sm border border-b-3 border-transparent px-2 py-1 text-gray-600 transition-colors duration-50 hover:border-gray-400 hover:bg-white dark:text-gray-400 dark:hover:border-gray-600 dark:hover:bg-gray-800">{{ __('All 23 Modules') }}</a>
            <a href="#structured-domains" class="group flex items-center gap-x-2 rounded-sm border border-b-3 border-transparent px-2 py-1 text-gray-600 transition-colors duration-50 hover:border-gray-400 hover:bg-white dark:text-gray-400 dark:hover:border-gray-600 dark:hover:bg-gray-800">{{ __('6 PLIS Domains') }}</a>
            <a href="#features" class="group flex items-center gap-x-2 rounded-sm border border-b-3 border-transparent px-2 py-1 text-gray-600 transition-colors duration-50 hover:border-gray-400 hover:bg-white dark:text-gray-400 dark:hover:border-gray-600 dark:hover:bg-gray-800">{{ __('Platform Features') }}</a>
          </nav>
        </div>

        <div class="mt-6 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/60">
          <div class="mb-1 font-semibold text-gray-900 dark:text-gray-100">{{ __('Related docs') }}</div>
          <ul class="space-y-1.5 text-gray-600 dark:text-gray-300">
            <li><a href="{{ route('marketing.docs.concepts.llm') }}" class="hover:text-blue-600 hover:underline dark:hover:text-blue-400">{{ __('LLM access & MCP') }}</a></li>
            <li><a href="{{ route('marketing.features.modules') }}" class="hover:text-blue-600 hover:underline dark:hover:text-blue-400">{{ __('Visual Module Catalog') }}</a></li>
            <li><a href="{{ route('marketing.docs.api.index') }}" class="hover:text-blue-600 hover:underline dark:hover:text-blue-400">{{ __('REST API Docs') }}</a></li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</x-marketing-docs-layout>
