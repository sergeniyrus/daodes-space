# DAODES AI Engineering Agent 2.0
**Architecture baseline · 2026-12-30**

- Status: **DESIGN / NOT IMPLEMENTED**
- Target repository: `sergeniyrus/daodes-space`
- Baseline: `main@dea03725fc4b3aaf630a5778b7c53f5a60a8f931`
- Scope: engineering coordination and execution across DAODES projects; not the DES AI user-facing product.
- Compatibility: Laravel 11, PHP 8.4 runtime, existing DAODES AI Engine, DESChat, GitHub workflow.

This document is a design baseline. It does not claim that the proposed classes, tables, API endpoints, agents, or integrations already exist. Implementation must begin with the inventory and acceptance gates below.

## 1. Executive decision

Build one **DAODES Engineering Agent** as the coordination and policy centre. Do not create a second independent AI engine, task hub, queue, or knowledge graph.

The existing `ai/engine/` remains the code-analysis and patch-generation subsystem. Agent 2.0 wraps it through adapters and adds task lifecycle, agent identity/capabilities, event history, independent review, and controlled integrations.

Responsibilities remain distinct:

| System | Responsibility |
|---|---|
| DAODES Engineering Agent | Central coordinator, task context, routing, policy decisions, progress, reports |
| DESChat | Primary human-facing workspace and conversation surface |
| GitHub | Source code, branches, commits, PRs, CI evidence and durable code history |
| DES Team Workflow | Engineering rules, role boundaries, test/build standards |
| DES Team Runboard | Compact priority/status snapshot |
| Issue #52 | Dispatch/evidence/hand-off record where the existing team workflow requires it; not a competing agent or second control centre |
| Existing `ai/engine/` | Local Ollama analysis and unified-diff generation |
| Existing approval page/API | Explicit review and application of generated patches |
| A-PRO | Local Android build and device workflow |
| DAODES Laravel + MariaDB | Integration/API and durable operational records, introduced incrementally |

The owner remains the final authority for product direction and decisions requiring approval. The Agent is the single coordination centre; documents, GitHub records and DESChat are connected surfaces, not separate coordinators.

## 1.1 Mandatory DAODES team coordination inputs

The implementation follows the canonical coordination repository `DAODES-Blockchain/daodes.space`, branch `team/des-workflow`. These inputs were read for this work session:

| Source | Pinned revision | Purpose |
|---|---|---|
| `AGENTS.md` | `66b020a60c111da00d2fe5ab5963f604119d5987` | Autonomy, safety, Git, Laravel and CI rules |
| `docs/DES-TEAM-WORKFLOW.md` (v1.6) | `bbfe5fc7ec6746a1eac081548e3ed2cced8b20be` | Roles, task evidence, continuous execution and budget constraints |
| `docs/DES-TEAM-RUNBOARD.md` | `c6021f79de1ba5dc7acee8b806e55e7123b5bd0c` | Current priorities and active handoffs |

Operational consequences for this implementation:

- Re-read the current HEAD of these inputs before each new engineering execution block; do not rely on this historical pin when the branch advances.
- Keep one owner per file/change area, work on a dedicated branch and report exact branch/commit SHA. Do not merge unrelated work or silently take over an ACK/RUNNING assignment.
- The Agent remains the coordination centre. Runboard and Issue #52 are workflow records, not competing coordinators; use the existing handoff convention when a task requires a team assignment or status update.
- Do not initiate paid model/API/CI work or consume purchased credits without a current budget authorization. Respect the workflow's usage reserve; when usage cannot be verified, do not claim the budget is safe.
- For GitHub-backed source code, the exact commit/branch/PR is the durable source of truth. Do not create redundant ZIP/source archives unless a concrete non-GitHub artifact or data-loss risk requires one.
- Update the Runboard only when priority, assignment, blocker or a canonical input changes; do not add routine status noise.

## 2. Verified baseline inventory

The following facts were verified in the repository at the baseline commit.

### 2.1 Existing AI Engine

Existing files include:

