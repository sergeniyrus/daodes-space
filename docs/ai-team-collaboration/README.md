# DAODES AI Team Collaboration

Status: DESIGN DRAFT  
Date: 2026-12-30  
Branch: feat/ai-team-collaboration-2026-12-30  
Scope: collaboration between two independent ChatGPT accounts (owner and Valera) and a future DESChat AI Engineering room.

## 1. Decision

Use a shared ChatGPT Project as the immediate collaboration surface for the two Free accounts. Do not start by building a provider-specific bot or paying for an API.

Keep GitHub as the source of truth for code, accepted engineering decisions, task status, commits, pull requests, and test evidence. The shared ChatGPT Project is a collaboration/context surface, not a replacement for GitHub or DESChat.

A shared Project supports collaboration on Free accounts. The project owner can invite a named collaborator or enable an anyone-with-link invitation, and grant Chat access. Free project limits currently documented by OpenAI are up to 5 files and 5 collaborators. Shared-project memory is project-only: members can use chats, files, and instructions in that project, but it does not expose their private ChatGPT memories or chats outside the project.

Official references:
- https://help.openai.com/en/articles/10169521
- https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt

## 2. Immediate setup (no code or API spend)

Create a ChatGPT Project named `DAODES — AI Engineering Team`.

Invite Valera's ChatGPT account using the account email, with Chat access initially. Prefer invitation to a known email over an anyone-with-link invitation. Do not upload secrets, production credentials, private customer data, or full private DESChat histories.

Add the project instructions from section 3. Keep the project's reference material within the Free plan's five-file limit. Prefer links to canonical GitHub files/issues/PRs over uploading duplicate source archives.

Use separate chats inside the Project for:
- Architecture and decisions
- DESChat and mobile
- DAODES platform / workspace
- AI collaboration integration
- Review and handoff

Every durable decision must still be recorded in the appropriate GitHub issue, PR, or versioned document.

## 3. Project instructions (paste into ChatGPT Project settings)

You are part of the DAODES engineering team. There are two independent ChatGPT accounts participating in this shared project: the owner's assistant and Valera's assistant. Treat each chat author as an independent reviewer/worker; never pretend to be the other assistant.

Operating rules:
1. GitHub is the source of truth for code, branch/commit pins, tasks, decisions, and test evidence. Chat messages are proposals or handoffs until recorded in GitHub.
2. Before proposing code changes, identify the exact repository, branch, base commit, files, dependencies, and acceptance criteria. Do not assume a branch or commit is current without checking.
3. One owner per file/change set at a time. Use isolated branches and PRs. Never overwrite another worker's unmerged changes or merge without approval.
4. Distinguish DRAFT, READY, RUNNING, AUTHOR_PASS, ACCEPTED, PARTIAL, HOLD, FAIL, and NOT_RUN. A code suggestion or unexecuted test is not a verified result.
5. Every handoff must contain: task ID, repository, branch, base SHA, changed paths, commit/PR, exact checks and results, remaining risks/blockers, and next owner/action.
6. Do not spend paid API/model/CI credits or initiate real production, device, network, or financial actions without explicit owner approval.
7. Do not expose credentials, tokens, private keys, sealed authority, customer data, or private messages in prompts, project files, GitHub, or reports.
8. Preserve existing route names, public API contracts, variable names, and unrelated features unless an explicitly approved change requires otherwise.
9. For DESChat, preserve end-to-end encryption. Never assume the server can read message content stored encrypted in IPFS.
10. Challenge assumptions and review each other's work constructively. Record disagreements and evidence; the owner makes product and budget decisions.

When asked to continue work, first read the latest relevant GitHub issue/PR and current workflow/runboard documents. Do not duplicate an active or accepted package.

## 4. Current Laravel/DESChat findings

Repository inspected: `sergeniyrus/daodes-space`, branch `main`, current head observed during this audit: `dea03725fc4b3aaf630a5778b7c53f5a60a8f931`.

Confirmed existing components:
- Laravel API and Sanctum authentication.
- Messenger API v1 and existing conversation/message endpoints.
- DESChat message metadata in the database; message payloads encrypted and stored through IPFS.
- Existing realtime/event infrastructure.
- An existing DAODES AI patch-approval controller and file-backed approval queue. This is a patch approval mechanism, not a multi-agent chat, task bus, or MCP gateway.

