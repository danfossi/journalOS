# JournalOS LLM Access Guide (HTTP & MCP)

> **For LLMs and Agents:** This document contains everything needed to read and write entries in a JournalOS journal using either **MCP (Streamable HTTP)** or **direct HTTP endpoints**. Replace `{BASE_URL}` with the JournalOS instance URL (for example `https://journalos.example.com`) and `{ACCESS_KEY}` with the journal's 64-character LLM access key.

## 1. Access Modes & Authentication

Each journal has its own scoped LLM access setting under **Journal Settings → LLM access** (`/journals/{slug}/settings/llm`):

| Mode | Value | Read | Write | Key behavior |
| --- | --- | --- | --- | --- |
| **Disabled** | `none` | No (`404`) | No (`404`) | Key is cleared |
| **Read-only** | `read` | Yes | No (`403` on HTTP, error on MCP) | 64-char random key |
| **Read and write** | `read_write` | Yes | Yes | Same key preserved when switching between `read` and `read_write` |

### Key rules for LLMs

- **Stateless auth:** The `{ACCESS_KEY}` in the URL path authenticates the request directly. No cookies, no session, no `Authorization` header, and **no CSRF token** are required.
- **Scoped to one journal:** The key only grants access to the journal it belongs to — never other journals or account-level settings.
- **Rate limit:** `60` requests per minute per client across `/llm/{ACCESS_KEY}/*`.
- **Past-entry protection:** If the journal has `can_edit_past = false`, writing to dates older than **7 days** is rejected with HTTP `403` (or MCP `isError: true`) without creating an entry.
- **Audit trail:** Every read and write operation (both HTTP and MCP) is logged in **Access history** with a `Read` or `Write` badge and timestamp.
- **Live discovery:** Always start by fetching `GET {BASE_URL}/llm/{ACCESS_KEY}` (or calling MCP tool `get_journal_schema`) to check the journal's current `access_mode`, `can_edit_past`, and active layout modules.

---

## 2. Option A — MCP (Streamable HTTP)

Use this option with **Claude Desktop**, **Claude Code**, **Cursor**, **ChatGPT MCP**, or any MCP client supporting **Streamable HTTP (JSON-RPC 2.0)**.

### Endpoint

```text
{BASE_URL}/llm/{ACCESS_KEY}/mcp
```

- `POST`: JSON-RPC 2.0 requests and notifications (`Content-Type: application/json`)
- `GET`: returns `405 Method Not Allowed` (stateless server, no standalone SSE stream)
- `DELETE`: returns `204 No Content`
- Supported MCP protocol versions: `2025-11-25`, `2025-06-18` (default), `2025-03-26`, `2024-11-05`

### Client Configuration Example

```json
{
  "mcpServers": {
    "journalos": {
      "type": "http",
      "url": "{BASE_URL}/llm/{ACCESS_KEY}/mcp"
    }
  }
}
```

### Available MCP Tools

Read tools are always listed when LLM access is enabled (`read` or `read_write`). Write tools are listed and executable **only** when the journal is in `read_write` mode.