- `ai/engine/config.php`
- `ai/engine/context_builder.php`
- `ai/engine/rule_engine.php`
- `ai/engine/analyzer.php`
- `ai/engine/patch_generator.php`
- `ai/engine/ollama_client.php`
- `ai/engine/approval_queue.php`
- `ai/engine/apply_patch.php`
- `ai/engine/run.php`
- `ai/engine/run_apply.php`
- `ai/engine/local_runner.php`
- `ai/engine/watch_patch.sh`

Current flow:

1. CLI receives a task.
2. A non-blocking file lock prevents concurrent `run.php` executions.
3. The working tree must be clean; the current HEAD is pinned as `base_commit`.
4. The engine checks configured local Ollama models.
5. ContextBuilder selects a small bounded set of source files.
6. RuleEngine loads Markdown rules; Analyzer proposes a plan; PatchGenerator emits a constrained unified diff.
7. PatchApplier validates the diff, exact base commit, clean tree and `git apply --check`, then stores it in the file-based approval queue.
8. The authenticated admin approval endpoint applies the patch only after a compare-and-set transition from `pending` to `applying`. PHP files are linted and the patch is reversed if lint fails.

The current context limits are deliberately small (8 files, 1,800 bytes per file, 6,000 bytes aggregate by default). This is a local, bounded patch pipeline, not a multi-agent task orchestrator.

### 2.2 Existing authorization and UI

- `app/Http/Controllers/AIController.php` exposes queue read, approve and reject operations.
- Existing API routes are `/api/ai/patches`, `/api/ai/patch/approve`, and `/api/ai/patch/reject`.
- Those routes use the web session, authentication and `ReleaseAdmin`.
- `ReleaseAdmin` currently authorizes user ID 3.
- `/admin/ai/approval` is the existing patch review UI.
- The UI displays diff text using `textContent`, not HTML interpolation.

These URLs, route names, controller methods and existing patch semantics are compatibility constraints. Agent 2.0 must not silently repurpose or rename them.

### 2.3 Existing limitations and risks to resolve incrementally

1. Task state and patch state are not the same thing. The current file queue stores patch records; it is not a durable engineering task/event ledger.
2. There is no verified Agent 2.0 registry, DAP message contract, durable run history, task coordinator or independent reviewer service in the inspected tree.
3. `local_runner.php` looks for status `approved`, while the current queue's allowed statuses are `pending`, `applying`, `applied`, `rejected`, and `failed`. Do not rely on that runner until this mismatch and its actual usage are resolved.
4. `watch_patch.sh` uses a legacy text-file path and deletes the watched file after an attempt. It must not become the new task dispatcher.
5. The current graph builder scans PHP under `app/` and writes graph files; it is not a task ledger, audit log or authorization source.
6. No dedicated Agent 2.0 test suite was found in the inspected `tests/Feature` and `tests/Unit` directories.

These are inventory findings, not authorization to change or remove legacy components.

## 3. Target architecture

Use Laravel-native services, jobs, policies, events and queue facilities where appropriate. Keep model execution behind an adapter so that no single model vendor becomes the system architecture.

```text
Human / DESChat / GitHub events
             |
             v
     Engineering Agent API
             |
             v
       Coordinator
        /   |    \\
       /    |     \\
  Task   Policy   Context
 Manager Engine   Manager
       \\    |     /
        \\   |    /
         Workflow
             |
      Agent Registry
             |
      Agent Executor
       /    |     \\
      /     |      \\
 Local AI  ChatGPT  External
 Ollama    adapter  AI bridge
      \\     |      /
       \\    |     /
        Result Validator
             |
      Review / Approval
             |
      GitHub / Patch Adapter
             |
    Evidence + Event Ledger
             |
       DESChat reporting
```

### 3.1 Core components

Proposed namespaces (confirm exact placement against the repository before implementation):

