# JournalOS — Product Evolution Roadmap

## Completed Milestones
- **v0.6 Core & LLM/MCP Access:** 23 daily modules, layouts, Sanctum API, read/write LLM endpoints & MCP server.
- **Data Intelligence Foundation & Extended Tracking:** Provenance (`SourceRecord`, `DataAssertion`), canonical `LifeEvent` fusion, `JournalEntity` resolution, FTS5 search, multi-horizon analytics, Goals, Health/Nutrition/Social/Finance/Digital tracking, immutable 13-section A4 PDF/JSON reports.
- **Autobiographical Intelligence & Localization:** 8 qualitative dimensions, 10 five-year reflection questions, Local LLM synthesis, Italian localization.
- **Personal Life Intelligence System (PLIS) & Android Mobile Agent v1:**
  - Interactive zoomable/draggable Personal Knowledge Graph + Positive/Negative Life Impact Analyzer
  - Provider-agnostic AI Router (Ollama, OpenAI-compatible, OpenAI, Anthropic, Gemini) + Hybrid FTS5/TF-IDF Persistent AI Memory
  - Decision Intelligence (30/90/180d reviews), Personal Finance & Net Worth, Media & Cultural Intelligence (11 types), Life Insights Engine, What-If Simulator, Global Unified Search, Modular Connectors
  - Portable/Encrypted AES-256-GCM Backups, Decrypt Key Bundle, Cross-`APP_KEY` SQLite Restore, Report Deletion
  - Server-side `/api/mobile-agent/v1` + OpenAPI 3.1 & JSON Schemas

## Future Enhancements
- Independent native Android Kotlin/Jetpack Compose client repository consuming `docs/openapi/mobile-agent-v1.yaml`.
- Direct OAuth2 background pull connectors for Google Calendar, Strava, and Garmin cloud APIs where user developer credentials are provisioned.
- Optional dense embedding sidecar (`nomic-embed-text` via local Ollama) complementing the built-in FTS5 + TF-IDF hybrid memory ranker.
