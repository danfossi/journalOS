# JournalOS — Modular Data Ingestion & Integrations

## 1. Connector Framework (`App\Services\Intelligence\ConnectorManager`)
Configured per journal under `/journals/{slug}/settings/integrations` (`journal_connectors` + `connector_sync_logs`, encrypted config & webhook secrets):
- `csv_import`: Dated events, notes, and observations from CSV files.
- `json_import`: Universal JSON event/observation arrays.
- `xml_health_import`: Apple Health `export.xml` and generic biometric XML records -> `HealthMetric`.
- `pdf_document_import`: PDF SHA-256 provenance registration and uncompressed text stream extraction -> `DataAssertion`.
- `google_maps_timeline`: Semantic Location History JSON -> canonical `location` entities & `place_visit` assertions.
- `calendar_ics`: iCalendar `VEVENT` blocks -> `LifeEvent` (`meeting`) with locations.
- `incoming_webhook`: `POST /api/webhooks/connectors/{connector}` authenticated with `X-Webhook-Secret` / Bearer token.

## 2. Deduplication & Provenance
Every connector computes a deterministic SHA-256 content identifier (`connector:{type}:{hash}`) checked against `source_records` before inserting, preventing duplicate imports on repeated runs.

## 3. Native Android Acquisition
Device-native collectors (Health Connect, GPS, Activity Recognition, WhatsApp/Messaging notifications & exports, SMS, Call Logs, App Usage, Media/OCR, Calendar, Payment alerts) synchronize through `/api/mobile-agent/v1` (see `docs/MOBILE_AGENT_ARCHITECTURE.md`).