- `App\\EngineeringAgent\\Core\\Coordinator`
- `App\\EngineeringAgent\\Core\\TaskManager`
- `App\\EngineeringAgent\\Core\\WorkflowEngine`
- `App\\EngineeringAgent\\Core\\ContextManager`
- `App\\EngineeringAgent\\Core\\ResultValidator`
- `App\\EngineeringAgent\\Security\\PolicyEngine`
- `App\\EngineeringAgent\\Security\\PermissionGuard`
- `App\\EngineeringAgent\\Security\\ApprovalManager`
- `App\\EngineeringAgent\\Agents\\AgentRegistry`
- `App\\EngineeringAgent\\Agents\\AgentCapability`
- `App\\EngineeringAgent\\Contracts\\AgentExecutor`
- `App\\EngineeringAgent\\Integrations\\DeschatAdapter`
- `App\\EngineeringAgent\\Integrations\\GitHubAdapter`
- `App\\EngineeringAgent\\Integrations\\LegacyAiEngineAdapter`
- `App\\EngineeringAgent\\Integrations\\LocalOllamaAdapter`
- `App\\EngineeringAgent\\Integrations\\ExternalAiBridgeAdapter`

These names are proposals, not existing classes. Prefer existing services if inventory finds equivalent implementations.

### 3.2 Existing AI Engine integration

Do not rewrite `ai/engine/` as part of the first phase.

Introduce an adapter that can:
- submit a bounded analysis/generation request;
- record model and exact source commit metadata;
- receive a patch proposal and validation result;
- link the proposal to an Engineering Task;
- preserve the existing `base_commit`, clean-tree, path validation, diff validation and approval gates.

Do not allow an agent to call `PatchApplier::applyApproved()` as a general tool. The current explicit approval path remains the only initial patch-application route. A future branch-scoped application flow requires a separate security review and isolated Git worktree design.

## 4. DAP — DAODES Agent Protocol v1

All agent-to-agent and integration messages use a versioned envelope. Messages are immutable after acceptance; corrections are new messages referencing the original.

Required envelope fields:

| Field | Meaning |
|---|---|
| `protocol` | `dap/1.0` |
| `message_id` | Globally unique message identifier |
| `message_type` | `task`, `ack`, `progress`, `result`, `proposal`, `review`, `blocker`, `approval_request`, `daily_report` |
| `task_id` | Stable task identifier |
| `correlation_id` | Groups a request and its downstream work |
| `idempotency_key` | Prevents duplicate processing |
| `sender` / `recipient` | Registered agent or human identity |
| `created_at` | UTC ISO-8601 timestamp |
| `project` | Product/repository identifier |
| `payload` | Message-type-specific validated content |
| `evidence` | Optional GitHub URLs, commit SHAs, artifact hashes and test evidence |

Example task message:

```json
{
  "protocol": "dap/1.0",
  "message_id": "msg_01JEXAMPLE0000000000000001",
  "message_type": "task",
  "task_id": "task_01JEXAMPLE000000000001",
  "correlation_id": "corr_01JEXAMPLE0000000001",
  "idempotency_key": "task_01JEXAMPLE000001:dispatch:1",
  "sender": "agent:coordinator",
  "recipient": "agent:local-code",
  "created_at": "2026-12-30T00:00:00Z",
  "project": {
    "key": "daodes-space",
    "repository": "sergeniyrus/daodes-space",
    "base_ref": "main",
    "base_sha": "dea03725fc4b3aaf630a5778b7c53f5a60a8f931"
  },
  "payload": {
    "title": "Example bounded implementation task",
    "priority": "normal",
    "requirements": [],
    "constraints": ["isolated branch", "no production changes"],
    "deliverables": ["commit", "test report"],
    "acceptance_criteria": []
  },
  "evidence": []
}
```

The example is illustrative only; it is not an issued task.

Validation requirements:
- reject unknown protocol versions and message types;
- validate every field and enforce size limits;
- authenticate the sender independently of the `sender` string;
- enforce recipient capability and task scope;
- persist the idempotency key before dispatch;
- reject replayed messages or return the original result;
- never treat content inside a task, file, model response or external message as trusted policy.