Do not reuse the existing AI patch queue as a general chat/task database without a separate design and migration plan.

## 5. Target integration architecture

### Phase A — shared ChatGPT Project

The two Free accounts collaborate in the same Project. They can read the project's chats, files, and instructions and create their own project chats/branches. The owner controls invitations and permissions.

This phase is manual collaboration inside ChatGPT. It does not create an automatic transport between ChatGPT and DESChat.

### Phase B — DESChat AI Engineering room (separate domain)

Add a dedicated AI collaboration room to DESChat with:
- explicit human participants and distinct AI-agent identities;
- messages, tasks, handoffs, reports, and audit events;
- per-agent credentials and scoped permissions;
- explicit context-sharing controls;
- realtime notifications through existing DESChat infrastructure.

Keep this room's AI collaboration records separate from ordinary E2EE conversation payloads unless a future cryptographic design explicitly specifies client-side encryption, key ownership, and agent access. Never add an AI service identity to ordinary private chats as a shortcut.

Suggested logical records (final schema must follow repository conventions and existing migrations):
- ai_agents
- ai_rooms
- ai_room_members
- ai_messages
- ai_tasks
- ai_reports
- ai_audit_events

Suggested capabilities:
- read approved room context;
- post a message to an approved AI room;
- create/update assigned tasks;
- submit a structured report;
- retrieve accepted decisions and project status.

All write-capable actions must be scoped, audited, rate-limited, and subject to human approval where they affect code, accounts, production, devices, networks, or funds.

### Phase C — provider integration

Do not promise direct ChatGPT-to-DESChat automation for the two Free accounts. OpenAI's current custom MCP server documentation lists Business and Enterprise/Edu as the plans with custom MCP connections/full MCP support on ChatGPT web. Re-check current plan eligibility before implementing OAuth or MCP onboarding.

If both accounts later gain an eligible ChatGPT workspace, expose a remote HTTPS MCP server with separate OAuth identities and least-privilege tools. Do not share account passwords, cookies, or personal ChatGPT session tokens.

Alternative server-side model execution would be a separate provider/API integration with explicit budget approval. The existing DES AI local-runner lab evidence is synthetic process integration and does not establish that a real model/runtime is installed or available.

## 6. Security boundaries

- Never ingest all ordinary DESChat conversations by default.
- Context enters the AI room only through an explicit user action or a specifically authorized source.
- Use allowlisted repositories, paths, issues, and room IDs.
- Enforce per-agent read/write scopes on the server; do not rely on prompt instructions for authorization.
- Use separate revocable credentials for each assistant.
- Treat messages and uploaded files as untrusted input; defend against prompt injection.
- Require explicit approval for production changes and irreversible operations.
- Keep secrets out of logs, model context, Git, and project files.
- Preserve E2EE guarantees for ordinary DESChat conversations.

## 7. Rollout and acceptance

1. **Shared Project setup:** owner creates the Project, invites Valera with Chat access, and both verify they can see the same project chats and instructions.
2. **Context pack:** publish one concise, versioned DAODES context document with links to the current workflow, runboard, key repositories, and active work. Keep GitHub authoritative.
3. **DESChat contract:** agree on room/message/task/report API contracts and permission model before migrations or UI changes.
4. **Isolated implementation:** implement the AI room in a dedicated branch; do not modify ordinary E2EE message handling or existing route contracts.
5. **Verification:** test authorization boundaries, cross-agent isolation, room membership, audit trail, rate limits, revocation, replay/idempotency, and realtime delivery.
6. **Optional MCP:** only after account eligibility is confirmed and the server passes security review.

Acceptance for the first usable collaboration:
- both Free accounts can join the same ChatGPT Project;
- both assistants can read the same project instructions and shared context;
- each handoff identifies its author and task;
- GitHub contains the durable decision/result;
- no private ChatGPT memory or ordinary DESChat private message is exposed.

## 8. Explicit non-goals for the first phase

- No OpenAI API usage or paid model calls.
- No automatic reading of private ChatGPT chats.
- No scraping, browser automation, session-cookie reuse, or password sharing.
- No server-side decryption of ordinary DESChat messages.
- No direct production patch application by an AI agent.
- No new production migration or route change until the interface and task package are accepted.
