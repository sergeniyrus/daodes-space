# DESChat — QR device pairing and desktop login v1 (DRAFT)

**Date:** 2026-12-31  
**Status:** DRAFT FOR JOINT REVIEW — not approved for implementation  
**Related:** S5-B Contract v1 / D13 in PR #246; coordination issue #53; UX package #253.  
**Scope:** protocol proposal, wire-flow and acceptance criteria only. No route, migration, middleware, runtime, token, account, key or production change.

## 1. Required user journey

The new-mobile enrollment direction is fixed by the product requirement:

1. An **already authorized device** (desktop/browser, PC or phone) opens “Add device” and displays a QR code.
2. A **fresh, unauthenticated DESChat mobile app** scans that QR code.
3. The new phone creates its own device identity and sends a pairing request.
4. Both devices display the same short safety code. The user compares the codes and explicitly approves the exact new device on the authorized device.
5. The new phone asks the user to enter Seed v2 locally; it derives the account keys on-device and verifies the account public-key fingerprint. No Seed-derived secret is transferred.
6. The server completes the approved device enrollment and issues a new session bound to the new device's signing key. The server sees public keys, non-secret pairing metadata and only the Seed-encrypted device-private-key backup ciphertext/nonce — never the Seed or derived account secret.
7. Both sides mark the challenge consumed. Reuse, expiry, substitution and concurrent completion fail closed.

The authorized-phone-to-browser QR login is a separate required flow (section 4.5), while browser/desktop-to-new-phone enrollment remains sections 4.1–4.4. The current legacy browser QR flow already demonstrates the intended direction, but its implementation is not acceptable as the new security contract: `QrLoginController::approve()` optionally accepts `encrypted_account_secret` and `account_secret_nonce`, stores ciphertext in the durable `web_qr_login_challenges` row, and `complete()` returns it to the browser. Preserve compatibility only as explicitly classified legacy behavior; replace it with a short-lived, pairing-scoped ciphertext relay bound to the browser's ephemeral public key and transcript. Do not store plaintext Seed/account secret, and do not persist the new encrypted key envelope in that legacy database table.

## 2. Security boundaries and key roles

- **Seed v2 mnemonic/passphrase:** never included in the QR, API request, server record, analytics or logs.
- **Seed v2 account secret:** the 32-byte X25519 secret is derived locally from the 24-word phrase and recovery passphrase and remains memory-only. New-mobile enrollment never transfers it: the new phone derives it locally. For authorized-phone-to-PC login only, the owner explicitly approves an automatic, one-time encrypted envelope of the minimum required chat-decryption key material to the PC's ephemeral public key. Plaintext is never sent to or stored by the server; the server may relay ciphertext only.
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

There is no Seed/account-key relay for new-mobile enrollment: Seed v2 recovery is local to the new phone. The separate authorized-phone-to-browser login may use a one-time volatile relay for an encrypted minimum-key envelope; it must not use durable database storage.

Transitions are monotonic. A terminal state cannot return to a live state. One challenge accepts at most one new device. A second join, substituted device key, repeated approval, replayed completion or concurrent duplicate completion is rejected.

### 4.1 Create — authorized device

The authorized device:

1. verifies its own active account/device state;
2. generates a 256-bit join capability using a cryptographically secure RNG;
3. asks the server to create a challenge, submitting the capability hash, device reference and protocol version over HTTPS;
4. signs the create request with its enrolled Ed25519 key when D13 is active; any legacy/bootstrap path must use an explicitly approved, narrowly scoped authenticated bootstrap mechanism and must not trust X-DAODES-DEVICE-ID or send Seed v2 material to the server;
5. displays the QR and a visible expiry countdown.

The server binds the challenge to the authenticated account, authorized device, signing-key version, challenge purpose, account public-key fingerprint from `user_profiles.public_key` (with `seed_version = 2`) and expiry. Current `AuthController::seedChallenge()` and `DeviceController::challenge()` confirm this is the canonical Seed v2 public-key comparison. Client-supplied account IDs or token IDs are never authoritative.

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

### 4.4 Local Seed v2 recovery and proof on the new phone — no transfer