| Tool | Permission | Required args | Optional args | Description |
| --- | --- | --- | --- | --- |
| `get_journal_schema` | Read | *(none)* | *(none)* | Returns journal metadata, `access_mode`, `can_edit_past`, active layout modules, endpoints, and allowed module values |
| `get_entry` | Read | `year`, `month`, `day` | *(none)* | Reads a single day's entry as Markdown |
| `get_entries` | Read | `year` | `month` | Reads all entries for a full year or a single month as Markdown |
| `search_entries` | Read | *(none)* | `query`, `from`, `to`, `mood`, `energy`, `health`, `day_type`, `work_mode`, `work_load`, `work_procrastinated`, `physical_activity`, `sexual_activity`, `hobbies`, `weather`, `people`, `tags`, `sort`, `page`, `per_page` | Full-text search in notes and multi-criteria filtering across journal entries |
| `get_stats` | Read | *(none)* | `from`, `to`, `range`, `year`, `month`, `date` | Multi-horizon analytics, averages, distributions, streaks, multi-year comparison, and automatic correlations |
| `get_raw_evidence` | Read | *(none)* | `date`, `from`, `to`, `source_type`, `q`, `limit`, `page` | Reads immutable verbatim source transcripts (`whatsapp`, `sms`, `audio_transcript`, `photo_ocr`, `pdf`, `email`, `csv`) |
| `list_attachments` | Read | *(none)* | `date`, `from`, `to`, `sha256`, `mime_type`, `life_event_id`, `q`, `limit`, `page` | Lists uploaded binary attachments (photos, audio, screenshots, PDFs) with SHA-256 checksums and download URLs |
| `get_owner_intelligence` | Read | *(none)* | `domain` | Reads Owner Intelligence overview (Personal DNA, 12 domains, patterns, correlations, anomalies, predictions, latest Self-Analysis Report) |
| `get_data_quality` | Read | *(none)* | `status`, `type`, `severity`, `scan` | Reads Knowledge Validation snapshots (Completeness / Validation / Consistency) and open issues |
| `resolve_validation_issue` | Write | `issue_id`, `action` | `note`, `winning_assertion_id` | Confirms, resolves, rejects, or defers a validation issue without destroying original evidence |
| `get_life_patterns` | Read | *(none)* | `category`, `lifecycle_status`, `min_confidence` | Lists discovered cross-domain, temporal, habit, and financial life patterns with statistical significance and contradictions |
| `discover_life_patterns` | Write | *(none)* | *(none)* | Runs the autonomous Life Patterns Discovery Engine (enforces minimum sample/support and preserves validated/rejected statuses) |
| `update_pattern_status` | Write | `pattern_id`, `status` | `note` | Transitions a pattern lifecycle (`discovered`, `under_review`, `validated`, `rejected`, `active`, `dormant`) with version history |
| `get_personal_evolution` | Read | *(none)* | `from_a`, `to_a`, `from_b`, `to_b`, `as_of` | Longitudinal 6-dimension period comparison (with tracking-gap warnings) and versioned values/beliefs evolution |
| `record_personal_belief` | Write | `category`, `title`, `statement` | `valid_from`, `attribute_key` | Records an explicitly declared personal value, principle, belief, priority, or boundary |
| `get_predictions` | Read | *(none)* | *(none)* | Reads immutable statistical forecasts (7 domains, uncertainty intervals) and model drift evaluations |
| `generate_predictions` | Write | *(none)* | `horizon_type` (`short`\|`medium`\|`long`) | Generates immutable forecasts (withholds probabilities when evidence is insufficient) |
| `evaluate_predictions` | Write | *(none)* | *(none)* | Evaluates matured forecasts against actual outcomes (MAE, Brier, FP/FN, drift) |
| `get_behavioral_intelligence` | Read | *(none)* | *(none)* | Returns explicit TRIGGER → BEHAVIOR → CONSEQUENCE loops, habit lifecycle states, and suggested experiments |
| `get_decision_analysis` | Read | *(none)* | *(none)* | Returns decision quality metrics and cognitive bias hypotheses (analytical only, never diagnoses) |
| `update_behavioral_experiment` | Write | `experiment_id`, `status` | `actual_outcome`, `outcome_rating` | Adopts, completes, abandons, or dismisses a user-controlled behavioral experiment |
| `list_scenarios` | Read | *(none)* | *(none)* | Lists persisted hypothetical life simulation scenarios with assumptions, constraints, and uncertainty bounds |
| `compare_scenarios` | Read | *(none)* | `ids` | Compares up to 6 persisted scenarios side by side by expected outcomes, uncertainty level, sample size, and trade-offs |
| `create_life_scenario` | Write | `scenario_type` | `simulation_method`, `title`, `parameters` | Runs and persists a What-If simulation (8 types, deterministic Monte Carlo bootstrap when sample >= 14) |
| `get_self_analysis` | Read | *(none)* | `version`, `compare_version` | Reads immutable 20-section Self-Analysis Reports with optional version-to-version diff |
| `generate_self_analysis` | Write | *(none)* | `period_type`, `period_from`, `period_to`, `use_ai` | Generates a new immutable 20-section Self-Analysis Report consuming Phases 1–6 outputs |
| `get_ml_status` | Read | *(none)* | *(none)* | Unified ML Engine status, CPU-only runtime profile, and domain readiness/abstention gates |
| `list_ml_models` | Read | *(none)* | *(none)* | Lists registered ML models, active versions, metrics, and baseline-gate status |
| `get_ml_predictions` | Read | *(none)* | *(none)* | Recent traceable ML predictions with intervals, explanations, and validation status |
| `get_ml_analytics_overlay` | Read | *(none)* | *(none)* | Normalized feature importances, Isolation Forest anomalies, and K-Means++ clusters |
| `train_ml_model` | Write | `model_key` | `auto_promote` | Trains a local ML model using strict temporal validation and baseline gating |
| `run_ml_inference` | Write | `model_key` | `input`, `target_date`, `persist` | Runs inference against an active HMAC-signed JSON artifact with explanations |
| `submit_ml_feedback` | Write | `feedback_type` | `prediction_id`, `model_id`, `corrected_label`, `corrected_value`, `note` | Records human validation feedback on ML predictions or models |
| `rollback_ml_model` | Write | `model_key`, `version` | *(none)* | Rolls back an ML model to a previous persisted artifact version |
| `get_people_intelligence` | Read | *(none)* | `person`, `year`, `month`, `page` | Reads People Intelligence directory or full multi-year dossier for a person (owner excluded by design) |
| `get_media` | Read | *(none)* | `media_type` / `type`, `topic` | Reads Media & Cultural Intelligence items (`movie`, `series`, `music`, `album`, `book`, `audiobook`, `podcast`, `videogame`, `documentary`, `course`, `article`, `tech`) with unfiltered `by_type` counts |
| `get_decisions` | Read | *(none)* | *(none)* | Reads Decision Intelligence log and 30/90/180-day retrospective reviews |
| `get_knowledge_graph` | Read | *(none)* | `type`, `as_of`, `q` | Reads temporally aware Knowledge Graph snapshot and life impact factors |
| `record_raw_evidence` | Write | `date`, `source_type`, `source_identifier`, `raw_excerpt_or_transcript` | `metadata_json`, `sha256` | Stores immutable primary source excerpts (idempotent by `sha256`; also populated by Settings → Integrations → WhatsApp `.zip` importer) |
| `upload_attachment` | Write | `filename`, `content_base64` | `mime_type`, `date`, `life_event_id`, `caption`, `taken_at`, `source_reference`, `metadata` | Uploads a binary attachment (max 25 MiB, idempotent by `sha256`) linked to a day and/or event |
| `record_event` | Write | `event_type`, `name` | `event_date`, `description`, `people`, `locations`, `source_type`, `source_identifier`, `evidence_excerpt` | Records a structured `LifeEvent` with provenance (co-participation in `people[]` builds `person ↔ person` graph edges) |
| `record_decision` | Write | `title`, `decided_at` | `domain`, `context`, `alternatives`, `selected_option`, `reasoning`, `expected_outcomes`, `risks` | Records a decision with automatic 30/90/180-day review scheduling |
| `record_media` | Write | `media_type`, `title` | `creator`, `consumed_at`, `completion_status`, `rating`, `topics`, `related_people` | Records consumed media/cultural items (including `movie` and `tech`) |
| `upsert_person_dossier` | Write | `name` | `aliases`, `merge`, `biographical`, `psychological` | Creates or merges a structured People Intelligence dossier |
| `update_entry` | Write | `year`, `month`, `day` | `notes`, `append_notes`, `reset_notes`, `modules`, `reset_modules`, `add_books`, `remove_books` | Creates or updates notes, multiple modules, resets, and books atomically; returns updated Markdown |
| `update_notes` | Write | `year`, `month`, `day`, `notes` | `append` (bool) | Writes or appends notes for a date; returns updated Markdown |
| `reset_notes` | Write | `year`, `month`, `day` | *(none)* | Clears notes for a date |
| `update_module` | Write | `year`, `month`, `day`, `module`, `data` | *(none)* | Updates one module (see Section 4 for `module` keys and `data` fields) |
| `reset_module` | Write | `year`, `month`, `day`, `module` | *(none)* | Clears all data for one module on a date |
| `manage_reading_books` | Write | `year`, `month`, `day` | `add_books`, `remove_books` | Adds and/or removes books logged on a date |
| `bulk_update_entries` | Write | `entries` | `atomic` (bool) | Batch creates or updates up to 100 journal entries in a single call |

