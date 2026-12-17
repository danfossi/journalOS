# JournalOS — Personal Intelligence System Architecture & Design

**Baseline commit:** `17aeba2` (Phases 1–4 complete, 1,324 PHPUnit tests / 4,822 assertions, PHPStan Level 5 clean)  
**Target:** Evolution into an Evidence-Based Personal Intelligence System (Stages 1–7 / Phases 5–10)

---

## 1. Verified Repository Inventory

### 1.1 Stack & Runtime
- **Backend:** PHP 8.4, Laravel 12, SQLite (with FTS5 enabled), Sanctum v4, Tonysm RichText Laravel, Stevebauman Purify.
- **Frontend:** Blade, AlpineJS v3, Alpine Ajax, Hotwired Turbo, Tailwind CSS v4, Vite v7 (no SPA framework).
- **PHP Extensions (verified on VM):** `intl`, `mbstring`, `pdo_sqlite`, `sqlite3`, `zlib`. **No GD/Imagick, no headless Chromium, no Composer PDF package installed.**
- **Storage:** Private local disk at `storage/app/private` (`config/filesystems.php` → `local`).
- **Queues:** Database-backed `jobs` table; project convention queues background jobs on `low`.
- **Authorization:**
  - Web: `auth` + `journal` (`CheckJournal` verifies `journal.user_id === Auth::id()`, returns `404` otherwise).
  - Sanctum API: `auth:sanctum` + `journal.api` / `journal.entry.api`.
  - LLM/MCP: `throttle:60,1` + `journal.llm` (read) / `journal.llm:write` (read_write), journal-scoped 64-char key, audit trail in `journal_llm_access_logs`, past-edit lock (`can_edit_past`).

### 1.2 Existing Ingestion Workflow (Preserved — No Parallel Pipeline)
- **Web UI:** Module controllers under `app/Http/Controllers/App/Journals/Modules/*` → `app/Actions/Log*` → `CheckPresenceOfContentInJournalEntry`.
- **REST API (Sanctum):** `app/Http/Controllers/Api/Journals/Modules/*` → same `app/Actions/Log*`.
- **LLM HTTP & MCP:**
  - `PUT|POST /llm/{accessKey}/{year}/{month}/{day}` + `/notes` + `/modules/{module}` + `POST /llm/{accessKey}/bulk`
  - `POST /llm/{accessKey}/mcp` (`McpController`: `get_journal_schema`, `get_entry`, `get_entries`, `search_entries`, `get_stats`, `update_entry`, `update_notes`, `reset_notes`, `update_module`, `reset_module`, `manage_reading_books`, `bulk_update_entries`)
  - All LLM writes flow through `UpdateJournalEntryForLLM` / `BulkUpdateJournalEntriesForLLM` with atomic per-entry transactions.
- **Integration strategy:** Extend `UpdateJournalEntryForLLM` and `BulkUpdateJournalEntriesForLLM` (100% backwards compatible) to accept optional `sources`, `provenance`, `assertions`, `events`, and `attachments` alongside `notes` and `modules`. Web UI manual edits remain unchanged and are classified as `observed`.

### 1.3 Existing Modules (23 in `ModuleCatalog`)
`sleep`, `work`, `travel`, `weather`, `weather_influence`, `shopping`, `meals`, `kids`, `day_type`, `primary_obligation`, `physical_activity`, `health`, `hygiene`, `mood`, `reading`, `sexual_activity`, `energy`, `cognitive_load`, `social_density`, `social_events`, `hobbies`, `substances_habits`, `people_tags`.
- Module columns are mostly `'encrypted'` text columns (`'encrypted:array'` for arrays); `journal_entries(journal_id, year, month, day)`, `journal_people`, `journal_tags`, and `journal_entry_notes_fts` (SQLite FTS5) are indexed plaintext tables for fast SQL querying.

### 1.4 Existing Analytics & Search
- `SearchJournalEntries`: SQLite FTS5 + triggers on `rich_texts` + combinable module/date/people/tags filters + `<mark>` snippet highlighting.
- `GetJournalAnalytics`: 6 time horizons (`day`, `week`, `month`, `year`, `all`, `custom`), 6-metric annual heatmap, SVG trend charts with 7d/30d moving averages, distributions, streaks, multi-year table, basic mood/energy correlations.

---

## 2. Identified Gaps & Architectural Solutions