Seed v2 is **not** transferred from the authorized device and is never included in the QR payload, pairing transcript, API request, server database, logs, analytics, crash reports or telemetry.

After the authorized device has approved the exact new-device pairing, the new phone:

1. asks the user to enter the 24-word Seed v2 mnemonic and recovery passphrase locally on that phone;
2. validates the mnemonic checksum and passphrase policy locally;
3. runs the existing Seed v2 derivation locally: BIP-39 PBKDF2-HMAC-SHA512 followed by the domain-separated HKDF-SHA256 derivation for `account-box-x25519:v1`;
4. keeps the derived 32-byte account secret in volatile memory only; it must not be written to AsyncStorage, SQLite, files, backups, logs or crash reports;
5. compares the locally derived account public key/fingerprint with the account key bound to the approved pairing. The current source of truth is `user_profiles.public_key` with `seed_version = 2`; `AuthController::seedChallenge()` and `DeviceController::challenge()` already require an exact match. A mismatch aborts pairing;
6. requests a one-time Seed proof challenge through a **pairing-scoped bootstrap operation** available only after the QR challenge is APPROVED. The server creates a fresh random 32-byte challenge, encrypts it to the submitted account public key using the existing NaCl box proof pattern, and returns ciphertext, nonce and server public key. The server stores only the challenge hash, account public key, pairing ID, expiry and unconsumed state — never the plaintext challenge;
7. decrypts the challenge locally using the Seed-derived account secret and returns only the random challenge response, challenge ID and public account key. The mnemonic, passphrase and 32-byte account secret are never transmitted;
8. confirms the proof and proceeds to final device enrollment only after the server verifies the response hash against the one-time challenge record, checks the account public key against the stored profile and confirms the still-active approved QR pairing. Challenge consumption must be atomic with device enrollment and token issuance.

The authorized device does not need to possess, export or re-enter the Seed. Its role is to approve the exact new device and display the account public-key fingerprint. The new phone's Seed entry is independent local recovery, not a network transfer.

**Existing source evidence:** Android imports `deriveAccountSecret()` from `deschat-mobile/src/seed.ts`; this derives the same 32-byte HKDF account secret as `resources/js/crypto/seed-v2.js`, and clears the intermediate BIP-39 seed buffer. `deschat-mobile/src/crypto.ts` implements `openSeedChallenge()` and `encryptDeviceBackup()` using NaCl. `App.tsx` Seed login/device-enrollment paths derive the account secret locally, decrypt the random proof challenge, and keep the account secret in app memory, clearing it on logout. `src/storage.ts` persists the device private key and access token in SecureStore, not the account secret. On web, `resources/js/chat/qr-login.js` creates a browser ephemeral NaCl box keypair and separate browser device keypair, then decrypts `encrypted_account_secret` with that ephemeral private key and the account public key; it proves Seed possession, encrypts the browser device private key under the account secret, stores the device private key through the existing non-extractable WebCrypto AES-GCM wrapping mechanism, and clears the account secret buffer. This is the existing automatic phone-to-browser key-transfer primitive; its current durable ciphertext storage in `web_qr_login_challenges` must be replaced with a short-lived one-time relay. Android `App.tsx::handleApproveQr()` already performs automatic chat-key transfer after browser device registration; Android `handleShareKeysToDevice()` already transfers stories/channel stories manually and its logic should be reused in the QR flow.

Laravel source confirms `user_profiles.public_key` with `seed_version = 2` is the canonical account-key record. `DeviceController::challenge()` checks the submitted public key against that field, encrypts a random challenge to the public key and caches the challenge/public key for five minutes. `DeviceController::enroll()` consumes the one-time proof and stores the device public key plus `encrypted_private_key` and nonce. `AuthController::seedChallenge()` uses the same local-only proof pattern for passwordless login. The new pairing flow should reuse these cryptographic proof semantics, but it must not call the current authenticated device routes from an unauthenticated client or issue a general token early. Improve the new pairing-specific implementation by storing only the challenge hash (not the plaintext challenge), binding it to the QR challenge, and consuming both challenge states atomically with device enrollment and token issuance. A narrowly scoped pairing bootstrap operation is required.

