# JournalOS — Security, Privacy, Backups & Data Governance

## 1. Authentication & Strict Journal Isolation
- Web routes enforce `auth`, `verified`, `subscription`, and `CheckJournal` (`journal_id` ownership verified against `Auth::id()`).
- Mobile devices authenticate with per-device Sanctum tokens (`mobile-agent` ability) checked by `AuthenticateMobileDevice`, enabling instant single-device revocation without impacting other devices.

## 2. Encryption at Rest & Key Portability
- Sensitive personal columns (`users`, `journals`, `journal_entries.notes`, all 23 `module_*` tables, `journal_connectors`, `journals.ai_provider_credentials`) use Laravel encryption (`AES-256-CBC`).
- Portable encrypted backups (`JournalBackupService`) use **AES-256-GCM** with **PBKDF2-SHA256 (100,000 iterations)** and a 256-bit random or user-supplied key.
- Restoring a raw `.sqlite` snapshot from another server supports automatic column re-encryption via `source_app_key`.

## 3. Backup, Export & Safe Restore
- Accessible via `/journals/{slug}/settings/backups` and Artisan CLI (`php artisan journalos:backup`, `php artisan journalos:restore`).
- Every backup records and verifies a SHA-256 checksum.
- Every import or SQLite restore automatically creates a pre-restore safety backup before applying changes.

## 4. External AI Privacy Guard
- Financial records (`FinanceIntelligenceService`, `get_finance_summary`, `/llm/{key}/finance`, external cloud AI calls in `AiProviderManager`) are blocked unless `journals.allow_finance_in_external_ai` is explicitly enabled.
