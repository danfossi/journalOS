# JournalOS — Personal Life Intelligence System (PLIS) Architecture

## 1. System Overview
JournalOS is a privacy-first, evidence-based Personal Life Intelligence System built on **PHP 8.4**, **Laravel 12**, **SQLite + FTS5**, **Sanctum v4**, **Blade**, **AlpineJS**, and **Tailwind CSS v4**.

## 2. Layered Architecture
1. **Acquisition & Ingestion Layer:**
   - Web UI (23 daily modules + rich Trix notes + attachments)
   - LLM REST API (`/llm/{accessKey}`) & Streamable HTTP MCP (`/llm/{accessKey}/mcp`, 39 tools)
   - Android Mobile Agent API (`/api/mobile-agent/v1`, `MobileEvidenceProcessor`)
   - Modular Data Connectors (`ConnectorManager`: CSV, JSON, XML/Apple Health, PDF, Google Maps Timeline, Calendar ICS, Webhooks)
2. **Unified Provenance & Personal Data Layer:**
   - `source_records`, `data_assertions`, `assertion_evidence`, `assertion_revisions`
   - `life_events` (+ FTS5), `life_event_sources`, `life_event_relations`, `life_event_revisions`
   - `journal_entities`, `journal_entity_aliases`, `journal_entity_merges`
   - `knowledge_graph_edges`
3. **Domain Layer:**
   - 23 daily modules + `health_metrics`, `nutrition_items`, `social_interactions`, `module_digital_activity`
   - `goals`, `goal_milestones`, `goal_progress_logs`
   - `decisions`, `decision_reviews`
   - `financial_transactions`, `financial_budgets`, `financial_accounts`, `net_worth_snapshots`
   - `media_items` (11 cultural media types) + `books`
4. **Intelligence, Memory & Reporting Layer:**
   - `GetJournalAnalytics` + `AdvancedAnalyticsEngine`
   - `AutobiographicalAnalyzer` + `AnswerLifeIntelligenceQuery`
   - `KnowledgeGraphService` (+ positive/negative Life Impact Analyzer)
   - `AiProviderManager` + `SynthesizeWithLocalLlm` + `PersonalAiMemoryService` (hybrid FTS5 + TF-IDF cosine)
   - `LifeInsightsEngine` + `LifeSimulationService`
   - `BuildHistoricalReportDataset` + `RenderHistoricalReportPdf` (12 report types, 13 sections, native A4 PDF/JSON)
   - `JournalBackupService` (portable JSON, AES-256-GCM encrypted archives, SQLite snapshots & cross-`APP_KEY` re-encryption)
