# JournalOS — Historical Life Report Generation Pipeline

## 1. Supported Report Types (12)
`historical`, `daily`, `weekly`, `monthly`, `annual`, `domain`, `relationship`, `career`, `financial`, `personal_evolution`, `decision_history`, `custom`.

## 2. Deterministic 10-Stage Pipeline
1. **Configuration Validation (`GenerateHistoricalReport`):** Validates date range, report type, timezone, output format (`pdf`, `json`, `both`), and enabled sections.
2. **Chunked Data Retrieval (`BuildHistoricalReportDataset`):** Retrieves entries in chunks of 200 to keep memory bounded across multi-decade histories.
3. **Timeline & Deduplication:** Uses `GetUnifiedLifeTimeline` and canonical `LifeEvent` fusion so multi-source events appear once with all linked `source_records`.
4. **Statistical Analysis:** Computes deterministic aggregations and correlations via `GetJournalAnalytics` (`AdvancedAnalyticsEngine`).
5. **PLIS Domain Enrichment:** Attaches `decisions`, `media_culture`, `finance` (net worth & cash flow), `life_impacts`, and `life_insights`.
6. **Completeness & Methodology Audit:** Discloses missing months, incomplete days, measured vs estimated data, and SHA-256 dataset snapshot hash.
7. **Native A4 PDF Rendering (`RenderHistoricalReportPdf` + `NativePdfDocument`):** Produces cover page, auto-numbered Table of Contents, Executive Summary, all 13 mandatory sections, vector charts, embedded private photos, and appendices.
8. **Immutable Versioning & Deletion:** Regenerating creates `v2`, `v3`, ... without overwriting prior artifacts; obsolete reports or individual versions can be deleted cleanly via `DestroyHistoricalReport`.
