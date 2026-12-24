# DAODES DESChat — Product and Engineering Roadmap

> Status: proposed implementation baseline  
> Scope: Laravel web messenger + DESChat Android  
> Branch baseline: `fix/deschat-1.0.16-transcription-throttle`  
> Last reviewed: 2026-12-25

## Product principles

1. Preserve end-to-end encryption and the existing Seed v2/device-key model. Do not copy Telegram's cloud-chat security trade-offs.
2. Keep one conversation/message foundation for personal chats, groups and channels. Communities organize existing channels; they do not create a second messaging stack.
3. Treat web and Android as equal clients: permissions, message state, membership, key epochs and read state must be consistent.
4. A UI indicator is not proof of cryptographic trust. Trust must be backed by verified keys and explicit device state.
5. Existing routes, names, message formats and working features are compatibility constraints. Changes require tests and migration/backward-compatibility review.

## Current baseline observed in source

- Mobile API types include conversations with `personal`, `group`, `channel`, `saved`, `folder_id`, favorites, unread counts, roles and topics.
- Messenger device API exposes device UUID/name/public key, last-seen timestamp and revocation timestamp.
- Seed v2 challenge, enrollment/recovery and device backup flows exist in the messenger device controller.
- Chat key rotation has a server-side context endpoint and validates that submitted encrypted key envelopes match the complete set of active participant devices; rotation is transactionally serialized.
- A separate customer push controller exists, but it uses the customer identity and `customer_devices`. It is not a DESChat push implementation and must not be reused as-is.
- Mobile storage currently persists access token, device identity and theme preferences. A durable encrypted draft implementation was not found in the inspected storage module.
- Web chat drafts have encrypted persistence/restoration. Mobile parity needs implementation and lifecycle tests.
- These are source-level findings, not claims that all corresponding end-to-end scenarios have passed.

### Additional push audit (2026-12-25)
- The messenger route group already has `/chat-call-push/devices` and `/chat-call-push/devices/status`, but `ChatCallPushDeviceController` explicitly registers `platform = web` and requires Firebase Web/VAPID configuration. It is not Android FCM token registration.
- `FirebaseMessagingService::send()` currently builds a notification payload with title/body plus data. It must not be used unchanged for E2EE message alerts because notification body content would be plaintext. Add a dedicated data-only send method or a narrowly scoped provider abstraction for opaque DESChat events.
- `MessageController::store()` inserts in-app notification rows, broadcasts unread counts and `ChatMessageCreated` metadata, and sends Telegram notifications. No FCM send is present in the inspected message-store path. Reverb/Pusher delivery therefore covers connected clients but is not a terminated-app notification mechanism.
- `deschat-mobile/app.json` and `package.json` do not currently include `expo-notifications`; Android permissions do not include `POST_NOTIFICATIONS`. Add notification integration through the Expo SDK 57-compatible package/plugin and regenerate native Android files only through the project's normal prebuild/build workflow.
- Recommended implementation boundary: new `messenger_push_devices` table keyed by user + messenger device UUID + token hash; separate messenger registration endpoints; queue a data-only FCM event after message transaction commit. The client then fetches the authoritative message by opaque IDs and decrypts locally. Avoid storing FCM tokens in `chat_devices` public-key records.

### P0.1 implementation update (2026-12-25)
- Added `messenger_push_devices` with a dedicated token hash and a binding to the active `chat_devices.device_uuid`; Android registration, status and revoke endpoints are isolated under the messenger API.
- Added a queued FCM data-only sender. The message payload contains only event/chat/message/sender identifiers; it has no `notification` object and no plaintext. It uses the recipient list already filtered by the message controller, so the sender and muted members are excluded. Device revocation disables the associated push token.
- Added the Expo SDK 57 notification/task integration. The app creates a generic local notification from the opaque background event and opens the chat through the normal authenticated API when tapped; message content is fetched and decrypted on-device.
- Added feature coverage for active-device binding, revoked-device rejection, token deactivation and the exact opaque push payload.
- Android build configuration expects a local `deschat-mobile/google-services.json` for the Firebase Android app (`space.daodes.chat`). It is intentionally git-ignored; it must be supplied from the Firebase Console before prebuild. The Firebase service-account credentials remain server-side.
- Validation is pending on the current branch CI run. A local Android release build and real-device background/terminated push test are still required before P0.1 can be marked complete.

