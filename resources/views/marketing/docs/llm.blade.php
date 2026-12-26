<?php

/**
 * @var array<string, array{
 *   label: string,
 *   required: array<int, string>,
 *   aliases: array<string, string>,
 *   fields: array<string, array{
 *     type: string,
 *     values?: array<int, string>,
 *     max?: int,
 *     description: string
 *   }>
 * }> $modules
 * @var array<int, string> $bookStatuses
 */
?>

@php
  $llmBaseUrl = url('/llm');
@endphp

<x-marketing-docs-layout :breadcrumbItems="[
  ['label' => 'Home', 'route' => route('marketing.index')],
  ['label' => 'Documentation', 'route' => route('marketing.docs.api.index')],
  ['label' => 'LLM access & MCP'],
]">
  <div class="py-16">
    <x-marketing.docs.h1 title="LLM access &amp; MCP" />

    <x-marketing.docs.table-of-content :items="[
      ['id' => 'access-modes', 'title' => 'Access modes & authentication'],
      ['id' => 'live-discovery', 'title' => 'Live self-describing guide'],
      ['id' => 'mcp', 'title' => 'MCP (Streamable HTTP)'],
      ['id' => 'http-endpoints', 'title' => 'Direct HTTP endpoints (Read & Write)'],
      ['id' => 'evidence-provenance', 'title' => 'Evidence & Provenance Contract'],
      ['id' => 'modules', 'title' => 'Writable modules & allowed values'],
    ]" />

    <div class="mb-10 border-b border-gray-200 pb-10 dark:border-gray-700">
      <p class="mb-3">
        {{ config('app.name') }} lets you connect any LLM (ChatGPT, Claude, Cursor, n8n, or custom agents) to a single journal in either
        <strong>read-only</strong>
        or
        <strong>read and write</strong>
        mode, via both
        <strong>MCP (Streamable HTTP)</strong>
        and
        <strong>stateless HTTP endpoints</strong>
        .
      </p>
      <p class="text-sm text-gray-600 dark:text-gray-300">
        Enable LLM access in
        <strong>Journal Settings &rarr; LLM access</strong>
        to get your journal-scoped 64-character
        <code>{accessKey}</code>
        . Every read and write request is logged in Access history.
      </p>
    </div>

    <div class="mb-10 border-b border-gray-200 pb-10 dark:border-gray-700">
      <x-marketing.docs.h2 id="access-modes" title="Access modes &amp; authentication" />
      <ul class="mb-4 list-disc space-y-2 pl-5 text-sm">
        <li>
          <code>none</code>
          (Disabled): LLM access is off, key is cleared, all endpoints return
          <code>404</code>
          .
        </li>
        <li>
          <code>read</code>
          (Read-only): LLMs can fetch the schema, read entries in Markdown, and call read-only MCP tools. Write requests return
          <code>403</code>
          .
        </li>
        <li>
          <code>read_write</code>
          (Read and write): LLMs can read, create, update, append, and reset notes, all 23 modules, and reading books. Switching between
          <code>read</code>
          and
          <code>read_write</code>
          keeps the same key.
        </li>
      </ul>
      <p class="text-sm text-gray-600 dark:text-gray-300">
        All LLM endpoints are stateless (no cookies, no CSRF token, rate limit 60 req/min). If the journal disables editing past entries (
        <code>can_edit_past = false</code>
        ), writes to dates older than 7 days return
        <code>403</code>
        .
      </p>
    </div>

    <div class="mb-10 border-b border-gray-200 pb-10 dark:border-gray-700">
      <x-marketing.docs.h2 id="live-discovery" title="Live self-describing guide" />
      <p class="mb-4 text-sm">
        Point any LLM to the root URL below to fetch a live, self-contained Markdown manual describing the journal's current access mode, active layout modules, endpoints, JSON examples, and allowed values (send
        <code>Accept: application/json</code>
        for structured JSON):
      </p>
      <x-marketing.docs.code title="Live journal schema &amp; instructions" verb="GET" verbClass="text-green-700">{{ $llmBaseUrl }}/{accessKey}</x-marketing.docs.code>
    </div>

    <div class="mb-10 border-b border-gray-200 pb-10 dark:border-gray-700">
      <x-marketing.docs.h2 id="mcp" title="MCP (Streamable HTTP)" />
      <p class="mb-4 text-sm">
        Connect MCP-compatible clients (Claude Desktop, Claude Code, Cursor, ChatGPT MCP) to the Streamable HTTP JSON-RPC 2.0 endpoint:
      </p>
      <div class="mb-4">
        <x-marketing.docs.code title="MCP endpoint" verb="POST" verbClass="text-blue-700">{{ $llmBaseUrl }}/{accessKey}/mcp</x-marketing.docs.code>
      </div>

      <pre class="mb-6 overflow-x-auto rounded-lg border border-gray-200 bg-gray-100 p-4 font-mono text-xs dark:border-gray-700 dark:bg-gray-800">{
  "mcpServers": {
    "journalos": {
      "type": "http",
      "url": "{{ $llmBaseUrl }}/{accessKey}/mcp"
    }
  }
}</pre>

      <p class="mb-2 text-sm font-semibold">Read tools (always available when enabled)</p>
      <ul class="mb-4 list-disc space-y-1 pl-5 text-sm">
        <li><code>get_journal_schema</code> — journal capabilities, active modules, endpoints, and allowed values</li>
        <li><code>get_entry</code> — read one day (`year`, `month`, `day`) as Markdown</li>
        <li><code>get_entries</code> — read a full year (`year`) or month (`year`, `month`) as Markdown</li>
        <li><code>search_entries</code> — full-text search in notes + combinable filters (`query`, `from`, `to`, `mood`, `energy`, `health`, `day_type`, `work_*`, `physical_activity`, `sexual_activity`, `hobbies`, `weather`, `people`, `tags`)</li>
        <li><code>get_stats</code> — multi-horizon analytics, averages, streaks, distributions, multi-year comparison, and automatic correlations</li>
        <li><code>get_people_intelligence</code> — People Intelligence directory (multi-year day/event/interaction counts &amp; completeness) or full person dossier with paginated history</li>
        <li><code>get_owner_intelligence</code> — evidence-based Owner Intelligence overview (Personal DNA, 12 domains, patterns, correlations, predictions) or single domain detail</li>
        <li><code>get_raw_evidence</code> — immutable verbatim raw source evidence (WhatsApp/SMS excerpts, audio transcripts, photo OCR, email, PDF) for fact-checking</li>
        <li><code>get_media</code> — cultural &amp; media history (`media_type` / `type`, `topic`) with unfiltered `by_type` counters (includes `movie` and `tech`)</li>
        <li><code>get_data_quality</code>, <code>get_life_patterns</code>, <code>get_personal_evolution</code>, <code>get_predictions</code>, <code>get_behavioral_intelligence</code>, <code>get_decision_analysis</code> — Predictive Intelligence Suite (validation scores, discovered patterns, evolution/beliefs, immutable forecasts &amp; drift, behavioral loops, cognitive bias hypotheses)</li>
        <li><code>list_scenarios</code>, <code>compare_scenarios</code>, <code>get_self_analysis</code> — persisted What-If life simulations &amp; 20-section Self-Analysis Reports with version-to-version diff</li>
        <li><code>get_ml_status</code>, <code>list_ml_models</code>, <code>get_ml_predictions</code>, <code>get_ml_analytics_overlay</code> — Unified ML Engine status, registered models/metrics, traceable predictions, and Analytics ML overlay (feature importances, Isolation Forest anomalies, K-Means++ clusters)</li>
      </ul>

      <p class="mb-2 text-sm font-semibold">Write tools (exposed only in `read_write` mode)</p>
      <ul class="list-disc space-y-1 pl-5 text-sm">
        <li><code>update_entry</code> — create or update `notes`, `append_notes`, `reset_notes`, `modules`, `reset_modules`, `add_books`, `remove_books`</li>
        <li><code>update_notes</code> — write or append notes (`year`, `month`, `day`, `notes`, optional `append`)</li>
        <li><code>reset_notes</code> — clear notes for a date</li>
        <li><code>update_module</code> — update one module (`year`, `month`, `day`, `module`, `data`)</li>
        <li><code>reset_module</code> — clear one module (`year`, `month`, `day`, `module`)</li>
        <li><code>manage_reading_books</code> — add (`add_books`) or remove (`remove_books`) books on a date</li>
        <li><code>bulk_update_entries</code> — batch create or update up to 100 entries in one call (`entries`, optional `atomic`)</li>
        <li><code>upsert_person_dossier</code> — merge biographical facts (spouse/partner, children, parents, pets, job, aliases) and 6-dimension psychological profiles (writing style, behavioral patterns, words vs actions, external influences, values/needs/fears, interaction playbook)</li>
        <li><code>record_raw_evidence</code> — store immutable verbatim excerpts/transcripts deduplicated idempotently by SHA-256</li>
        <li><code>create_life_scenario</code>, <code>generate_self_analysis</code> — persist hypothetical What-If life simulations (with Monte Carlo bounds) &amp; generate immutable 20-section Self-Analysis Reports</li>
        <li><code>train_ml_model</code>, <code>run_ml_inference</code>, <code>submit_ml_feedback</code>, <code>rollback_ml_model</code> — train local ML models with temporal validation, run explained inference, record validation feedback, and roll back versions</li>
      </ul>
    </div>

    <div class="mb-10 border-b border-gray-200 pb-10 dark:border-gray-700">
      <x-marketing.docs.h2 id="http-endpoints" title="Direct HTTP endpoints (Read &amp; Write)" />

      <div class="mb-6 space-y-2 font-mono text-xs">
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/{year}/{month}</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/{year}</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/search?q=...&amp;from=YYYY-MM-DD&amp;to=YYYY-MM-DD&amp;mood=...&amp;people=...&amp;tags=...</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/stats?from=YYYY-MM-DD&amp;to=YYYY-MM-DD</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/people &amp; GET /people/{id_or_name}?year=YYYY&amp;page=1</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/owner-intelligence?domain=... (12 domains, Personal DNA, Self-Analysis Report)</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/quality?status=open&amp;type=... (Knowledge Validation scores &amp; issues)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/quality/scan &amp; POST /quality/issues/{id}/resolve</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/patterns?category=...&amp;lifecycle_status=... (discovered life patterns)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/patterns/discover &amp; POST /patterns/{id}/status</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/evolution?from_a=...&amp;to_a=...&amp;from_b=...&amp;to_b=...&amp;as_of=...</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/evolution/snapshot &amp; POST /evolution/beliefs</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/predictions (immutable forecasts &amp; drift metrics)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/predictions/generate &amp; POST /predictions/evaluate</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/behavioral &amp; GET /decisions/analysis</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/behavioral/analyze</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/scenarios &amp; GET /scenarios/compare?ids=1,2</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/scenarios (persist What-If simulation with uncertainty bounds)</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/self-analysis?version=2&amp;compare_version=1 (20-section Self-Analysis Reports)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/self-analysis (generate immutable 20-section Self-Analysis Report)</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/ml/status, /ml/models, /ml/predictions, /ml/overlay (Unified ML Engine)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/ml/train, /ml/infer, /ml/feedback, /ml/rollback</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/media?type=...|media_type=... (unfiltered <code>by_type</code>, supports <code>movie</code> &amp; <code>tech</code>)</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/evidence?date=YYYY-MM-DD&amp;source_type=...&amp;q=...</div>
        <div class="rounded-lg border border-gray-200 p-2 dark:border-gray-700">GET {{ $llmBaseUrl }}/{accessKey}/attachments?date=YYYY-MM-DD&amp;sha256=...&amp;mime_type=... &amp; GET /attachments/{id}</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/evidence (immutable raw evidence, single or items[])</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/attachments (multipart <code>file</code> or JSON <code>content_base64</code>, max 25 MiB, SHA-256 dedup)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/events (structured events with provenance &amp; people[])</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/decisions &amp; POST /media &amp; POST /graph/edges</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST|PUT {{ $llmBaseUrl }}/{accessKey}/people (upsert biographical &amp; psychological dossier)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">POST {{ $llmBaseUrl }}/{accessKey}/bulk (up to 100 entries + optional people_profiles)</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">PUT|POST {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">PUT|POST|DELETE {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}/notes</div>
        <div class="rounded-lg border border-amber-200 bg-amber-50/50 p-2 dark:border-amber-800 dark:bg-amber-950/30">PUT|POST|DELETE {{ $llmBaseUrl }}/{accessKey}/{year}/{month}/{day}/modules/{module}</div>
      </div>

      <p class="mb-2 text-sm">
        Write endpoints automatically create the day's entry if missing, validate atomically, and return JSON (<code>{"data": {...}, "markdown": "..."}</code>) by default or Markdown when <code>Accept: text/markdown</code> is sent. You can also send raw <code>Content-Type: text/markdown</code> directly to write notes (use <code>?append=1</code> to append).
      </p>

      <pre class="overflow-x-auto rounded-lg border border-gray-200 bg-gray-100 p-4 font-mono text-xs dark:border-gray-700 dark:bg-gray-800">curl -X PUT "{{ $llmBaseUrl }}/{accessKey}/2026/1/27" \
  -H "Content-Type: application/json" \
  -d '{
    "notes": "Productive day working remotely.",
    "append_notes": false,
    "modules": {
      "sleep": { "bedtime": "23:00", "wake_up_time": "07:15" },
      "mood": { "mood": "great" },
      "work": { "worked": "yes", "work_mode": "remote", "work_load": "medium" }
    },
    "reset_modules": ["travel"],
    "add_books": [{ "name": "Dune", "status": "continued" }]
  }'</pre>
    </div>

    <div class="mb-10 border-b border-gray-200 pb-10 dark:border-gray-700">
      <x-marketing.docs.h2 id="evidence-provenance" title="Evidence &amp; Provenance Contract" />
      <p class="mb-3 text-sm">
        Store primary verbatim excerpts and transcripts in <code>raw_evidence</code> separately from synthesized diary <code>notes</code> so local models can perform independent fact-checking and counter-analysis.
      </p>
      <pre class="mb-4 overflow-x-auto rounded-lg border border-gray-200 bg-gray-100 p-4 font-mono text-xs dark:border-gray-700 dark:bg-gray-800">POST {{ $llmBaseUrl }}/{accessKey}/evidence
{
  "date": "2026-12-19",
  "source_type": "whatsapp",
  "source_identifier": "whatsapp:+393481234567:2026-12-19",
  "raw_excerpt_or_transcript": "[21:14] Marco: Ci vediamo alle 21:30 al Tablo.",
  "metadata_json": { "chat": "Marco Rossi" }
}</pre>
      <p class="mb-2 text-xs text-gray-600 dark:text-gray-300">
        Supported <code>source_type</code>: <code>whatsapp</code>, <code>sms</code>, <code>audio_transcript</code>, <code>photo_ocr</code>, <code>pdf</code>, <code>email</code>, <code>csv</code>, <code>note_raw</code>, <code>other</code>. Deduplication is idempotent by <code>sha256</code>. Attach <code>provenance</code> (<code>source_type</code>, <code>source_identifier</code>, <code>evidence_excerpt</code>, <code>inference_level</code>, <code>confidence</code>) to <code>POST /events</code> and <code>POST /assertions</code>.
      </p>
      <p class="text-xs text-gray-600 dark:text-gray-300">
        <strong>Knowledge Graph:</strong> <code>person &harr; person</code> edges are generated only from co-participation in the same single <code>LifeEvent</code> (<code>people[]</code>), declared relationships in People dossiers, or explicit <code>POST /graph/edges</code> — never from same-day <code>people_tags</code> co-occurrence.
      </p>
    </div>

    <div>
      <x-marketing.docs.h2 id="modules" title="Writable modules &amp; allowed values" />
      <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">
        Both <code>snake_case</code> and <code>kebab-case</code> module names are accepted. Boolean <code>true</code>/<code>false</code> values are automatically normalized to <code>"yes"</code>/<code>"no"</code> on yes/no fields.
      </p>

      <div class="space-y-4">
        @foreach ($modules as $moduleKey => $module)
          <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
            <h3 class="mb-2 font-mono text-sm font-semibold">
              {{ $moduleKey }}
              <span class="font-sans font-normal text-gray-500 dark:text-gray-400">&mdash; {{ $module['label'] }}</span>
            </h3>
            <ul class="space-y-1 text-xs">
              @foreach ($module['fields'] as $fieldName => $field)
                <li>
                  <code class="font-semibold">{{ $fieldName }}</code>
                  ({{ $field['type'] }}@if (in_array($fieldName, $module['required'], true)), required @endif):
                  {{ $field['description'] }}
                  @if (! empty($field['values']))
                    <span class="text-gray-600 dark:text-gray-300">
                      Values:
                      @foreach ($field['values'] as $val)
                        <code>{{ $val }}</code>@if (! $loop->last), @endif
                      @endforeach
                    </span>
                  @endif
                </li>
              @endforeach
              @if ($moduleKey === 'reading')
                <li>
                  <code class="font-semibold">add_books</code> / <code class="font-semibold">remove_books</code>:
                  book titles or <code>{"name", "status"}</code> with status:
                  @foreach ($bookStatuses as $status)
                    <code>{{ $status }}</code>@if (! $loop->last), @endif
                  @endforeach
                </li>
              @endif
            </ul>
          </div>
        @endforeach
      </div>
    </div>
  </div>
</x-marketing-docs-layout>