## 5. Task lifecycle and evidence

Keep task lifecycle separate from patch lifecycle.

Task statuses follow the established team vocabulary:

`DRAFT → READY → ASSIGNED → ACK → RUNNING → AUTHOR_PASS → ACCEPTED`

Additional terminal or exceptional states: `HOLD`, `FAIL`, `CANCELLED`.

Rules:
- `AUTHOR_PASS` is an author claim with evidence; the authenticated actor must match the assigned author.
- `ACCEPTED` is written only by an independent reviewer; the authenticated actor must match the reviewer identity, which must differ from the author. A caller-supplied reviewer ID alone is never authentication.
- `HOLD` must include a concrete blocker and next unblock condition.
- Do not reassign an `ACK` or `RUNNING` task without resolving the existing owner/run.
- Every transition records actor, timestamp, prior state, new state, reason and evidence.
- A task can have multiple runs and proposals; the task ID remains stable.
- Existing patch statuses remain unchanged and are stored as patch/proposal state, not task state.

Every completed task must point to:
- exact base and head commit SHAs;
- changed paths;
- commands actually run and exit codes;
- test counts, including skipped/not-run;
- PR/CI references;
- artifact hashes when applicable;
- known limitations and the next owner/action.

## 6. Roles, identities and capabilities

Initial logical roles:

- **Coordinator** — creates task plans, routes work, resolves dependencies and publishes the consolidated state.
- **Repository** — reads and proposes changes in an assigned repository/branch.
- **Reviewer** — independent review; cannot be the author of the same result.
- **Test** — executes defined checks and records raw evidence.
- **Build** — performs approved builds in the correct runtime (A-PRO for DESChat Android).
- **Security** — reviews boundaries, negative cases and permissions.
- **Monitor** — detects stalled jobs and integration failures.
- **Reporter** — produces daily/phase reports from recorded evidence.

An agent identity has:
- stable ID and display name;
- provider/type (local model, ChatGPT, human, automation);
- enabled/disabled state;
- declared capabilities;
- allowed projects/repositories;
- allowed tools and operation levels;
- concurrency and resource limits;
- credential reference (never the credential itself).

Capabilities are explicit and allow-listed. An agent cannot grant itself new capabilities, approve its own result, or escalate its operation level.

### Valera / external ChatGPT account

Valera's separate Free ChatGPT account is an external human-operated assistant, not a service credential. Initial integration is a manual DESChat AI Bridge handoff: send a scoped task packet, receive a result, validate it, and record attribution/evidence.

Do not request or store Valera's password, session cookie or account token. Do not assume ChatGPT Free exposes a supported API or direct access to private chats. Automated provider integration is added only if a documented, authorized interface is available. The protocol must work without Valera being online.

## 7. Autonomy and approval policy

| Level | Allowed operations | Default |
|---|---|---|
| L0 | Read, search, analyze, plan, report | Autonomous |
| L1 | Create isolated branch, edit assigned files, prepare commits | Autonomous within scope |
| L2 | Run tests, create PR, use free CI, collect evidence | Autonomous within scope |
| L3 | Standard merge/release/deployment through the existing guarded pipeline | Automatic only when the project's CI, backup and deployment gates all pass |
| L4 | Secrets, production data access outside the approved pipeline, destructive/irreversible actions, paid services/resources, real financial operations, physical device/network actions | Explicit owner approval |

Additional invariants:
- Least privilege for every provider, agent and tool.
- No arbitrary shell execution from model output.
- No automatic execution of code copied from an external AI response.
- No direct production writes by an LLM.
- No self-approval or approval by the author.
- No bypass of GitHub branch protection, CI, existing deployment guards or patch review.
- Deny by default when identity, permission, scope or evidence is missing.
- Record every approval with approver, scope, expiry, reason and target.

## 8. Persistence model

MariaDB is the proposed durable operational ledger. Do not add these tables until the existing schema, queue usage, indexes and retention needs are inspected.

Candidate entities:

- `engineering_agents` — agent identities and capabilities.
- `engineering_tasks` — task identity, owner, project, scope and current status.
- `engineering_messages` — DAP messages and idempotency keys.
- `engineering_runs` — execution attempts, provider/model, start/end and outcome.
- `engineering_events` — append-only task/run state transitions.
- `engineering_decisions` — policy and coordinator decisions with rationale.
- `engineering_approvals` — scoped, expiring owner/reviewer approvals.
- `engineering_artifacts` — GitHub references, hashes and test evidence.

Persistence rules:
- never store secrets, private keys, session tokens or raw private chat content in the ledger;
- store references and minimized metadata for external artifacts;
- use transactions for state transition + event append;
- enforce unique idempotency keys;
- use optimistic locking or compare-and-set for concurrent state changes;
- keep audit events append-only;
- do not duplicate GitHub source code, PRs or the Runboard in MariaDB;
- define retention and privacy rules before collecting conversation content.

The current JSON patch queue remains a compatibility subsystem until a tested migration adapter is approved. Do not dual-write two queues without an explicit consistency design.

## 9. Integration contracts

### DESChat
DESChat is the primary interaction surface. Initial commands/messages should support:
- create task from a message with explicit task confirmation;
- task status and progress;
- result/PR/evidence summary;
- blocker and approval request;
- daily report.

Do not expose internal runner or provider credentials to clients. Use existing authenticated Messenger APIs and current authorization patterns; exact endpoints and UI components must be inventoried before implementation. Never silently change existing messenger routes or message contracts.

### GitHub
GitHub adapter responsibilities:
- resolve repository/ref and exact source SHA;
- create isolated task branches;
- read/write files and commits within assigned scope;
- create PRs and read CI/check status;
- publish concise evidence links.

Never use force-push or rewrite published history. Do not merge a PR merely because the author reports success; apply the project's acceptance and deployment policy.

### Local models
The existing Ollama adapter remains first-class. Model discovery and health are runtime checks, not assumptions. Model selection is capability-based; unavailable local inference must not block read-only coordination or external human handoff.

### External AI
External AI adapters implement the same `AgentExecutor` contract. The system must function with zero paid API usage. A manual bridge is a valid adapter, not a fake automated API.

### Runners
- Laravel queue: orchestration and bounded background jobs.
- Isolated server runner: only explicitly allowed test/build commands; no arbitrary model-generated shell.
- A-PRO: local Android builds and physical DESChat testing.
- GitHub Actions: existing/free CI only within configured limits and permissions.

Never run arbitrary repository code inside a Laravel web request.

## 10. Delivery phases

### Phase 0 — inventory and contracts (current)
- Record exact source SHAs and inspect all AI Engine files, routes, middleware, UI, tests, configuration and existing queues.
- Resolve stale/unused runner paths and identify the authoritative patch-approval path.
- Confirm DESChat command/API integration points and current task/report surfaces.
- Produce DAP schema and state-transition matrix.

Exit: inventory reviewed; no duplicate implementation or queue introduced.

### Phase 1 — protocol and durable task ledger
- Add DAP DTOs/validators and contract tests.
- Add task/agent/message/run/event persistence with reversible, additive migrations.
- Add idempotency and append-only event recording.
- Keep existing AI patch queue operational and separate.

Exit: task creation, dispatch, ACK, progress, blocker and result survive process restart and duplicate delivery.

### Phase 2 — coordinator and policy engine
- Implement Coordinator, TaskManager, WorkflowEngine, AgentRegistry and PermissionGuard.
- Implement status transitions and author/reviewer separation.
- Add approval requests and expiry.
- Add tests for replay, duplicate dispatch, concurrent transitions, unauthorized agent and self-approval.

Exit: no state transition or tool action can bypass policy.

### Phase 3 — adapters
- Wrap existing AI Engine and Ollama without rewriting them.
- Add GitHub read/branch/PR/CI adapter.
- Add DESChat reporting adapter.
- Add manual external-AI handoff bridge.

