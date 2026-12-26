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
- [MCP Reference](MCP.md) — complete 67-tool Streamable HTTP JSON-RPC 2.0 reference (34 Read + 33 Write)
- [LLM Access Guide](llm-access.md) — live discovery, write contracts & evidence provenance
- [Integrations & Imports](INTEGRATIONS.md) — WhatsApp `.zip`, CSV, JSON, XML, PDF connectors
- [Architecture Decisions](ARCHITECTURE_DECISIONS.md) — ADR-001 through ADR-004
- [Implementation Status](IMPLEMENTATION_STATUS.md) · [Implementation Log](IMPLEMENTATION_LOG.md) · [`CHECKPOINTS/`](CHECKPOINTS/)
- [Coding Guidelines](coding-guidelines.md)

## Stack & Structure

- **PHP 8.4** with Laravel 12, SQLite + FTS5, Sanctum v4, Blade, AlpineJS, Tailwind CSS v4.
- **Core directories:** `app/Actions/`, `app/Services/Intelligence/`, `app/Services/OwnerIntelligence/`, `app/Http/Controllers/`, `app/Models/`, `app/Console/Commands/`, `routes/`, `resources/views/`, `tests/`.