## P0 — reliability, delivery and cryptographic safety

### P0.1 Dedicated DESChat push registration and delivery
- Design a messenger-specific push token model tied to the authenticated messenger user and device identity; do not attach DESChat tokens to customer records.
- Add authenticated register/update/revoke endpoints under the existing messenger API prefix, with rate limits and ownership checks.
- Integrate Android system notification permission/token lifecycle.
- Push payloads must contain opaque event identifiers and minimal routing metadata only; never plaintext message bodies, encryption keys, recovery material or sensitive previews.
- Handle token rotation, logout, device revocation, invalid provider tokens and duplicate events.
- Acceptance: a backgrounded/terminated Android client receives a notification; opening it fetches and decrypts through the normal authenticated API; duplicate pushes do not create duplicate messages.

### P0.2 Background sync and reconnect
- Define a durable cursor/sequence strategy for messages, edits, deletes, reactions, receipts and membership/key events.
- Reconcile missed events after network loss, app suspension, process death and token refresh.
- Use push as a wake-up hint, not as the source of truth.
- Acceptance: reconnect converges to server state without gaps or duplicate local records.

### P0.3 Delivery and read-state correctness
- Specify sent, server-accepted, delivered-to-device and read states separately.
- Make receipt updates idempotent and device-aware.
- Ensure unread counters and first-unread navigation converge across web and Android.
- Acceptance: multi-device tests cover offline recipient, multiple recipient devices, duplicate receipt, edit/delete and reconnect.

### P0.4 Device trust and verification
- Add explicit states: unverified, verification-pending, verified, changed-identity, revoked.
- Bind verification to the actual account/device public keys and a cryptographic proof, not successful login.
- Provide QR verification and a human-readable fingerprint/emoji comparison.
- Display device name, key fingerprint, creation and last-seen timestamps, and revocation state.
- Warn and block/limit sensitive actions when a verified contact identity changes, according to a documented policy.
- Acceptance: a new device remains unverified until proof succeeds; changed keys produce a visible warning; revoked devices cannot authenticate or receive new key envelopes.

### P0.5 Key rotation and membership security
- Preserve the existing exact-active-device-envelope validation and transactional rotation locking.
- Audit every membership mutation path (add/remove/leave/ban/role changes) to ensure rotation is required at the right boundary.
- Verify that removed members cannot obtain later epochs and newly added members do not gain historical keys unless history sharing is explicitly authorized.
- Test races between membership changes, device revocation and key rotation.
- Acceptance: adversarial tests prove excluded users/devices cannot decrypt messages encrypted under later epochs.

### P0.6 Seed recovery and backup clarity
- Show whether a recovery backup exists, when it was last verified and which device owns the active identity.
- Explain recovery failures in user language without leaking cryptographic internals.
- Test recovery on a clean install, after device loss, after revocation and with stale/invalid challenges.
- Never imply that a backup is safe merely because a login succeeded.
- Acceptance: recovery tests verify key ownership and access to only the history the account is entitled to decrypt.

### P0.7 Encrypted mobile drafts
- Persist per-conversation draft text and supported composer state encrypted at rest using a key derived/stored through the existing device security model.
- Restore drafts after app process death and synchronize drafts only if a safe multi-device protocol is defined.
- Define conflict behavior when two devices edit the same draft.
- Clear drafts on explicit discard/logout according to policy.
- Acceptance: force-stop/restart preserves the draft; storage inspection reveals no plaintext; one chat's draft never appears in another chat.

## P1 — product parity and navigation

### P1.1 Telegram-inspired compact conversation navigation
- Dense conversation rows: avatar, title, last-message preview, timestamp and unread count.
- Unified filters for all, unread, personal, groups, channels, favorites and user-defined folders.
- Pinning, archive, swipe actions and jump-to-first-unread.
- Folders are filters over the same conversation collection, not duplicate chat records.
- Forwarding must preserve supported message types and attachments, with explicit permission and re-encryption checks.

