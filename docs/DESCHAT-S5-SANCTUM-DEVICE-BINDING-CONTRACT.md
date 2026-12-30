# S5-B — Sanctum session ↔ registered device binding contract (DRAFT)

**Status:** contract draft only; not production-ready and not deployed.  
**Branch:** `feat/s5-sanctum-device-binding-contract`  
**Scope:** define the smallest versioned API and persistence contract for binding one existing Sanctum personal access token to one already-enrolled `chat_devices` record. No production changes, no migration, no route changes, no token/device mutation.

## 1. Existing-code observations (main at contract preparation)

- `App\\Models\\ChatDevice` maps to `chat_devices`; current fields include `user_id`, `device_uuid`, `public_key`, encrypted private-key backup, nonce, `last_seen_at`, and `revoked_at`.
- `ChatDeviceController::store()` currently validates `public_key` as exactly 32 decoded bytes. This is an encryption/agreement public key (Box/X25519 family) and MUST NOT be treated as an Ed25519 verification key.
- The current API already has `/api/messenger/v1/devices/seed-challenge`, `seed-migrate`, `enroll`, and `revoke`. Its challenge is an account Seed v2 proof encrypted with `sodium_crypto_box`; it is not a proof for the current Sanctum token and must not be repurposed as one.
- `DeviceController::enroll()` stores `device_public_key` in `chat_devices.public_key` after validating 32 decoded bytes. This is the existing device encryption/agreement key. The current enrollment contract does not expose a distinct Ed25519 signing public key.
- `AuthController::register()`, `login()`, and `seedLogin()` issue Sanctum tokens with `messenger:access`; token issuance currently does not establish a device binding.
- `EnsureMessengerApiAbility` currently checks that the current Sanctum token has `messenger:access`; it does not bind that token to a device.
- Existing API routes and old clients must remain unchanged during contract review. No implicit enforcement or legacy-token invalidation is introduced by this document.

## 2. Cryptographic roles

| Field | Algorithm / purpose | Rule |
|---|---|---|
| `chat_devices.public_key` | Existing 32-byte Box/X25519 public key | Key agreement/encryption only; never verify signatures with it. |
| `signing_public_key` (new distinct field) | 32-byte Ed25519 public key | Verify device-possession signatures only. |
| proof signature | Ed25519, 64 bytes | Sign the exact canonical challenge payload below. |
| challenge | 32 random bytes, base64url without padding | One-time, short-lived, server-generated. |

The binding proof proves possession of the registered Ed25519 private signing key. It does not prove possession of the X25519 private key and does not replace E2EE key agreement.

**Enrollment prerequisite:** a device must have a separately registered Ed25519 verification key. The existing `/devices/enroll` endpoint currently registers only the 32-byte `device_public_key` in `chat_devices.public_key`; it does not yet register an Ed25519 key. Do not silently reinterpret the current column. The additive enrollment field/key-rotation semantics and migration require review before implementation.

## 3. API v1

All endpoints require HTTPS and an authenticated Sanctum bearer token with `messenger:access`. Account identity comes only from `$request->user()`; never trust a submitted user/account ID. Token identity comes from `currentAccessToken()`. UUID must identify an active `chat_devices` row owned by that account.

### 3.1 Create a challenge

`POST /api/messenger/v1/device-bindings/challenges`

Request:
```json
{
  "device_uuid": "registered-device-uuid",
  "purpose": "messenger_session_bind"
}
```

Response `201`:
```json
{
  "challenge_id": "opaque-uuid",
  "challenge": "base64url-32-random-bytes",
  "purpose": "messenger_session_bind",
  "device_uuid": "registered-device-uuid",
  "token_id": 123,
  "expires_at": "2026-12-30T01:05:00Z",
  "signature_scheme": "ed25519",
  "payload_version": 1
}
```

The server persists only a cryptographic hash of the challenge value. The record is scoped to the authenticated account, exact Sanctum token ID, exact device row/UUID, purpose, payload version, and expiry. Initial TTL: 120 seconds (configurable, bounded server-side). A challenge is single-use.

Errors: `401` missing/invalid token; `403` missing ability or device not owned/active; `422` malformed UUID/purpose; `429` rate limit.

### 3.2 Prove possession and bind

`POST /api/messenger/v1/device-bindings/proofs`

Request:
```json
{
  "challenge_id": "opaque-uuid",
  "device_uuid": "registered-device-uuid",
  "purpose": "messenger_session_bind",
  "signature": "base64url-ed25519-64-byte-signature"
}
```

The client signs this exact UTF-8 byte sequence (LF line endings, no trailing LF):
```text
DAODES-DESCHAT-DEVICE-BINDING
v=1
account_id=<authenticated-account-id>
token_id=<current-sanctum-token-id>
device_uuid=<canonical-lowercase-uuid>
purpose=messenger_session_bind
challenge=<base64url-challenge>
expires_at=<exact-UTC-RFC3339-value-returned-by-server>
```

Response `200`:
```json
{
  "status": "bound",
  "binding_id": "opaque-uuid",
  "device_uuid": "registered-device-uuid",
  "token_id": 123,
  "purpose": "messenger_session_bind",
  "bound_at": "2026-12-30T01:03:00Z"
}
```

The server loads the Ed25519 public key from the matched device row, verifies the signature, and atomically consumes the challenge and creates/activates the binding. Submitted public keys, account IDs, and token IDs are not accepted as authority. A challenge for another account, token, UUID, or purpose must fail closed.

