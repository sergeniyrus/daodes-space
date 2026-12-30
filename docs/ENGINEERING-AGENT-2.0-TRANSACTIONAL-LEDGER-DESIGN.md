# Engineering Agent 2.0 — transactional task ledger and run admission

Дата: 30.12.2026  
Статус: **architecture proposal / pre-implementation review**. No migrations or runtime changes are authorized by this document.

## 1. Purpose and non-goals

This document defines the database-level guarantees required before implementing task assignment, run admission, recovery, and DAP delivery.

The ledger is a new source of truth for engineering work. It is separate from the legacy AI patch queue and must not dual-write into, reinterpret, or bypass that queue.

This phase does not:
- create or alter database tables;
- add routes, public APIs, credentials, workers, or UI;
- enable external agents or issue tokens;
- change production, secrets, the legacy patch approval path, or existing Messenger routes;
- claim that the manual DAP bridge is an authenticated network connection.

## 2. Required invariants

1. **One authoritative task state.** Every status change is made by a domain service using a server-authenticated actor.
2. **Atomic task mutation.** Task row update, version increment, event sequence increment, immutable event append, DAP outbox insert, and any run state change commit or roll back together.
3. **No self-review.** Author and reviewer are distinct stable identities. The reviewer must be independently authorized and cannot be supplied by an untrusted message.
4. **No concurrency oversubscription.** A run slot is claimed under a lock shared by every run-admission path for that agent.
5. **Idempotent ingress.** A duplicate authenticated sender + idempotency key cannot create a second message, state transition, run, or outbox delivery.
6. **Recoverable delivery.** A committed outbox item remains discoverable after process termination; dispatch is at-least-once and consumers are idempotent.
7. **Recoverable execution.** A worker crash cannot leave a run consuming a slot forever; leases and heartbeats permit safe recovery.
8. **Append-only audit.** Events and decisions are not updated or hard-deleted as part of normal task lifecycle.
9. **Fail closed.** Missing actor, scope, policy, evidence, approval, or inconsistent version means no mutation.
10. **Legacy isolation.** The old patch queue retains its own existing approval semantics and is not used as the new task ledger.

## 3. Proposed relational model

Names below are proposed, not existing tables. Exact column types, indexes, foreign keys, retention, and migration ordering require a separate reviewed migration plan.

### engineering_agents

Stable registered identities and policy limits.

- id: primary key
- agent_key: unique stable identifier, e.g. `agent:partner-assistant`
- display_name
- provider
- enabled
- capabilities: normalized child table preferred over opaque JSON
- allowed project/repository scopes: normalized child tables preferred
- operation_level
- max_concurrency
- credential_reference: nullable opaque reference only; never a secret
- created_at / updated_at

Do not treat provider=`chatgpt` as authentication. For manual M0, enabled registration is an administrative record only; sender identity is confirmed out-of-band. For M1, identity must resolve from a verified credential/signature before a message is attributed to this row.

### engineering_tasks

Current task projection with optimistic version and monotonic event cursor.

- id: stable task ID
- project_key, repository
- title, requirements (bounded, minimized JSON/text)
- priority, status
- created_by_agent_id / created_by_human_id (one authoritative actor representation)
- author_agent_id, reviewer_agent_id
- base_ref, base_sha, head_ref, head_sha
- version: integer incremented on every accepted mutation
- event_sequence: integer incremented for every appended task event
- created_at / updated_at / closed_at

Required constraints:
- unique stable task ID;
- author and reviewer cannot be the same identity (service policy plus DB check where practical);
- foreign keys use RESTRICT/NO ACTION, never cascading audit deletion;
- index status + updated_at for operational queues.

### engineering_messages

Immutable validated DAP ingress/egress records.

- id
- message_id (unique)
- task_id
- correlation_id
- sender_agent_id / sender_human_id / system_actor (one resolved identity)
- recipient_agent_id / recipient_human_id / system target
- message_type
- protocol_version
- payload_json (strict size cap, secrets/credentials forbidden)
- evidence_json (allow-listed references and hashes only)
- idempotency_key
- direction (inbound/outbound)
- delivery_state and timestamps for transport bookkeeping

Idempotency uniqueness must be scoped to the authenticated sender, e.g. unique(sender identity, idempotency_key). Never use the untrusted `sender` string inside a manual JSON envelope as proof of identity. For M0, a human operator attests the source via the agreed private channel. For M1, derive sender from verified transport credentials, then compare it to the envelope claim.

### engineering_runs

One row per execution attempt.

- id
- task_id, agent_id
- run_number (unique per task)
- status
- base_sha, head_sha
- started_at, heartbeat_at, lease_expires_at, finished_at
- exit_code
- minimized_diagnostics
- created_at / updated_at

