# JournalOS — Architecture Decision Records (ADRs)

---

## ADR-001 — Extend Existing PLIS & Owner Intelligence Tables
- **Date:** 2026-12-26
- **Context:** The Personal Predictive Intelligence roadmap suggests logical entities (`intelligence_patterns`, `intelligence_predictions`, `intelligence_validation_issues`, etc.). JournalOS already operates `owner_intelligence_*` (11 tables), `data_assertions` / `assertion_revisions`, `life_events`, `decisions` / `decision_reviews`, `raw_evidence`, and `knowledge_graph_edges`.
- **Problem:** Creating parallel `intelligence_*` tables would duplicate storage, split provenance, break existing UI/API/MCP consumers, and complicate backups/exports.
- **Alternatives considered:**
  1. Create a completely new `intelligence_*` schema alongside `owner_intelligence_*`.
  2. Extend existing `owner_intelligence_*` tables with additive non-destructive migrations, and add only genuinely missing tables (`knowledge_validation_issues`, `knowledge_quality_snapshots`, later outcome/scenario/loop tables).
- **Chosen solution:** Option 2 — Extend existing tables non-destructively and add only missing normalized tables.
- **Rationale:** Preserves backward compatibility with 1,485+ live entries, keeps single source of truth across Web/API/MCP, minimizes migration risk on SQLite.
- **Consequences:** All new migrations must be strictly additive (`Schema::table` with nullable/default columns or `Schema::create` for new entities) and preserve existing column contracts.
- **Related files:** `database/migrations/2026_12_26_100001_create_owner_intelligence_tables.php`, `database/migrations/2026_12_16_500001_create_data_intelligence_foundation_tables.php`.

---

## ADR-002 — Preserve Deterministic Analytics vs. Interpretative Owner Intelligence Boundary
- **Date:** 2026-12-26
- **Context:** JournalOS separates quantitative statistical reporting (`GetJournalAnalytics`, `AdvancedAnalyticsEngine`) from qualitative/interpretative intelligence (`OwnerIntelligenceEngine`, `OwnerDomainAnalyzers`).
- **Problem:** Re-implementing means, correlations, trends, or z-scores inside new discovery/prediction services would drift mathematically from the Analytics dashboard.
- **Alternatives considered:**
  1. Compute fresh statistics directly inside each new intelligence service.
  2. Reuse existing analytics outputs via `OwnerAnalyticsBridge` and perform only genuinely new calculations (e.g., encrypted PHP feature matrices for lagged sequence mining or validation rules) where existing analytics do not expose daily sequences.
- **Chosen solution:** Option 2 — Keep `OwnerAnalyticsBridge` as the boundary for aggregates/correlations/trends; only decrypt daily `Module*` rows in PHP when row-level validation or temporal sequence scanning requires day-by-day sequences.
- **Rationale:** Zero duplicated formulas, consistent numbers between Analytics and Owner Intelligence, safe compliance with encrypted Eloquent columns.
- **Consequences:** Never write SQL `WHERE` clauses on encrypted `Module*` attributes (`ModuleSleep`, `ModuleWork`, `ModuleMood`, `ModuleEnergy`, `ModulePhysicalActivity`, `ModuleHobbies`, `ModuleSocialEvents`, `ModuleCognitiveLoad`, `ModuleSubstancesHabits`, etc.).
- **Related files:** `app/Services/OwnerIntelligence/OwnerAnalyticsBridge.php`, `app/Actions/GetJournalAnalytics.php`.

---

## ADR-003 — Official Feature Name: Self-Analysis (Backward-Compatible Legacy Keys)
- **Date:** 2026-12-26
- **Context:** Historical code used `"The Mirror"` (`TheMirrorService`, `report_type = the_mirror`, route `/journals/{slug}/owner-intelligence/mirror`). Product terminology standardizes on **Self-Analysis**.
- **Problem:** Abruptly renaming routes or database `report_type` values would break existing bookmarks, reports, API clients, and tests.
- **Alternatives considered:**
  1. Hard-rename class, route, DB column values, and break existing clients.
  2. Keep legacy internal keys (`report_type = 'the_mirror'`, legacy route `/owner-intelligence/mirror`, `TheMirrorService`) intact while ensuring every user-facing UI label and documentation reference uses **Self-Analysis**.
- **Chosen solution:** Option 2.
- **Rationale:** Zero breaking changes while enforcing uniform product terminology everywhere users and LLMs interact with JournalOS.
- **Consequences:** User-facing strings, Blade views, translations, and docs must always say **Self-Analysis** / **Self-Analysis Report**.
- **Related files:** `app/Services/OwnerIntelligence/TheMirrorService.php`, `resources/views/app/journal/owner-intelligence/mirror.blade.php`.

---

## ADR-004 — Explainable Data Quality, Non-Destructive Conflict Resolution & Honest Insufficient-Evidence Guards
- **Date:** 2026-12-26
- **Context:** Predictive intelligence over personal journals fails dangerously if missing data is treated as negative evidence, conflicts silently overwrite originals, or sparse samples produce fabricated probabilities.
- **Problem:** Need strict epistemic guardrails from Phase 1 onward.
- **Chosen solution:**
  - Always separate **Completeness Score**, **Validation Score**, and **Consistency Score** — never conflate completeness with factual correctness.
  - Resolving conflicts records `AssertionRevision` snapshots and sets `superseded_by_assertion_id` on the losing assertion without deleting original evidence.
  - Pattern discovery enforces explicit minimum sample/support thresholds (`MIN_SUPPORT = 5`, `MIN_SAMPLE = 14`), records contradictory observations, lists alternative explanations, and preserves user-confirmed/rejected lifecycle status across rescans.
  - Prediction services (Phase 4) must persist immutable prediction rows and withhold probabilities when historical observations are insufficient.
- **Rationale:** Prioritizes historical accuracy, reproducibility, and user trust over speculative AI output.
- **Related files:** `app/Models/DataAssertion.php`, `app/Models/AssertionRevision.php`, `app/Models/OwnerIntelligencePattern.php`.
