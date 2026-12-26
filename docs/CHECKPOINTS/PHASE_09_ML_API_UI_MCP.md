# Checkpoint — Phase 9: ML REST API, MCP Tools, Web Dashboard & Documentation Sync

- **Phase:** `PHASE_09_ML_API_UI_MCP`
- **Date:** 2026-12-26
- **Status:** Verified (awaiting final task-5476 log snapshot)

## Completed
- **Sanctum REST API (`App\Http\Controllers\Api\MlApiController`):** 12 routes under both `/api/ml/*` and `/api/journals/{id}/ml/*` (`status`, `models`, `models/{model}`, `models/{modelKey}/train`, `models/{model}/rollback`, `training-runs`, `features`, `predictions`, `inference`, `feedback`, `monitoring`, `settings`).
- **Web ML Dashboard (`App\Http\Controllers\App\Journals\JournalMlController` + `ml.blade.php`):** Status & hardware KPI strip, enable/disable toggle, maintenance runner, registered models/versions table with Train & Rollback, domain readiness & abstention matrix, recent predictions with inline Confirm/Reject feedback, and suggest-only duplicate/alias candidates.
- **LLM REST & MCP (`routes/llm.php`, `JournalPlisController`, `McpController`):**
  - 8 LLM REST routes (`/llm/{key}/ml/status`, `/models`, `/predictions`, `/overlay`, `/train`, `/infer`, `/feedback`, `/rollback`).
  - **8 new MCP tools** (4 Read: `get_ml_status`, `list_ml_models`, `get_ml_predictions`, `get_ml_analytics_overlay`; 4 Write: `train_ml_model`, `run_ml_inference`, `submit_ml_feedback`, `rollback_ml_model`) → total **75 MCP tools (`38 Read + 37 Write`)**.
- **EN/IT/FR Translations & Docs Sync:** Updated `lang/it.json` (`2173` keys), `lang/fr.json` (`820` keys), `LlmModuleSchema.php`, `docs/MCP.md`, `docs/API.md`, `docs/DATA_MODEL.md`, `docs/README.md`, `docs/ARCHITECTURE.md`, `docs/llm-access.md`, `marketing/docs/llm.blade.php`, `marketing/docs/modules/index.blade.php`.
- **Tests:** Created `tests/Feature/Ml/MlApiWebMcpTest.php`, updated `DocumentationConsistencyTest.php` (`>= 75` tools) and `McpControllerTest.php` (38 read tools).

## Documentation Status

| Documentation surface | Status |
|---|---|
| Offline documentation | Complete |
| In-app documentation | Complete |
| LLM instructions | Complete |
| MCP documentation | Complete (75 tools verbatim) |
| API documentation | Complete |
| Android documentation | Not affected (server-side ML only) |
| Localization | Complete (EN/IT/FR valid JSON) |