The existing `deschat-mobile/tests/seed-v2.test.ts` contains a test named `QR Seed v2 transfer is decryptable only by the browser ephemeral key`; preserve it as a regression for the authorized-phone-to-browser encrypted key handoff. It is not evidence for new-mobile enrollment. Add separate tests proving that Seed/passphrase/account secret are absent from the new-phone QR flow, and that browser-login ciphertext is one-time, transcript-bound and never persisted durably.

The web source `resources/js/crypto/seed-v2.js` documents the derived account secret as memory-only and must not be persisted. The caller `resources/js/chat/qr-login.js` currently makes a deliberate exception for authorized-phone-to-browser login: it receives the account secret as NaCl box ciphertext addressed to the browser's ephemeral X25519 key, decrypts it locally, uses it for the Seed proof and browser device-key backup, then calls `fill(0)`. This is encrypted key transfer, not plaintext transmission; the current server persistence of that ciphertext in `web_qr_login_challenges` is the part to replace. JavaScript zeroization is best-effort because runtime copies and garbage collection cannot be fully controlled; minimize secret lifetime and never create unnecessary copies.

### 4.5 Authorized phone → unauthenticated desktop/browser login with automatic key transfer

This is a distinct, required direction of QR login. It is **not** the new-mobile-device enrollment flow in 4.1–4.4.

1. An unauthenticated desktop/browser opens the DAODES login page and selects “Sign in with QR”.
2. The browser creates a fresh, short-lived ephemeral encryption key pair and a separate device-signing key pair (or an explicitly approved browser device identity). It sends only public keys and non-secret challenge metadata to the pairing bootstrap and displays a QR containing the one-time pairing capability, challenge ID, origin, protocol version and browser public-key fingerprint.
3. An already authorized phone scans the QR, validates HTTPS origin and expiry, displays the requesting browser/device details and account identity, and asks the user to approve this exact login.
4. After explicit approval, the PC creates a new browser device keypair. The phone automatically transfers the **minimum required key material**:
   - It sends the Seed v2-derived 32-byte account X25519 secret only as a one-time NaCl box/authenticated ciphertext to the browser's ephemeral public key. The browser decrypts it locally, uses it to complete the existing Seed proof and encrypt its own device-private-key backup, then clears the plaintext account secret from memory after setup. This preserves compatibility with legacy account-scoped chat-key epochs and the current device-backup format. The Seed phrase and recovery passphrase are never included.
   - It then automatically shares every available chat-key epoch to the new browser device. Existing server support already exists in `ChatDeviceController::shareKeys()` (`POST /messenger/devices/{device}/chat-keys`); existing web client logic in `resources/js/chat/device-management.js` fetches each source chat key, decrypts it using the source device private key (or Seed account secret for legacy `key_scope=account` envelopes), re-encrypts it to the target device public key and uploads the ciphertext. The QR flow must invoke an equivalent native-phone routine automatically after the new browser device is registered, not show the current manual “Передать ключи” action.
   - The Android `App.tsx` already implements automatic chat-key transfer in `handleApproveQr()`: it waits for the browser device to register, enumerates `getShareableChats()`, decrypts every returned epoch using the source device private key or Seed account secret for legacy account-scoped epochs, re-encrypts each key to the browser public key and calls `shareDeviceChatKeys()`. Preserve and harden this working path rather than reimplementing it. The separate `handleShareKeysToDevice()` already contains the corresponding story and channel-story key transfer logic; integrate that same logic into QR approval so the PC receives those keys automatically too. Preserve every epoch, retry partial failures safely and never report full success while any chat/story transfer remains incomplete.
