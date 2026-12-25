# DESChat P0.2 — background sync audit

Status: source audit complete; backend journal implementation in draft PR #212  
Audited baseline: `1f8bc43ac331282501a7fe7b9dd886f6810ddbec`  
Current main reviewed: `5f461a5d56dcfee08d62303dd8541a640fd6da76`  
Audit date: 2026-12-25

## Executive finding

The current implementation has useful polling and realtime pieces, but it does not provide a durable, ordered event stream that a device can resume after suspension, process death, network loss, or a missed broadcast. P0.2 should add a server-authoritative sync journal and per-device cursors. Realtime and push should remain wake-up hints; neither should be the source of truth.

This document is an audit/specification only. It intentionally does not change runtime behavior.

## Verified source observations

### 1. Message list polling is a partial reconciliation mechanism

In `app/Http/Controllers/MessageController.php`, the message-list path:
- retrieves message rows and hydrates encrypted payloads from IPFS;
- accepts `edited_since` and fetches edited rows using `edited_at = 1` and `updated_at > edited_since`;
- accepts `activity_since` to refresh reactions on the current user's own messages;
- returns the resulting message collection.

This is useful for incremental UI refresh, but it is not a single monotonic cursor. Timestamp cursors can be ambiguous at equal timestamp boundaries and do not represent all state changes.

The current web `MessagePoller` initializes `activitySince` once in its constructor and sends that same value on every polling request. The server reaction-activity query therefore keeps scanning the whole activity window since the page was opened. Client-side `seenActivityKeys` and `latestActivityTimestamp` reduce duplicate UI prompts, but they do not make this a durable cursor and do not prevent repeated server/client processing. The event journal should replace this timestamp-window dependency rather than merely moving the timestamp forward without a server-issued ordering guarantee.

### 2. Deletes are not represented as durable tombstones

`MessageController::destroy()` authorizes the sender or a moderator and then calls `$message->delete()`. There is no deletion event/tombstone written in that method. Once a row disappears, a client that missed the change cannot learn which message was deleted from the message list alone.

A separate `getMessageIds()` endpoint returns current message IDs and is documented as a deletion check. The web poller invokes this snapshot check on a 30-second interval and removes locally rendered IDs that are absent from the returned set. This is a useful fallback, but it is not a resumable event history and cannot represent why or when a row disappeared.

### 3. Edit and reaction mutations do not publish a common event contract

The edit path updates the message's IPFS CID and `updated_at`, invalidates caches, and returns a response. The reaction path mutates `message_reactions` and returns aggregate reactions. Neither path writes to a common ordered sync journal in the audited code.

### 4. Read receipts are snapshot/request based

`markRead()` inserts rows into `message_reads` with `insertOrIgnore` and returns `read_through`. `readReceipts()` accepts a caller-provided list of message IDs and returns the current receipt snapshot. This is useful for visible-message UI, but it does not let a disconnected device resume receipt changes by cursor.

### 5. Realtime currently covers only selected events

`ChatMessageCreated` broadcasts identifiers and display metadata on `PresenceChannel('chat.{id}')`; encrypted content, IPFS CIDs, attachment metadata, and keys are explicitly excluded. The message creation flow also broadcasts unread-count updates and dispatches the opaque data-only messenger push job after commit.

The mobile `src/push.ts` background task recognizes `message.created` and schedules a generic local notification. It does not reconcile chat state or persist a sync cursor. Push therefore must remain a wake-up signal, followed by authenticated sync.

### 6. Important security boundary

The sync journal must never contain plaintext, ciphertext payloads, IPFS CIDs, private keys, Seed words/passphrases, or device backup material. It should contain only event type, identifiers, ordering metadata, and the minimum non-sensitive metadata required to fetch current authorized state.

## P0.2 target design

### Server journal

Introduce an append-only `messenger_sync_events` table with at least:
- `id`: globally unique monotonically increasing journal ID;
- `chat_id`: affected chat;
- `sequence`: monotonically increasing sequence within that chat;
- `event_type`: allow-listed event name;
- `actor_user_id`: nullable actor reference;
- `subject_id`: affected message/member/topic/device ID where applicable;
- `metadata`: strictly allow-listed JSON metadata, no content or cryptographic material;
- `created_at`.

Add a unique constraint on `(chat_id, sequence)` and indexes supporting `(chat_id, sequence)` and journal retention. Allocate the per-chat sequence under a chat-row lock in the same DB transaction as the underlying mutation. The journal write must commit atomically with the mutation; do not rely on an after-commit broadcast as the durable record.