Define the active status allow-list centrally (e.g. CLAIMED, RUNNING, REPORTING). Terminal states do not consume slots. Do not rely on arbitrary string comparisons duplicated across jobs.

### engineering_events

Append-only task audit stream.

- id
- task_id
- sequence
- event_type
- from_status, to_status
- authenticated_actor reference
- run_id nullable
- reason
- minimized_evidence_json
- created_at

Constraints:
- unique(task_id, sequence);
- no update/delete permission for application runtime identity;
- event append occurs while the parent task row is locked;
- sequence is read from the locked task projection and incremented in the same transaction.

### engineering_decisions and engineering_approvals

Keep policy decisions and privileged approvals distinct from task events.

- decision: policy version, outcome, authenticated actor, rationale, task/event reference;
- approval: requested operation, exact target/scope, requester, approver, status, expiry, timestamps, policy version.

A credential reference or a client-supplied `approved=true` is never proof of approval. L4 stays fail-closed until a trusted persisted approval verifier exists.

### engineering_outbox

Durable delivery intent committed with the task mutation/event.

- id
- message_id / event_id
- destination identity or transport
- payload reference (prefer message row ID rather than duplicated payload)
- status: PENDING, PROCESSING, DELIVERED, DEAD
- attempts
- available_at
- locked_until
- last_error_code (sanitized, bounded)
- created_at / updated_at / delivered_at

Constraints:
- unique(message_id, destination);
- index(status, available_at, locked_until);
- no secrets in error text.

### engineering_artifacts

References to existing GitHub/CI/build artifacts, not copies of source.

- id
- task_id, run_id nullable
- artifact_type
- uri
- commit_sha / sha256
- metadata_json allow-list
- created_at

Use exact immutable commit/check/artifact references. Do not store duplicate APK/source blobs in the ledger.

## 4. Transaction and lock protocol

All writers must use the same domain services and lock order. Direct model writes from controllers, jobs, or adapters are prohibited.

### Assignment

Within one database transaction:

1. Resolve the authenticated actor on the server and verify assignment permission.
2. Lock required agent rows in deterministic sorted agent-key order.
3. Lock the task row with `SELECT ... FOR UPDATE`.
4. Check expected task version and current status; stale version returns a conflict without mutation.
5. Run `TaskAssignmentPolicy` against server-loaded identities and exact project/repository/operation levels.
6. Set author/reviewer, transition task to ASSIGNED, increment version and event_sequence.
7. Append assignment event and outbound DAP task message; insert outbox row.
8. Commit. Dispatch only after commit; the outbox poller repairs missed dispatches.

No network request, model call, GitHub call, or slow external operation occurs while DB locks are held.

### Atomic run-slot claim

The pure `AgentRunAdmissionPolicy` is only a preflight. It is not a lock.

For every run admission, one transaction must:

1. Lock the agent row using `FOR UPDATE`. This is the serialization point for all admissions for this agent.
2. Lock the task row using the globally documented lock order. If an operation needs multiple agent rows, lock them sorted first, then task rows sorted.
3. Verify task is assigned/ACKed and expected task version/run state still matches.
4. Count active runs for that agent using the canonical active-status allow-list, after acquiring the agent lock.
5. Compare count with max_concurrency. Because all admissions for this agent serialize on the same agent row, two concurrent claimers cannot both consume the last slot.
6. Insert run with next run_number and a bounded lease; transition task as specified; append event and outbox item in the same transaction.
7. Commit, then dispatch the worker.

Do not implement this as `COUNT(*)` followed by INSERT without the agent-row lock. A unique index on (agent_id, status) is not a substitute for a count-based concurrency cap greater than one.

### Heartbeat and lease renewal

- Worker heartbeats are authenticated by the run's server-issued execution identity, not task payload.
- Renewal locks the run row, verifies it is still active and lease has not been superseded, then extends lease within a configured maximum.
- Heartbeats do not mutate task status or event sequence unless the product explicitly needs an audit event; avoid high-volume event noise.
- A late heartbeat cannot resurrect a terminal/recovered run.

### Stale-run recovery

A scheduled recovery job selects expired candidates in bounded batches. It must re-lock each run and re-check status, heartbeat, and lease inside a transaction before marking it LOST/FAIL. It then appends the event and outbox item atomically. A stale snapshot alone is not enough to terminate a run.

The recovery path must use the same task/agent/run lock order as admission and status mutation. It must not delete the run. Terminal status releases the concurrency slot by definition.

## 5. Transactional outbox and delivery

The database transaction writes the outgoing message and outbox row together with the task event. Dispatch after commit is an optimization, not the durability guarantee.