5. The account-secret envelope is delivered to the browser through a short-lived, pairing-scoped relay. The relay sees ciphertext and routing metadata only. It must not persist the envelope in `web_qr_login_challenges`, logs, analytics or durable storage; expire it promptly and delete it on successful one-time retrieval or cancellation. The per-chat/story envelopes are separate ciphertexts persisted only in their intended encrypted key tables, bound to the registered target device.
6. The browser decrypts the account-secret envelope locally, uses the account secret only in protected memory for the active session/setup, verifies the account public-key fingerprint and completes the device-bound session proof. It must not write the raw account secret to localStorage, IndexedDB, cookies, service-worker caches, URLs or telemetry. Its device private key may be persisted only as ciphertext protected by the existing non-extractable device-local WebCrypto AES-GCM wrapping key; the server-side backup remains Seed-encrypted ciphertext.
7. The authorized phone must keep the Seed v2-derived 32-byte account secret in OS-backed, device-only secure storage after successful local Seed verification during initial device enrollment or explicit recovery/unlock. On session restoration it loads the value, validates its length and verifies that its derived account public key exactly matches the authenticated profile before use. The mnemonic and recovery passphrase are never persisted. The normal QR approval flow must work after a cold app/process restart without asking for Seed or passphrase: the user scans, reviews the exact browser and taps **Confirm**; the phone automatically encrypts and transfers the minimum approved key package. If a legacy installation has no valid cache, only a clearly identified one-time local migration/unlock may populate it; it must not recur after successful caching. The phone clears the cache on logout, account switch, device revocation or local reset. Never ask for Seed on the PC. No manual key export/import is permitted.
8. Only after both phone approval and successful browser key-possession/session proof does the server atomically consume the QR challenge and issue a session bound to the browser's device-signing key. A QR scan or approval alone never creates a full session.

**Automatic means no manual Seed entry on the PC, no routine Seed/passphrase re-entry on an already provisioned authorized phone, and no manual file export.** After the first successful local Seed v2 verification, the phone retains only the derived account secret in OS-backed device-only secure storage; after app/process restart it restores and verifies that secret against the account public-key fingerprint. The user then only scans, reviews the exact browser and confirms. A one-time local cache migration is permitted solely for legacy installations that predate this secure cache. The authorized phone packages and encrypts the necessary keys automatically; the browser receives and decrypts them locally. Clear approval and cancellation remain mandatory.

**Server storage invariant:** the server never receives the Seed, recovery passphrase or plaintext account secret. For browser login it may transiently relay only the encrypted key envelope, public keys and minimal pairing state. Prefer volatile TTL relay; never persist the envelope in the legacy QR database table. The envelope is bound to one browser ephemeral key and one pairing transcript.

**Key-scope gate:** source confirms modern chats use per-device key envelopes (`key_scope=device`) and `ChatController::myKey()` falls back to account-scoped envelopes only for legacy epochs/chats. Android `handleApproveQr()` already rewraps all available chat-key epochs to the new PC device key; the 32-byte account secret is needed on the phone for legacy account-scoped epochs and is currently encrypted to the browser for the existing Seed-encrypted browser device-private-key backup format. Keep this transfer ciphertext-only and ephemeral at the server. Integrate the existing story/channel-story rewrapping logic from `handleShareKeysToDevice()` into QR approval. The approval UI must explicitly disclose account-level authority when the secret is included. Never silently broaden the transferred key scope.

### 4.6 Enroll and issue the new session

Only after explicit QR approval and successful local Seed v2 proof:

1. the new phone generates its own long-lived device keys locally and encrypts the device private key under the existing Seed v2-derived account secret using the already established device-backup format;
2. it submits the new device public key, encrypted private-key backup ciphertext, nonce, account public key, one-time Seed challenge ID/response and new Ed25519 public key through the pairing completion protocol; no Seed phrase, passphrase or derived account secret is included;
3. the server atomically verifies the QR pairing is APPROVED and unexpired, the Seed challenge is valid and unconsumed, the submitted account public key equals `user_profiles.public_key`, the device key lengths are valid, and the new Ed25519 signing-key proof over the frozen completion transcript is valid;
4. in the same transaction, the server consumes both challenges, creates the `chat_devices` record with `public_key`, `encrypted_private_key` and `nonce`, creates the separate approved Ed25519 signing-key record/binding, creates a new `messenger:access` token, and binds that token to the new device's Ed25519 signing-key version;
5. the token is returned only to the new phone over the authenticated pairing completion channel;
6. the new phone stores only the session token and approved protected device-key material locally, completes normal session setup, and opens the chat list.

