# S5-B — current Messenger v1 route inventory

**Date:** 2026-12-30  
**Status:** READ-ONLY INVENTORY — not an enforcement allow-list  
**Source:** `routes/api.php` on main, fetched for this review; 125 named routes found under `Route::prefix('messenger/v1')`.  
**Related:** [S5 current-code audit PR #245](https://github.com/sergeniyrus/daodes-space/pull/245), [Contract v1 draft PR #246](https://github.com/sergeniyrus/daodes-space/pull/246).

## 1. Why this inventory exists

Contract decision S5-B-D06 asks both teams to agree the exact HTTP method + route-name allow-list for first opt-in device-binding enforcement. This inventory provides the current source snapshot so the decision is concrete.

It does **not** choose routes, enable middleware, change behavior, or grant implementation approval. Route membership in the broad `messenger/v1` prefix is not itself a reason to enforce binding.

## 2. Current middleware boundary

The route group begins with public health/authentication/bootstrap endpoints. After the `auth:sanctum` + `EnsureMessengerApiAbility` nested group begins, the remaining routes currently use that existing authenticated middleware group.

The four token mint paths identified by PR #245 are:
- `api.messenger.v1.auth.register`
- `api.messenger.v1.auth.login`
- `api.messenger.v1.auth.seed.login`
- `api.messenger.v1.auth.qr.mobile.complete`

The route that completes mobile QR challenge is public at the route middleware layer because the challenge itself authorizes completion; it still mints a Messenger Sanctum token in the controller. It must be included in the contract's token-issuance analysis, not accidentally omitted from S5 design.

## 3. Route families

- **Authentication and bootstrap:** health, register/login, QR mobile challenge/completion, Seed challenge/login; includes the four token mint paths described in PR #245.
- **Identity and device management:** me/logout, push registration, device listing/enrollment/recovery/revocation, key rotation and key sharing.
- **Conversation and message data:** conversation list/detail/sync, message read/write/edit/delete, receipts, attachments, transcriptions, polls and reactions.
- **Contacts and chat administration:** contacts/blocks/requests, chat creation, participants, roles, topics, folders, mute and moderation.
- **Stories and channel stories:** story metadata, key sharing, media, views, reactions, publication and deletion.
- **Calls, meetings and realtime:** ICE config, calls/signals/history, meetings, LiveKit token, Reverb/broadcast auth.
- **Notifications and public keys:** notification listing/read state, call push devices, account and device public-key lookup.

## 4. Full named route inventory

| Method | URI within `/api/messenger/v1` | Laravel route name | Current middleware boundary |
|---|---|---|---|
| `GET` | `/health` | `api.messenger.v1.health` | public / pre-token |
| `POST` | `/auth/register` | `api.messenger.v1.auth.register` | public / pre-token |
| `POST` | `/auth/login` | `api.messenger.v1.auth.login` | public / pre-token |
| `POST` | `/auth/qr/mobile` | `api.messenger.v1.auth.qr.mobile.create` | public / pre-token |
| `POST` | `/auth/qr/mobile/{challenge}/complete` | `api.messenger.v1.auth.qr.mobile.complete` | public / pre-token |
| `POST` | `/auth/seed/challenge` | `api.messenger.v1.auth.seed.challenge` | public / pre-token |
| `POST` | `/auth/seed/login` | `api.messenger.v1.auth.seed.login` | public / pre-token |
| `GET` | `/auth/qr/{challenge}` | `api.messenger.v1.auth.qr.details` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/auth/qr/{challenge}/approve` | `api.messenger.v1.auth.qr.approve` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/me` | `api.messenger.v1.me` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/auth/logout` | `api.messenger.v1.auth.logout` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/push/devices/status` | `api.messenger.v1.push.devices.status` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/push/devices` | `api.messenger.v1.push.devices.store` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/push/devices` | `api.messenger.v1.push.devices.destroy` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/devices` | `api.messenger.v1.devices.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/devices/seed-challenge` | `api.messenger.v1.devices.seed-challenge` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/devices/seed-migration-challenge` | `api.messenger.v1.devices.seed-migration-challenge` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/devices/seed-migrate` | `api.messenger.v1.devices.seed-migrate` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/devices/enroll` | `api.messenger.v1.devices.enroll` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/devices/{device}` | `api.messenger.v1.devices.revoke` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/devices/rotation-pending` | `api.messenger.v1.devices.rotation-pending` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/devices/{deviceUuid}/recovery-backup` | `api.messenger.v1.devices.recovery-backup` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/devices/recovery-status` | `api.messenger.v1.devices.recovery-status` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/devices/shareable-chats` | `api.messenger.v1.devices.shareable-chats` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/devices/{device}/chat-keys` | `api.messenger.v1.devices.share-keys` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations` | `api.messenger.v1.conversations.index` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations/{chat}` | `api.messenger.v1.conversations.show` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations/{chat}/sync` | `api.messenger.v1.conversations.sync` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations/{chat}/key` | `api.messenger.v1.conversations.key` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations/{chat}/messages` | `api.messenger.v1.conversations.messages.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/conversations/{chat}/messages` | `api.messenger.v1.conversations.messages.store` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/conversations/{chat}/read` | `api.messenger.v1.conversations.read` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/keys/rotation-context` | `api.messenger.v1.keys.rotation-context` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/keys/rotate` | `api.messenger.v1.keys.rotate` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/contacts` | `api.messenger.v1.contacts.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/contacts/{user}/requests` | `api.messenger.v1.contacts.requests.store` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/contacts/requests/{contactRequest}/accept` | `api.messenger.v1.contacts.requests.accept` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/contacts/requests/{contactRequest}/decline` | `api.messenger.v1.contacts.requests.decline` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/contacts/requests/{contactRequest}` | `api.messenger.v1.contacts.requests.cancel` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/contacts/{user}` | `api.messenger.v1.contacts.destroy` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/contacts/{user}/block` | `api.messenger.v1.contacts.block` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/contacts/{user}/block` | `api.messenger.v1.contacts.unblock` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats` | `api.messenger.v1.chats.store` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/saved` | `api.messenger.v1.chats.saved` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/create-with-user/{userId}` | `api.messenger.v1.chats.create-with-user` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/create-or-open/{userId}` | `api.messenger.v1.chats.create-or-open` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/chats/{chat}/favorite` | `api.messenger.v1.chats.favorite` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/chats/{chat}/folder` | `api.messenger.v1.chats.folder` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chat-folders` | `api.messenger.v1.folders.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chat-folders` | `api.messenger.v1.folders.create` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/chat-folders/{folderId}` | `api.messenger.v1.folders.rename` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/chat-folders/{folderId}` | `api.messenger.v1.folders.delete` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/mute` | `api.messenger.v1.chats.mute` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/mention-users` | `api.messenger.v1.chats.mention-users` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/participants` | `api.messenger.v1.chats.participants.add` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/chats/{chat}/participants/{user}` | `api.messenger.v1.chats.participants.remove` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/chats/{chat}/participants/{user}/role` | `api.messenger.v1.chats.participants.role` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/topics` | `api.messenger.v1.chats.topics.store` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/messages/{message}` | `api.messenger.v1.messages.update` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/messages/{message}` | `api.messenger.v1.messages.destroy` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/messages/{message}/reactions` | `api.messenger.v1.messages.reactions` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/messages/{message}/pin` | `api.messenger.v1.messages.pin` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/messages/{message}/pin` | `api.messenger.v1.messages.unpin` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations/{chat}/pinned-messages` | `api.messenger.v1.messages.pinned` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/conversations/{chat}/pinned-messages/order` | `api.messenger.v1.messages.pinned.order` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/messages/{message}/reply-info` | `api.messenger.v1.messages.reply-info` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations/{chat}/message-ids` | `api.messenger.v1.messages.ids` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/conversations/{chat}/read-receipts` | `api.messenger.v1.messages.read-receipts` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/conversations/{chat}/attachments` | `api.messenger.v1.attachments.upload` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/conversations/{chat}/messages/{message}/attachments/{attachment}` | `api.messenger.v1.attachments.download` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/messages/{message}/transcribe` | `api.messenger.v1.messages.transcribe` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/messages/{message}/poll-results` | `api.messenger.v1.polls.results` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/messages/{message}/poll-votes` | `api.messenger.v1.polls.vote` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/messages/{message}/poll-close` | `api.messenger.v1.polls.close` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/stories` | `api.messenger.v1.stories.index` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/stories/contacts` | `api.messenger.v1.stories.contacts` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/stories` | `api.messenger.v1.stories.store` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/stories/{story}/key` | `api.messenger.v1.stories.key` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/stories/{story}/keys/share` | `api.messenger.v1.stories.keys.share` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/stories/{story}/media` | `api.messenger.v1.stories.media` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/stories/{story}/view` | `api.messenger.v1.stories.view` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/stories/{story}/views` | `api.messenger.v1.stories.views` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/stories/{story}/reactions` | `api.messenger.v1.stories.reactions` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/stories/{story}` | `api.messenger.v1.stories.destroy` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/stories` | `api.messenger.v1.channel-stories.index` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/stories/contacts` | `api.messenger.v1.channel-stories.contacts` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/stories` | `api.messenger.v1.channel-stories.store` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/stories/{story}/key` | `api.messenger.v1.channel-stories.key` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/stories/{story}/keys/share` | `api.messenger.v1.channel-stories.keys.share` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/stories/{story}/media` | `api.messenger.v1.channel-stories.media` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/stories/{story}/view` | `api.messenger.v1.channel-stories.view` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/stories/{story}/views` | `api.messenger.v1.channel-stories.views` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/stories/{story}/reactions` | `api.messenger.v1.channel-stories.reactions` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/chats/{chat}/stories/{story}` | `api.messenger.v1.channel-stories.destroy` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/scheduled-messages` | `api.messenger.v1.scheduled.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/scheduled-messages` | `api.messenger.v1.scheduled.store` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/chats/{chat}/scheduled-messages/{scheduledMessage}` | `api.messenger.v1.scheduled.update` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/chats/{chat}/scheduled-messages/{scheduledMessage}` | `api.messenger.v1.scheduled.destroy` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/calls/ice-servers` | `api.messenger.v1.calls.ice` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/calls/active` | `api.messenger.v1.calls.active` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/calls` | `api.messenger.v1.calls.start` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/calls/active` | `api.messenger.v1.calls.active-for-user` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/calls/history` | `api.messenger.v1.calls.history` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/calls/{call}/signals` | `api.messenger.v1.calls.signals` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/calls/{call}/signals` | `api.messenger.v1.calls.signal` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/meetings` | `api.messenger.v1.meetings.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/meetings` | `api.messenger.v1.meetings.store` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/meetings/{meeting}/response` | `api.messenger.v1.meetings.respond` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/meetings/{meeting}` | `api.messenger.v1.meetings.destroy` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/meetings/{meeting}/livekit-token` | `api.messenger.v1.meetings.livekit-token` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/chats/{chat}/moderation` | `api.messenger.v1.moderation.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/messages/{message}/reports` | `api.messenger.v1.moderation.reports.store` | Sanctum + EnsureMessengerApiAbility |
| `PATCH` | `/chats/{chat}/moderation/reports/{report}` | `api.messenger.v1.moderation.reports.update` | Sanctum + EnsureMessengerApiAbility |
| `PUT` | `/chats/{chat}/moderation-settings` | `api.messenger.v1.moderation.settings` | Sanctum + EnsureMessengerApiAbility |
| `PUT` | `/chats/{chat}/channel-settings` | `api.messenger.v1.channel.settings` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chats/{chat}/channel-photo` | `api.messenger.v1.channel.photo` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/realtime/config` | `api.messenger.v1.realtime.config` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/broadcasting/auth` | `api.messenger.v1.broadcasting.auth` | Sanctum + EnsureMessengerApiAbility |
| `GET` | `/notifications` | `api.messenger.v1.notifications.index` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/notifications/{notification}/mark-as-read` | `api.messenger.v1.notifications.read` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chat-call-push/devices/status` | `api.messenger.v1.call-push.status` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/chat-call-push/devices` | `api.messenger.v1.call-push.store` | Sanctum + EnsureMessengerApiAbility |
| `DELETE` | `/chat-call-push/devices` | `api.messenger.v1.call-push.destroy` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/users/public-keys` | `api.messenger.v1.keys.account` | Sanctum + EnsureMessengerApiAbility |
| `POST` | `/users/device-public-keys` | `api.messenger.v1.keys.devices` | Sanctum + EnsureMessengerApiAbility |

## 5. Classification guidance for joint review

The following are review buckets, not an approved allow-list:

1. **Bootstrap / binding lifecycle:** register, login, Seed login, QR completion, device enrollment, seed challenges, migration and recovery. These operations need careful sequencing because a not-yet-bound device must still be able to establish or recover its identity. Avoid creating a bootstrap deadlock.
2. **High-sensitivity key material:** device recovery backup, chat-key sharing, account/device public-key retrieval, conversation key retrieval, story keys and key rotation. These are strong candidates for explicit review because misuse can affect confidentiality or future access.
3. **Private conversation data:** conversation metadata/sync, message lists, attachments, stories, polls, call signaling and notifications. Review whether binding enforcement should apply consistently to reads and writes and how older clients remain compatible.
4. **Session recovery and exit:** `auth.logout`, push-device removal, device revocation and recovery endpoints need an explicit policy so a revoked or broken binding cannot prevent safe logout/recovery.
5. **Non-sensitive or operational:** health, realtime config and other endpoints still require normal authentication/authorization where currently applicable; do not infer they need S5 proof without a stated threat-model reason.

Before approving any route, both teams should record:
- exact HTTP method and exact Laravel route name;
- protected / bootstrap-exempt / legacy-only classification;
- whether the route reads or mutates sensitive data;
- how Android and Go clients behave;
- expected behavior for legacy tokens, unbound new tokens, revoked device, expired token and logout;
- fail-closed behavior only for the routes explicitly opted in.

## 6. Required follow-up decision

S5-B-D06 remains OPEN. Both teams must mark each proposed route as `PROTECT`, `BOOTSTRAP_EXEMPT`, or `LEGACY_ONLY`, then review the resulting allow-list against the live route definitions. This inventory must be regenerated if the route source SHA changes before implementation.

No middleware, route, token, device, key, database or production state was changed while preparing this inventory.