| Gap | Solution |
| --- | --- |
| No universal provenance, inference level, confidence, or verification status | **Phase 5:** `source_records`, `data_assertions`, `assertion_revisions`, `assertion_evidence` tables + enums (`InferenceLevel`, `VerificationStatus`, `MissingDataState`). |
| No structured multi-source `LifeEvent` / deduplication / fusion / conflict tracking | **Phase 5:** `life_events`, `life_event_sources`, `life_event_entities`, `life_event_relations`, `life_event_revisions` + `ResolveLifeEvent` (candidate matching, temporal/entity/contextual scoring, reversible merge/fusion, conflict preservation). |
| People/tags exist, but no unified canonical entity registry (orgs, places, projects, activities) or alias merges | **Phase 5:** `journal_entities`, `journal_entity_aliases`, `journal_entity_merges` synced cleanly with `journal_people` & `journal_tags` (reversible merge history). |
| No private photo/attachment storage | **Phase 5:** `journal_attachments` stored on private `local` disk (`storage/app/private/journals/{id}/attachments/...`), served only via authorized controller routes, linked to entries/events/sources. |
| No unified chronological timeline across modules & multi-source events | **Phase 6:** `/journals/{slug}/timeline` + `GetUnifiedLifeTimeline` action unifying `life_events` + module-derived observations without duplicating multi-source events. |
| Missing granular Health metrics, Nutrition items, Productivity counters, Social interactions, Finance, Digital Activity, Goals | **Phase 7:** Extend existing `module_health`, `module_meals`, `module_work`, `people_tags` + add indexed tables (`health_metrics`, `nutrition_items`, `social_interactions`, `financial_transactions`, `financial_budgets`, `module_digital_activity`, `goals`, `goal_milestones`, `goal_progress_logs`). |
| Analytics lacks Pearson/Spearman, lagged correlations (+24h/+48h/+72h), partial correlations, 7/30/90/365d rolling baselines, anomaly/pattern/seasonality/change-point/recovery/goal analysis, completeness metadata | **Phase 8:** Extend `GetJournalAnalytics` + modular `App\Services\Analytics\AdvancedAnalyticsEngine` (no duplicate engine). |
| No evidence-backed natural-language Life Intelligence query layer | **Phase 9:** `AnswerLifeIntelligenceQuery` deterministic intent + query/analytics evidence assembler exposed via `/journals/{slug}/intelligence`, `POST /llm/{key}/intelligence`, and MCP tool `ask_life_intelligence`. |
| No PDF/JSON Historical Life Report or PDF library installed | **Phase 10:** Pure PHP zero-dependency A4 PDF 1.4 generator (`App\Services\Pdf\NativePdfDocument` using `zlib` FlateDecode, native vector chart/table drawing, native JPEG `/DCTDecode` + PNG `/FlateDecode` image embedding) + immutable versioned `historical_reports` stored on private disk + `/journals/{slug}/reports` UI + queued `GenerateHistoricalReportJob` + LLM/MCP tools. |

---

## 3. Non-Destructive Database Migration Plan

1. `2026_12_16_500001_create_data_intelligence_foundation_tables.php` — `source_records`, `journal_attachments`, `journal_entities`, `journal_entity_aliases`, `journal_entity_merges`, `data_assertions`, `assertion_revisions`, `assertion_evidence`, `life_events`, `life_event_sources`, `life_event_entities`, `life_event_relations`, `life_event_revisions` + FTS5 index on `life_events` (SQLite).
2. `2026_12_16_700001_extend_existing_modules_for_phase7.php` — additive nullable columns on `module_health`, `module_meals`, `module_work`.
3. `2026_12_16_700002_create_phase7_tracking_tables.php` — `health_metrics`, `nutrition_items`, `social_interactions`, `financial_transactions`, `financial_budgets`, `module_digital_activity`, `goals`, `goal_milestones`, `goal_progress_logs`.
4. `2026_12_16_800001_create_analytics_snapshots_table.php` — `analytics_snapshots` for reproducible cached period summaries.
5. `2026_12_16_100001_create_historical_reports_tables.php` — `historical_reports`, `historical_report_versions` (immutable artifacts on private disk).

---

## 4. Security & Privacy Controls

- Every new web route lives inside `middleware(['auth', 'verified', 'journal'])` (cross-user access returns `404`).
- Attachments and report PDFs/JSONs live strictly on the `local` private disk (`storage/app/private`), NEVER in `public/`, and download routes verify journal ownership (`CheckJournal`) or valid journal LLM key (`CheckJournalLlmAccess`).
- Source deletion/invalidation propagates via `InvalidateSourceRecord` / `CorrectAssertion` actions (transactional, preserves audit trail, marks derived assertions invalidated rather than silently corrupting derived totals).
- All LLM & MCP reads/writes respect `llm_access_mode` (`none` / `read` / `read_write`), `can_edit_past`, rate limiting (`60 req/min`), and `journal_llm_access_logs`.