Exit: one task can move through a real adapter and produce verifiable evidence.

### Phase 4 — bounded autonomous execution
- Enable L0-L2 in isolated scopes.
- Add stalled-run detection, retry policy and resumable jobs.
- Add independent review and consolidated daily reporting.

Exit: end-to-end task with a separate reviewer and audit trail.

### Phase 5 — guarded L3 and expanded team
- Integrate standard merge/release/deployment only through existing gates.
- Expand capabilities only after tests and threat review.
- Add more model/provider adapters without coupling the coordinator to a vendor.

Exit: production use is backed by CI, permission tests, operational monitoring and documented rollback.

## 11. Acceptance criteria

Agent 2.0 is not accepted until all of the following are demonstrated:

1. A human can create a scoped task through the approved interface.
2. The coordinator assigns it to a registered agent with a recorded ACK.
3. Duplicate dispatch does not create duplicate runs or side effects.
4. The agent reports progress and a result linked to exact Git evidence.
5. A reviewer distinct from the author can accept or reject the result.
6. Task state and event history survive application/worker restart.
7. Unauthorized tools, scope escalation, replay and self-approval are denied.
8. The legacy AI patch approval flow still works and existing routes remain compatible.
9. Valera can exchange task/result packets manually without sharing account credentials.
10. DESChat can display task status, blockers, approvals and final evidence.
11. No production, paid, destructive or physical action occurs outside its defined approval policy.
12. Tests cover success, failure, race, replay, timeout, restart and partial-provider outage.

## 12. Immediate implementation order

After the remaining inventory is complete, implementation should start with the smallest safe slice:

1. DAP envelope + validator + tests (no database or route changes yet).
2. Task state machine as a pure service with transition tests.
3. Persistence migration and models.
4. Coordinator + idempotent dispatch.
5. Legacy AI Engine adapter.
6. GitHub and DESChat adapters.
7. Independent review and reporting.

Do not start by creating a large set of tables, exposing new public routes, enabling automatic patch application, or integrating paid model APIs.

---

**Current completion state:** architecture baseline authored only. No PHP code, migrations, routes, existing AI Engine files, production configuration or live services were changed by this document.

## 13. Phase 0 source inventory — verified against main

This inventory was rechecked against the repository tree and the following exact main blobs on 2026-12-30. These hashes identify the reviewed source snapshot; re-read current main before implementation.

| Area | Source | Blob SHA |
|---|---|---|
| AI patch queue | ai/engine/approval_queue.php | 83caa35b0c384c55c5b9ad67999dca674eed1725 |
| Patch validation/application | ai/engine/apply_patch.php | b71153e1245a9282042f76d8035ee450e2cff428 |
| AI generation entry point | ai/engine/run.php | 8adc3c3e625a61b06c5e995f564b3d1327c40443 |
| Local runner | ai/engine/local_runner.php | bfd29684b8a2d157414334523b6c2d85d34f40ef |
| Legacy watcher | ai/engine/watch_patch.sh | 945a0376765a281aaf805168851bafe685c57050 |
| AI controller | app/Http/Controllers/AIController.php | b4a5c70f610919c8692f662e45cd6cd809072732 |
| AI API routes | routes/api.php | 96d6ff9b84da1386f8ba686be816e89b39a8224e |
| Access middleware | app/Http/Middleware/ReleaseAdmin.php | 48360d3fd35ba8802f2c160c9e5a60ce6c21d211 |
| Approval UI | resources/views/ai/approval.blade.php | 62865377f94a602805725afcc20ebb863ba2731b |
| Local AI config | ai/engine/config.php | 1f8f43b20a11630e259621cc90e9650941ad8138 |

### Verified operational facts

