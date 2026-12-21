# JournalOS — HTTP API Reference

JournalOS exposes three versioned/scoped HTTP API surfaces:

## 1. Sanctum User & Journal REST API (`/api/...` — `routes/api.php`)
- `GET /api/health`
- `POST /api/login`, `DELETE /api/logout`, `GET|PUT /api/me`
- `GET|POST /api/journals`, `GET|PUT|DELETE /api/journals/{id}`
- `GET /api/journals/{id}/{year}/{month}/{day}` + `PUT` endpoints for all 23 daily modules and notes
- `POST /api/webhooks/connectors/{connector}` (HMAC/secret-authenticated incoming connector webhook)

## 2. LLM Access Key REST API (`/llm/{accessKey}/...` — `routes/llm.php`)
- **Read (`journal.llm`):**
  - `GET /llm/{key}` (Markdown schema & instructions), `GET /llm/{key}/{year}`, `/{year}/{month}`, `/{year}/{month}/{day}`
  - `GET /llm/{key}/search`, `/timeline`, `/stats`, `/assertions`, `/events`, `/entities`, `/goals`, `/reports`, `/reports/{id}/versions/{v}`
  - `GET /llm/{key}/tracking/health-metrics`, `/nutrition`, `/social-interactions`, `/finance/transactions`
  - **PLIS:** `GET /llm/{key}/graph`, `/impacts`, `/decisions`, `/media`, `/finance` (requires `allow_finance_in_external_ai`), `/memories`, `/insights`, `POST /llm/{key}/simulate`, `POST /llm/{key}/intelligence`
- **Write (`journal.llm:write`):**
  - `POST /llm/{key}/bulk` (up to 100 entries), `PUT|POST /llm/{key}/{year}/{month}/{day}`, `/notes`, `/modules/{module}`
  - `POST /llm/{key}/assertions`, `/events`, `/events/merge`, `/entities/merge`, `/sources/{id}/invalidate`
  - `POST /llm/{key}/goals`, `/goals/{id}/progress`, `/reports`, `/reports/{id}/regenerate`, `DELETE /llm/{key}/reports/{id}`
  - **PLIS:** `POST /llm/{key}/graph/edges`, `POST /llm/{key}/decisions`, `POST /llm/{key}/decisions/{id}/review`, `POST /llm/{key}/media`

## 3. Android Mobile Agent v1 API (`/api/mobile-agent/v1/...` — `routes/mobile_agent.php`)
See `docs/MOBILE_AGENT_API.md` and `docs/openapi/mobile-agent-v1.yaml`.
