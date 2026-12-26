# Owner Intelligence — Technical Documentation

> **Status:** Production-ready (v1.0.0)  
> **Primary Principle:** Quantitative Analytics (`Analytics`) and qualitative/interpretative knowledge (`Owner Intelligence`) remain strictly separated yet interconnected subsystems.

---

## 1. Architecture Overview

```
JOURNAL DATA (encrypted Module* + LifeEvent + People + Goals + Decisions + Notes)
        │
        ▼
EXISTING ANALYTICS ENGINE (preserved unchanged)
  • GetJournalAnalytics
  • AdvancedAnalyticsEngine
  • KnowledgeGraphService::analyzeLifeImpacts()
  • AutobiographicalAnalyzer
  • PeopleIntelligenceService
  • DecisionIntelligenceService
        │
        ▼
OwnerAnalyticsBridge  (zero duplicated statistical formulas)
        │
        ▼
OwnerIntelligenceEngine
  • OwnerDomainRegistry (12 extensible domains)
  • OwnerDomainAnalyzers (all 12 domains + cross-domain synthesis)
  • OwnerKnowledgeStore (versioned items, evidence, feedback, soft-deletes)
  • TheMirrorService (immutable 10-question Self-Analysis Reports)
  • RecalculateOwnerIntelligenceJob (queued on `low`)
```

---

## 2. Database Schema (11 Non-Destructive, SQLite-Compatible Tables)

Migration: `database/migrations/2026_12_26_100001_create_owner_intelligence_tables.php`

| Table | Purpose |
|---|---|
| `owner_intelligence_domains` | Domain registry snapshot & coverage metrics (12 domains) |
| `owner_intelligence_model_runs` | Reproducibility log (`input_signature`, `model_identifier`, `duration_ms`, `status`) |
| `owner_intelligence_items` | Versioned knowledge items (`classification`, `missing_state`, `confidence`, `verification_status`, `version`, `superseded_by_item_id`, `SoftDeletes`) |
| `owner_intelligence_evidence` | Traceable supporting/contradictory evidence links |
| `owner_intelligence_snapshots` | Versioned **Personal DNA** snapshots |
| `owner_intelligence_patterns` | Behavioral chains, emotional sequences, cognitive bias hypotheses, self-contradictions, blind spots, life cycle phases |
| `owner_intelligence_correlations` | Contextualized references to `AdvancedAnalyticsEngine` correlations with Analytics deep-links |
| `owner_intelligence_anomalies` | Behavioral deviations from personal baselines |
| `owner_intelligence_predictions` | Guarded predictive hypotheses (`estimated_probability = null` when `sample_size < 14`) |
| `owner_intelligence_reports` | Immutable **Self-Analysis Reports** (10 questions; legacy `report_type = the_mirror` kept for API compatibility) |
| `owner_intelligence_feedback` | Owner validation log (`confirm`, `reject`, `correct`, `mark_outdated`, `request_evidence`, `hide`, `delete`) |

---

## 3. Provenance, Versioning & Safety Guardrails

- **Classifications:** `observed`, `declared`, `inferred`, `calculated`, `validated`, `unknown`.
- **Missing-Data Semantics:** `true`, `false`, `null_unknown`, `not_applicable` (missing observations are never imputed as zero or negative).
- **Verification Statuses:** `unverified`, `confirmed`, `rejected`, `corrected`, `outdated`, `needs_evidence`.
- **Confirm preserves provenance:** Confirming an `inferred` item sets `verification_status = confirmed` while keeping `classification = inferred`.
- **Non-destructive corrections:** Correcting an item creates `version + 1` (`classification = validated`), sets `is_current = false` and `superseded_by_item_id` on the prior version.
- **Deletion propagation:** Deleting an item deletes its `owner_intelligence_evidence` rows and soft-deletes the item.
- **Clinical / statistical guardrails:**
  - `MIN_PSYCH_SAMPLE = 20` for non-clinical Big Five / OCEAN hypotheses.
  - `MIN_PREDICTION_SAMPLE = 14` for predictive probabilities (otherwise `is_sufficient_evidence = false`, `estimated_probability = null`).
  - No IQ scores, no medical diagnoses, no psychiatric diagnoses.
  - Coverage percentages explicitly state: **Data Coverage ≠ Personality Score**.

