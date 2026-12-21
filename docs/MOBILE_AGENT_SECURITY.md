# JournalOS Android Mobile Agent — Security, Privacy & Data Ownership

## 1. Least-Privilege Per-Collector Enforcement
- Users can enable or disable each collector independently in `/journals/{slug}/settings/mobile-devices` or via `PUT /api/mobile-agent/v1/device`.
- Submissions for a disabled collector are rejected immediately (`COLLECTOR_DISABLED`) before persistence.

## 2. AI Processing Consent & Financial Isolation
- Each `MobileDevice` carries `ai_processing_consent`. When `false`, incoming communication excerpts and OCR payloads are never indexed into `AiMemoryItem` or sent to AI synthesis.
- External cloud AI providers (`openai`, `anthropic`, `gemini`) are blocked from receiving financial data unless `journals.allow_finance_in_external_ai` is explicitly enabled by the owner.

## 3. Selective Deletion & Provenance Invalidation
- Calling `DELETE /api/mobile-agent/v1/device/evidence` or clicking **Purge Evidence** in Journal Settings deletes the device's `mobile_evidence_items` and invokes `InvalidateSourceRecord` on linked `source_records`, cascading invalidation to assertions whose sole evidence came from that source.
- Media uploads are stored exclusively on the private `local` disk (`storage/app/private/attachments/...`), never under public web roots.
