# DAODES DESChat Mobile

Standalone Expo application for the primary DAODES account. This is separate from `employee-mobile` and the customer ordering app.

## Current foundation
- Primary account login through `/api/messenger/v1/auth/login`.
- Bearer token stored only in Expo SecureStore.
- Session restore through `/api/messenger/v1/me`.
- Remote token revocation through `/api/messenger/v1/auth/logout`.
- QR scanning and approval for desktop login through `/api/messenger/v1/auth/qr/{challenge}/approve`.
- TweetNaCl is included as the cryptographic foundation; chat-key enrollment and E2EE messaging are not enabled in this scaffold yet.

## Run
```bash
npm install
npm run start
```

For a local API, set `EXPO_PUBLIC_API_URL` to the versioned API base URL before starting Expo.

## Package
- Android: `space.daodes.chat`
- App scheme: `daodeschat`
- Expo SDK / React Native versions align with the existing DAODES employee application.

## Next implementation stages
1. Seed v2 challenge verification and device enrollment/recovery using the same protocol as the web messenger.
2. Versioned native API for conversations, messages, contacts, reactions, attachments and chat-key envelopes.
3. Encrypted local message cache and secure key lifecycle.
4. IPFS attachment transfer, Reverb realtime events and push notifications.
5. Voice/video and group calls through the existing LiveKit infrastructure.
6. Stories, polls, scheduled messages, meetings, pinned messages, folders and moderation.
7. Offline queue, reconnect/resume, accessibility, localization and automated device tests.

The app must use the existing DESChat ciphertext and key protocol. It must not create a parallel plaintext messaging system.
