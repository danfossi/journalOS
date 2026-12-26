# JournalOS — Personal Life Intelligence System (PLIS) Architecture

## 1. System Overview
JournalOS is a privacy-first, evidence-based Personal Life Intelligence System built on **PHP 8.4**, **Laravel 12**, **SQLite + FTS5**, **Sanctum v4**, **Blade**, **AlpineJS**, and **Tailwind CSS v4**.

## 2. Layered Architecture
1. **Acquisition & Ingestion Layer:**
   - Web UI (23 daily modules, 22 encrypted at rest + relational `people_tags`, rich notes, attachments)
   - LLM REST API (`/llm/{accessKey}`) & Streamable HTTP MCP (`/llm/{accessKey}/mcp`, **75 tools**: 38 Read + 37 Write)
   - Android Mobile Agent API (`/api/mobile-agent/v1`, `MobileEvidenceProcessor`)
   - Modular Data Connectors (`ConnectorManager`: WhatsApp `.zip`/`.txt`, CSV, JSON, XML/Apple Health, PDF, Google Maps Timeline, Calendar ICS, Webhooks)
2. **Unified Provenance & Personal Data Layer:**
   - `source_records`, `data_assertions`, `assertion_evidence`, `assertion_revisions`, `raw_evidence`, `journal_attachments` (SHA-256 deduplicated)
   - `life_events` (+ FTS5), `life_event_sources`, `life_event_relations`, `life_event_revisions`
   - `journal_entities`, `journal_entity_aliases`, `journal_entity_merges`, `knowledge_graph_edges`
   - `knowledge_validation_issues`, `knowledge_quality_snapshots` (Phase 1)
3. **Domain Layer:**
   - 23 daily modules + `health_metrics`, `nutrition_items`, `social_interactions`, `module_digital_activity`
   - `goals`, `goal_milestones`, `goal_progress_logs`, `decisions`, `decision_reviews`
   - `financial_transactions`, `financial_budgets`, `financial_accounts`, `net_worth_snapshots`
   - `media_items` (12 cultural media types including `movie` and `tech`) + `books`
4. **Quantitative, Qualitative & Predictive Intelligence Layer:**
   - `GetJournalAnalytics` + `AdvancedAnalyticsEngine` (deterministic baselines, correlations, anomalies)
   - `OwnerAnalyticsBridge` → `OwnerIntelligenceEngine` (12 qualitative domains, versioned items & Personal DNA)
   - `LifePatternDiscoveryService` (Phase 2: 10 categories, lagged sequence discovery, review lifecycle)
   - `PersonalEvolutionService` (Phase 3: multi-window comparisons, methodology-gap warnings, `declared`-only beliefs)
   - `PredictiveIntelligenceService` (Phase 4: immutable 7-domain forecasts, uncertainty intervals, MAE/Brier/drift evaluation)
   - `BehavioralIntelligenceService` & `DecisionIntelligenceService::analyzeQualityAndBiases()` (Phase 5: TRIGGER→BEHAVIOR→CONSEQUENCE loops, experiments, bias hypotheses)
   - `LifeSimulationService` (Phase 6: 8 What-If scenarios, persisted `intelligence_scenarios`, deterministic Monte Carlo bootstrap, side-by-side comparison)
   - `TheMirrorService` (Phase 7: immutable **20-section Self-Analysis Reports** with version-to-version diff; legacy internal `report_type = 'the_mirror'`)
   - `RunPredictiveIntelligenceCommand` (`journalos:run-predictive-intelligence`, daily at `04:30`, zero external LLM calls)
   - **Unified ML Engine (`app/Services/Ml/*`):** Pure PHP 8.4 CPU-only engine (`MlEngine`, `FeatureStore`, `ModelRegistry`, `MlArtifactStore` HMAC-SHA256 JSON, `EvaluationEngine`, `ContinuousLearningService`, 7 classical algorithms, domain bridges for Knowledge, Analytics, Owner/Self-Analysis, Domain Gates, and Simulations)
5. **Memory, Reporting & Archival Layer:**
   - `AiProviderManager` + `PersonalAiMemoryService` (hybrid FTS5 + TF-IDF cosine)
   - `BuildHistoricalReportDataset` + `RenderHistoricalReportPdf` (12 archival report types, A4 PDF/JSON)
   - `JournalBackupService` (portable JSON, AES-256-GCM encrypted archives, SQLite snapshots)
