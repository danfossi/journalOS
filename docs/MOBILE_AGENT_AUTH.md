# JournalOS Android Mobile Agent — Authentication & Device Lifecycle

## 1. Per-Device Credential Isolation
JournalOS uses **Laravel Sanctum v4** with dedicated device-scoped tokens:
- Every device registration (`POST /api/mobile-agent/v1/devices/register` or Journal Settings -> **Mobile Agent**) mints a unique `PersonalAccessToken` carrying ability `["mobile-agent"]` and stores `personal_access_token_id` on `mobile_devices`.
- Middleware `AuthenticateMobileDevice` (`mobile.device`) verifies:
  1. Valid Sanctum Bearer token.
  2. Token carries `mobile-agent` ability.
  3. Linked `MobileDevice` exists, belongs to the token owner, and `status !== 'revoked'`.

## 2. Token Rotation & Instant Revocation
- **Rotate Token (`POST /api/mobile-agent/v1/device/rotate-token`):** Mints a replacement Sanctum token, binds `mobile_devices.personal_access_token_id`, and deletes the old token atomically.
- **Single-Device Revocation:** Deleting/revoking Device A deletes ONLY Device A's `PersonalAccessToken` row and sets `status = 'revoked'`. Device B and standard user API keys remain unaffected.

## 3. Structured Auth Error Codes
- `401 UNAUTHENTICATED` / `DEVICE_NOT_FOUND`
- `403 INVALID_TOKEN_SCOPE` / `DEVICE_REVOKED` / `COLLECTOR_DISABLED`
