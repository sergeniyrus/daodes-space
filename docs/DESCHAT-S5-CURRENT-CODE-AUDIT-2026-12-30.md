# S5 — current-code audit for Sanctum/device binding

**Date:** 2026-12-30  
**Status:** read-only source audit; no implementation, migration, route change, token mutation, or production access.  
**Base:** `main` at `dea03725fc4b3aaf630a5778b7c53f5a60a8f931`.

## Purpose

This audit updates the S5-B contract proposal against the current `main` source. S5-A remains a separate production read-only evidence gate. This document does not approve cryptographic key semantics or production rollout.

## Verified source facts

### Device enrollment and key material

- `database/migrations/2026_12_07_210000_create_chat_devices_table.php` defines `chat_devices` with `user_id`, `device_uuid`, `device_name`, `public_key`, `encrypted_private_key`, `nonce`, `last_seen_at`, and `revoked_at`; it has a unique constraint on `(user_id, device_uuid)`.
- `app/Http/Controllers/Api/Messenger/V1/DeviceController.php::enroll()` validates `device_public_key` as 32 decoded bytes, `encrypted_private_key` as 48 bytes and `nonce` as 24 bytes. It stores the submitted device public key in `chat_devices.public_key`.
- Enrollment does not currently accept or persist a separate Ed25519 signing public key. The existing `public_key` must not be reinterpreted as Ed25519.
- `app/Models/ChatDevice.php` exposes the current device fields and hides the encrypted private-key backup and nonce from serialization.

### Token issuance paths

The current source has **four** Messenger Sanctum token issuance paths, not only the three password/Seed paths:

1. `Api/Messenger/V1/AuthController::register()`
2. `Api/Messenger/V1/AuthController::login()`
3. `Api/Messenger/V1/AuthController::seedLogin()`
4. `Auth/QrLoginController` — mobile QR challenge completion creates a `messenger:access` token.

All four issue tokens with the `messenger:access` ability. None establishes a device-token binding at issuance.

### Current authorization and route groups

- `EnsureMessengerApiAbility` requires an authenticated `User`, a persisted Sanctum `PersonalAccessToken`, and the `messenger:access` ability. It does not check a device binding.
- The Messenger API's authenticated route group applies `auth:sanctum` and `EnsureMessengerApiAbility` broadly. Existing device, conversations, messages, calls, stories, and other routes are inside this group.
- Therefore S5 enforcement must be added only to a separately agreed, explicit route subset or a versioned route group. Replacing the existing group middleware globally would break legacy unbound tokens and is out of scope.
- `X-DAODES-DEVICE-ID` is used by logout for push-device cleanup; it is not authoritative proof of device possession and must not become binding authority.

### Existing Seed proof and revocation behavior

- Existing Seed v2 challenges use `sodium_crypto_box` and the account Seed public key. They are account-seed proof flows, not a proof of the current Sanctum token. They must not be repurposed as the device-binding challenge.
- Existing device enrollment, recovery and revoke flows consume Seed v2 challenges. Device revoke marks `chat_devices.revoked_at`, deactivates the matching push-device record, deletes device key envelopes and marks chat key rotation required.
- Existing logout deletes only the current Sanctum token. S5 binding revocation must remain distinct from account logout, device deletion and device-level revocation.

## S5-B implementation blockers

1. Decide and approve how a distinct Ed25519 signing public key is enrolled, stored, rotated and revoked without changing the existing X25519/Box key role.
2. Confirm Android and Go client key-generation/storage support and identical canonical-byte/signature vectors.
3. Inspect and include all four token issuance paths, including mobile QR completion, in the implementation design. Keep token issuance backward-compatible unless a separately approved rollout changes it.
4. Name the exact routes that will opt into binding enforcement. Existing routes and unbound legacy tokens must remain unchanged outside that subset.
5. Finalize MariaDB-compatible concurrency and uniqueness rules for active bindings, challenge consumption, idempotent retry after lost response, token deletion and device revocation.
6. Add tests for positive and negative proof, cross-account/device/token substitution, replay, expiry, concurrent proof, lost-response retry, revoked token/device, legacy route compatibility and enforced-route fail-closed behavior.

No S5-B migration or runtime code should be implemented until the signing-key lifecycle, route subset, and cross-client vectors are approved. No existing X25519 key or private-key backup may be rewritten.

## S5-A production evidence gate

S5-A remains **HOLD**. It requires a read-only production snapshot with exact UTC timestamps and sanitized outputs for TLS/connect timeouts, health after recovery, technical account ID 7, `seed_version`, profiles, device states and token states. Do not modify account ID 7, create/delete accounts, revoke/issue tokens, change server configuration, or transmit credentials/private keys. GitHub source cannot establish production database or runtime state.

## Disposition

- S5-A: HOLD — production evidence not yet supplied/verified.
- S5-B: source audit complete; contract/key lifecycle and rollout decisions remain pending.
- Production: untouched.