A poller:
1. Claims due PENDING rows in a short transaction with a bounded lease.
2. Sends outside the transaction.
3. Marks delivered only after transport success.
4. On failure, increments attempts and schedules bounded exponential backoff with jitter.
5. Marks DEAD after a policy-defined attempt/age ceiling and emits an operational alert/event without exposing payload secrets.

If the process crashes after remote delivery but before marking DELIVERED, the message may be delivered again. Therefore each receiver must deduplicate by immutable message ID/idempotency key. Exactly-once network delivery is not promised.

For MariaDB, `FOR UPDATE SKIP LOCKED` may be used only after confirming the deployed MariaDB version and behavior in integration tests. A portable alternative is an atomic conditional claim with a short lease and affected-row check. Do not hold DB locks across network I/O.

## 6. Isolation, retries, and deadlocks

- Use explicit transactions and a bounded retry policy for deadlocks/serialization conflicts.
- Keep a single lock order across assignment, admission, completion, recovery, and cancellation.
- Lock only rows needed for the transition; never lock a whole queue during model execution.
- Re-check task version, actor, scope, status, run lease, and idempotency after every retry.
- A retry must reuse the same idempotency key and stable operation ID; it must not mint a second logical run.
- Optimistic version conflicts are domain conflicts, not blind retry loops.
- Unique-constraint violations on message idempotency are resolved by loading and returning the already accepted message/result, not replaying side effects.

## 7. Data minimization and security

- Store only engineering metadata needed for audit and recovery.
- Do not persist prompts, complete chat transcripts, credentials, cookies, private keys, `.env`, production dumps, or user content.
- Bound DAP envelope and evidence size before persistence; validate JSON shape and allowed keys.
- Evidence URLs must be HTTPS and must not embed credentials or private query tokens.
- Store credential references only; resolve secrets through an approved secret manager at execution time.
- Separate manual M0 attribution from cryptographic M1 authentication in both schema and UI.
- Restrict DB grants so runtime can insert events but cannot update/delete them; migrations/admin maintenance use a separate role.
- Retention and privacy deletion policy must preserve legally required audit integrity without retaining unnecessary personal data.

## 8. Required integration and concurrency tests before implementation is accepted

### Assignment
- Two simultaneous assignment attempts against the same task/version: exactly one succeeds.
- Duplicate DAP task message with same authenticated sender/idempotency key: one logical assignment.
- Author/reviewer same identity, disabled agent, missing capability, project/repository mismatch, operation-level mismatch: no writes.
- Stale expected version: conflict, no event/outbox side effect.
- Failure injected between task update, event insert, message insert, and outbox insert: transaction rolls all back.

### Run admission
- max_concurrency=1, two concurrent claims: exactly one active run.
- max_concurrency=N, N+1 simultaneous claims: at most N active runs.
- Different agents can claim independently.
- Retry of the same claim operation does not create another run number.
- Task cancellation/hold racing with run admission yields one valid serialized outcome.
- Agent disabled or scope changed before claim: no run created.

### Recovery and delivery
- Expired lease with no heartbeat: run transitions terminal and slot becomes available.
- Heartbeat racing with recovery: exactly one outcome; no resurrection.
- Crash after outbox commit before dispatch: poller delivers.
- Crash after remote send before local delivered mark: duplicate is deduplicated.
- Retry/backoff and DEAD handling do not lose the event.
- Event sequence remains gap-free and unique per task under concurrent mutations.

### MariaDB-specific
- Run the concurrency suite against the deployed MariaDB major/minor version, not SQLite alone.
- Verify transaction isolation, row-lock behavior, unique constraints, JSON handling, and chosen outbox claim strategy.
- Include at least one multi-connection integration test; sequential unit tests do not prove race safety.

## 9. Implementation gates

1. Architecture review of this document and exact schema/index proposal.
2. Approve actor identity model for human, local agent, external agent, and system jobs.
3. Approve retention/privacy and operational alert policy.
4. Implement migrations in a dedicated commit, with rollback plan and no destructive changes.
5. Implement repositories/domain services with transaction/lock protocol.
6. Add multi-connection MariaDB integration tests and fault-injection tests.
7. Only then add authenticated DAP relay, credentials, UI, and delivery workers.
8. Keep external ChatGPT Free integration at manual M0 until an officially supported automated transport is available.

## 10. Current implementation boundary

Existing code currently provides validated DAP envelope parsing, agent identity/capability/scope checks, pure assignment policy, pure run-admission preflight, and task transition rules. Those are useful domain guards but **do not** provide database atomicity, authenticated external transport, persistent task/event history, leases, or delivery recovery.

This proposal deliberately stops before migrations and runtime wiring. A green CI run for the current PR validates the existing code/tests; it does not validate these future database guarantees.
