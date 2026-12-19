# DESChat reliability and mobile foundation

## Incident: QR login followed by missing encrypted chat keys

### Confirmed implementation facts
- Web QR login is implemented by `App\\Http\\Controllers\\Auth\\QrLoginController`. QR approval authenticates the browser session; it does not itself transfer chat encryption keys or register a chat device.
- Browser device identity is stored in localStorage (`messengerDeviceId_{userId}`); the device private key is stored in IndexedDB (`daodes-device-key-storage`).
- `ChatController::myKey` first looks for the current device's envelope for the current key epoch, then falls back to the legacy account-scoped `chat_member_keys` record. If neither exists, it returns HTTP 404 with `Encrypted key for this device was not found`.
- Device key transfer requires a source device that still has the corresponding decryptable keys. It cannot reconstruct missing ciphertext keys.
- Device revocation deletes that device's chat-key envelopes and marks chat epochs as requiring rotation. It is not a recovery action.

### Recovery defects and fixes on this branch
- The browser stores a Seed v2-encrypted copy of each device private key in `chat_devices.encrypted_private_key` and `nonce`.
- Previously, if IndexedDB or localStorage was cleared, setup could create a new device UUID/keypair instead of restoring the registered device. Existing chat-key envelopes remained encrypted for the old public key.
- Browser setup now lists active registered devices when the local device UUID is missing or stale. The user must explicitly select the old device or explicitly choose a new identity. It restores the encrypted backup only after Seed v2 proof and verifies that the restored private key derives the exact registered public key.
- The previous device's local key is no longer deleted merely because a new device identity was created.
- A separate read-only recovery inventory reports only presence/count metadata for key envelopes and legacy recovery records. It never returns key ciphertext, private-key backup, or message content.
- The native app uses the same Seed v2 derivation and encrypted backup format. It can recover an existing device identity and therefore decrypt envelopes already addressed to that device.

### Incident interpretation
The observed error means the authenticated client reached the chat-key endpoint but the server could not find a usable envelope for that device/current epoch or legacy account fallback. It does not, by itself, prove that message ciphertext or every historical key copy has been deleted.

Do not clear browser storage, revoke devices, rotate epochs, recreate chats, or overwrite encrypted key records as a recovery attempt. First restore the correct registered device identity or use the existing trusted-device transfer flow.

## Versioned primary-account API

- The customer ordering API (`/api/mobile/v1`) and employee API (`/api/employee/v1`) remain separate.
- Primary-account DESChat now has a dedicated `/api/messenger/v1` API protected by Sanctum bearer tokens with the `messenger:access` ability.
- Authentication includes login, current user, logout/token revocation, and QR challenge details/approval.
- Seed v2 device endpoints support first-time migration, proof-of-possession, device enrollment, encrypted backup recovery, device inventory, and Seed v2-protected revocation.
- Existing messenger controllers are exposed through versioned routes for conversations, encrypted messages, contacts, attachments, polls, reactions, pinned messages, stories, scheduled messages, calls, meetings, moderation, channel settings, key rotation, notifications, and device-key sharing.
- API routes preserve the existing ciphertext/IPFS message format. JSON responses were added where native clients cannot consume browser redirects.

## Standalone mobile app

A separate `deschat-mobile/` Expo app has been created. It does not reuse or rename `employee-mobile/`.

### Implemented
- Primary-account login and SecureStore token persistence/session restore.
- Desktop QR scanning with browser details and explicit confirmation before approval.
- Seed v2-compatible BIP-39/PBKDF2/HKDF derivation and first-time migration with password re-authentication.
- Native device enrollment, encrypted private-key backup, existing-device recovery, and public-key verification.
- Secure device inventory, Seed v2-protected device revocation, and key sharing from the current device to another registered device.
- Conversation list, contact search/requests, personal chat and group creation.
- Existing DESChat chat-key envelope decryption (TweetNaCl box) and message encryption/decryption (TweetNaCl secretbox).
- Message sending, refresh polling, read receipts, history pagination, reactions, polls/voting, encrypted IPFS attachment upload/download, and key rotation after device revocation.
- Legacy account-scoped key envelopes can be unlocked locally with Seed v2 when needed.

### Security model
- Mnemonic and recovery passphrase never leave the client.
- The account private key is held in memory only and cleared on logout.
- Device private keys are stored in iOS Keychain / Android Keystore through Expo SecureStore.
- Server receives public keys, ciphertext, nonces and proof responses only.
- Missing keys never trigger automatic regeneration or deletion. The client stops and explains the recovery path.
- New devices must either recover the intended existing device identity or receive explicit key envelopes from a trusted source device.

### Remaining before production release
1. Add complete native UX for pinned messages, replies, topics, folders, scheduled messages, channel administration and moderation.
2. Finish stories and channel stories.
3. Integrate push notifications and background delivery with the existing notification infrastructure.
4. Integrate personal voice/video and group calls using existing TURN/LiveKit services.
5. Add robust offline outbox, background reconnect/realtime, attachment previews, view-once semantics and accessibility.
6. Build signed Android/iOS artifacts and test on real devices, including QR login, fresh install, local-storage loss, device restore, key rotation, multi-device sharing, IPFS attachments and cross-client message compatibility.

## Safety and delivery rules
- Work on this feature branch; do not deploy or merge to `main` until tests and review pass.
- Keep existing route names and public API contracts unless a compatibility-preserving migration is explicitly tested.
- No production database mutations during diagnosis.
- Test output must be sanitized and saved as a small CI artifact; never commit production logs or user content.
- Preserve unrelated working-tree files and user data, including `public/images/not-img.jpeg`.
