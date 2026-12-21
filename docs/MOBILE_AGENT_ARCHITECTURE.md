# JournalOS Android Mobile Agent — Server Architecture

## 1. Architectural Separation
The Android Mobile Agent is an independent native client repository. JournalOS implements the complete **server-side acquisition, provenance, normalization, and domain projection pipeline** under `/api/mobile-agent/v1`.

```
Android Collectors -> Room Offline Store -> Sync Worker
   |
   v  (HTTPS + Device-Scoped Sanctum Bearer Token)
/api/mobile-agent/v1  (routes/mobile_agent.php + AuthenticateMobileDevice)
   |
   v
MobileEvidenceProcessor (app/Services/MobileAgent/MobileEvidenceProcessor.php)
   ├── Raw Evidence Store (mobile_evidence_items, mobile_sync_batches, mobile_media_uploads)
   ├── Provenance Layer (source_records, data_assertions, journal_entities)
   └── Domain Projection (ModuleSleep, ModulePhysicalActivity, HealthMetric, SocialInteraction,
       ModuleDigitalActivity, ModuleTravel, FinancialTransaction [unverified], LifeEvent,
       KnowledgeGraphEdge, AiMemoryItem)
```

## 2. Core Principles
- **No parallel data silo:** Mobile evidence projects directly into existing JournalOS provenance, entity, event, module, analytics, timeline, memory, and report tables.
- **Temporal fidelity:** Distinguishes `occurred_at`, `source_timestamp`, `recorded_at`, `received_at`, and `processed_at` while preserving original `timezone`.
- **Epistemic integrity:** Preserves `inference_level` (`observed|extracted|inferred|calculated`), `verification_status` (`unverified|verified|rejected`), and `completeness_level` (`complete|partial_notification|summary|sampled`).