### Raw JSON-RPC 2.0 Examples

**1. Initialize**

```bash
curl -sS -X POST "{BASE_URL}/llm/{ACCESS_KEY}/mcp" \
  -H "Content-Type: application/json" \
  -d '{
    "jsonrpc": "2.0",
    "id": 1,
    "method": "initialize",
    "params": {
      "protocolVersion": "2025-06-18",
      "capabilities": {},
      "clientInfo": { "name": "my-agent", "version": "1.0.0" }
    }
  }'
```

**2. Acknowledge initialization (notification — returns HTTP `202`)**

```bash
curl -i -X POST "{BASE_URL}/llm/{ACCESS_KEY}/mcp" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","method":"notifications/initialized"}'
```

**3. List tools**

```bash
curl -sS -X POST "{BASE_URL}/llm/{ACCESS_KEY}/mcp" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/list","params":{}}'
```

**4. Call `update_entry`**

```bash
curl -sS -X POST "{BASE_URL}/llm/{ACCESS_KEY}/mcp" \
  -H "Content-Type: application/json" \
  -d '{
    "jsonrpc": "2.0",
    "id": 3,
    "method": "tools/call",
    "params": {
      "name": "update_entry",
      "arguments": {
        "year": 2026,
        "month": 1,
        "day": 27,
        "notes": "Shipped the new release and took a walk.",
        "modules": {
          "mood": { "mood": "great" },
          "sleep": { "bedtime": "23:15", "wake_up_time": "07:00" }
        }
      }
    }
  }'
```

