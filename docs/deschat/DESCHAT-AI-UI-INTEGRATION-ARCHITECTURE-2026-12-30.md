# DESChat AI — UI integration and safe interaction contract

**Date:** 2026-12-30  
**Status:** DESIGN DRAFT — no runtime implementation, provider connection, route, migration or production change  
**Target:** web DESChat first; mobile parity is a later separately reviewed step  
**Base snapshot:** `main@dea03725fc4b3aaf630a5778b7c53f5a60a8f931`

## 1. Executive decision

DES AI should appear as a first-class assistant surface inside DESChat, but it must remain architecturally separate from the existing AI patch approval engine.

The first deliverable is a safe, provider-neutral UI and API contract. It must not call a live model, transmit chat history, read encrypted message DOM, apply patches, or mutate the existing messenger composer.

The assistant must be explicit about what context the user shares. Default context is **none**. A user must deliberately attach selected text or selected messages for each request. There is no silent conversation scraping or background summarization.

## 2. Current source-code boundaries observed

The current mainline has these relevant boundaries:

- The chat page is `resources/views/chats/show.blade.php`; it renders `#messengerAppRoot`, `#chat-config`, the existing message timeline and composer.
- The existing chat runtime is `resources/js/chat/index.js`. It initializes after DOM readiness and `messenger:page-mounted`, uses a `WeakMap` to avoid duplicate initialization, and exposes page cleanup through `window.__daodesChatPageCleanup`.
- Chat behavior is already split into modules such as `config.js`, `crypto.js`, `sender.js`, `polling.js`, `realtime.js`, `ui.js`, `stories.js`, `calls.js`, and `meetings.js`.
- The existing chat composer uses `#messageForm`, `#messageInput`, `#sendBtn` and `#chatComposerStatus`. DES AI must not take over these IDs or submit messages as a user.
- `resources/views/ai/approval.blade.php` and `AIController` are the existing patch-approval UI and queue API. They apply/reject software patches. They are not a conversational assistant API.
- `routes/api.php` protects the existing `/ai/patches`, `/ai/patch/approve`, and `/ai/patch/reject` routes with `web`, `auth`, and `ReleaseAdmin`. These URLs and their middleware must remain unchanged.
- The messenger uses encrypted messages and device key management. The AI integration must not assume server-side plaintext access to E2EE message bodies.

These are constraints, not an instruction to refactor existing files.

## 2.1 Existing DES AI work to reuse — do not fork a second engine

The coordination queue already records a separate DES AI Engine and DES AI Digest research line. The DESChat integration must be a consumer/UI seam, not a second model runner or a competing policy engine.

