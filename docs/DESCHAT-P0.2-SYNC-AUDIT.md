# DESChat P0.2 — background sync audit

Status: source audit complete; implementation not started  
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

## Next implementation gate

Before code changes, inspect the complete route and middleware definitions for the current mobile messenger API, all message mutation endpoints (including moderation/member/key changes), existing device registration/revocation schema, and migration naming conventions. Then implement the journal in a dedicated feature branch with migration rollback and tests. Do not deploy or run production migrations as part of this audit.