The encrypted device private-key backup is **not** the Seed and is not an account-secret envelope. It is ciphertext created locally under the existing Seed v2-derived key; the server stores ciphertext and nonce only. The new pairing protocol must not write `encrypted_account_secret` or `account_secret_nonce` to `web_qr_login_challenges`.

A pairing bootstrap credential, if needed by implementation, must be narrowly scoped to this one challenge and these exact seed-proof/completion operations. It must not be a general Messenger bearer token. No full session is issued at QR scan, JOINED or APPROVED state.

The final endpoint/DTO design is intentionally not frozen here. It must be added as a versioned route family only after joint approval and source audit; do not overload the legacy `/auth/qr/mobile` or `/auth/qr/{challenge}/approve` semantics.

## 5. Proposed API operations (names are placeholders)

The following names describe operations, not existing routes:

| Operation | Caller | Purpose |
|---|---|---|
| POST device-pairing/challenges | authorized device | Create challenge and obtain QR payload |
| GET device-pairing/challenges/{id} | authorized device | Poll pending new-device metadata/state |
| POST device-pairing/challenges/{id}/join | new phone, unauthenticated | Claim challenge with new device public keys |
| POST device-pairing/challenges/{id}/approve | authorized device | Approve exact new device and safety-code transcript |
| POST device-pairing/challenges/{id}/seed-challenge | new phone, approved pairing only | Issue a one-time encrypted Seed proof challenge bound to this pairing |
| POST device-pairing/challenges/{id}/complete | new phone | Verify Seed proof, enroll device and atomically issue bound session |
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
- Only one new device may join a challenge; only one approval and one completion can succeed.
- Pairing completion, device enrollment, token issuance and token-device binding must be one transaction or an equivalent recoverable protocol with no usable unbound token window.
- A revoked/expired/cancelled challenge, revoked source device, revoked signing key or revoked token cannot complete pairing.
- Store only hashes of join capabilities, Seed proof challenges and replay nonces where possible; never store the raw QR capability or plaintext Seed proof challenge after challenge creation.
- For new-phone enrollment, do not relay Seed/account keys: Seed v2 is entered and derived locally on the new phone. For authorized-phone-to-browser login, allow only a short-lived encrypted envelope containing the minimum required web-session keys, bound to one ephemeral browser key; the relay sees ciphertext only and must not persist it durably. In both flows the server never stores plaintext Seed, recovery passphrase or account secret. It may store the separate Seed-encrypted device-private-key backup ciphertext/nonce for mobile enrollment, public keys/fingerprints, hashes of join/proof challenges, and minimal sanitized device/session metadata.
- Enforce account/device ownership using server-side authenticated state, never client-supplied account identifiers.
- Use constant-shape errors for unknown, expired, consumed and invalid challenge cases where revealing state would enable enumeration.
- Rate-limit create/join/approve/seed-challenge/complete and cap outstanding challenges per device/account.
- Audit only minimal event metadata: protocol version, state transition, timestamps, pseudonymous internal references and sanitized result codes. Never log QR payloads, capabilities, signatures with bearer headers, Seed material, private keys or message content.
- Device revoke and session logout retain their distinct existing meanings. Revoking the source device cancels its pending challenges; revoking the new device invalidates its token binding and associated device credentials according to the separately approved device-revocation contract.

## 8. Required negative and concurrency tests

