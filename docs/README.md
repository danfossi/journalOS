# JournalOS Developer Docs

Welcome to the JournalOS documentation index.

Start here:
- [Architecture Overview](ARCHITECTURE.md) — layered PLIS & Personal Predictive Intelligence architecture
- [Data Model](DATA_MODEL.md) — relational schema, provenance, encrypted modules, and predictive tables
- [Intelligence Engine](INTELLIGENCE_ENGINE.md) — analytics, pattern discovery, predictions, behavioral loops, simulations
- [Owner Intelligence & Self-Analysis](OWNER_INTELLIGENCE.md) — 12-domain profile & 20-section Self-Analysis Reports
- [Knowledge Graph](KNOWLEDGE_GRAPH.md) — provenance-backed graph & life impacts
- [AI Architecture](AI_ARCHITECTURE.md) — provider-agnostic LLM layer, memory & anti-diagnosis guardrails
- [HTTP API Reference](API.md) — Sanctum, LLM Access Key REST & Android Mobile Agent v1 APIs
- [MCP Reference](MCP.md) — complete 75-tool Streamable HTTP JSON-RPC 2.0 reference (38 Read + 37 Write)
- [LLM Access Guide](llm-access.md) — live discovery, write contracts & evidence provenance
- [Integrations & Imports](INTEGRATIONS.md) — WhatsApp `.zip`, CSV, JSON, XML, PDF connectors
- [Architecture Decisions](ARCHITECTURE_DECISIONS.md) — ADR-001 through ADR-005
- **ML Platform Reports:** [Final Architecture](ML_FINAL_ARCHITECTURE.md) · [Implementation Report](ML_IMPLEMENTATION_REPORT.md) · [Model Catalog](ML_MODEL_CATALOG.md) · [Operations Guide](ML_OPERATIONS_GUIDE.md) · [Known Limitations](ML_KNOWN_LIMITATIONS.md)
- [Implementation Status](IMPLEMENTATION_STATUS.md) · [Implementation Log](IMPLEMENTATION_LOG.md) · [`CHECKPOINTS/`](CHECKPOINTS/)
- [Coding Guidelines](coding-guidelines.md)

## Stack & Structure

- **PHP 8.4** with Laravel 12, SQLite + FTS5, Sanctum v4, Blade, AlpineJS, Tailwind CSS v4.
- **Core directories:** `app/Actions/`, `app/Services/Intelligence/`, `app/Services/OwnerIntelligence/`, `app/Http/Controllers/`, `app/Models/`, `app/Console/Commands/`, `routes/`, `resources/views/`, `tests/`.
