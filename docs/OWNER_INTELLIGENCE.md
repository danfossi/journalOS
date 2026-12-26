# Owner Intelligence — Technical Documentation

> **Status:** Production-ready (Predictive Intelligence Evolution Phases 0–8)  
> **Official Report Name:** **Self-Analysis** (legacy internal `TheMirrorService`, `report_type = 'the_mirror'`, and `/mirror` route retained for backward compatibility per ADR-003).  
> **Primary Principle:** Quantitative Analytics (`Analytics`) and qualitative/interpretative knowledge (`Owner Intelligence`) remain strictly separated yet interconnected subsystems.

---

## 1. Architecture Overview

```
JOURNAL DATA (encrypted Module* + LifeEvent + People + Goals + Decisions + Notes)
        │
        ▼
EXISTING ANALYTICS ENGINE (preserved unchanged)
  • GetJournalAnalytics · AdvancedAnalyticsEngine · KnowledgeGraphService
  • AutobiographicalAnalyzer · PeopleIntelligenceService · DecisionIntelligenceService
        │
        ▼
OwnerAnalyticsBridge  (zero duplicated statistical formulas)
        │
        ▼
OwnerIntelligenceEngine
  • OwnerDomainRegistry (12 domains) · OwnerDomainAnalyzers · OwnerKnowledgeStore
  • Predictive Intelligence Pulse (getOverview()['predictive_summary'])
  • KnowledgeValidationService (Phase 1)
  • LifePatternDiscoveryService (Phase 2)
  • PersonalEvolutionService (Phase 3)
  • PredictiveIntelligenceService (Phase 4)
  • BehavioralIntelligenceService & DecisionIntelligenceService (Phase 5)
  • LifeSimulationService (Phase 6 — persisted scenarios & comparison)
  • TheMirrorService (Phase 7 — immutable 20-section Self-Analysis Reports & diffs)
```

---

## 2. Database Schema
- **11 Owner Intelligence tables** (`2026_12_26_100001_create_owner_intelligence_tables.php`).
- **7 Predictive Intelligence tables + 1 additive extension** (`2026_12_27_100001` through `2026_12_27_100005`) — see [`DATA_MODEL.md`](DATA_MODEL.md).

---

## 3. Provenance, Versioning & Safety Guardrails
- **Classifications:** `observed`, `declared`, `inferred`, `calculated`, `validated`, `unknown`.
- **Missing-Data Semantics:** `true`, `false`, `null_unknown`, `not_applicable`.
- **No clinical or psychiatric diagnoses:** Big Five / OCEAN and cognitive bias flags remain strictly non-clinical analytical hypotheses.
- **Data Coverage ≠ Personality Score:** Coverage percentages measure journal evidence presence only.
- **Insufficient evidence honesty:** Forecasts and scenarios explicitly declare insufficient historical evidence instead of fabricating confidence.

---

## 4. Web Routes (`routes/web.php`, `journal` middleware)
- `GET /journals/{slug}/owner-intelligence` (Overview with Predictive Intelligence & Data Quality Pulse)
- `GET /journals/{slug}/owner-intelligence/domains/{domain}`
- `GET /journals/{slug}/owner-intelligence/validation` (+ `POST /scan`, `POST /{issue}/resolve`)
- `GET /journals/{slug}/owner-intelligence/patterns` (+ `POST /discover`, `POST /{pattern}/status`)
- `GET /journals/{slug}/owner-intelligence/evolution` (+ `POST /snapshot`, `POST /beliefs`)
- `GET /journals/{slug}/owner-intelligence/predictions` (+ `POST /generate`, `POST /evaluate`)
- `GET /journals/{slug}/owner-intelligence/behavioral` (+ `POST /analyze`, `POST /experiments/{experiment}`)
- `GET /journals/{slug}/owner-intelligence/simulations` (+ `POST /run`, `DELETE /{scenario}`)
- `GET /journals/{slug}/owner-intelligence/self-analysis` (and legacy alias `/mirror`; supports `?version=`, `?compare_version=`, `POST` with `period_type`, `DELETE /{report}`)

## 5. Sanctum REST Routes (`routes/api.php`)
Available both globally under `/api/owner-intelligence/*` and journal-scoped under `/api/journals/{id}/owner-intelligence/*`:
- `overview`, `profile`, `domains`, `domains/{domain}`, `items`, `items/{item}`, `comparisons`, `analyze`, `recalculate`, `feedback`
- `quality`, `quality/scan`, `quality/issues/{issue}/resolve`
- `patterns`, `patterns/discover`, `patterns/{pattern}/status`
- `evolution`, `evolution/snapshot`, `evolution/beliefs`
- `predictions`, `predictions/generate`, `predictions/evaluate`
- `behavioral`, `behavioral/analyze`, `behavioral/experiments/{experiment}`
- `scenarios` (`GET`/`POST`), `scenarios/compare`
- `self-analysis` (`GET`, alias `mirror`), `self-analysis/generate`, `self-analysis/compare`