1. Correct authorized-device → fresh-mobile direction succeeds in a closed test environment.
2. Legacy mobile-generated QR/browser-scanned login is not mistaken for new-device pairing.
3. Wrong origin, HTTP URL, unknown host, malformed version, oversized payload and expired QR are rejected locally.
4. Copied QR without explicit approval cannot obtain a session.
5. Two new devices race for one challenge: at most one joins; no device substitution after join.
6. Wrong join capability, wrong challenge, wrong account, wrong source device or substituted new-device public key is rejected.
7. Safety-code mismatch blocks approval and completion.
8. User rejection, cancellation, timeout, app background/lock and derivation errors clear temporary secret buffers on a best-effort basis; retry requires a fresh challenge and fresh device keypairs.
9. Substitution of approved device public keys, transcript fields or completion proof is rejected.
10. Server inspection confirms no Seed phrase, recovery passphrase, plaintext account secret or plaintext private key is present in server records, logs, analytics or telemetry.
11. New phone derives the account public key locally from Seed v2 and the recovery passphrase; matching fingerprint succeeds and mismatch fails closed.
12. Seed mnemonic and recovery passphrase never appear in request bodies, URL/query strings, QR payloads, local persistent storage, logs, analytics, crash reports or server-side records. The derived account secret may be persisted only in OS-backed device-only secure storage on the already authorized source phone; it must never be stored in ordinary app storage or on the browser.
13. For browser QR login, the account-secret envelope is ciphertext addressed to the exact browser ephemeral public key; the server cannot decrypt it and another browser cannot use it.
14. Browser QR login automatically receives the approved minimum key package without manual Seed entry on the PC, manual Seed re-entry on a provisioned phone, or file export; browser decryption succeeds only with the ephemeral private key for that exact pairing.
15. A provisioned source phone cold-starts/restarts the app, restores the protected account-secret cache, validates its length and account public-key fingerprint, and completes QR approval with one explicit confirmation and no Seed/passphrase prompt.
16. A legacy installation with no cache can populate it only through one explicit local migration/unlock; subsequent QR approvals must not request Seed again.
17. Corrupt, malformed, wrong-length or account-mismatched cached secrets are rejected, cleared and never used to approve or encrypt a browser login.
18. The phone cache is cleared on logout, account switch, local device reset and detection that the source device has been revoked or its local device identity no longer matches.
19. Browser account secret is held in memory only and cleared after setup/session use; it is never persisted in localStorage, IndexedDB, cookies, service-worker caches, URLs or telemetry.
20. Browser device private key is persisted only as ciphertext protected by the existing non-extractable device-local WebCrypto AES-GCM wrapping key.
21. Browser relay ciphertext is one-time, short-lived, pairing-scoped and absent from durable QR rows, logs, analytics and telemetry.
22. Duplicate and concurrent approve/complete requests produce one stable result and no second token/device.
23. Lost response after commit can be retried safely without creating another binding or reusing a consumed challenge.
24. Source-device revocation, signing-key revocation, token revocation and challenge expiry each prevent completion.
25. New token is bound to the new device's Ed25519 key; bearer-only request to a PROTECT route is denied.
26. Signed request with altered token, method, path, query, body digest, timestamp or nonce is denied.
27. Replayed signed request, including concurrent replay, is denied.
28. Legacy and bootstrap routes preserve their individually approved behavior; logout and recovery cannot be deadlocked.
29. Android and Go pass the same canonical-byte, signature and negative golden vectors.
30. Actual target Android devices pass key generation, protected storage, process restart, cancellation and memory-lifetime checks.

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
- Confirm the new-phone-only Seed v2 recovery UX and exact fingerprint comparison/confirmation semantics. Current source confirms `user_profiles.public_key` with `seed_version = 2` is the canonical account-key record; preserve that source of truth.
- Confirm the pairing-scoped Seed proof bootstrap and atomic QR+Seed+device+token completion contract. The source device's QR approval and the new phone's Seed proof are separate required gates; Seed itself is never a server credential.
- Confirm the protected storage policy and encryption format for the new device's own keys; only the Seed-encrypted device-private-key backup ciphertext and nonce may be persisted server-side, never the Seed-derived account secret.
- Confirm Seed proof challenge TTL, hash storage and atomic consumption semantics; the existing five-minute Cache implementation is a source reference, not an approved pairing contract.
- Confirm the exact bootstrap route classification and how a new token is atomically bound at completion.
- Confirm the Android secure-storage implementation for Ed25519 on the actual Huawei target.
- Confirm whether a browser is an eligible authorized source device only when it has a locally protected signing key; it does not need to hold or unlock the Seed v2 account secret.
- Confirm exact rate limits, challenge caps, audit retention and cleanup policy.

---

