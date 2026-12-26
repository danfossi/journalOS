---
name: journalos-architecture
description: >-
  Complete JournalOS & PLIS architecture map: encrypted modules, People Intelligence dossier schema,
  Knowledge Graph edge provenance, Timeline headline extraction, LLM REST endpoints, and MCP JSON-RPC tools.
  Read before modifying PLIS services, LLM/MCP endpoints, People Intelligence, Graph, or Timeline.
---

# JournalOS PLIS Architecture Reference

## 1. People Intelligence (`PeopleIntelligenceService`)
- **Web Routes (`routes/web.php`):**
  - `GET journals/{slug}/people` -> `journal.people.index`
  - `GET journals/{slug}/people/{person}` -> `journal.people.show` (supports `?year=&month=&from=&to=&q=&kind=&sort=&page=&per_page=`)
  - `POST journals/{slug}/people/{person}/analyze` -> `journal.people.analyze` (calls `AiProviderManager`, caches in `JournalEntity.metadata['ai_profile']`)
  - `PUT journals/{slug}/people/{person}/profile` -> `journal.people.profile.update`
- **LLM REST Routes (`routes/llm.php`):**
  - Read: `GET /llm/{key}/people`, `GET /llm/{key}/people/{id_or_name}`
  - Write: `POST|PUT /llm/{key}/people` (single or `{"people": [...]}`), `POST|PUT /llm/{key}/people/{id_or_name}`, plus optional `people_profiles` in `POST /llm/{key}/bulk`
- **MCP Tools (`McpController`):**
  - Read: `get_people_intelligence`
  - Write: `upsert_person_dossier`
- **Storage (`JournalEntity` where `entity_type = person`, linked via `journal_person_id`):**
  - Aliases stored in `journal_entity_aliases` (`journal_id`, `entity_id`, `alias`, `normalized_alias`, `source_type`, `is_active`).
  - Structured dossier stored in `journal_entities.metadata['dossier']`:
    - `biographical`: `relationship_role`, `relationship_status`, `relationship_duration_summary`, `birth_date_or_age`, `city_or_residence`, `occupation`, `spouse_or_partner`, `children[]`, `parents[]`, `siblings_and_relatives[]`, `pets[]`, `important_dates_and_preferences[]`.
    - `psychological`: `writing_and_communication_style[]`, `behavioral_patterns[]`, `words_vs_actions[{date, stated, action, alignment, note}]`, `external_influences[{person, relation, effect, dates[]}]`, `values_needs_fears[]`, `interaction_playbook{optimal_approach[], what_works[], what_to_avoid[], healthy_boundaries[]}`.
- **Why multi-source retrieval matters:**
  - `social_interactions` only holds explicit call/chat rows (may be tiny, e.g. 5 rows for a 4-year partner).
  - Always combine: `journal_entry_person` pivot + unlinked `rich_texts` (`record_type = App\Models\JournalEntry`) mentioning full name/aliases + `life_event_entities` pivot + text-matched `life_events` + `social_interactions`.
  - Directory uses fast SQL aggregation on pivots; single-person dossier performs full text recovery + auto-mining + full multi-year pagination (never cap chronology to 60 items!).

## 2. Knowledge Graph Provenance (`KnowledgeGraphService`)
- `syncGraphFromJournal($journal)` stores up to 15 concrete `occurrences` inside `knowledge_graph_edges.metadata['occurrences']` plus `total_occurrences`. `person ↔ person` edges come ONLY from same-`LifeEvent` co-participation, People Intelligence dossiers, or explicit confirmed edges — never from day-level `people_tags` co-occurrence.
- `getGraphSnapshot($journal, $nodeType, ...)` enforces strict node-type filtering (`type=place` returns only `place` nodes) while keeping cross-type edges available in `inspectorEdges` for the clicked-node provenance drawer.
- Frontend Alpine component: `resources/js/components/knowledge-graph.js` (`selectedEdge`, `selectEdgeByIdx`, `selectEdge`, `inspectorEdges`). Run `npm run build` whenever editing JS or Tailwind classes in Blade views.

## 3. Timeline Clean Headlines (`TimelineHeadlineService` & `GetUnifiedLifeTimeline`)
- Default Timeline mode (`$module === null`) emits ONE consolidated event-centric daily headline card per `JournalEntry` instead of `Screen Time: X min`, `Journal Note (date) · Mood: ...`, or raw `mobile_*` collector cards. All raw smartphone signals stay attached inside `sources` (`Evidence` drawer).
- `stripBoilerplateNotes()` removes Android Agent template sentences; use negative lookahead `(?!\d)` on dots so numbers like `2.004 passi` never break regexes!
- `isNoisyAutoEvent()` filters bare `"Cena"`, `"Pranzo"`, `"Camminata giornaliera (...)"`, etc.
- `CrossSourceDayAnalyzer` excludes owner self-names, checks negation (`declinato`/`saltato`) before tagging `cena-fuori`/`aperitivo`, and avoids passive pedometer `LifeEvent` rows.

## 4. Encrypted Models & Laravel Rules
- Encrypted module models: `ModuleMood`, `ModuleEnergy`, `ModuleSleep`, `ModulePhysicalActivity`, `ModuleWork`, `ModuleHobbies`, `ModuleSocialEvents`, `ModuleCognitiveLoad`, `ModuleSubstancesHabits`. Always decrypt/filter in PHP.
- Inline `$request->validate([...])` in controllers (no FormRequests).
- Tests use PHPUnit `#[Test]` attribute; never use factory `->for()`.

## 5. Owner Intelligence (`App\Services\OwnerIntelligence\*`)
- Strictly separated from `Analytics` (`/journals/{slug}/analytics`). Consumes `GetJournalAnalytics`, `AdvancedAnalyticsEngine`, `KnowledgeGraphService::analyzeLifeImpacts()`, `AutobiographicalAnalyzer`, `PeopleIntelligenceService`, and `DecisionIntelligenceService` via `OwnerAnalyticsBridge` (zero duplicated formulas).
- 11 SQLite-compatible tables (`owner_intelligence_*`), versioned knowledge items (`superseded_by_item_id`, `SoftDeletes`), `confirm` preserves original `classification`, `MIN_PSYCH_SAMPLE = 20`, `MIN_PREDICTION_SAMPLE = 14`.
- **Self-Analysis Report** (formerly "The Mirror", legacy route `/owner-intelligence/mirror` & `report_type = the_mirror`): deletable via `DELETE /journals/{slug}/owner-intelligence/mirror/{report}`, with interactive clickable Referenced Evidence Dates linking directly to journal entries.
- **WhatsApp `.zip`/`.txt` Importer** (`ConnectorManager` provider `whatsapp_zip`): parses Italian/international exports into day-grouped `RawEvidence` (`source_type = whatsapp`), resolves contacts, deduplicates by SHA-256, and optionally queues AI Review Inbox drafts (`DailyLifeSynthesizer`).
- Sanctum REST: `/api/owner-intelligence/*` and `/api/journals/{id}/owner-intelligence/*`. LLM read: `GET /llm/{accessKey}/owner-intelligence`. MCP read: `get_owner_intelligence`.
- Docs: `docs/OWNER_INTELLIGENCE.md`.
