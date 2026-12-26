# JournalOS — Unified Personal Data Model

## 1. Core Temporal & Epistemic Semantics
Every intelligence record preserves:
- **Temporal fields:** `occurred_at` / `event_date` (when it happened), `source_timestamp`, `recorded_at` / `created_at`, `updated_at`, and `valid_from` / `valid_until`.
- **Epistemic classification (`inference_level`):** `observed`, `extracted`, `inferred`, `calculated`.
- **Verification (`verification_status`):** `unverified`, `verified`, `rejected`.
- **Missing-data semantics:** `true` (present), `false` (explicitly absent), `null` (unknown/uncollected — never treated as negative), `not_applicable`.
- **Encrypted Daily Modules:** 22 of 23 `Module*` Eloquent models encrypt attributes at rest (`'encrypted'` cast); filtering and aggregation always execute in PHP after eager loading.

## 2. Primary Relational Tables
- **Core Journal:** `users`, `journals`, `layouts`, `layout_modules`, `journal_entries`, `rich_texts`, `journal_people`, `journal_tags`, 23 `module_*` tables, `books`.
- **Provenance & Entities:** `source_records`, `data_assertions`, `assertion_evidence`, `assertion_revisions`, `raw_evidence`, `journal_entities`, `journal_entity_aliases`, `journal_entity_merges`, `journal_attachments`.
- **Events & Graph:** `life_events`, `life_events_fts`, `life_event_sources`, `life_event_entities`, `life_event_relations`, `life_event_revisions`, `knowledge_graph_edges`.
- **PLIS Domains:** `goals`, `goal_milestones`, `goal_progress_logs`, `decisions`, `decision_reviews`, `media_items`, `financial_transactions`, `financial_budgets`, `financial_accounts`, `net_worth_snapshots`, `health_metrics`, `nutrition_items`, `social_interactions`.
- **Owner Intelligence (11 tables):** `owner_intelligence_domains`, `owner_intelligence_model_runs`, `owner_intelligence_items`, `owner_intelligence_evidence`, `owner_intelligence_snapshots`, `owner_intelligence_patterns`, `owner_intelligence_correlations`, `owner_intelligence_anomalies`, `owner_intelligence_predictions`, `owner_intelligence_reports`, `owner_intelligence_feedback`.
- **AI, Connectors, Reports & Backups:** `ai_memory_items`, `ai_memory_items_fts`, `ai_usage_logs`, `life_insights`, `journal_connectors`, `connector_sync_logs`, `historical_reports`, `historical_report_versions`, `journal_backups`.
- **Mobile Agent:** `mobile_devices`, `mobile_sync_batches`, `mobile_evidence_items`, `mobile_sync_checkpoints`, `mobile_media_uploads`, `mobile_device_diagnostics`.

## 3. Personal Predictive Intelligence Migrations (Phases 1–6)

1. **`2026_12_27_100001_create_knowledge_validation_tables.php` (Phase 1):**
   - `knowledge_validation_issues`: Idempotent validation queue (`issue_key` unique per journal) with `subject_type`, `issue_type`, `severity`, `status` (`open`, `confirmed`, `resolved`, `rejected`, `deferred`), `evidence_snapshot`, and `detected_at`.
   - `knowledge_quality_snapshots`: Explainable quality scores separating `completeness_score`, `validation_score`, and `consistency_score`.
2. **`2026_12_27_100002_extend_owner_intelligence_patterns_table.php` (Phase 2):**
   - Additive extension of `owner_intelligence_patterns`: `pattern_category` (10 categories), `lifecycle_status` (`discovered`→`dormant`), `involved_metrics`, `trigger_conditions`, `observed_consequences`, `statistical_significance`, `alternative_explanations`, `contradictory_observations`, `supporting_evidence`, `novelty_score`, `version`, `history`, `reviewed_at`, `user_note`.
3. **`2026_12_27_100003_create_predictive_intelligence_tables.php` (Phase 4):**
   - `intelligence_prediction_records`: Immutable historical forecasts (`prediction_uuid` unique) with `category` (7 domains), `subject_metric`, `statement`, `horizon_type` (`short`/`medium`/`long`), uncertainty bounds, honest insufficient-evidence flags, and post-horizon evaluation (`actual_value`, `absolute_error`, `brier_score`, `outcome_classification`).
   - `intelligence_model_evaluations`: Aggregated accuracy, MAE, Brier, FP/FN, and `drift_detected`/`drift_score`.
4. **`2026_12_27_100004_create_behavioral_and_decision_intelligence_tables.php` (Phase 5):**
   - `intelligence_behavioral_loops`: `TRIGGER → CONTEXT → BEHAVIOR → IMMEDIATE → LONG-TERM` loops with `habit_status` (`stable`, `emerging`, `interrupted`, `recovered`, `failed_attempt`, `watch`).
   - `intelligence_behavioral_experiments`: User-controlled intervention experiments (`suggested`, `adopted`, `completed`, `abandoned`, `dismissed`).
5. **`2026_12_27_100005_create_intelligence_scenarios_table.php` (Phase 6):**
   - `intelligence_scenarios`: Persisted What-If scenarios (`scenario_uuid` unique) storing `scenario_type`, `simulation_method` (`historical_analogue`, `statistical_model`, `monte_carlo`, `scenario_analysis`), `baseline_from`/`baseline_to`, `horizon_weeks`, `variables_modified`, `assumptions`, `constraints`, `baseline_metrics`, `expected_outcomes`, `uncertainty_bounds`, `risks_and_tradeoffs`, `supporting_evidence`, and `disclaimer`.

## 4. Unified Machine Learning Engine Migration (ML Phase 1)

- **`2026_12_27_200001_create_ml_engine_tables.php`:**
  - Extends `journals` with `ml_enabled` (boolean default `true`) and `ml_settings` (json nullable).
  - Creates 7 tables: `ml_models`, `ml_model_versions`, `ml_training_runs`, `ml_feature_definitions`, `ml_feature_snapshots`, `ml_predictions`, `ml_feedback`.
  - Model artifacts are stored outside SQLite under `storage/app/private/ml_artifacts/{journal_id}/` as HMAC-SHA256 signed JSON (never `unserialize()`).
