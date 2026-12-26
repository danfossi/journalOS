# JournalOS — Model Context Protocol (MCP) Reference

Endpoint: `POST /llm/{accessKey}/mcp` (Streamable HTTP JSON-RPC 2.0; protocol versions `2024-11-05` through `2025-11-25`).

## 1. Read-Only Tools (39 Tools — Available in `read` and `read_write` modes)
- **Journal & Search:** `get_journal_schema`, `get_entry`, `get_entries`, `search_entries`, `get_stats`
- **Provenance, Evidence & Attachments:** `get_assertions`, `get_events`, `get_entities`, `get_timeline`, `get_goals`, `list_reports`, `get_pending_raw_evidence`, `get_raw_evidence`, `list_attachments`
- **PLIS Domains & People:** `ask_life_intelligence`, `get_knowledge_graph`, `get_life_impacts`, `get_decisions`, `get_media`, `get_finance_summary`, `search_ai_memory`, `get_life_insights`, `run_life_simulation`, `get_people_intelligence`
- **Owner & Predictive Intelligence:** `get_owner_intelligence`, `get_data_quality`, `get_life_patterns`, `get_personal_evolution`, `get_predictions`, `get_behavioral_intelligence`, `get_decision_analysis`, `list_scenarios`, `compare_scenarios`, `get_self_analysis`
- **Unified ML Engine:** `get_ml_status`, `list_ml_models`, `get_ml_predictions`, `get_ml_analytics_overlay`, `get_recommendations`

## 2. Write Tools (37 Tools — Available only in `read_write` mode)
- **Entries & Modules:** `update_entry`, `update_notes`, `reset_notes`, `update_module`, `reset_module`, `manage_reading_books`, `bulk_update_entries`
- **Provenance, Evidence & Attachments:** `record_assertion`, `record_event`, `record_raw_evidence`, `upload_attachment`
- **Tracking & Goals:** `log_health_metric`, `log_nutrition_item`, `log_social_interaction`, `log_financial_transaction`, `log_digital_activity`, `manage_goal`
- **PLIS, People & Reports:** `generate_report`, `delete_report`, `record_decision`, `record_media`, `submit_day_synthesis`, `synthesize_day_with_ai`, `upsert_person_dossier`
- **Predictive Intelligence & Self-Analysis:** `resolve_validation_issue`, `discover_life_patterns`, `update_pattern_status`, `record_personal_belief`, `generate_predictions`, `evaluate_predictions`, `update_behavioral_experiment`, `create_life_scenario`, `generate_self_analysis`
- **Unified ML Engine:** `train_ml_model`, `run_ml_inference`, `submit_ml_feedback`, `rollback_ml_model`