---

## 3. Option B — Direct HTTP Endpoints

Use this option with `curl`, ChatGPT Custom Actions, n8n, scripts, or any HTTP-capable agent.

### Endpoint Summary

| Method | Path | Permission | Purpose |
| --- | --- | --- | --- |
| `GET` | `/llm/{ACCESS_KEY}` | Read | Live journal schema & guide (Markdown by default, JSON with `Accept: application/json`) |
| `GET` | `/llm/{ACCESS_KEY}/{year}` | Read | Read all entries in a year (Markdown) |
| `GET` | `/llm/{ACCESS_KEY}/{year}/{month}` | Read | Read all entries in a month (Markdown) |
| `GET` | `/llm/{ACCESS_KEY}/{year}/{month}/{day}` | Read | Read a single day entry (Markdown) |
| `GET` | `/llm/{ACCESS_KEY}/search` | Read | Full-text search & combinable filters (JSON default, Markdown with `Accept: text/markdown` or `?format=markdown`) |
| `GET` | `/llm/{ACCESS_KEY}/stats` | Read | Multi-horizon analytics, averages, streaks, distributions & correlations (`?from=YYYY-MM-DD&to=YYYY-MM-DD`, JSON or Markdown) |
| `POST` | `/llm/{ACCESS_KEY}/bulk` | Write | Batch create/update up to 100 entries in one request (`{"entries": [...], "atomic": false}`) |
| `PUT` / `POST` | `/llm/{ACCESS_KEY}/{year}/{month}/{day}` | Write | Create or update full entry (notes, modules, resets, books) |
| `PUT` / `POST` | `/llm/{ACCESS_KEY}/{year}/{month}/{day}/notes` | Write | Write or append notes (JSON or raw `text/markdown`) |
| `DELETE` | `/llm/{ACCESS_KEY}/{year}/{month}/{day}/notes` | Write | Clear notes for that day |
| `PUT` / `POST` | `/llm/{ACCESS_KEY}/{year}/{month}/{day}/modules/{module}` | Write | Update one module (`snake_case` or `kebab-case`) |
| `DELETE` | `/llm/{ACCESS_KEY}/{year}/{month}/{day}/modules/{module}` | Write | Reset one module for that day |