---

## 4. API & Integration Surface

### Web Routes (`routes/web.php`, `journal` middleware)
- `GET /journals/{slug}/owner-intelligence`
- `GET /journals/{slug}/owner-intelligence/domains/{domain}`
- `GET /journals/{slug}/owner-intelligence/mirror` (Self-Analysis Report with clickable Referenced Evidence Dates)
- `POST /journals/{slug}/owner-intelligence/analyze`
- `POST /journals/{slug}/owner-intelligence/mirror`
- `DELETE /journals/{slug}/owner-intelligence/mirror/{report}` (delete an old report version)
- `POST /journals/{slug}/owner-intelligence/identity`
- `POST /journals/{slug}/owner-intelligence/items/{item}/feedback`
- `DELETE /journals/{slug}/owner-intelligence/items/{item}`

### Sanctum REST API (`routes/api.php`)
Available under both `/api/owner-intelligence/*` (with optional `?journal_id=`) and `/api/journals/{id}/owner-intelligence/*`:
- `GET overview`, `profile`, `domains`, `domains/{domain}`, `items`, `items/{item}`, `patterns`, `correlations`, `anomalies`, `predictions`, `evolution`, `comparisons`, `mirror`
- `POST analyze`, `recalculate`, `feedback`
- `PATCH items/{item}`, `DELETE items/{item}`

### LLM REST & MCP Read-Only Access
- `GET /llm/{accessKey}/owner-intelligence` (optional `?domain=<key>`)
- MCP tool: `get_owner_intelligence` (read-only)

---

## 5. How to Extend With a New Domain

1. Register the domain metadata in `App\Services\OwnerIntelligence\OwnerDomainRegistry::all()`.
2. Add its analyzer block inside `App\Services\OwnerIntelligence\OwnerDomainAnalyzers::analyze()`.
3. Run `OwnerIntelligenceEngine::runAnalysis($journal, $owner, 'full', null, null, true)` — the overview grid, coverage registry, REST API, LLM endpoint, and MCP tool pick it up automatically.
4. Add targeted PHPUnit assertions in `tests/Feature/OwnerIntelligence/OwnerIntelligenceTest.php`.


## Knowledge Validation & Data Quality (Phase 1)

- **Web UI:** `GET /journals/{slug}/owner-intelligence/validation`, `POST .../validation/scan`, `POST .../validation/{issue}/resolve`
- **Sanctum API:** `GET /api/owner-intelligence/quality`, `POST .../quality/scan`, `POST .../quality/issues/{issue}/resolve` (plus `/api/journals/{id}/owner-intelligence/quality*`)
- **LLM REST:** `GET /llm/{accessKey}/quality`, `POST /llm/{accessKey}/quality/scan`, `POST /llm/{accessKey}/quality/issues/{issue}/resolve`
- **MCP Tools:** `get_data_quality` (Read), `resolve_validation_issue` (Write)
- **Service:** `App\Services\Intelligence\KnowledgeValidationService` (preserves original assertions with `AssertionRevision` snapshots on every resolution; never conflates completeness with factual correctness).


## Personal Evolution & Belief Tracking (Phase 3)

- **Service:** `App\Services\OwnerIntelligence\PersonalEvolutionService` — reuses `owner_intelligence_snapshots` (`snapshot_type = 'evolution_snapshot'`) and `owner_intelligence_items` (`domain_key = 'identity'`).
- **Sensitive categories (`declared` only):** `personal_value`, `declared_principle`, `belief`, `boundary`, `self_perception` cannot be inferred from indirect behavior.
- **Timeline integration:** `evolution_snapshot` rows appear directly on `/journals/{slug}/timeline` (`module=evolution` or default view).
- **Web / API / MCP:** `/journals/{slug}/owner-intelligence/evolution`, `/api/owner-intelligence/evolution*`, `/llm/{key}/evolution*`, MCP `get_personal_evolution`, `record_personal_belief`.
