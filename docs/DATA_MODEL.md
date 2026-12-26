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


## Personal Predictive Intelligence — Phase 1 (Knowledge Quality)

- `knowledge_validation_issues`: Idempotent validation queue (`issue_key` unique per journal) storing `conflicting_assertions`, `duplicate_event`, `impossible_value`, `temporal_inconsistency`, `low_confidence_inference`, `stale_assertion`, `unverified_assumption`, `missing_critical_data`, `inconsistent_measurement`, and `entity_association`. Preserves both original assertions/events and `resolution_history` inside `evidence_snapshot`. Statuses: `open`, `confirmed`, `resolved`, `rejected`, `deferred`.
- `knowledge_quality_snapshots`: Explainable quality snapshots at `knowledge_base`, `domain`, and `period` scopes — strictly separating `completeness_score` (data presence), `validation_score` (verified/observed ratio), and `consistency_score` (conflict/impossible penalty).


## Personal Predictive Intelligence — Phase 2 (Life Patterns Extension)

- Extended `owner_intelligence_patterns` (non-destructive additive migration `2026_12_27_100002_extend_owner_intelligence_patterns_table.php`) with `pattern_category`, `lifecycle_status`, `involved_metrics`, `trigger_conditions`, `observed_consequences`, `statistical_significance`, `alternative_explanations`, `contradictory_observations`, `supporting_evidence`, `novelty_score`, `version`, `history`, `reviewed_at`, `user_note`.


## Personal Predictive Intelligence — Phase 4 (Predictive Tables)

- `intelligence_prediction_records`: Immutable historical forecasts (`prediction_uuid` unique) across 7 categories (`emotional_psychological`, `health_physical`, `productivity`, `habits`, `goals`, `social_relational`, `financial`), horizons (`short`/`medium`/`long`), uncertainty intervals, generation method, honest insufficient-evidence markers, and post-horizon evaluation (`actual_value`, `absolute_error`, `brier_score`, `outcome_classification`).
- `intelligence_model_evaluations`: Aggregated accuracy, MAE, Brier, FP/FN, and `drift_detected`/`drift_score` per domain, horizon, and model identifier.


## Personal Predictive Intelligence — Phase 5 (Behavioral Loops & Experiments)

- `intelligence_behavioral_loops`: Explicit `TRIGGER → CONTEXT → BEHAVIOR → IMMEDIATE → LONG-TERM` loops (`loop_key` unique per journal) with `habit_status` (`stable`, `emerging`, `interrupted`, `recovered`, `failed_attempt`, `watch`).
- `intelligence_behavioral_experiments`: Small, user-controlled intervention experiments (`suggested`, `adopted`, `completed`, `abandoned`, `dismissed`) with measurement criteria, start/end dates, actual outcome, and rating.