Initial event coverage:
- `message.created`
- `message.edited`
- `message.deleted` (tombstone; never physically erase the journal event)
- `message.reaction_changed`
- `message.read_through` or a compact receipt-change event
- `chat.member_changed`
- `chat.topic_changed`
- `chat.key_epoch_changed`
- `chat.state_changed` for relevant mute/archive/pin/folder changes only if those states are in the shared sync contract.

Do not create a generic event emitter that bypasses authorization or key-rotation invariants. Each event must be emitted by the mutation path after its validation and inside the same transaction.

### Sync API

Add an authenticated endpoint that accepts:
- chat identifier;
- last acknowledged sequence (default 0);
- bounded page size;
- optional upper bound/cursor token for stable pagination.

Return ordered events strictly after the cursor, plus `next_cursor`, `has_more`, and a server watermark. Validate membership for every requested chat and avoid leaking whether an inaccessible chat or event exists.

The client acknowledges only after it has successfully applied a page. A failed page must be safe to request again. Repeated events must be idempotent on the client.

For retention/compaction, if a cursor is older than the retained journal window, return an explicit `resync_required` response and a safe snapshot/reconciliation instruction; never silently skip the gap.

### Device cursor and lifecycle

Persist cursor state per authenticated `chat_devices.device_uuid` and chat, or use a signed opaque cursor bound to both. A revoked device must not be able to continue syncing. Token refresh must not reset the cursor. Device replacement/re-enrollment must not inherit another device's cursor without an explicit secure policy.

On Android:
- sync on login/session activation;
- sync when a chat opens;
- sync after Reverb event or push wake-up;
- sync on app foreground/resume and network reconnect;
- continue bounded pagination until caught up;
- persist the cursor only after local state application succeeds;
- serialize concurrent sync runs per chat/device;
- retry transient errors with bounded exponential backoff and jitter;
- never treat a push payload as authoritative event data.

Web should use the same event contract and cursor semantics, so a change made on one platform converges on the other.

## Implementation order

1. Inspect existing migrations, API route groups, device auth middleware, and all mutation paths before coding.
2. Add journal migration/model and focused unit/feature tests.
3. Add transaction-safe event recording for message create/edit/delete/reaction/read.
4. Add authenticated paginated sync endpoint with membership and revoked-device tests.
5. Add per-device cursor persistence and mobile sync coordinator.
6. Add foreground/reconnect/push/Reverb wake-up integration.
7. Extend event coverage to membership, topics, key epochs, and other shared state.
8. Add web integration and cross-platform convergence tests.
9. Add retention policy only after the explicit `resync_required` behavior is tested.

## Acceptance criteria

- A device offline during create/edit/delete/reaction/read changes converges after reconnect without gaps.
- A force-stopped Android app resumes from its last successfully applied cursor.
- Duplicate pages/events do not duplicate messages, reactions, or receipts.
- Cursor acknowledgement never advances beyond successfully applied state.
- A revoked device receives 401/403 and cannot fetch or advance sync state.
- Non-members cannot probe chat event IDs, sequence numbers, or event existence.
- A cursor older than retention triggers explicit full resync; it never silently returns an incomplete delta.
- Push and Reverb outages do not lose durable events.
- Sync payloads contain no plaintext, ciphertext, IPFS CIDs, keys, Seed material, or backup secrets.
- Message mutation and its journal event are atomic under transaction rollback.
- Tests cover concurrent writes to the same chat and monotonic sequence allocation.

## Out of scope for this P0.2 change

- Replacing E2EE or Seed v2.
- Changing existing chat routes or message payload formats.
- Replacing FCM with a new push provider.
- Releasing a new Android signing certificate.
- Broad UI redesign.

## Implementation status

Backend journal, device-scoped sync endpoint, message lifecycle events, membership/topic/key-epoch events, membership history boundaries, and focused feature tests are in draft PR #212: https://github.com/sergeniyrus/daodes-space/pull/212. Android and Web have now been connected to the cursor API on the same draft branch; end-to-end offline/reconnect device testing remains an open gate. The PR is not merged and has not been deployed. Retention/resync behavior and cryptographic device proof-of-possession remain follow-up security/reliability gates. Do not run production migrations or deploy this draft.


## Expanded route, device and mutation-path audit (2026-12-25)