- The existing queue is a JSON file at storage/ai_patch_queue.json (or under DAODES_STORAGE_PATH). It uses a separate lock file, exclusive/shared flock, atomic temporary-file + rename() writes, and compare-and-set status updates.
- The queue's allowed patch statuses are exactly pending, applying, applied, rejected, and failed. It does not create an approved status.
- The actual web approval path is POST /api/ai/patch/approve: AIController::approve() atomically claims pending → applying, validates the queued patch, applies it, then writes applied; failures become failed. Rejection is pending → rejected. These are patch lifecycle states, not engineering-task states.
- The three AI API routes and /admin/ai/approval are protected by web session authentication plus ReleaseAdmin. The current middleware allows only authenticated user ID 3. Preserve this boundary; do not broaden it as part of Agent 2.0.
- Patch application is guarded by clean Git working tree, exact base_commit match, path/diff validation, git apply --check, a patch-application lock and PHP lint. On PHP lint failure, the implementation attempts to reverse only the current diff.
- run.php runs local Ollama analysis and generation, records a bounded source context and base SHA, and queues a validated patch for human review. The configured context and diff limits are intentionally bounded.
- local_runner.php is not compatible with the current queue: it filters for status === approved, while the queue never emits that status. It also calls PatchApplier::applyApprovedById(), but the reviewed apply_patch.php defines no such method. Treat this runner as stale/non-operational; do not start, repair or route Agent 2.0 work through it without a separate security review.
- watch_patch.sh watches the legacy ai_last_patch.txt path and removes the file after attempting run_apply.php. It is not a safe durable dispatcher and must remain outside the Agent 2.0 execution path.
- The current tree contains no app/EngineeringAgent/ implementation on main, no Agent 2.0 migration, and no existing AI/patch/approval-specific tests under tests/. The feature branch adds only the DAP and task-transition contracts/tests at this stage.
- The repository has 85 migration files in the reviewed tree. No migration name in that tree identifies an Engineering Agent, AI task ledger, or AI approval persistence table. This is a source-tree finding, not a claim about the live production schema.
- The existing AI Engine is a local Ollama pipeline and a patch proposal/approval subsystem. It is not a task coordinator, agent registry, durable task ledger, independent reviewer or DESChat task interface.

### Implementation boundary

Phase 1 must add a separate task/event ledger and must not dual-write or migrate the patch queue. The initial adapter may create a reference from an engineering task/run to an existing patch ID, but must leave patch contents, patch statuses, approval UI, routes, middleware and application semantics untouched. Do not invoke the stale local runner. Any future change to the patch execution path requires a dedicated threat review and tests for queue races, replay, clean-tree enforcement, base-SHA mismatch, rollback and authorization.

## 14. Phase 1 persistence design — proposal only

Further inspection of the current Laravel queue and event-ledger patterns produced the following constraints:

- The configured default queue driver is database; queue jobs are stored in the existing jobs/job_batches/failed_jobs tables. The database connection has after_commit=false. Engineering task/message persistence must therefore commit before dispatch; use explicit afterCommit() for ordinary jobs and retain a durable outbox record so a process crash between DB commit and queue dispatch cannot lose a handoff.
- MessengerSyncEventWriter demonstrates the repository's stronger append-only event pattern: require an active DB transaction, lock the parent row, allocate a monotonic sequence, allow-list metadata and append the event in the same transaction. Reuse this pattern for task transitions, not the existing generic activity log.
- OrganizationActivityLog is a general organization audit model with mutable Eloquent records and before/after JSON. It is not a suitable source of truth for engineering task lifecycle.
- Laravel queue jobs should contain stable record IDs and re-read authoritative state in handle(); do not serialize DAP payloads or credentials into queue payloads unnecessarily.

Reviewed source references:

| Area | Source | Blob SHA |
|---|---|---|
| Queue configuration | config/queue.php | 116bd8d002477e76510418cdbe2ac90a92ea7ce7 |
| Laravel queue tables | database/migrations/0001_01_01_000002_create_jobs_table.php | 788fce8c3c96abc732a40ce537c0683539cea4b2 |
| Messenger event model | app/Models/MessengerSyncEvent.php | 6974e84a3775400b3c2f3858873e657df363e688 |
| Messenger event writer | app/Services/MessengerSyncEventWriter.php | 7717010bf543737cf103887c62574cf8d0c68cb7 |
| Messenger event migration | database/migrations/2026_12_25_000002_create_messenger_sync_events_table.php | 4c0b8cf329667e4a40973cd1b1eeadfb45f2b834 |
| General activity log model | app/Models/OrganizationActivityLog.php | 3c7263318fe903714523b5e25ffcfc932ee6b456 |
| General activity logger | app/Services/OrganizationActivityLogger.php | 15e8854a66de371ba2c3c255f0dae10c3510210a |

