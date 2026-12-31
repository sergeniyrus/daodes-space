# S5-B — Device-bound Sanctum session contract v1 (DRAFT)

**Date:** 2026-12-30  
**Status:** DRAFT FOR JOINT REVIEW — not approved for implementation  
**Source audit:** [PR #245](https://github.com/sergeniyrus/daodes-space/pull/245), source snapshot `main@dea03725fc4b3aaf630a5778b7c53f5a60a8f931`  
**Scope:** contract and acceptance criteria only. No migration, route, middleware, token, account, key, or production changes.

## 1. Purpose and non-goals

Define a versioned proof that a Messenger Sanctum access token is being used by the device whose separately enrolled signing key was bound to that token.

This contract is additive. It preserves existing device encryption keys, Seed V2 derivation and legacy browser-login QR semantics. The separate new-mobile-device QR pairing proposal is documented in [DESCHAT-QR-NEW-DEVICE-PAIRING-V1-DRAFT-2026-12-31.md](DESCHAT-QR-NEW-DEVICE-PAIRING-V1-DRAFT-2026-12-31.md); it is not an implementation or a replacement for the legacy QR login flow. Neither document authorizes a production rollout.

Out of scope:
- S5-A HTTPS/root-cause diagnosis (independent workstream);
- changing or replacing existing X25519/Box keys;
- silently upgrading or revoking legacy tokens;
- enabling enforcement globally;
- production migrations, route changes, account/token operations, or server experiments.

## 2. Source facts that constrain the design

The source audit in PR #245 establishes:

1. `chat_devices.public_key` is the existing X25519/Box public key. It must retain that meaning.
2. Current enrollment does not accept or persist a separate Ed25519 signing public key.
3. Four code paths issue `messenger:access`: register, password login, Seed login, and mobile QR challenge completion.
4. `EnsureMessengerApiAbility` currently checks Sanctum authentication and the `messenger:access` ability, not proof of device possession.
5. `X-DAODES-DEVICE-ID` is not proof of possession.
6. Existing Seed V2 proves account-seed control, not possession of the current Sanctum token.
7. Existing device revoke, logout, key-envelope deletion, and chat-key rotation have distinct semantics and must not be conflated.

## 3. Key separation and lifecycle

### 3.1 Key roles

- **X25519 key:** remains the existing encryption/key-agreement identity used by current E2EE flows.
- **Ed25519 key:** proposed independent signing identity used only for device-binding proofs.
- The two keypairs MUST be independently generated. No conversion, reinterpretation, or reuse of X25519 private/public material is permitted.

Proposed Ed25519 public-key encoding: exactly 32 raw bytes; signature: exactly 64 raw bytes. The transport encoding (for example base64url without padding) MUST be fixed by the cross-client vector appendix before implementation.

### 3.2 Enrollment

A device signing key must be associated with an already authenticated and authorized device-enrollment operation. The server must validate:
- authenticated account ownership;
- device record belongs to that account and is not revoked;
- key algorithm and exact decoded length;
- uniqueness/rotation policy;
- idempotency key and replay protection.

The signing public key must be stored separately from `chat_devices.public_key`, either in a dedicated versioned field/table approved during schema review. Private signing material MUST remain on the client and MUST NOT be uploaded or logged.

**OPEN — joint decision required:** exact enrollment endpoint/DTO, whether the signing key is enrolled in the existing device-enroll transaction or a separate versioned operation, and whether enrollment requires Seed V2 re-authentication or another user-presence step.

### 3.3 Rotation and revocation

Proposed rules:
- normal rotation requires proof by the currently active signing key plus proof of possession of the new key;
- recovery when the old key is unavailable requires a separately approved strong re-authentication/recovery flow; it must not silently downgrade to device UUID/header trust;
- revoking the device invalidates all bindings associated with that device;
- revoking a binding invalidates only the relevant token-device binding and does not implicitly delete the device, X25519 material, or unrelated tokens;
- logout deletes/revokes the current Sanctum token and therefore its binding, but does not revoke the device signing key;
- account-level recovery and global sign-out remain separate operations.

**OPEN:** exact recovery authority, user confirmation, rotation overlap/grace period, and whether one device may hold multiple active signing-key versions.

## 4. Token-to-device binding

### 4.1 Binding target

A binding associates:
- one persisted Sanctum token identifier (never the raw bearer token);
- one account-owned, non-revoked device;
- one active Ed25519 public-key version/fingerprint;
- contract version and binding status/timestamps.

The raw Sanctum token, token secret, private key, and full authorization headers MUST NOT be stored in the binding record or diagnostics.

A token identifier alone is not proof. The server must verify a fresh signature from the bound Ed25519 key.

### 4.2 Four issuance paths

All four current token issuance paths must be covered by the design and tests:
1. register;
2. password login;
3. Seed login;
4. mobile QR challenge completion.

Compatibility proposal: token issuance remains backward-compatible. After issuance, the client completes an explicit versioned bind challenge. Until binding succeeds, the token behaves exactly as a legacy token on routes not opted into S5 enforcement. A future policy may require binding before access to a named protected route subset, but that subset must be explicitly approved.

This sequencing avoids pretending that a newly minted token is device-bound before the server has verified device proof.

**OPEN:** whether any newly introduced client cohort must bind immediately before being shown as fully signed-in, and how partial/failed binding is surfaced without breaking legacy clients.

## 5. Challenge and proof protocol (proposed wire contract)

This section is a concrete proposal for review, not an approved cryptographic interoperability standard.

### 5.1 Challenge issuance

An authenticated client requests a binding challenge using its current Sanctum token and declared device reference. The server:
- resolves the authenticated token from Sanctum server-side;
- verifies account/device ownership and active device/key state;
- creates a cryptographically random 32-byte nonce;
- creates an opaque challenge identifier;
- stores only the minimum challenge state needed for single-use validation;
- sets a short server-side expiry (proposal: 120 seconds);
- returns protocol version, challenge ID, nonce, expiry and required key fingerprint/version.

The challenge is bound server-side to the authenticated token ID, account, device, key version, and purpose. Client-supplied account IDs or token IDs are never authoritative.

### 5.2 Signed message

The client signs a deterministic message with Ed25519. The message MUST bind at least:
- fixed domain separator and protocol version;
- challenge ID and nonce;
- server-side token identity binding (represented in the challenge, not by exposing the bearer token);
- device identity reference;
- signing-key version/fingerprint;
- challenge purpose.

The exact byte-level encoding is **OPEN** until Android and Go produce matching golden vectors. Do not sign ad-hoc JSON, locale-dependent strings, unordered maps, or a reconstructed bearer token.

Proposed canonical framing for discussion:
- fixed ASCII domain: `DAODES-DESCHAT-DEVICE-BINDING\0`;
- one-byte protocol version;
- each variable field encoded as unsigned 32-bit big-endian byte length followed by exact UTF-8 or raw bytes;
- nonce and cryptographic hashes are raw bytes, not hex text;
- no optional fields in v1; field order is fixed in the vector specification.

The final field order, identifiers, byte encodings and test vectors must be frozen in a separate appendix before implementation.

### 5.3 Proof verification

The server accepts proof only when all checks pass:
- authenticated Sanctum token is the same token to which the challenge was issued;
- challenge exists, is unexpired, unconsumed, and has the expected purpose/version;
- account, device and key version still match active server-side records;
- signature verifies against the stored Ed25519 public key;
- challenge consumption and binding creation are atomic;
- a challenge cannot be accepted twice or for another token/device/account.

Malformed, expired, replayed, substituted, or invalid proofs fail closed. Error responses must not reveal whether another account/device/key exists.

### 5.4 Idempotency and lost responses

A client may lose the response after the server commits a successful bind. The API must support safe retry without creating duplicate active bindings or accidentally consuming a different challenge.

Proposed behavior:
- client sends a high-entropy idempotency key for bind completion;
- server stores a hash of the idempotency key with the resulting binding outcome;
- same key + same authenticated token + same request returns the same non-secret outcome;
- same key with a different request is rejected;
- a consumed challenge cannot create a second binding;
- challenge expiry does not permit replay; client requests a new challenge.

**OPEN:** exact retry retention window and database uniqueness strategy, to be finalized in MariaDB schema review.

## 6. Route enforcement and backward compatibility

S5 enforcement MUST be opt-in. The existing broad Messenger route group and `EnsureMessengerApiAbility` behavior must not be globally replaced.

A separately named middleware/versioned group should enforce device binding only for the exact route allow-list approved by both teams. All routes outside that list retain existing behavior.

**OPEN — blocking decision:** exact route names/methods to protect in the first rollout. The allow-list must be explicit, reviewed against actual route definitions, and include a compatibility classification for each route. No route is assumed protected merely because it is under the Messenger prefix.

Fail-closed applies only to routes explicitly opted into enforcement. For those routes:
- missing binding, invalid proof state, revoked token/device/key, or server-side binding mismatch denies access;
- no fallback to `X-DAODES-DEVICE-ID`, Seed V2, or legacy token metadata;
- no automatic global migration of existing tokens.

## 7. Persistence and concurrency requirements

The final MariaDB-compatible schema is a separate review deliverable. At minimum it must model:
- signing-key records/version and lifecycle;
- challenge records with expiry/consumption state;
- token-device bindings;
- idempotency outcomes.

Required invariants:
1. At most one effective binding for a given token at a time.
2. A challenge is consumed at most once.
3. A revoked device/key/token cannot create or retain an effective binding.
4. Binding creation and challenge consumption commit atomically.
5. Concurrent duplicate proof requests produce one stable outcome.
6. Token deletion/revocation and device/key revocation cannot leave an effective orphan binding.
7. Unique constraints, foreign keys and lock order must be compatible with MariaDB in the deployed version.
8. No hard-delete/cascade may erase security audit evidence required for incident review; retention and privacy limits must be explicit.

No migration should be authored until key lifecycle, route allow-list, wire vectors, and concurrency semantics are approved.

## 8. Client interoperability requirements

Android and Go implementations must agree on:
- Ed25519 key generation/import/export semantics;
- private-key storage protection and backup policy;
- exact public-key and signature encodings;
- canonical message bytes;
- domain separator and protocol version;
- challenge parsing and expiry behavior;
- signature verification outcomes;
- idempotent retry behavior.

A shared vector package must contain positive and negative fixtures, including exact message bytes, public key, signature and expected result. The same fixtures must pass independently in Android and Go. A JVM-only or Node-only fixture is not sufficient evidence of Android/Go interoperability.

**OPEN:** Android platform/API support and chosen secure storage implementation must be confirmed against the project's actual minSdk and target devices; do not assume all Android Keystore providers support Ed25519 private-key generation.

## 8.1 Authorized-source account-secret cache for one-tap QR approval

The authorized phone is already an authenticated, enrolled device. Approving a browser login MUST be a confirmation action, not a second Seed-login ceremony.

- After the user has locally verified Seed v2 during initial device enrollment or an explicit recovery/unlock, the phone MAY persist only the derived 32-byte account secret in OS-backed, device-only secure storage (Android Keystore-backed Expo SecureStore or an equivalently reviewed platform facility).
- The mnemonic and recovery passphrase MUST NEVER be persisted by this cache. The account secret MUST NOT be written to ordinary preferences, files, SQLite, logs, analytics, crash reports, clipboard or backup/export paths.
- On session restoration, the phone loads the protected value, validates its length and derives the account public key locally; it may use the value only if the fingerprint exactly matches the authenticated account profile.
- The normal authorized-phone → browser QR flow MUST work after a cold app/process restart without asking for Seed or passphrase. The user scans, reviews the browser identity and taps **Confirm**; the phone automatically prepares and encrypts the approved key package.
- The browser receives the account-secret envelope only as one-time ciphertext bound to its ephemeral public key, and holds the decrypted account secret in memory only. Browser persistence remains prohibited.
- Clear the phone cache on explicit logout, account switch, device revocation or local device reset. Invalid, corrupt or mismatched cache entries fail closed and are deleted.
- Legacy installations that predate this cache may require a clearly identified one-time local migration/unlock to populate it. This is a compatibility migration, not normal QR behavior; it MUST NOT recur after successful secure caching. Never prompt for Seed on the PC.

The original contract review did not authorize production changes. On 2026-12-31 the owner explicitly requested an isolated implementation candidate for the volatile relay and reverse browser-to-phone pairing. The candidate adds only a pairing-scoped token issuance after Seed/device proof; it does not alter existing token abilities, existing protected-route middleware, or global token semantics. Production rollout remains blocked on review and infrastructure verification.



## 9. Acceptance criteria

S5-B is ready for implementation review only when all of the following are true:

- [ ] Both teams approve key separation and the Ed25519 enrollment/rotation/recovery/revocation lifecycle.
- [ ] Exact canonical bytes and signature encoding are frozen in a versioned vector appendix.
- [ ] Android and Go pass the same positive/negative golden vectors.
- [ ] An authorized phone restores its device-only account-secret cache after a cold app/process restart, validates the account public-key fingerprint and approves browser QR login without Seed/passphrase re-entry.
- [ ] The phone never persists the Seed mnemonic or recovery passphrase; cache is device-only and is cleared on logout/account switch/device revocation/reset.
- [ ] A missing/corrupt/mismatched cache fails closed; only legacy cache migration may require one explicit local unlock, and that unlock is not repeated after successful persistence.
- [ ] All four token issuance paths have explicit compatible bind sequencing.
- [ ] Exact protected route/method allow-list and legacy behavior are approved.
- [ ] MariaDB schema and concurrency/uniqueness/lock-order review is complete.
- [ ] Idempotency, lost-response retry and challenge replay rules are testable and approved.
- [ ] Threat model and privacy/logging rules are reviewed.
- [ ] Independent reviewer signs off the contract and implementation plan.

Required automated test groups:
- valid proof and invalid signature;
- wrong account/device/token/key substitution;
- replay and expired challenge;
- concurrent duplicate challenge completion;
- lost-response retry and idempotency-key conflict;
- revoked token, device and signing-key behavior;
- key rotation and recovery;
- legacy route compatibility;
- protected-route fail-closed behavior;
- all four token issuance paths;
- Android/Go cross-client golden vectors.

Physical device acceptance and production rollout are separate gates and cannot be inferred from these tests.

## 10. Rollout stages (approval required at each boundary)

1. **Contract review:** resolve OPEN decisions and approve this document plus vector appendix.
2. **Schema review:** produce MariaDB DDL proposal and concurrency proof; no migration yet.
3. **Client/server implementation in isolated branch/test environment:** no production tokens/accounts.
4. **Automated integration and cross-client tests:** demonstrate all acceptance criteria in a closed environment.
5. **Physical Review40:** two Android devices, fresh test identities and explicit limited scope.
6. **Production-readiness review:** separate approval, backup/rollback plan, monitoring and staged compatibility policy.
7. **Production execution:** only after explicit owner approval; not authorized by this draft.

## 11. Open decisions for joint review

Please respond with approve / amend / reject and rationale for each item:

| ID | Decision | Current proposal / question |
|---|---|---|
| S5-B-D01 | Signing identity | Separate Ed25519 key; preserve X25519 exactly. |
| S5-B-D02 | Enrollment authority | Existing authenticated enrollment vs separate versioned operation; required re-authentication. |
| S5-B-D03 | Canonical bytes | Approve the framed binary format or provide a cross-client deterministic alternative. |
| S5-B-D04 | Challenge TTL | Proposed 120 seconds; confirm or set another server-enforced value. |
| S5-B-D05 | Bind timing | Post-token issuance explicit bind; define client-visible partial-auth state. |
| S5-B-D06 | Route allow-list | Exact route names/methods for first opt-in enforcement. Read-only 125-route inventory: [DESCHAT-S5-MESSENGER-V1-ROUTE-INVENTORY-2026-12-30.md](DESCHAT-S5-MESSENGER-V1-ROUTE-INVENTORY-2026-12-30.md). Still requires joint PROTECT / BOOTSTRAP_EXEMPT / LEGACY_ONLY decisions. |
| S5-B-D07 | Multi-token policy | Whether one device may have multiple active token bindings and whether a token can move between devices. |
| S5-B-D08 | Rotation/recovery | Old-key proof, new-key proof, recovery authority and overlap window. |
| S5-B-D09 | Idempotency | Retry retention and uniqueness/locking semantics. |
| S5-B-D10 | Android storage | Supported Ed25519 generation/import/storage approach on actual target devices. |
| S5-B-D11 | Audit/retention | Minimal event metadata and retention period without secrets or message content. |
| S5-B-D12 | Rollout compatibility | Legacy-token and staged-client policy; no global enforcement. |
| S5-B-D13 | Protected-request proof | **Proposed: Option A** — fresh Ed25519 signature on every explicitly PROTECT request, canonical request binding, timestamp and atomic one-time nonce replay prevention; mutation routes require route-level idempotency. See QR pairing draft §6. Joint approval required. |
| S5-B-D14 | Authorized-phone QR unlock | **Required product behavior:** an already authorized phone restores its derived account secret from OS-backed device-only secure storage and approves browser QR login with one confirmation, including after process restart. No routine Seed/passphrase prompt; only one-time legacy-cache migration may require local unlock. No mnemonic/passphrase persistence. |

## 12. Security and publication rules

Never publish raw tokens, bearer headers, private keys, Seed phrases, encrypted private-key backups, user identifiers, raw production logs, or personal message content. Public/coordination updates must contain only minimized conclusions, versioned document links and synthetic test evidence.

S5-A remains independent. Client-side timings (including a successful homepage response and an API timeout) are observations, not proof of the server-side root cause.

---

**Current disposition:** S5-B Contract v1 remains a review draft. D13 Option A and the separate new-device QR pairing protocol are proposals for joint decision, not approvals. No implementation or production changes are authorized by these documents.

## ## Implementation checkpoint — 2026-12-31 (isolated candidate)

Implementation candidate: `feat/deschat-s5-qr-volatile-relay-pairing-20261231`; stacked on `fix/deschat-messenger-first-ux-20261231` and proposed in [PR #255](https://github.com/sergeniyrus/daodes-space/pull/255), which depends on [PR #254](https://github.com/sergeniyrus/daodes-space/pull/254). Neither PR is merged or deployed.

### Authorized phone → browser: volatile relay

- `QrLoginController::approve()` writes the browser-targeted encrypted account-secret envelope only to the dedicated `qr_relay` Redis connection. It does not write ciphertext or nonce to MariaDB.
- `QrVolatileRelay` requires empty RDB `save`, `appendonly=no`, Redis `role:master`, and zero replicas; it uses `SET NX EX 300`. Conflicting payloads are rejected. There is no fallback to SQL, file cache, queues or the normal Redis connection.
- Browser completion can retry while the relay entry exists. The browser acknowledges only after local decrypt and registered-device enrollment; acknowledgement deletes the relay entry.
- The legacy ciphertext/nonce columns remain for compatibility, but the new controller never writes them. Existing legacy rows are not purged or modified. Migration `2026_12_31_000002_create_messenger_device_pairings_table` adds only the new pairing-state table; it does not drop or rewrite existing tables. Any later legacy ciphertext purge/drop requires separate explicit approval.
- Production must provision a separate loopback-only Redis instance on port 6380 with RDB/AOF disabled, no replicas, dedicated ACL credentials, and a verified no-swap policy. The application fails closed until Redis passes runtime checks.
- Operational instructions: `docs/deschat/QR-VOLATILE-RELAY-OPERATIONS.md`.

### Authorized browser → new phone: reverse pairing

- The source browser must be an active registered `chat_devices` device. It creates a 120-second QR with a random one-time join capability in the URL fragment; the QR does not contain a bearer session token.
- The unauthenticated phone generates a fresh X25519 device key pair, UUID and client nonce. It joins once. Both clients calculate the six-word safety code from the same transcript, including exact source and target device identities/public keys; the browser explicitly approves the matching transcript.
- After join/approval, the pairing receives a five-minute completion window. The new phone enters Seed v2 locally and verifies that the derived account public key matches the account profile.
- The server sends independent encrypted random challenges to the account public key and new device public key. The phone decrypts both locally and returns both proofs. Only SHA-256 challenge hashes and expiry metadata are stored; mnemonic, passphrase and account secret are never sent to the server.
- Device registration and Sanctum token creation are transactional. The device private-key backup stored in `chat_devices` is encrypted under the account secret; the new phone stores its device identity and derived account secret in OS-backed device-only secure storage.
- After pairing completes, the authorized browser automatically re-wraps available device-scoped chat and story keys to the new phone. Account-wrapped epochs remain decryptable using the Seed v2 secret entered locally.

### Verification and security boundaries

- Added tests cover volatile Redis persistence/replica rejection, relay lifecycle/acknowledgement, legacy SQL-column non-use and null-envelope checks, reverse pairing, safety transcript validation, and both account-key and device-key possession proofs.
- Tests have not yet been executed in this environment. No Actions run was started. PHP syntax/migration tests, PHP feature/unit tests, TypeScript and crypto checks, browser/mobile vector comparison, and physical device acceptance remain required.
- This candidate does not implement S5-B/D13 Ed25519 token-to-device request proofs. Do not describe D13 or full device-bound session enforcement as complete.
- No production Redis instance, `.env` secret, migration, route, database, or live session was changed. Do not deploy or merge before review and all acceptance gates pass.