Reviewed the complete `messenger/v1` route group in `routes/api.php`, the messenger API ability middleware, device and push-device controllers, the device/push migrations, and the message, membership and key-epoch mutation methods on current `main` (`5f461a5d56dcfee08d62303dd8541a640fd6da76`).

### 1. Authentication is account/token scoped, not generally device scoped

All protected `/api/messenger/v1/*` routes are grouped under `auth:sanctum` and `EnsureMessengerApiAbility`. The middleware checks that the authenticated principal is a primary `User`, that the credential is a Sanctum personal access token, and that it has `messenger:access`. It does not inspect `X-DAODES-DEVICE-ID`, look up `chat_devices`, or reject a revoked device.

Some security-sensitive controller paths independently validate the device header and active `chat_devices` row (for example key rotation and participant addition). This is not a route-wide guarantee. The new sync endpoint must therefore perform its own explicit device binding and active-device check on every request; it must not infer device trust from a valid account token.

### 2. Device and push schema / lifecycle

- `chat_devices` has unique `(user_id, device_uuid)`, public key, encrypted private-key backup, nonce, `last_seen_at`, and `revoked_at`; active-device lookup is represented by `revoked_at IS NULL`.
- `messenger_push_devices` has unique `(user_id, device_uuid)`, unique token hash, stored push token, platform, active flag, and last-seen timestamp.
- Push-token registration validates that the same account owns an active `chat_devices` row for the supplied UUID before storing the FCM token. Push status and push-disable methods are account/UUID scoped but do not independently re-check the active cryptographic-device row.
- Device revocation is transactionally serialized against chat rows. It marks the device revoked, marks the matching push registration inactive, deletes that device's chat-key envelopes, and marks affected chat key epochs as requiring rotation. The device row is retained as a revocation record; a revoked UUID cannot be re-enrolled by the enrollment path.

The sync API must reject a revoked UUID even if the caller still has a valid account bearer token or stale push registration. Cursor ownership must include both user and device UUID (and chat), with no cursor inheritance on a new device by default.

### 3. Existing mutation coverage and atomicity gaps

| Mutation | Current source behavior | P0.2 requirement |
|---|---|---|
| Message create | Locks the chat row and creates the message within a DB transaction; push dispatch occurs after commit. | Append `message.created` in the same transaction. |
| Message edit | Locks the chat row and updates the message within a DB transaction. | Append `message.edited` in that transaction. |
| Message delete | Authorizes sender/moderator, then physically deletes the message directly; no transaction/tombstone in this method. | Convert to transaction + durable `message.deleted` tombstone before/with row deletion. |
| Reaction toggle | Reads then creates/deletes the reaction without an enclosing transaction or common event record. | Serialize concurrent toggles and append one idempotently attributable `message.reaction_changed` event atomically. |
| Read-through | Inserts `message_reads` rows in chunks using `insertOrIgnore`; returns `read_through`; no event cursor. | Persist a compact monotonic read-through state/event with defined duplicate semantics. |
| Participant add | Validates sender device and active recipient devices; transaction locks chat and epoch, attaches participant and creates device-key envelopes. | Append `chat.member_changed` in the same transaction. |
| Participant remove | Transaction locks chat/epoch, marks rotation required, removes member/device key envelopes and detaches participant. | Append removal event in the same transaction; enforce membership privacy for subsequent pages. |
| Participant role update | Updates `chat_user.role` directly after authorization, without transaction or event. | Make mutation + event atomic and serialize against concurrent membership changes. |
| Topic create | Creates the topic directly after role validation, without transaction or event. | Append `chat.topic_changed` atomically. |
| Key rotation | Validates active sender device; transaction locks chat, epoch and active devices, writes envelopes, increments epoch and clears rotation-required. | Append `chat.key_epoch_changed` in the same transaction, with epoch number only. |

Additional shared-state routes exist for chat preferences/folders/mute, pins, polls, scheduled messages, channel settings/moderation, stories and meetings. They should not all be pulled into the first journal migration blindly. First define the P0.2 shared-state contract and include only state that web/mobile clients must converge on; maintain a separate coverage matrix for later P1 events.

### 4. Implementation consequences

