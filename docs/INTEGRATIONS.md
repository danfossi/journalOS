# JournalOS — Modular Data Ingestion & Integrations

## 1. Connector Framework (`App\Services\Intelligence\ConnectorManager`)
Configured per journal under `/journals/{slug}/settings/integrations` (`journal_connectors` + `connector_sync_logs`, encrypted config & webhook secrets):
- `csv_import`: Dated events, notes, and observations from CSV files.
- `json_import`: Universal JSON event/observation arrays.
- `xml_health_import`: Apple Health `export.xml` and generic biometric XML records -> `HealthMetric`.
- `pdf_document_import`: PDF SHA-256 provenance registration and uncompressed text stream extraction -> `DataAssertion`.
- `google_maps_timeline`: Semantic Location History JSON -> canonical `location` entities & `place_visit` assertions.
- `calendar_ics`: iCalendar `VEVENT` blocks -> `LifeEvent` (`meeting`) with locations.
- `whatsapp_zip`: WhatsApp exported `.zip` / `.txt` archives parsed into day-grouped verbatim `RawEvidence` (`source_type = "whatsapp"`), resolving contacts into `JournalPerson`, with SHA-256 deduplication and optional AI Review Inbox draft generation (`DailyLifeSynthesizer`).
- `incoming_webhook`: `POST /api/webhooks/connectors/{connector}` authenticated with `X-Webhook-Secret` / Bearer token.

## 2. Deduplication & Provenance
Every connector computes a deterministic SHA-256 content identifier (`connector:{type}:{hash}` or `RawEvidence::computeSha256()`) checked against `source_records` / `raw_evidence` before inserting, preventing duplicate imports on repeated runs.

## 3. Finance Data Requirements
Personal Finance Intelligence (`/journals/{slug}/finance`) treats both `verified` and `confirmed` transactions as verified expenses, excludes `transfer` transactions from expenses, and disables 12-month net worth extrapolation until active accounts, income transactions, and at least 3 distinct months of cash-flow data exist.

## 3. Native Android Acquisition
Device-native collectors (Health Connect, GPS, Activity Recognition, WhatsApp/Messaging notifications & exports, SMS, Call Logs, App Usage, Media/OCR, Calendar, Payment alerts) synchronize through `/api/mobile-agent/v1` (see `docs/MOBILE_AGENT_ARCHITECTURE.md`).
