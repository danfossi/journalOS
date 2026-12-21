# JournalOS — Unified Personal Data Model

## 1. Core Temporal & Epistemic Semantics
Every intelligence record preserves:
- **Temporal fields:** `occurred_at` / `event_date` (when it happened), `source_timestamp` (original source time), `recorded_at` / `created_at` (when recorded in JournalOS), `updated_at`, and `valid_from` / `valid_until` (fact/edge validity window).
- **Epistemic classification (`inference_level`):** `observed`, `extracted`, `inferred`, `calculated`.
- **Verification (`verification_status`):** `unverified`, `verified`, `rejected`.
- **Missing-data semantics:** `true` (present), `false` (explicitly absent), `null` (unknown/uncollected — never treated as negative), `not_applicable`.

## 2. Primary Relational Tables
- **Core Journal:** `users`, `journals`, `layouts`, `layout_modules`, `journal_entries`, `rich_texts`, `journal_people`, `journal_tags`, 23 `module_*` tables, `books`.
- **Provenance & Entities:** `source_records`, `data_assertions`, `assertion_evidence`, `assertion_revisions`, `journal_entities`, `journal_entity_aliases`, `journal_entity_merges`, `journal_attachments`.
- **Events & Graph:** `life_events`, `life_events_fts`, `life_event_sources`, `life_event_entities`, `life_event_relations`, `life_event_revisions`, `knowledge_graph_edges`.
- **PLIS Domains:** `goals`, `goal_milestones`, `goal_progress_logs`, `decisions`, `decision_reviews`, `media_items`, `financial_transactions`, `financial_budgets`, `financial_accounts`, `net_worth_snapshots`, `health_metrics`, `nutrition_items`, `social_interactions`.
- **AI, Connectors, Reports & Backups:** `ai_memory_items`, `ai_memory_items_fts`, `ai_usage_logs`, `life_insights`, `journal_connectors`, `connector_sync_logs`, `historical_reports`, `historical_report_versions`, `journal_backups`.
- **Mobile Agent:** `mobile_devices`, `mobile_sync_batches`, `mobile_evidence_items`, `mobile_sync_checkpoints`, `mobile_media_uploads`, `mobile_device_diagnostics`.
