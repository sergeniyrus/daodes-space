# DESChat reliability and mobile foundation

## Incident: QR login followed by missing encrypted chat keys

### Confirmed implementation facts
- Web QR login is implemented by `App\\Http\\Controllers\\Auth\\QrLoginController`.
- The browser creates a one-time challenge and retains a browser secret; the mobile approver marks the challenge approved; the browser's `complete` endpoint consumes it, logs the user into the web guard, and regenerates the session.
- The QR completion path does not itself transfer chat encryption keys or register a chat device.
- Chat device identity is stored in browser localStorage (`messengerDeviceId_{userId}`); the device private key is loaded from IndexedDB (`daodes-device-key-storage`).
- `ChatController::myKey` first looks for the current device's envelope for the current key epoch, then falls back to the legacy account-scoped `chat_member_keys` record. If neither exists, it returns HTTP 404 with `Encrypted key for this device was not found`.
- The device-management flow can transfer chat-key envelopes only from a source device that still has the corresponding decryptable keys. It does not reconstruct missing ciphertext keys.
- Device revocation deletes that device's server-side chat-key envelopes and marks chat epochs as requiring rotation. This is destructive and must never be used as a recovery step.

### Confirmed recovery defect found during code audit
- `seed-setup.js` already stores a client-side Seed v2-encrypted copy of each device private key in `chat_devices.encrypted_private_key` and `nonce`.
- When the browser's IndexedDB copy is missing or corrupt but its prior device UUID is still in localStorage, the old flow skipped the server backup and silently generated a brand-new device UUID/keypair. Existing chat-key envelopes remained encrypted for the old public key, so the new device could not decrypt them.
- The fix on this branch adds a read-only, Seed v2 proof-gated endpoint for the encrypted backup and restores the original private key only after checking that its derived public key exactly matches the registered device public key. If verification fails, setup stops without silently replacing the device.
- A separate read-only recovery inventory reports only presence/count metadata for current-epoch envelopes and legacy recovery records. It never returns key ciphertext, private-key backup, or message content.

### Incident interpretation
The observed error means the authenticated browser reached the chat-key endpoint but the server could not find a usable envelope for that device/current epoch or legacy account fallback. It does not, by itself, prove that message ciphertext or every historical key copy has been deleted.

The user reports that all sessions were logged out and every re-login now shows the same error. No known live browser remains from which the current transfer flow can recover keys. Do not clear browser storage, revoke devices, rotate epochs, recreate chats, or overwrite encrypted key records while investigating.

### Workstreams
1. **Preservation and diagnostics**
   - Read-only inventory of chat membership, device registrations, key-envelope counts by chat/device/epoch, legacy member-key presence, current epochs, and rotation flags.
   - Never output plaintext keys, encrypted blobs, message content, tokens, cookies, seed phrases, or private-key material.
   - Add regression tests for missing current-device envelopes, legacy fallback, stale/missing epochs, revoked devices, and empty key sources.
2. **QR/session reliability**
   - Trace QR create -> approve -> status -> complete, session regeneration, remember-cookie behavior, rate limits, and browser polling.
   - Keep QR login separate from key enrollment. A successful login must not silently overwrite device identity, erase IndexedDB, revoke another device, or rotate chat keys.
   - Add idempotency, explicit terminal challenge states, and tests for repeated polling/approval/completion and expiry.
3. **Device/key recovery**
   - Provide an explicit, authenticated recovery workflow that distinguishes: local device key missing; server envelope missing; current epoch missing; account recovery material available; no cryptographic recovery source.
   - Never claim recovery is possible without an available private key, seed-derived account key, encrypted backup, or trusted source device.
   - Design a durable client-side encrypted backup/recovery mechanism with versioning and restore verification before writing any production data.
4. **Web messenger**
   - Preserve existing chat capabilities and routes while improving loading/error states, responsive layout, accessibility, offline/reconnect handling, realtime and call flows.
### Mobile API audit
- The existing `/api/mobile/v1` belongs to customer ordering, and `/api/employee/v1` belongs to the employee app. Neither is the primary-account DESChat API.
- Primary-account chat operations currently live behind web-session routes; `routes/api.php` has no dedicated primary-account messenger API.
- The primary `User` model did not use Sanctum's `HasApiTokens` trait, so a native app could not safely obtain a scoped bearer token for the main account.
- This branch adds the separate `/api/messenger/v1` authentication foundation with a `messenger:access` token ability, login, current-user, and token revocation endpoints. It does not modify customer or employee API contracts.

5. **Standalone DESChat mobile app**
   - Build a separate React Native/Expo app (not the employee app), reusing the existing API and protocol where supported.
   - Audit auth, contacts, conversations, encrypted messages/attachments, IPFS, Reverb, voice/video calls, group calls, stories, scheduled messages, polls, meetings, notifications, and device management before implementation.
   - Never create a parallel plaintext chat protocol.

### Standalone mobile app scaffold
- A new independent `deschat-mobile/` Expo application has been added; it does not reuse or rename `employee-mobile/`.
- The first screen supports primary-account sign-in, stores the bearer token in Expo SecureStore, restores the session, and revokes the token on logout.
- The app can scan the desktop QR login URL. It fetches the browser name and expiry first, then requires an explicit user confirmation before approving the login.
- The app currently establishes authentication only. Chat list, E2EE device enrollment, messages, IPFS, realtime, push, stories and calls remain upcoming work and must use the existing DESChat protocol.

## Safety and delivery rules
- Work on this feature branch; do not deploy or merge to `main` until tests and review pass.
- Keep existing route names and public API contracts unless a compatibility-preserving migration is explicitly tested.
- No production database mutations during diagnosis.
- Test output must be sanitized and saved as a small CI artifact or committed deterministic report; never commit production logs or user content.
- Preserve unrelated working-tree files and user data, including `public/images/not-img.jpeg`.