### 3.3 Inspect current binding

`GET /api/messenger/v1/device-bindings/current`

Returns only metadata for the current token:
```json
{
  "status": "bound",
  "binding_id": "opaque-uuid",
  "device_uuid": "registered-device-uuid",
  "purpose": "messenger_session_bind",
  "bound_at": "2026-12-30T01:03:00Z",
  "revoked_at": null
}
```

Never return token plaintext/hash, signing private key, X25519 private key, encrypted private-key backup, challenge secret, or signature material.

### 3.4 Revoke current binding

`DELETE /api/messenger/v1/device-bindings/current`

Revokes the binding for the current token only. It does not revoke the user account, delete the device, or silently revoke other tokens. A revoked binding cannot be reactivated; a fresh challenge/proof creates a new binding record. Device-level revocation (`chat_devices.revoked_at`) invalidates every binding that references that device.

## 4. Authoritative enforcement

A dedicated middleware (proposed name: `EnsureMessengerDeviceBinding`) must run after Sanctum authentication and the messenger ability check on explicitly designated protected routes.

It must atomically/consistently verify all of:
1. authenticated account ID equals the tokenable account and binding account;
2. current token is a persisted Sanctum `PersonalAccessToken` with `messenger:access`;
3. binding references this exact token ID and exact active `chat_devices.id`;
4. binding is not revoked and device `revoked_at IS NULL`;
5. device UUID and account ownership still match;
6. requested route purpose is allowed by the binding purpose.

Do not trust `X-DAODES-DEVICE-ID` alone. A header may be compared with the authoritative binding UUID, but cannot select or override it. Fail closed on missing, mismatched, expired, or revoked binding for routes that have entered enforcement.

**Legacy compatibility:** keep existing login and token issuance behavior unchanged. Existing unbound tokens continue to work on legacy routes during an explicitly approved transition. New binding enforcement is opt-in per route/version and must not be enabled globally until Android/Go clients and rollout policy are approved. No silent auto-binding from a UUID header, no fallback to session timestamps, and no weakening of existing ability checks. Exact legacy route inventory and cutover mode are a separate acceptance item.

## 5. Persistence proposal (not a migration)

Two additive tables are proposed:

- `messenger_device_binding_challenges`: UUID/ID, `user_id`, `personal_access_token_id`, `chat_device_id`, `device_uuid`, `purpose`, `challenge_hash`, `payload_version`, `expires_at`, `consumed_at`, `created_at`. Unique challenge ID; indexes for token/device/expiry; never store the raw challenge.
- `messenger_device_token_bindings`: UUID/ID, `user_id`, `personal_access_token_id`, `chat_device_id`, `device_uuid`, `purpose`, `bound_at`, `revoked_at`, timestamps. Enforce at most one active binding per token using a transaction/locking strategy portable to the deployed MariaDB version; do not rely on a partial unique index unsupported by the target database.

Add a distinct Ed25519 public-key column to `chat_devices` (or a versioned key table) only after inspecting the actual enrollment flow and agreeing on key rotation semantics. Store public key bytes/base64 only; private keys remain client-side.

## 6. Replay, concurrency, and lost-response behavior

- Challenge creation is rate-limited by account + token + device; challenge values use a cryptographic RNG.
- Proof verification and challenge consumption occur in one DB transaction with row locks. Exactly one proof can win.
- Reuse after consumption, expiry, token mismatch, UUID mismatch, purpose mismatch, or signature mismatch returns a generic fail-closed response and never creates another binding.
- For a lost successful response, an exact retry with the same challenge ID and signature from the same account/token/device/purpose may return the already-created binding metadata, but must not execute a second bind. This requires storing a request fingerprint (hash of canonical payload + signature) and binding ID against the consumed challenge. A different retry is rejected.
- A new token cannot replay a challenge created for an old token. A new challenge is required after expiry; do not extend or reuse the old nonce.
- Revoke and protected-operation checks must re-read authoritative state; a stale client cache is never sufficient.

## 7. Required test matrix

| Scenario | Expected result |
|---|---|
| Correct active device key, same account and token | Binding created; protected route accepted. |
| Another user's device / foreign UUID | Challenge/proof rejected; no binding. |
| Device or binding revoked | Protected route rejected immediately; no reactivation. |
| Expired challenge | Proof rejected; fresh challenge required. |
| Replayed proof | No second binding; exact lost-response retry returns only original metadata, altered retry rejected. |
| Response lost after commit | Retry is idempotent and returns the original binding metadata without duplicate side effects. |
| Token substitution / different Sanctum token | Rejected even for the same account and device. |
| X25519 key used as Ed25519 key | Rejected by explicit key type/length/domain separation; never fallback. |
| Missing binding on legacy route vs enforced route | Legacy route unchanged; enforced route fails closed. |

## 8. Acceptance and rollout gates

Before implementation: approve key semantics and migration; inspect all three token-issuance paths (`register`, `login`, `seedLogin`) and protected route groups; decide whether device binding is required at token issuance or established immediately afterward; agree exact protected routes; confirm Android and Go canonical-byte/signature vectors; approve legacy rollout policy.

Before production: migration review, negative/positive automated tests, concurrency/replay tests, rate-limit tests, client integration, staged rollout/observability, and explicit production approval. This branch is a contract proposal only.