### Reading Examples

```bash
# Live self-describing guide (Markdown)
curl -sS "{BASE_URL}/llm/{ACCESS_KEY}"

# Live schema (JSON)
curl -sS -H "Accept: application/json" "{BASE_URL}/llm/{ACCESS_KEY}"

# Read one day / month / year (Markdown)
curl -sS "{BASE_URL}/llm/{ACCESS_KEY}/2026/1/27"
curl -sS "{BASE_URL}/llm/{ACCESS_KEY}/2026/1"
curl -sS "{BASE_URL}/llm/{ACCESS_KEY}/2026"
```

### Writing Examples

All write endpoints:
- Accept both `PUT` and `POST`.
- Automatically create the day's entry (with the journal's active layout) if it does not exist yet.
- Validate all fields upfront and execute inside a database transaction (if any field fails validation, nothing is written).
- Return HTTP `200` with `{"data": { ...JournalEntryResource... }, "markdown": "..."}` by default. Pass `Accept: text/markdown` to receive only `text/markdown; charset=UTF-8`.

**Full day update (JSON)**

```bash
curl -sS -X PUT "{BASE_URL}/llm/{ACCESS_KEY}/2026/1/27" \
  -H "Content-Type: application/json" \
  -d '{
    "notes": "Productive day working remotely.",
    "append_notes": false,
    "modules": {
      "sleep": { "bedtime": "23:00", "wake_up_time": "07:15" },
      "mood": { "mood": "great" },
      "energy": { "energy": "high" },
      "work": { "worked": "yes", "work_mode": "remote", "work_load": "medium" },
      "reading": {
        "did_read_today": "yes",
        "reading_amount": "one solid session",
        "add_books": [{ "name": "Dune", "status": "continued" }]
      }
    },
    "reset_modules": ["travel"]
  }'
```

**Append to existing notes (JSON)**

```bash
curl -sS -X POST "{BASE_URL}/llm/{ACCESS_KEY}/2026/1/27/notes" \
  -H "Content-Type: application/json" \
  -d '{"notes": "Evening update: finished chapter 5.", "append": true}'
```

**Write or append notes as raw Markdown**

```bash
curl -sS -X PUT "{BASE_URL}/llm/{ACCESS_KEY}/2026/1/27/notes?append=1" \
  -H "Content-Type: text/markdown" \
  -H "Accept: text/markdown" \
  --data-binary "Raw markdown paragraph appended to today's notes."
```

**Update or reset a single module**

```bash
# Both snake_case (day_type) and kebab-case (day-type) work in the URL
curl -sS -X PUT "{BASE_URL}/llm/{ACCESS_KEY}/2026/1/27/modules/day-type" \
  -H "Content-Type: application/json" \
  -d '{"day_type": "workday"}'

curl -sS -X DELETE "{BASE_URL}/llm/{ACCESS_KEY}/2026/1/27/modules/day-type"
```