1. Do not put a device check into the existing global ability middleware as part of this change: some authenticated account-level operations (login, account/Seed recovery, device enrollment and device listing/revocation) intentionally have different device requirements. Use a dedicated sync-request guard or explicit validation on the new sync endpoints.
2. Validate `X-DAODES-DEVICE-ID` against `chat_devices.user_id = authenticated user` and `revoked_at IS NULL` on every sync page and cursor acknowledgement. Also verify current chat membership before reading event rows; do not reveal inaccessible chat sequence/watermark values.
3. For each chat mutation, lock the chat row first, then allocate its next sequence and write the event in the same transaction as the mutation. Keep the lock order consistent with existing key-rotation and revocation paths to reduce deadlocks.
4. For a member removal, authorize and read events using membership at request time. A removed member must not continue paging new events. Decide explicitly whether previously issued cursors are invalidated or receive a generic access-denied response.
5. Keep push registration and push delivery separate from cursor advancement. FCM status or delivery success is not proof that the app applied events.
6. Add tests for bearer token + missing device header, foreign user's device UUID, revoked UUID, stale cursor after revocation, removed chat member, concurrent reaction toggles, delete rollback/tombstone, and transaction rollback of mutation plus event.

No runtime files, migrations, route definitions, production data, or APKs were changed during this expanded audit.


### Device identifier is not proof-of-possession

The existing Messenger bearer-token middleware validates account identity and the `messenger:access` ability. The new sync endpoint additionally checks that `X-DAODES-DEVICE-ID` maps to an active `chat_devices` row owned by that account, and encrypts the cursor with that UUID in its scope. This is device scoping, not cryptographic proof that the caller possesses the device private key: a stolen account bearer token together with a known device UUID could impersonate that registered device. Do not label this as cryptographic device trust. A separate P0.4 security step must bind a device-specific credential or a real proof-of-possession challenge to sync authorization before relying on device identity against a stolen account token.


## Review of draft implementation PR #212 (2026-12-25)

Reviewed head `e4969bc3d133ca631df73f265ac9c1149a3638ac` and its full patch. All five associated GitHub Actions workflows completed successfully (DAODES Mobile API, Online orders, Messenger quality, DAODES verified CI, Employee mobile checks). This confirms CI status only; it does not prove production migration safety or client convergence.

A review comment was added to PR #212 with three follow-up gates:

1. **Read-side lock contention:** `SyncController::index()` currently obtains an exclusive `lockForUpdate()` lock on the chat row for every GET. This serializes concurrent sync readers and conflicts with normal chat writes while the page is read. Evaluate a shared chat-row lock or another membership-revocation-safe approach while preserving the established chat → device lock order.
2. **Retention contract:** the endpoint has no `resync_required` response or retention boundary. This is acceptable only while events are retained indefinitely. Add and test explicit resync behavior before introducing event compaction/deletion.
3. **Membership history boundary:** a newly added member can request a null cursor and read the complete journal from sequence 1. Decide whether pre-join event metadata is part of the product contract; if not, initialize that member's sync boundary at the membership-add event. Add tests for a newly added member and for a removed member attempting to reuse an already-issued cursor.

The PR remained Draft and unmerged at this review point. The Android and Web cursor consumers were added in subsequent commits documented below. No migration was executed and no production files were changed. Do not deploy this draft until current CI, device runtime tests, retention/resync semantics and security review are complete.


## Follow-up after PR #212 review (2026-12-25)

The sync endpoint's chat-row read lock was changed from exclusive `lockForUpdate()` to `sharedLock()` on branch `feature/deschat-p0.2-sync-journal` (commit `6bbc6c71b3e435ec2568d66bcf8aa79a37a9da85`). This retains the chat → device lock order used by revocation and membership changes while allowing concurrent sync readers to share the chat lock. Writers still acquire the exclusive chat-row lock through the event writer, so a sync page observes a stable membership/device authorization window.

The second review item remains a future contract requirement: no event retention/compaction exists in this PR, so no cursor-expiry behavior is currently implemented. Do not delete journal rows until a retention watermark and explicit `resync_required` response are designed and tested.

The third item is now addressed in PR #212 head `062fe3821ca0620b8a300b9fa3006e759aaa7712`: the migration adds `chat_user.sync_joined_sequence`; participant addition records the pre-join watermark before appending the `chat.member_changed` event; the sync endpoint clamps both fresh and previously-issued cursors to the current membership boundary. Feature coverage verifies that a new member sees the join event but not older events, that a removed member cannot reuse a cursor, and that rejoining does not restore access to the prior membership's event history. Both chat and device authorization rows now use shared read locks, allowing concurrent sync requests while remaining compatible with the exclusive chat/device locks used by removal and revocation. The latest head has DAODES Mobile API checks passing; the remaining CI workflows are still running. PR #212 remains Draft and must not be deployed until CI, backend review, and client convergence are complete.