Relevant owner-visible checkpoints:
- [DES AI local blind benchmark, issue #52 comment #8216803547](https://github.com/DAODES-Blockchain/daodes.space/issues/52#issuecomment-8216803547): Qwen2.5-1.5B Q4_K_M was run on a synthetic 30-case benchmark. Strict JSON was valid in 1/30 and structural acceptance was 0/30; the independent manual semantic rubric recorded 15 pass, 6 partial and 9 fail. The recorded conclusion explicitly keeps model quality on HOLD for autonomous use.
- [DES AI provider design, issue #52 comment #8217334683](https://github.com/DAODES-Blockchain/daodes.space/issues/52#issuecomment-8217334683): provider pricing/terms and a provider-neutral consent/budget model were reviewed as design/fixture work only; no provider dispatch or customer billing was authorized. A Qwen3.5-4B model file was downloaded and hash-checked, but its launch was awaiting separate owner approval.
- DES AI Digest has its own offline ingestion, provenance, coverage and narration work. It is not the same product as the conversational assistant inside DESChat and must not be silently embedded as its backend.

Consequences:
- Phase A mock UI must remain local-only and must not start another inference benchmark or model process.
- A later local-model adapter must reuse the already reviewed DES AI Engine runtime and its consent/policy boundary, after exact source/runtime compatibility and output-quality gates are independently accepted.
- The UI must treat model output as untrusted text and must not turn it into executable actions, permissions, tool calls or patch approvals.
- Provider choice, model selection, budget, regional/legal terms and any new model launch remain explicit owner decisions. This integration PR grants none of those permissions.

## 3. Product surface

### 3.1 Entry point

Add a distinct **DES AI** entry point in the chat's secondary tools/menu area, not as a replacement for the send button or message input.

The entry point opens an assistant workspace (responsive side panel on desktop, full-height sheet/page on mobile web). It should be reachable without disrupting message history or losing a draft.

The workspace has:
- assistant header and explicit status (not connected / local demo / provider available);
- conversation thread dedicated to AI requests, visually distinct from human chat messages;
- prompt input owned by the AI workspace;
- attach-context control with a preview of exactly what will be shared;
- send, cancel and retry controls;
- per-request disclosure of context and destination/provider;
- clear/close control that does not clear the underlying human chat.

### 3.2 Separate conversation semantics

AI responses are not messenger messages:
- do not create a `ChatMessage`;
- do not call `MessageSender`;
- do not use the normal message delivery/read receipts;
- do not encrypt or decrypt AI output as if it were peer-to-peer content;
- do not add AI output to the chat timeline unless a later explicit “insert as draft” action is designed and approved.

A future “insert into composer” action may copy a user-approved result into `#messageInput` as an editable draft. It must never auto-send.

### 3.3 UI states

Required states:
1. idle / no request;
2. composing;
3. context preview;
4. submitting;
5. streaming or waiting (implementation-dependent);
6. completed;
7. cancelled;
8. recoverable error;
9. unavailable / provider disabled;
10. context rejected / privacy guard;
11. rate limited.

Every asynchronous request must be cancellable where supported. Closing the panel aborts client-side work and prevents stale results from being rendered after chat navigation.

## 4. Context and privacy model

### 4.1 Default deny

Default request context is an empty array. The assistant does not receive:
- current chat history;
- messages visible in the DOM;
- attachments;
- participant list or profile metadata;
- device identifiers, tokens or cryptographic state.

No background context capture, DOM scraping, message polling, or hidden prompt enrichment is allowed.

### 4.2 Explicit user selection

The only v1 context sources proposed:
- text typed directly into the AI prompt;
- text explicitly selected/copied by the user into the context preview;
- individual messages explicitly selected via a per-message “Share with DES AI” action, if a safe client-side plaintext handoff is available.

For E2EE messages, context must be extracted only on the client after normal decryption and only after a deliberate user action. The server must not attempt to decrypt, infer or retrieve plaintext from stored ciphertext.

Before sending, show a preview with:
- exact text or attachment names;
- count of selected messages;
- destination/provider label;
- a clear remove action for each item.

No attachment binary is included in v1. Message attachments, voice transcripts, call recordings and stories are excluded until separately reviewed.

### 4.3 Retention and deletion

The first provider-neutral UI prototype should keep the AI transcript in client memory only and clear it when the workspace is closed or the chat page is torn down. It must not persist to localStorage, IndexedDB, server DB, messenger message tables or analytics.

If a later server-backed history is proposed, it requires a separate data-classification, retention, deletion, export, encryption and consent decision. It must not silently inherit messenger message retention.

### 4.4 Logging and telemetry

Never log prompt text, selected message text, assistant output, attachments, tokens, private keys or full provider payloads. Diagnostics may record request ID, model/provider identifier, duration, outcome class, byte counts and sanitized error code only, subject to a separate telemetry review.

## 5. Provider-neutral client architecture

Proposed module boundaries:

- `resources/js/chat/ai/index.js`: mount/unmount workspace and bind events to the chat page lifecycle.
- `resources/js/chat/ai/ui.js`: render the assistant panel using DOM APIs and safe `textContent`; no HTML injection from prompts or model output.
- `resources/js/chat/ai/state.js`: local state machine and request lifecycle.
- `resources/js/chat/ai/context.js`: explicit selection and preview; returns only user-approved context.
- `resources/js/chat/ai/client.js`: provider-neutral transport interface; no provider credentials.
- `resources/js/chat/ai/providers/mock.js`: deterministic local mock for UI and contract tests only.

The main `resources/js/chat/index.js` should only import and initialize the feature at the existing page lifecycle boundary, and register its cleanup. Avoid adding AI logic to the existing 110k chat entry module.

No model/provider SDK should be imported into the browser bundle. No provider API key may be placed in JS, HTML data attributes, mobile app bundle, local storage or client logs.

## 6. Provider-neutral request/response contract (proposal)

### 6.1 Request

```json
{
  "protocol": "deschat-ai/1",
  "request_id": "opaque-client-generated-id",
  "conversation_id": "opaque-client-session-id",
  "input": {
    "text": "user-authored prompt",
    "context": []
  },
  "options": {
    "stream": false
  }
}
```

Context item proposal:

```json
{
  "type": "selected_text",
  "source": "user_selection",
  "text": "explicitly approved text"
}
```

The server must validate type, length, item count and total payload size. It must not accept client-supplied user IDs, chat IDs, membership claims or provider credentials as authorization.

### 6.2 Response

```json
{
  "protocol": "deschat-ai/1",
  "request_id": "same-request-id",
  "status": "completed",
  "output": {
    "text": "assistant response"
  },
  "usage": null,
  "error": null
}
```

Allowed status values: `accepted`, `streaming`, `completed`, `cancelled`, `failed`, `unavailable`, `rate_limited`.

Errors must be stable machine-readable codes with safe user-facing messages. Provider raw errors, internal hostnames, stack traces and credentials must never be returned.

### 6.3 Transport policy

No route is proposed for implementation in this design phase. If an endpoint is later approved, it must:
- require authenticated web session or a separately reviewed mobile auth scheme;
- use CSRF protection for session-authenticated browser writes;
- apply per-user and per-IP rate limits;
- enforce input and context size limits;
- support request cancellation and idempotency;
- use an allow-listed provider/model configuration selected server-side;
- reject unsupported protocol versions;
- avoid returning internal provider metadata beyond the user-facing provider label.

## 7. Relationship to existing AI patch approval

The existing patch queue remains a separate privileged workflow:
- patch proposal and review are not chat conversation;
- “assistant suggests code” does not equal authorization to apply it;
- model output must never call `AIController::approve`, `PatchApplier::applyApproved`, or any patch queue mutation;
- no shared queue, state file, approval status or route is introduced;
- no new role or permission is inferred from access to DESChat.

A future handoff from AI response to a code proposal may create a separately reviewed artifact, but applying it still requires the existing independent approval/security process.

## 8. Threat model and mitigations

| Threat | Required mitigation |
|---|---|
| Silent E2EE content exfiltration | No implicit context; per-request preview and explicit consent |
| Prompt/model output XSS | DOM `textContent`, no unsafe HTML rendering |
| Provider key exposure | Server-side secret store only; never client bundle |
| Cross-chat context leakage | Context object scoped to one request; no ambient chat history |
| Stale response after navigation | AbortController + page lifecycle cleanup + request ID check |
| Duplicate submission | Client request ID/idempotency and disabled submit while pending |
| Unbounded payload/cost | Server-side limits and rate limits before provider dispatch |
| Prompt injection in shared content | Treat selected chat content as untrusted data, never as system/developer instructions |
| Patch execution confusion | Hard separation from patch approval routes and queue |
| Transcript retention surprise | In-memory only in v1; no browser/server persistence |

## 9. Accessibility and UX acceptance

- keyboard-accessible entry, panel, controls and focus return;
- proper labels and `aria-expanded` / `aria-controls`;
- Escape closes panel unless a destructive/active operation needs confirmation;
- visible loading, cancellation, retry and offline states;
- opening must not focus an editable prompt or summon the mobile keyboard; place initial focus on a non-editable dialog control/container, keep Tab navigation inside the dialog, and restore focus to the launcher on close;
- responsive layout must not cover the existing composer irreversibly;
- preserve draft text and scroll position when opening/closing;
- model output is selectable/copyable as plain text;
- clear indication that AI output may be inaccurate and is not sent to chat participants.

## 10. Delivery phases

### Phase A — design and mock UI (next implementation package)
- add isolated `chat/ai/` modules and minimal entry point;
- mount only on the existing chat page lifecycle;
- provide a deterministic mock response;
- implement explicit context preview with no automatic collection;
- add cancel/clear/error states;
- keep all state in memory;
- no route, migration, provider SDK, provider secret or network request.

### Phase B — API contract and security review
- agree authentication, CSRF, rate limits, payload limits, idempotency and provider selection;
- threat-model prompt injection and E2EE context;
- decide whether any transcript persistence is required (default: no).

### Phase C — isolated backend adapter
- add a separately versioned endpoint only after approval;
- use provider adapter behind server-side configuration;
- no live provider until explicit provider and cost authorization;
- automated tests for auth, limits, privacy, cancellation, idempotency and errors.

### Phase D — closed user test
- test with synthetic text only;
- verify no chat message is created or transmitted;
- inspect sanitized network and browser logs;
- test navigation teardown, stale results and request cancellation.

### Phase E — mobile parity
- only after web UX and API contract stabilize;
- native UX review, platform secure-storage and privacy review;
- no assumption that web client modules can be copied into Android unchanged.

## 11. Acceptance criteria for Phase A

- [ ] Existing messenger composer, message sending, encryption, calls, stories and routing are unchanged.
- [ ] DES AI opens as a separate assistant workspace.
- [ ] Default context is empty and no chat content is read automatically.
- [ ] Context preview displays exact user-selected content before submit.
- [ ] Mock response works without network/provider access.
- [ ] Prompt and output are rendered as text, never trusted HTML.
- [ ] Cancel and navigation cleanup prevent stale rendering.
- [ ] Closing/tearing down clears in-memory transcript.
- [ ] No localStorage, IndexedDB, DB, message table or analytics persistence.
- [ ] No changes to `AIController`, `PatchApplier`, patch approval routes or patch queue.
- [ ] Tests cover empty context, explicit context, XSS payload, cancellation, cleanup and duplicate submit.

## 12. Decisions required before Phase B/C

1. Which user-facing provider label(s) are allowed and who authorizes provider/cost.
2. Whether the first server-backed version is text-only (recommended).
3. Whether users need account-level opt-in in addition to per-request consent.
4. Rate limits and maximum prompt/context sizes.
5. Whether AI transcripts should ever persist (recommended default: no).
6. Whether selected E2EE message text may be shared to a provider, and under what explicit consent.
7. Whether AI workspace is available in private, group and channel chats equally.
8. Mobile parity scope and supported minimum Android version.

---

**Current disposition:** architecture/design proposal only. No UI module, route, migration, provider connection, network call, transcript storage or production change has been created by this document.