### P1.2 Discord-inspired community structure
- Hierarchy: Community → Category → Channel → Thread → Messages.
- Collapsible categories and channel types (text, media and voice where supported).
- Thread subscriptions and per-thread notification preferences.
- Roles and permission inheritance at community/category/channel levels, with explicit deny/allow precedence.
- Community preview/discovery before joining, invite controls, search, moderation and audit log.
- Reuse existing chat/channel message infrastructure and key management.

### P1.3 WhatsApp-inspired community workflows
- Every community has one designated announcements channel/group.
- Existing groups can be linked into a community without copying messages or changing their identity.
- Announcement replies/reactions follow channel permissions.
- Events include title, date/time, timezone, location or meeting link, RSVP and reminders.
- Community-level member/admin/moderator views and invite/privacy controls.
- Polls and reactions reuse existing message capabilities where possible.

### P1.4 Element X-inspired security UX
- A dedicated security/devices screen with explicit trust state and fingerprint.
- QR verification and device revocation.
- Recovery-key/Seed backup status and guided recovery.
- Clear explanations for missing device key, unverified identity, changed key, revoked device and unavailable history.
- No green shield or equivalent trust claim without a verified cryptographic chain.

### P1.5 Messaging quality
- Search results with navigation to the exact message and context.
- Full forwarding for text, media and supported attachments.
- Typing indicators, disappearing-message policy, stickers/GIF and location sharing, each with privacy and E2EE review.
- Keep media upload/download resilient and lifecycle-safe.

## Community data model proposal

Do not overload the existing `chats` table or replace its meaning.

- `communities`: owner, metadata, privacy and settings.
- `community_members`: membership, role and state.
- `community_categories`: ordered categories.
- `community_channels`: links a community/category to an existing chat/channel; includes special channel purpose such as announcements.
- `community_invites`: invite tokens, expiry, usage and policy.
- `community_events`: event metadata, timezone and reminder policy.
- `community_event_responses`: RSVP per member.
- `community_audit_logs`: administrative and permission changes.

Threads remain attached to the existing channel/chat conversation model where possible. Community membership and channel membership must have explicit, tested synchronization rules; joining a community must not silently grant access to every private channel.

## Delivery sequence and dependencies

1. **P0 discovery and threat model:** map all membership mutation, device enrollment/revocation, push, receipts and key-epoch paths.
2. **P0 push + sync:** dedicated messenger token lifecycle, provider delivery, background wake-up and cursor reconciliation.
3. **P0 trust + rotation:** device verification state machine, identity-change warnings, rotation race tests and recovery tests.
4. **P0 drafts:** encrypted persistence and restart/conflict tests.
5. **P1 navigation:** compact list, unified filters, archive/pins/unread navigation and forwarding parity.
6. **P1 communities backend:** schema, policies, APIs, audit log and migration/backward compatibility.
7. **P1 web + Android communities:** shared behavior and permission parity.
8. **P1 polish:** events, discovery, search, media and notification preferences.

## Required engineering workstreams

- Backend: Laravel migrations, models, policies, API resources/controllers, queue jobs and compatibility.
- Android: push lifecycle, background reconciliation, secure local storage, device verification and UI.
- Web: parity for trust state, communities, permissions, notifications and navigation.
- Security: threat model, key lifecycle review, membership/epoch invariants and abuse cases.
- QA: automated feature/unit tests plus two-device and web↔Android end-to-end scenarios.

## Definition of done for every feature

- Existing web and Android flows remain compatible.
- Authorization is enforced server-side; hiding a control is not authorization.
- Encryption/key ownership is tested where applicable.
- Retry, duplicate, offline, process-death and revoked-device cases are covered.
- Migrations are reversible or have a documented safe rollback strategy.
- Tests and diagnostics are logged; build/typecheck/test results are recorded.
- No production rollout before P0 security and delivery acceptance criteria pass.

## Explicit non-goals

- Do not copy Telegram's default cloud-chat encryption model.
- Do not create a second message store for communities.
- Do not expose plaintext message content in push payloads or logs.
- Do not mark a device/contact trusted based only on login or account authentication.
- Do not silently grant historical message access when adding a member or device.
