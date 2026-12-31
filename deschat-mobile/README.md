# DAODES DESChat Mobile

Standalone Expo application for primary DAODES accounts. It is intentionally separate from `employee-mobile/` and the customer ordering app.

## Implemented foundation

- Primary-account sign-in through the versioned `/api/messenger/v1` API.
- Bearer token stored in Expo SecureStore; server token revocation on logout.
- QR desktop-login approval with browser details and explicit confirmation.
- Native-compatible DAODES Seed v2 derivation (BIP-39 PBKDF2-HMAC-SHA512 + HKDF-SHA256).
- First-time Seed v2 migration with password re-authentication and client-side proof-of-possession.
- Device enrollment with a Seed v2 encrypted private-key backup; private keys never leave the device unencrypted.
- Recovery of an existing device identity from its server-side encrypted backup, including verification against its registered public key.
- Device identity stored in platform SecureStore.
- Conversation list, contact search/requests, personal chats, group creation, saved messages, chat folders, favorites and group topics with topic-scoped encrypted messages.
- Existing DESChat chat-key envelope decryption (TweetNaCl box) and message decryption/encryption (TweetNaCl secretbox).
- Message sending, replies, editing/deletion, history pagination, four-second refresh polling, read receipts, reactions and pinned messages.
- Encrypted polls with voting/results, scheduled encrypted messages, encrypted IPFS attachment upload/download, a native notification center and moderator report review.
- Encrypted story and channel-story publishing/viewing/reactions for active Seed v2 recipient devices.
- Encrypted meeting scheduling/responses and LiveKit voice/video rooms with the chat key as the shared E2EE media key; web and native clients use the same base64-string PBKDF2 key-provider path.
- Key rotation after device revocation and secure key sharing from the current device to another registered device.
- Legacy account-scoped chat-key envelopes are supported when the account Seed v2 secret is unlocked in memory.

## Security model

- The server receives only public keys, ciphertext, nonces, and proof responses.
- The 24-word mnemonic and recovery passphrase are derived locally and are never sent to the server.
- The account private key is memory-only and is cleared on logout.
- Device private keys are stored in iOS Keychain / Android Keystore through Expo SecureStore.
- A restored device must match the public key already registered on the server before it is accepted.
- Missing chat keys do not trigger automatic key regeneration or message deletion. The UI stops and explains the recovery path.
- New devices should restore the correct existing device identity when recovering old history. Creating a fresh device identity does not magically decrypt envelopes addressed to a different device.

## Run locally

```bash
npm install
npm run typecheck
npm run test:crypto
npm run start
```

For production API calls, the default endpoint is `https://daodes.space/api/messenger/v1`.

## Package

- Android: `space.daodes.chat`
- App scheme: `daodeschat`
- Expo SDK 57 / React Native 0.86.3, aligned with the existing DAODES mobile toolchain.

## API surface already exposed for native development

The versioned API maps the existing web messenger controllers for contacts, conversations, encrypted messages, attachments, polls, reactions, pinned messages, stories, scheduled messages, calls, meetings, moderation, channel settings, key rotation, device management and public-key discovery. The native UI for the remaining feature groups is still being built; API exposure does not mean those screens are complete.

## Remaining implementation before production release

1. Complete contact search/requests and chat creation UI.
2. Add attachment upload/download and IPFS previews.
3. Add reactions, replies, pins, polls, topics, folders and scheduled-message UI.
4. Add stories and channel stories.
5. Integrate push notifications and background delivery.
6. Integrate voice/video and group calls using the existing DAODES TURN/LiveKit services.
7. Add offline outbox, pagination, reconnect/resume, device management and accessibility.
8. Run Android/iOS device tests, backend feature tests, and a production-like E2EE recovery test before release.

The app must continue using the existing DESChat ciphertext, chat key epochs and key-envelope protocol. It must not create a parallel plaintext messaging system.


## Android build without Metro

- JavaScript bundling uses Re.Pack + Rspack. Metro is not used by development scripts, CI bundle checks, or Android Gradle builds.
- The Expo Config Plugin configures the native project; `react-native.config.js` registers Re.Pack's CLI commands.
- `debuggableVariants = []` is enforced so the debug APK contains its JavaScript bundle. A normal React Native debug variant otherwise omits the bundle and expects a development bundler.
- Installed APKs run from their embedded bundle and do not require a computer, Metro, or a Re.Pack development server.
- `npm run start` starts the Re.Pack development server, not Metro. It is only needed for live development, never for testing a built APK.

For an Android native project regeneration, run `npm run prebuild:android`. This app has a dynamic `app.config.js` for optional PostHog environment values, which the Re.Pack doctor intentionally refuses to evaluate; CI therefore validates the resolved Expo config and generated Gradle integration directly. Do not use `expo start`, `expo export`, `export:embed`, or Expo CLI release-run commands: Expo CLI 57 can invoke Metro eagerly on release paths.

The Android Gradle build is run directly from `android/` so Re.Pack's registered Community CLI bundle command is used:

```bash
cd android
./gradlew assembleDebug --no-daemon
```

CI runs type checks, crypto tests, Expo config/prebuild validation, Re.Pack native diagnostics, and an Android Rspack bundle smoke test. APK distribution remains a local A-PRO build; store distribution still requires production signing credentials.