### HTTP Status Codes

| Status | Meaning |
| --- | --- |
| `200 OK` | Request succeeded |
| `403 Forbidden` | Journal is in `read` mode (writes disabled) OR `can_edit_past` is `false` and the date is older than 7 days |
| `404 Not Found` | Invalid access key, LLM access disabled (`none`), invalid date, unknown module path, or no entry found on `GET` |
| `422 Unprocessable Content` | Validation failed — JSON response lists exact field errors and allowed values |
| `429 Too Many Requests` | Exceeded 60 requests/minute rate limit |

---

## 4. Complete Module Reference (All 23 Modules)

Notes:
- Unless marked **(required)**, at least one field must be provided for the module.
- For `yes` / `no` fields, JSON booleans `true` / `false` are automatically normalized to `"yes"` / `"no"`.
- Module keys accept both `snake_case` and `kebab-case` (e.g. `physical_activity` or `physical-activity`).

### `sleep`
- `bedtime`: 24-hour `HH:MM` (e.g. `"23:00"`)
- `wake_up_time`: 24-hour `HH:MM` (e.g. `"07:15"`)
- `sleep_quality`: `"terrible"`, `"poor"`, `"fair"`, `"good"`, `"great"`
- `awakenings`: `"0"`, `"1-2"`, `"3+"`
- `nap_minutes`: integer (`0`–`1440`)

### `work`
- `worked`: `"yes"`, `"no"`
- `work_mode`: `"remote"`, `"on-site"`, `"hybrid"`
- `work_load`: `"light"`, `"medium"`, `"heavy"`
- `work_procrastinated`: `"yes"`, `"no"`

### `travel`
- `has_traveled` *(alias: `has_traveled_today`)*: `"yes"`, `"no"`
- `travel_modes` *(alias: `travel_mode`)*: non-empty array of `"car"`, `"plane"`, `"train"`, `"bike"`, `"bus"`, `"walk"`, `"boat"`, `"other"`

### `weather`
- `condition`: `"sunny"`, `"cloudy"`, `"rain"`, `"snow"`, `"mixed"`
- `temperature_range`: `"very_cold"`, `"cold"`, `"mild"`, `"warm"`, `"hot"`
- `precipitation`: `"none"`, `"light"`, `"heavy"`
- `daylight`: `"very_short"`, `"normal"`, `"very_long"`

### `weather_influence`
- `mood_effect`: `"positive"`, `"slight"`, `"none"`, `"negative"`
- `energy_effect`: `"boosted"`, `"neutral"`, `"drained"`
- `plans_influence`: `"none"`, `"slight"`, `"significant"`
- `outside_time`: `"a_lot"`, `"some"`, `"barely"`, `"not_at_all"`

### `shopping`
- `has_shopped` *(alias: `has_shopped_today`)*: `"yes"`, `"no"`
- `shopping_types` *(alias: `shopping_type`)*: non-empty array of `"groceries"`, `"clothes"`, `"electronics_tech"`, `"household_essentials"`, `"books_media"`, `"gifts"`, `"online_shopping"`, `"other"`
- `shopping_intent`: `"planned"`, `"opportunistic"`, `"impulse"`, `"replacement"`
- `shopping_context`: `"alone"`, `"with_partner"`, `"with_kids"`
- `shopping_for`: `"for_self"`, `"for_household"`, `"for_others"`

### `meals`
- `meal_presence`: non-empty array of `"breakfast"`, `"lunch"`, `"dinner"`, `"snack"`
- `meal_type`: `"home_cooked"`, `"takeout"`, `"restaurant"`, `"work_cafeteria"`
- `social_context`: `"alone"`, `"family"`, `"friends"`, `"colleagues"`
- `has_notes`: `"yes"`, `"no"` *(must not send `notes` when `"no"`)*
- `notes`: string (max `1000` characters)

### `kids`
- `had_kids_today` **(required)**: `"yes"`, `"no"`

