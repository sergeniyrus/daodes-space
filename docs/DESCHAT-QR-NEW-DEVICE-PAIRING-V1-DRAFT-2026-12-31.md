# DESChat — QR pairing of a new mobile device v1 (DRAFT)

**Date:** 2026-12-31  
**Status:** DRAFT FOR JOINT REVIEW — not approved for implementation  
**Related:** S5-B Contract v1 / D13 in PR #246; coordination issue #53; UX package #253.  
**Scope:** protocol proposal, wire-flow and acceptance criteria only. No route, migration, middleware, runtime, token, account, key or production change.

## 1. Required user journey

The direction is fixed by the product requirement:

1. An **already authorized device** (desktop/browser, PC or phone) opens “Add device” and displays a QR code.
2. A **fresh, unauthenticated DESChat mobile app** scans that QR code.
3. The new phone creates its own device identity and sends a pairing request.
4. Both devices display the same short safety code. The user compares the codes and explicitly approves the exact new device on the authorized device.
5. The new phone asks the user to enter Seed v2 locally; it derives the account keys on-device and verifies the account public-key fingerprint. No Seed-derived secret is transferred.
6. The server completes the approved device enrollment and issues a new session bound to the new device's signing key. The server sees only public keys and non-secret pairing metadata.
7. Both sides mark the challenge consumed. Reuse, expiry, substitution and concurrent completion fail closed.

The existing browser-login flow is a separate legacy flow: the browser displays a QR and an already-authorized phone scans it to approve the browser. It is not the new-mobile-device enrollment flow and must not be relabelled as such. The current mobile-generated QR scanned by a browser is also not the required new-device flow.

## 2. Security boundaries and key roles

- **Seed v2 mnemonic/passphrase:** never included in the QR, API request, server record, analytics or logs.
- **Seed v2 account secret:** current source derives a 32-byte account X25519 secret from the 24-word phrase and recovery passphrase. It is derived only on the new phone, remains in volatile memory and is never persisted or transmitted. QR pairing does not transfer it.
- **Existing X25519 device key:** retain its current meaning for device encryption/key agreement. Do not reinterpret it as an Ed25519 signing key.
- **Ed25519 signing key:** separate device identity for S5-B/D13 request proofs. Independently generated; never derive it by reinterpreting or converting the existing X25519 key.
- **New device keys:** generated on the new phone. Long-lived private keys remain client-side and are stored using an approved platform-protected wrapping mechanism. Android Keystore support for Ed25519 must be proven on the actual target devices; do not assume native Ed25519 support.

No private key, mnemonic, passphrase, raw bearer token or reusable session credential may be placed in the QR payload.

## 3. QR payload

The authorized device creates a cryptographically random challenge and one-time join capability. Proposed QR payload fields:

- protocol identifier and version (daodes-device-pair, version 1);
- canonical HTTPS origin (https://daodes.space);
- opaque random challenge ID;
- 256-bit one-time join capability (base64url without padding);
- server-issued creation/expiry timestamps.

The join capability is a short-lived, single-purpose pairing capability, **not** an access token. The server stores only its cryptographic hash. It cannot authorize API access, enumerate account data or mint a session by itself.

Prefer a universal HTTPS URL with the payload in the URL fragment (not query string), so the capability is not sent in the initial HTTP request or ordinary referrer logs. The app scanner parses the fragment locally. The app must reject non-HTTPS origins, unknown hosts, unsupported versions, malformed fields and expired payloads. Do not follow arbitrary URLs embedded in QR codes.

Proposed lifetime: **120 seconds**, server-enforced. The value remains a joint decision alongside S5-B-D04. A refresh creates a new challenge and new join capability; an expired or cancelled challenge is never revived.

## 4. Pairing state machine

Server-side states:

CREATED → JOINED → APPROVED → COMPLETED

Terminal states: EXPIRED, CANCELLED, REJECTED, CONSUMED.

There is no server-side Seed/key-envelope transfer state. Seed v2 recovery is a separate, local-only step on the new phone.

Transitions are monotonic. A terminal state cannot return to a live state. One challenge accepts at most one new device. A second join, substituted device key, repeated approval, replayed completion or concurrent duplicate completion is rejected.

### 4.1 Create — authorized device

The authorized device:

1. verifies its own active account/device state;
2. generates a 256-bit join capability using a cryptographically secure RNG;
3. asks the server to create a challenge, submitting the capability hash, device reference and protocol version over HTTPS;
4. signs the create request with its enrolled Ed25519 key when D13 is active; any legacy/bootstrap path must use an explicitly approved, narrowly scoped authenticated bootstrap mechanism and must not trust X-DAODES-DEVICE-ID or send Seed v2 material to the server;
5. displays the QR and a visible expiry countdown.

The server binds the challenge to the authenticated account, authorized device, signing-key version, challenge purpose, account public-key fingerprint (if confirmed as a canonical server-side account field) and expiry. Client-supplied account IDs or token IDs are never authoritative. The exact fingerprint source and trust anchor must be verified against current account/Seed v2 code before implementation.

### 4.2 Join — new unauthenticated phone

Before network submission, the new phone:

1. validates the QR origin, version, field lengths and expiry;
2. generates its new device X25519 key pair and independent Ed25519 signing key pair;
3. generates a random device UUID locally;
4. submits the challenge ID, join capability, new device public keys, device name/platform and a fresh client nonce.

The server verifies the capability hash, challenge state, expiry, rate limits and exact key lengths. It stores only public keys and sanitized device metadata. All private keys remain on the new phone.

The server returns a pending status and the pairing transcript needed to calculate the safety code. It does not issue a Messenger access token at this stage.

### 4.3 Safety-code comparison and explicit approval

Both devices calculate the same short authentication string from a domain-separated hash of the complete pairing transcript, including protocol version, origin, challenge ID, new device X25519 public key, new device Ed25519 signing public key and server challenge nonce. Render it as six words from the agreed fixed word list.

- The new phone displays the six words and requires the user to confirm “Коды совпадают”.
- The authorized device displays the same six words, new device name/platform and a clear “Добавить это устройство?” prompt.
- The user must compare the words and explicitly approve on the authorized device.
- Any mismatch, unexpected device, unknown location, timeout or user rejection cancels the challenge.
- The new phone must also confirm the matching code before it proceeds to local Seed v2 recovery.

The safety code is an out-of-band MITM check, not a substitute for cryptographic authentication, expiry or server-side replay protection.

### 4.4 Local Seed v2 recovery on the new phone — no transfer

Seed v2 is **not** transferred from the authorized device and is never included in the QR payload, pairing transcript, API request, server database, logs, analytics, crash reports or telemetry.

After the authorized device has approved the exact new-device pairing, the new phone:

1. asks the user to enter the 24-word Seed v2 mnemonic and recovery passphrase locally on that phone;
2. validates the mnemonic checksum and passphrase policy locally;
3. runs the existing Seed v2 derivation locally: BIP-39 PBKDF2-HMAC-SHA512 followed by the domain-separated HKDF-SHA256 derivation for `account-box-x25519:v1`;
4. keeps the derived 32-byte account secret in volatile memory only; it must not be written to AsyncStorage, SQLite, files, backups, logs or crash reports;
5. compares the locally derived account public-key fingerprint with the fingerprint bound to the approved account/pairing transcript and shown by the authorized device. A mismatch aborts recovery and pairing completion;
6. continues device enrollment only after the user confirms the fingerprint match.

The authorized device does not need to possess, export or re-enter the Seed. Its role is to approve the new device and display/confirm the account fingerprint. The new phone's Seed entry is independent local recovery, not a network transfer.

The existing source implementation `resources/js/crypto/seed-v2.js` documents the derived account secret as memory-only and explicitly says it must never be persisted or transmitted. The code audit confirmed `deriveAccountKeyPair(phrase, passphrase)` returns the public key plus the 32-byte secret after BIP-39 validation and domain-separated HKDF derivation; the caller must keep the secret volatile and must not serialize the returned object. This proposal preserves that invariant. JavaScript zeroization is best-effort because runtime copies and garbage collection cannot be fully controlled; minimize secret lifetime and never create unnecessary copies.

**Important distinction:** QR approval authorizes the device/session; Seed v2 restores the account's cryptographic identity and E2EE capability. Neither replaces the other. The server may retain public keys/fingerprints and non-secret device/session metadata needed for authorization, but it must never retain the mnemonic, recovery passphrase, derived secret or any plaintext private key.

### 4.5 Enroll and issue the new session

Only after explicit QR approval and successful local Seed v2 recovery/fingerprint verification:

1. the new phone generates its own long-lived device keys locally and prepares only the public keys plus any separately approved encrypted device-key backup required by the existing device-enrollment contract;
2. it submits the new device public keys, device metadata and new Ed25519 public key through the approved pairing completion protocol; no Seed phrase, passphrase or derived account secret is included;
3. the server atomically verifies the approved pairing state, proof of possession of the new Ed25519 signing key, account binding established by the source device, device uniqueness, key lengths and non-revocation;
4. the server creates the device record and a new `messenger:access` token, and binds that token to the new device's Ed25519 signing-key version;
5. the token is returned only to the new phone over the authenticated pairing completion channel;
6. the new phone stores only the session token and approved protected device-key material locally, completes normal session setup, and opens the chat list.

A pairing bootstrap credential, if needed by implementation, must be narrowly scoped to this one challenge and these exact completion operations. It must not be a general Messenger bearer token. No full session is issued at QR scan or JOINED state.

The final endpoint/DTO design is intentionally not frozen here. It must be added as a versioned route family only after joint approval and source audit; do not overload the legacy `/auth/qr/mobile` or `/auth/qr/{challenge}/approve` semantics.

## 5. Proposed API operations (names are placeholders)

The following names describe operations, not existing routes:

| Operation | Caller | Purpose |
|---|---|---|
| POST device-pairing/challenges | authorized device | Create challenge and obtain QR payload |
| GET device-pairing/challenges/{id} | authorized device | Poll pending receiver metadata/state |
| POST device-pairing/challenges/{id}/join | new phone, unauthenticated | Claim challenge with new device public keys |
| POST device-pairing/challenges/{id}/approve | authorized device | Approve exact receiver and safety-code transcript |
| POST device-pairing/challenges/{id}/complete | new phone | Enroll device and atomically issue bound session |
| POST device-pairing/challenges/{id}/cancel | authorized device | Cancel and destroy pending challenge state |

Exact route names, HTTP methods, request schemas, middleware classification and rate limits require the S5-B-D06 review. The route inventory in PR #246 remains read-only and is not an allow-list.

## 6. S5-B / D13 — protected-request proof

**Recommended decision: Option A, strong per-request Ed25519 proof.**

Initial token binding alone is insufficient: a copied Sanctum bearer token remains usable if protected middleware checks only an active binding row. Every route classified PROTECT must therefore verify a fresh signature from the Ed25519 key bound to that exact token/device.

Proposed signed request fields, encoded using the frozen binary framing from S5-B-D03:

- fixed domain separator and protocol version;
- opaque server-side token identifier (never the bearer secret);
- signing-key ID/version;
- uppercase HTTP method;
- canonical origin-form path and query;
- SHA-256 digest of the exact request body bytes;
- Unix timestamp in milliseconds;
- 128-bit cryptographically random request nonce.

The signature is Ed25519 over the exact framed bytes. Do not sign ad-hoc JSON or locale-dependent strings. Canonical path/query handling, trusted-proxy normalization, duplicate query keys, percent-encoding and body-byte acquisition must be frozen in cross-client vectors before implementation.

Server verification must check token/device/key status, signature, timestamp skew (proposed maximum ±60 seconds), route classification and atomic nonce uniqueness for the binding. A replayed nonce is rejected, including concurrent duplicates. Replay state must be shared across application workers and durable for at least the accepted timestamp window plus clock-skew margin. If replay storage is unavailable, PROTECT requests fail closed.

For mutation routes, a fresh proof alone does not make retries idempotent. Such routes may enter the initial PROTECT allow-list only after they have route-appropriate idempotency semantics: same idempotency key and same canonical request returns the stable prior outcome; same key with different content is rejected. Until then, D06 should keep those mutation routes outside the first enforcement cohort. Streaming/multipart routes require a separately tested exact-body hashing strategy before inclusion.

BOOTSTRAP_EXEMPT routes must be a minimal explicit set required for registration, pairing and logout. Seed v2 entry and derivation are local client operations and must not become a server-side proof endpoint. LEGACY_ONLY routes preserve current behavior for unbound clients. No global replacement of EnsureMessengerApiAbility, no fallback to device UUID headers, and no silent migration/revocation of legacy tokens.

### D13 decision record

| ID | Proposed decision | Status |
|---|---|---|
| S5-B-D13 | Select Option A: per-request Ed25519 proof on each explicitly protected route, canonical request binding, timestamp and one-time nonce replay prevention; mutation routes require idempotency. | PROPOSED — joint approval required |

Option B (short-lived bearer tokens plus refresh proof) is not selected because it explicitly permits bearer-token replay during the exposure window and does not meet the stronger device-binding guarantee requested for DESChat.

## 7. Persistence, atomicity and privacy invariants

- Challenge, new-device claim, approval, device enrollment, token binding and challenge consumption must have explicit monotonic states.
- Only one receiver may join a challenge; only one approval and one completion can succeed.
- Pairing completion, device enrollment, token issuance and token-device binding must be one transaction or an equivalent recoverable protocol with no usable unbound token window.
- A revoked/expired/cancelled challenge, revoked source device, revoked signing key or revoked token cannot complete pairing.
- Store only hashes of join capabilities and replay nonces where possible; never store the raw QR capability after challenge creation.
- Do not create a Seed/key-envelope relay at all in this model. The server stores neither plaintext nor encrypted copies of the Seed, recovery passphrase or derived account secret. Store only the minimum pairing state, hashed join capability, public keys/fingerprints and sanitized device/session metadata.
- Enforce account/device ownership using server-side authenticated state, never client-supplied account identifiers.
- Use constant-shape errors for unknown, expired, consumed and invalid challenge cases where revealing state would enable enumeration.
- Rate-limit create/join/approve/complete and cap outstanding challenges per device/account.
- Audit only minimal event metadata: protocol version, state transition, timestamps, pseudonymous internal references and sanitized result codes. Never log QR payloads, capabilities, signatures with bearer headers, Seed material, private keys or message content.
- Device revoke and session logout retain their distinct existing meanings. Revoking the source device cancels its pending challenges; revoking the new device invalidates its token binding and associated device credentials according to the separately approved device-revocation contract.

## 8. Required negative and concurrency tests

1. Correct authorized-device → fresh-mobile direction succeeds in a closed test environment.
2. Legacy mobile-generated QR/browser-scanned login is not mistaken for new-device pairing.
3. Wrong origin, HTTP URL, unknown host, malformed version, oversized payload and expired QR are rejected locally.
4. Copied QR without explicit approval cannot obtain a session.
5. Two receivers race for one challenge: at most one joins; no receiver substitution after join.
6. Wrong join capability, wrong challenge, wrong account, wrong source device or substituted new-device public key is rejected.
7. Safety-code mismatch blocks approval and completion.
8. User rejection/cancel/expiry destroys the pending capability; retry requires a fresh challenge and fresh device keypairs.
9. Substitution of the approved device public keys, transcript fields or completion proof is rejected.
10. Server inspection confirms that no Seed phrase, recovery passphrase, derived account secret or plaintext private key is present; no encrypted Seed/key-envelope relay exists.
11. New phone derives the account public key locally from Seed v2 and the recovery passphrase; matching fingerprint succeeds and mismatch fails closed.
12. Seed/passphrase never appear in request bodies, URL/query strings, QR payloads, local persistent storage, logs, analytics, crash reports or server-side records.
13. Cancellation, timeout, app background/lock and derivation errors clear temporary secret buffers on a best-effort basis; no secret is retained after completion.
14. Duplicate and concurrent approve/complete requests produce one stable result and no second token/device.
15. Lost response after commit can be retried safely without creating another binding.
16. Source-device revocation, signing-key revocation, token revocation and challenge expiry each prevent completion.
17. New token is bound to the new device's Ed25519 key; bearer-only request to a PROTECT route is denied.
18. Signed request with altered token, method, path, query, body digest, timestamp or nonce is denied.
19. Replayed signed request, including concurrent replay, is denied.
20. Legacy and bootstrap routes preserve their individually approved behavior; logout and recovery cannot be deadlocked.
21. Android and Go pass the same canonical-byte, signature and negative golden vectors.
22. Actual target Android devices pass key generation, protected storage, process restart, cancellation and memory-lifetime checks.

## 9. Compatibility and rollout gates

1. Jointly approve S5-B D01–D13 and this QR pairing proposal, including exact route classifications.
2. Freeze the canonical byte and pairing-transcript test-vector appendix.
3. Verify Android/Go cryptographic interoperability and actual Android key storage.
4. Review MariaDB schema, uniqueness, lock order, atomic transitions, TTL cleanup and idempotency; produce DDL proposal only.
5. Implement in an isolated branch and closed test environment; no production accounts/tokens.
6. Pass automated positive, negative, replay, race, restart and compatibility tests.
7. Run the gated two-Android Review40 cases using disposable test identities and a pinned APK.
8. Conduct separate production-readiness review and obtain explicit owner approval before any production route, middleware, migration, token or account change.

## 10. Open decisions for joint review

- Confirm D13 Option A and the exact canonical request framing.
- Confirm whether the 120-second QR lifetime and six-word safety code are acceptable.
- Confirm the new-phone-only Seed v2 recovery UX and exact fingerprint comparison/confirmation semantics, including the authoritative source of the account public-key fingerprint.
- Confirm the existing account authorization/session contract permits QR-approved device enrollment while Seed v2 remains strictly local-only; source-device approval must be the sole pairing authorization and Seed must not be used as a server credential.
- Confirm the protected storage policy for the new device's own keys, separately from the memory-only Seed-derived account secret.
- Confirm the exact bootstrap route classification and how a new token is atomically bound at completion.
- Confirm the Android secure-storage implementation for Ed25519 on the actual Huawei target.
- Confirm whether a browser is an eligible authorized source device only when it has a locally protected signing key; it does not need to hold or unlock the Seed v2 account secret.
- Confirm exact rate limits, challenge caps, audit retention and cleanup policy.

---

**Selected owner model (31.12.2026):** QR confirms/authorizes the new device; Seed v2 (24-word mnemonic + recovery passphrase) restores the account keys locally on the new phone; the server stores neither Seed nor passphrase nor derived secret in plaintext, and no encrypted Seed/key-envelope relay is used. The existing source implementation `resources/js/crypto/seed-v2.js` documents `deriveAccountKeyPair()` as memory-only and never persisted/transmitted. The fingerprint and session-binding details still require source-backed contract review.

**Current disposition:** architecture proposal only. The flow is not implemented, no production routes or tokens were changed, and the contract is not jointly approved. Do not claim QR device pairing or S5-B/D13 complete until the approval, isolated implementation, cross-client tests and physical acceptance gates pass.