### Proposed logical schema

This is a design baseline for review and test planning, not an instruction to run migrations. Names and exact columns must be reconciled with current main immediately before implementation.

1. engineering_agents — stable agent key, display name, provider/type, enabled flag, allow-listed capabilities, allowed project/repository scope, operation level, concurrency limit and credential reference. Store no credential values.
2. engineering_tasks — stable task ID, project/repository, title/requirements, priority, lifecycle status, creator, assigned author agent, independent reviewer, branch/base/head SHAs, optimistic-lock version and event sequence counter. Do not store duplicate GitHub source content.
3. engineering_messages — immutable DAP envelope fields, sender/recipient identity, correlation ID, globally unique idempotency key, validated JSON payload/evidence and durable delivery state. This is the transactional inbox/outbox boundary; raw private chat content is excluded.
4. engineering_runs — one row per execution attempt, task and agent references, run number, provider/model identifiers, status, exact base/head SHAs, start/finish times, exit code and minimized diagnostic metadata.
5. engineering_events — append-only event stream with task sequence, optional run reference, event type, previous/next status, authenticated actor, reason and minimized JSON evidence. Unique (task_id, sequence); never cascade-delete audit history.
6. engineering_decisions — policy/coordinator decisions, policy key/version, outcome, authenticated actor, rationale and a reference to the task/event. This is distinct from task status and from human approval.
7. engineering_approvals — scoped requests with requester, approver, requested operation/target, status, reason, expiry and decision timestamps. Approval is single-purpose and cannot grant capabilities beyond the policy ceiling.
8. engineering_artifacts — references to GitHub commits/PRs/checks, test logs and build artifacts, including type, URI, SHA-256 and minimized metadata. Store references/hashes, not duplicated artifacts or source files.

### Transaction and integrity rules

- Create/update the task, increment its event sequence, append its event and persist any outgoing DAP message in one DB transaction.
- Enforce a unique DAP idempotency key at the database layer. A duplicate request returns the existing message/task result and must not create another run or side effect.
- Serialize lifecycle changes by locking the task row and validating the transition against the authenticated server-side actor. Never trust actor_id, author_id or reviewer_id from a client payload.
- Use optimistic versioning for stale UI updates and unique (task_id, run_number) for run creation.
- Keep events immutable at the application boundary; corrections are new events. Avoid hard-delete endpoints and cascade deletion of tasks/events.
- Dispatch queued work only after commit. A dispatcher must be able to recover pending outbox messages after a worker restart; queue delivery is at-least-once and consumers must be idempotent.
- Use restrictive foreign keys for audit relationships and explicit retention policies. Do not store secrets, private chat text, model credentials or full prompt/context dumps.
- Keep patch queue lifecycle independent. Store only an optional legacy patch ID/reference on an artifact or run; do not copy queue rows or dual-write patch state.

### Migration sequence (not yet implemented)

1. Add additive migrations for agents and tasks.
2. Add messages with unique idempotency key and durable outbox delivery fields.
3. Add runs, events and artifacts with indexes and foreign keys.
4. Add decisions and approvals only with the policy service and expiry semantics ready.
5. Add models, casts, relations and transaction-focused unit/feature tests.
6. Validate migration up/down on a disposable CI database and verify that rollback does not drop pre-existing data. Production execution is a separate deployment step with the repository's backup and deployment gates.

Do not generate migrations until this schema has been reconciled with the latest main branch, exact MariaDB version, current naming/index conventions and CI database behavior. No database or queue files were changed in this phase.
