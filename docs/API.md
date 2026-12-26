# JournalOS — HTTP API Reference

JournalOS exposes three HTTP API surfaces:

## 1. Sanctum User & Journal REST API (`/api/...` — `routes/api.php`)
- `GET /api/health`, `POST /api/login`, `DELETE /api/logout`, `GET|PUT /api/me`
- `GET|POST /api/journals`, `GET|PUT|DELETE /api/journals/{id}`
- `GET /api/journals/{id}/{year}/{month}/{day}` + `PUT` endpoints for all 23 daily modules and notes
- `POST /api/webhooks/connectors/{connector}` (HMAC/secret-authenticated incoming connector webhook)
- **Owner & Predictive Intelligence** (under `/api/owner-intelligence/*` and `/api/journals/{id}/owner-intelligence/*`):
  - `GET overview`, `profile`, `domains`, `domains/{domain}`, `items`, `items/{item}`, `correlations`, `anomalies`, `comparisons`
  - `POST analyze`, `recalculate`, `feedback`; `PATCH|DELETE items/{item}`
  - `GET quality`, `POST quality/scan`, `POST quality/issues/{issue}/resolve`
  - `GET patterns`, `POST patterns/discover`, `POST patterns/{pattern}/status`
  - `GET evolution`, `POST evolution/snapshot`, `POST evolution/beliefs`
  - `GET predictions`, `POST predictions/generate`, `POST predictions/evaluate`
  - `GET behavioral`, `POST behavioral/analyze`, `PATCH behavioral/experiments/{experiment}`
  - `GET|POST scenarios`, `GET scenarios/compare`
  - `GET self-analysis` (legacy alias `mirror`), `POST self-analysis/generate`, `GET self-analysis/compare`
- **Unified ML Engine** (under `/api/ml/*` and `/api/journals/{id}/ml/*`):
  - `GET status`, `models`, `models/{model}`, `training-runs`, `features`, `predictions`, `monitoring`
  - `POST models/{modelKey}/train` (supports `async: true` → HTTP `202`), `models/{model}/rollback`, `inference` (also supports counterfactual `modified_features`), `feedback`
  - `PATCH settings` (`ml_enabled`, `allow_sensitive_features`)

## 2. LLM Access Key REST API (`/llm/{accessKey}/...` — `routes/llm.php`)
- **Read (`journal.llm`):**
  - `GET /llm/{key}` (live self-describing Markdown guide), `GET /llm/{key}/{year}`, `/{year}/{month}`, `/{year}/{month}/{day}`
  - `GET /llm/{key}/search`, `/timeline`, `/stats`, `/assertions`, `/events`, `/entities`, `/goals`, `/reports`, `/reports/{id}/versions/{v}`
  - `GET /llm/{key}/tracking/health-metrics`, `/nutrition`, `/social-interactions`, `/finance/transactions`
  - **PLIS & Predictive Intelligence:** `GET /llm/{key}/graph`, `/people`, `/people/{person}`, `/impacts`, `/decisions`, `/decisions/analysis`, `/media`, `/finance`, `/memories`, `/insights`, `/mobile/raw-evidence`, `/evidence`, `/attachments`, `/attachments/{id}`, `/owner-intelligence`, `/quality`, `/patterns`, `/evolution`, `/predictions`, `/behavioral`, `/scenarios`, `/scenarios/compare`, `/self-analysis`, `/self-analysis/compare`, `/ml/status`, `/ml/models`, `/ml/predictions`, `/ml/overlay`
  - `POST /llm/{key}/simulate`, `POST /llm/{key}/intelligence`
- **Write (`journal.llm:write`):**
  - `POST /llm/{key}/bulk` (up to 100 entries), `PUT|POST /llm/{key}/{year}/{month}/{day}`, `/notes`, `/modules/{module}`, `DELETE /notes`, `/modules/{module}`
  - `POST /llm/{key}/assertions`, `PUT /assertions/{id}`, `POST /events`, `/events/merge`, `/entities/merge`, `/sources/{id}/invalidate`
  - `POST /llm/{key}/tracking/health-metrics`, `/nutrition`, `/social-interactions`, `/finance/transactions`, `/digital-activity`
  - `POST /llm/{key}/goals`, `/goals/{id}/progress`, `/reports`, `/reports/{id}/regenerate`, `DELETE /reports/{id}`
  - **PLIS & Predictive Intelligence:** `POST /llm/{key}/graph/edges`, `POST|PUT /people`, `POST /decisions`, `/decisions/{id}/review`, `/media`, `/mobile/syntheses`, `/mobile/synthesize`, `/evidence`, `/attachments`, `/quality/scan`, `/quality/issues/{id}/resolve`, `/patterns/discover`, `/patterns/{id}/status`, `/evolution/snapshot`, `/evolution/beliefs`, `/predictions/generate`, `/predictions/evaluate`, `/behavioral/analyze`, `/scenarios`, `/self-analysis`, `/ml/train`, `/ml/infer`, `/ml/feedback`, `/ml/rollback`

## 3. Android Mobile Agent v1 API (`/api/mobile-agent/v1/...` — `routes/mobile_agent.php`)
See [`MOBILE_AGENT_API.md`](MOBILE_AGENT_API.md) and `docs/openapi/mobile-agent-v1.yaml`.