**Selected owner model (31.12.2026):** Two distinct directions are required. (A) New mobile device: the authorized PC/browser displays QR, the new phone scans and is explicitly approved, and Seed v2 (24-word mnemonic + recovery passphrase) restores the account keys locally on that phone; no Seed/account-secret relay is used for mobile enrollment. (B) New PC/browser: the PC displays QR, the authorized phone scans and explicitly approves it, then automatically transfers the encrypted account-key envelope and rewraps every chat-key epoch plus story/channel-story keys to the new browser device key. The server sees no plaintext Seed, passphrase or account secret; only short-lived QR ciphertext relay and durable per-device encrypted chat/story envelopes are permitted. Source evidence includes Android/web Seed v2 derivation, web QR ephemeral NaCl handoff, device-management key rewrapping, `ChatController::myKey()` device/account scopes, and `ChatDeviceController::shareKeys()`.

**Additional owner decision (31.12.2026):** The authorized-phone-to-PC/browser flow must transfer the required chat-decryption keys automatically after explicit approval. The PC must not ask the user to re-enter Seed v2 or manually export/import files. An already provisioned phone must not ask for Seed/passphrase during normal QR approval, including after a cold app/process restart: it restores the derived 32-byte account secret from OS-backed device-only secure storage, verifies the derived public-key fingerprint against the authenticated account, and the user only confirms the exact browser. The mnemonic and recovery passphrase are never persisted. A one-time local cache migration is allowed only for legacy installations that have no cached secret; it is not the normal login flow. The phone encrypts the minimum required key package to the PC's one-time ephemeral public key; the server may relay only transient ciphertext and must never see plaintext Seed, passphrase or account secret. The browser decrypts locally and holds the account secret only in memory for the active session; its device private key remains protected by the existing non-extractable WebCrypto AES-GCM wrapping key. The exact minimum key scope is a mandatory source-audit gate before implementation. This desktop-login decision is separate from new-mobile-device enrollment, where Seed v2 is entered locally on the new phone.

## 11. Implementation checkpoint — 31.12.2026

An isolated Android client candidate now closes additional parts of the existing authorized-phone → unauthenticated-PC/browser flow:

- Branch: `fix/deschat-messenger-first-ux-20261231`
- Latest branch head: `94ee68447baf4bf0c7f0a7ea83e073a454ab1ef4`
- Draft implementation PR: [#254](https://github.com/sergeniyrus/daodes-space/pull/254)
- Changed source for this candidate: `deschat-mobile/App.tsx` and `deschat-mobile/src/storage.ts`.

The QR approval handler prepares the complete available key package before uploads: all available chat-key epochs, personal story keys and channel-story keys. It decrypts on the authorized phone, re-encrypts each key for the registered browser device public key, and uses the existing per-device chat/story sharing operations. Temporary plaintext key buffers are cleared. If an upload fails after earlier uploads succeeded, the UI reports the partial counts and retains the retry path; full success is reported only after every prepared item is uploaded.

**New one-tap approval behavior:** after a successful local Seed v2 verification during initial device setup, Seed login, or explicit local unlock, the Android client stores only the derived 32-byte account secret in OS-backed, device-only SecureStore. It never stores the mnemonic or recovery passphrase. On session restoration, the client validates the cached secret length and verifies its derived account public-key fingerprint against the authenticated profile before restoring it. QR approval then needs only scan + explicit confirmation, including after a cold process restart. Logout, account switching and detection of a revoked/mismatched local device identity clear the cache. A legacy installation that predates this cache may need one explicit local unlock to populate it; subsequent QR approvals must not ask again. A corrupt or mismatched cache is deleted and cannot authorize the transfer.

This is an author implementation candidate, **not yet typechecked or physically accepted after the latest commit**. Previous branch typecheck and crypto-test PASS predate these secure-cache changes. No APK build, physical device test, production route, middleware, migration or token change has been performed for this checkpoint.

**Legacy relay limitation remains:** the current phone-to-browser flow still uses `QrLoginController::approve()` and stores the encrypted account-secret envelope in the legacy `web_qr_login_challenges` row. The server does not receive plaintext Seed, passphrase or account secret, but this ciphertext is durably stored rather than using the proposed short-lived volatile pairing relay. This backend change remains outside PR #254 and must be reviewed separately before claiming the new pairing protocol complete.

The reverse direction — authorized PC/browser displays QR and a fresh phone scans, is approved and restores Seed v2 locally — remains a separate DRAFT protocol and is not implemented by PR #254. S5-B/D13 and the complete bidirectional pairing contract remain unapproved.

**Current disposition:** partial client implementation candidate only. Do not claim QR device pairing, the new-mobile enrollment flow, the transient relay, or S5-B/D13 complete until joint approval, cross-client tests and physical acceptance gates pass.

## Implementation checkpoint — 2026-12-31 (isolated candidate)

Implementation candidate: `feat/deschat-s5-qr-volatile-relay-pairing-20261231` (stacked on the DESChat Android UX branch; not merged or deployed).

### Authorized phone → browser: volatile relay

- `QrLoginController::approve()` no longer writes `encrypted_account_secret` or `account_secret_nonce` to MariaDB.
- `QrVolatileRelay` uses a dedicated `qr_relay` Redis connection, refuses the connection unless `CONFIG GET save` is empty and `CONFIG GET appendonly` is `no`, and stores one JSON envelope with `SET NX EX 300`.
- Browser retries read the same ciphertext during the short TTL. After local decrypt and successful device enrollment, the browser acknowledges the transfer and the relay key is deleted.
- The legacy ciphertext/nonce columns remain for compatibility, but the new controller never writes them. This change does not purge legacy rows or drop columns; any later cleanup requires a separately reviewed and explicitly approved migration.
- If the dedicated non-persistent Redis instance is unavailable or persistence is enabled, approval fails closed with HTTP 503. No fallback to MariaDB, file cache or the default Redis cache is allowed.
- Deployment operations and required Redis settings are in `docs/deschat/QR-VOLATILE-RELAY-OPERATIONS.md`.

### Authorized browser → new phone: pairing candidate

- The authenticated browser must be an active registered `chat_devices` identity; it creates a 120-second QR containing only an opaque challenge ID, one-time join capability and expiry in the URL fragment.
- The unauthenticated phone generates its own X25519 device key pair and random device UUID, joins once, and displays a six-word safety code derived locally from the complete pairing transcript, including the exact authorized browser UUID/public key and the new phone UUID/public key. The phone also displays the authorized browser identity. The browser independently calculates the same code and shows the new device identity before approval. The QR is valid for 120 seconds to join; after join and approval the server grants a five-minute completion window.
- The new phone enters Seed v2 locally. The server encrypts independent random proof challenges to both the account public key and the new device public key, and stores only their SHA-256 hashes for 120 seconds. The phone decrypts each challenge locally and returns both proofs; no mnemonic, passphrase or account secret is sent.
- Device enrollment and Sanctum token issuance occur in one database transaction. Only the account-secret-encrypted device-private-key backup is stored in `chat_devices`; the new phone stores its private key and derived account secret in device-only secure storage.
- After enrollment, the authorized browser automatically re-wraps available device-scoped chat and story keys to the new phone's public key. Account-wrapped epochs remain decryptable on the new phone using the Seed v2 secret entered locally; the browser does not request Seed or passphrase for this transfer.
- The QR capability is single-purpose and is not a Messenger bearer token. Join, approval, proof and completion are state-checked and expiry-bound.

### Remaining security gates

- This candidate does **not** implement S5-B/D13 Ed25519 token-to-device request proofs. The new device pairing uses the existing X25519 Seed v2 proof and the transcript safety code; it must not be described as full D13 device-bound session enforcement.
- The dedicated Redis instance has not been installed or verified on production. The application intentionally fails closed until the operator provisions a separate RAM-only Redis instance with RDB/AOF disabled.
- Automated tests are authored but not yet executed in this environment. TypeScript/PHP checks, cross-client safety-code vector verification, two-Android physical testing and production rollout remain separate gates.
- No production routes, database, Redis service, environment secrets or active user sessions were changed by this branch.