## Android journal integration update (2026-12-25)

PR #212 now also contains the first Android consumer of the durable sync API. Latest reviewed head: `62b99324eaa1978c87a335a8f095c432675b259f`.

- `deschat-mobile/src/api.ts` adds a typed `getConversationSync()` client and always sends the registered `X-DAODES-DEVICE-ID`.
- `deschat-mobile/src/storage.ts` stores each cursor in SecureStore, scoped to user, device UUID and chat. It persists an explicit initialized state even when the bootstrap cursor is null; otherwise a chat with watermark 0 could repeatedly bootstrap and skip its first event.
- `deschat-mobile/App.tsx` requests a bootstrap cursor before the initial message snapshot, then polls ordered pages, applies message deletion tombstones, refreshes the existing message delta API, refreshes topic/member metadata, and reopens the conversation when the key epoch changes.
- A per-chat poll guard prevents overlapping sync drains. The cursor is saved only after the page drain and local state update complete; on failure the previous cursor remains for replay.
- The backend adds `bootstrap=1`, returning a cursor at the current watermark without replaying the old journal. The client obtains this before its initial snapshot so events racing with that snapshot are picked up by the next poll.

CI caught a missing `return false` in the Seed-unlock branch after `openConversation()` was changed to return a success flag. That was fixed in commit `5eca395c41c0da52574facc4efd40fc5873afd6a`. On that commit, TypeScript checks, Seed v2 crypto tests, Expo config/version/dependency diagnostics and DAODES Mobile API checks passed. A further correctness fix in `62b99324eaa1978c87a335a8f095c432675b259f` persists the initialized/null-cursor state; its full CI is pending.

This is not yet a release candidate. Web does not consume the journal yet; background/terminated push still needs to trigger authenticated sync on app resume; poll results and other shared state not represented in the current event allowlist need a separate coverage decision. No production migration, deployment, or local A-PRO APK build has been performed.


## Web journal integration update (2026-12-25)

PR #212 now includes the browser consumer as well:

- Added authenticated web-session route `GET /chats/{chat}/sync`, reusing the same controller, device ownership/revocation checks, membership boundary, cursor format and rate limit as the Messenger API route.
- The web page passes its existing registered-device resolver into `MessagePoller`; the poller sends the device UUID header and persists the opaque cursor in localStorage under a user/device/chat-specific key.
- First page load bootstraps the cursor before normal message reconciliation. Subsequent loads drain bounded event pages, apply message deletion tombstones to the DOM, then persist the new cursor.
- Key epoch, membership and topic events trigger a page reload after cursor persistence, so the existing key bootstrap and chat metadata loading paths run again. Ordinary message create/edit/reaction updates continue through the existing delta poller.

Latest PR #212 head after web integration: `d14b43555ebe31ecb26906e5d6fd5862ec21c287`. CI for this head has been queued/in progress and is not yet confirmed. Browser session/device runtime testing, app background/resume testing, retention/resync, and proof-of-possession remain outstanding. No production migration or deployment has been run.


Web bootstrap acknowledgement was tightened in commit `5543c88d7494b3798a481ff7d4b2158a3163e25c`: the browser now acknowledges the initial watermark only after its existing message-ID snapshot reconciliation succeeds. If the reconciliation request fails, the cursor remains uninitialized and the bootstrap is retried rather than silently skipping a deletion race.

The backend feature suite also now covers an empty bootstrap (watermark 0 / null cursor) followed by the first future event, ensuring clients can persist an initialized-but-null cursor without skipping that event.


## Latest CI snapshot for PR #212

For head `2a7ef33e6eec29c82c4d49308df449f12579062b`:
- Messenger quality checks passed, including PHP syntax, route checks, mobile TypeScript, DESChat crypto, Seed v2 crypto, JavaScript syntax, frontend build, Messenger feature tests and primary-account QR lifecycle tests.
- DAODES Mobile API checks passed, including PHP syntax and mobile API feature tests.
- DAODES TV4 menu checks passed.
- DESChat standalone Android APK build and the remaining broad CI workflows were still running at the time of this update.

A successful CI workflow does not replace browser/device runtime testing. Do not treat this draft as deployed or release-ready.
