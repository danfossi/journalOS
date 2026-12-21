# JournalOS — Model Context Protocol (MCP) Reference

Endpoint: `POST /llm/{accessKey}/mcp` (Streamable HTTP JSON-RPC 2.0; protocol versions `2024-11-05` through `2025-11-25`).

## 1. Read-Only Tools (20 Tools — Available in `read` and `read_write` modes)
- **Journal & Search:** `get_journal_schema`, `get_entry`, `get_entries`, `search_entries`, `get_stats`
- **Provenance & Timeline:** `get_assertions`, `get_events`, `get_entities`, `get_timeline`, `get_goals`, `list_reports`
- **PLIS Intelligence & Domains:**
  - `ask_life_intelligence` (quantitative + 14 autobiographical/qualitative intents)
  - `get_knowledge_graph` (nodes, edges, 2-hop traversal)
  - `get_life_impacts` (positive/negative wellbeing impact scores)
  - `get_decisions` (decisions, alternatives, outcomes, due reviews)
  - `get_media` (11 media types + interest evolution)
  - `get_finance_summary` (enforces `allow_finance_in_external_ai` consent)
  - `search_ai_memory` (hybrid FTS5 + cosine vector + entity search)
  - `get_life_insights` (persistent traceable insights)
  - `run_life_simulation` (What-If scenario projections)

## 2. Write Tools (19 Tools — Available only in `read_write` mode)
- **Entries & Modules:** `update_entry`, `update_notes`, `reset_notes`, `update_module`, `reset_module`, `manage_reading_books`, `bulk_update_entries`
- **Provenance & Tracking:** `record_assertion`, `record_event`, `log_health_metric`, `log_nutrition_item`, `log_social_interaction`, `log_financial_transaction`, `log_digital_activity`, `manage_goal`
- **PLIS & Reports:** `generate_report` (12 report types), `delete_report`, `record_decision`, `record_media`