### `day_type`
- `day_type` **(required)**: `"workday"`, `"day off"`, `"weekend"`, `"vacation"`, `"sick day"`

### `primary_obligation`
- `primary_obligation` **(required)**: `"work"`, `"family"`, `"personal"`, `"health"`, `"travel"`, `"none"`

### `physical_activity`
- `has_done_physical_activity`: `"yes"`, `"no"`
- `activity_types`: non-empty array of `"running"`, `"cycling"`, `"swimming"`, `"gym"`, `"walking"`, `"weights"`, `"martial_arts"`, `"motorsport"`, `"calisthenics"`, `"stretching"`, `"other"`
- `activity_type`: single activity type (legacy shorthand; same allowed values as `activity_types`)
- `activity_intensity`: `"light"`, `"moderate"`, `"intense"`
- `duration_minutes`: integer (`0`–`1440`)

### `health`
- `health` **(required)**: `"not great"`, `"okay"`, `"good"`

### `hygiene`
- `showered`: `"yes"`, `"no"`
- `brushed_teeth`: `"no"`, `"am"`, `"pm"`, `"both"`
- `skincare`: `"yes"`, `"no"`

### `mood`
- `mood` **(required)**: `"terrible"`, `"bad"`, `"okay"`, `"good"`, `"great"`

### `reading`
- `did_read_today`: `"yes"`, `"no"` *(setting `"no"` clears other reading fields and detaches books)*
- `reading_amount`: `"a few pages"`, `"one solid session"`, `"multiple sessions"`, `"deep immersion"`
- `mental_state`: `"stimulated"`, `"calm"`, `"neutral"`, `"overloaded"`
- `reading_feel`: `"effortless"`, `"engaging"`, `"demanding"`, `"hard to focus"`
- `want_continue`: `"strongly"`, `"somewhat"`, `"not really"`
- `reading_limit`: `"time"`, `"energy"`, `"distraction"`, `"nothing"`
- `add_books` *(also accepted at top level)*: array of book titles (`"Dune"`) or objects (`{"name": "Dune", "status": "started" | "continued" | "finished"}`, default `"continued"`)
- `remove_books` *(also accepted at top level)*: array of book titles to remove from the entry

### `sexual_activity`
- `had_sexual_activity`: `"yes"`, `"no"`
- `sexual_activity_type`: `"solo"`, `"with-partner"`, `"intimate-contact"`

### `energy`
- `energy` **(required)**: `"very low"`, `"low"`, `"normal"`, `"high"`, `"very high"`

### `cognitive_load`
- `cognitive_load` **(required)**: `"very low"`, `"low"`, `"high"`, `"overwhelming"`
- `primary_source`: `"work"`, `"personal life"`, `"relationships"`, `"health"`, `"uncertainty"`, `"mixed"`
- `load_quality`: `"productive"`, `"mixed"`, `"mostly wasteful"`

### `social_density`
- `social_density` **(required)**: `"alone"`, `"few people"`, `"crowd"`, `"too much"`

### `social_events`
- `event_type`: `"friends"`, `"family"`, `"work"`, `"networking"`, `"romantic"`, `"other"`
- `tone`: `"positive"`, `"neutral"`, `"draining"`
- `duration`: `"short"`, `"medium"`, `"long"`

### `hobbies`
- `did_hobbies`: `"yes"`, `"no"`
- `hobby_types`: non-empty array of `"music_instrument"`, `"gaming"`, `"concerts_live"`, `"motorsport"`, `"tech_homelab"`, `"movies_tv"`, `"art_creative"`, `"other"`
- `duration_minutes`: integer (`0`–`1440`)
- `enjoyment`: `"low"`, `"medium"`, `"high"`

### `substances_habits`
- `alcohol`: `"none"`, `"light"`, `"moderate"`, `"heavy"`
- `caffeine_cups`: integer (`0`–`50`)
- `nicotine`: `"no"`, `"light"`, `"moderate"`, `"heavy"`
- `medications_supplements`: comma-separated string or array of strings (max 30 items, 100 chars each)
- `drugs`: `"no"`, `"light"`, `"moderate"`, `"heavy"`

### `people_tags`
- `people`: array of person names (replaces existing people on the entry)
- `tags`: array of free-form tags (replaces existing tags on the entry; leading `#` stripped)
- `add_people` / `remove_people`: incremental arrays of person names
- `add_tags` / `remove_tags`: incremental arrays of tags

---

## 5. Personal Intelligence System Endpoints & MCP Tools (Phases 5–10)

All Personal Intelligence capabilities integrate seamlessly with the same scoped `{ACCESS_KEY}` auth, rate limiting, and audit logs.

### Additional Read Endpoints (`read` or `read_write`)
- `GET /llm/{ACCESS_KEY}/timeline` — Unified chronological timeline (deduplicated multi-source life events + journal modules)
- `GET /llm/{ACCESS_KEY}/assertions` — Provenance-backed structured facts & assertions (`observed|extracted|inferred|calculated`)
- `GET /llm/{ACCESS_KEY}/events` — Deduplicated structured life events with temporal precision, entities, and sources
- `GET /llm/{ACCESS_KEY}/entities` — Canonical entities (`person|organization|location|project|activity`) and aliases
- `GET /llm/{ACCESS_KEY}/tracking/health-metrics` — Quantitative biometric & health measurements
- `GET /llm/{ACCESS_KEY}/tracking/nutrition` — Granular food/macro records (explicitly distinguishing `measured` vs `estimated`)
- `GET /llm/{ACCESS_KEY}/tracking/social-interactions` — In-person vs digital interactions linked to canonical people
- `GET /llm/{ACCESS_KEY}/tracking/finance/transactions` — Financial transactions & budgets
- `GET /llm/{ACCESS_KEY}/goals` — Goals, milestones, and progress logs
- `POST /llm/{ACCESS_KEY}/intelligence` — Evidence-backed natural-language Life Intelligence queries (deterministic grounding + limitations)
- `GET /llm/{ACCESS_KEY}/reports` and `GET /llm/{ACCESS_KEY}/reports/{report}/versions/{version}` — Immutable historical life reports

### Additional Write Endpoints (`read_write` only)
- `POST /llm/{ACCESS_KEY}/assertions` & `PUT /llm/{ACCESS_KEY}/assertions/{assertion}` — Record / bitemporally correct assertions
- `POST /llm/{ACCESS_KEY}/events` & `POST /llm/{ACCESS_KEY}/events/merge` — Record multi-source events / reversible fusion
- `POST /llm/{ACCESS_KEY}/entities/merge` — Reversible entity merge preserving alias history
- `POST /llm/{ACCESS_KEY}/sources/{source}/invalidate` — Cascade invalidation from deleted/retracted source records
- `POST /llm/{ACCESS_KEY}/tracking/health-metrics`, `/tracking/nutrition`, `/tracking/social-interactions`, `/tracking/finance/transactions`, `/tracking/digital-activity`
- `POST /llm/{ACCESS_KEY}/goals` & `POST /llm/{ACCESS_KEY}/goals/{goal}/progress`
- `POST /llm/{ACCESS_KEY}/reports` & `POST /llm/{ACCESS_KEY}/reports/{report}/regenerate` — Generate immutable PDF/JSON historical life reports

### Additional MCP Tools
- **Read:** `get_assertions`, `get_events`, `get_entities`, `get_timeline`, `get_goals`, `ask_life_intelligence`, `list_reports`
- **Write:** `record_assertion`, `record_event`, `log_health_metric`, `log_nutrition_item`, `log_social_interaction`, `log_financial_transaction`, `log_digital_activity`, `manage_goal`, `generate_report`
