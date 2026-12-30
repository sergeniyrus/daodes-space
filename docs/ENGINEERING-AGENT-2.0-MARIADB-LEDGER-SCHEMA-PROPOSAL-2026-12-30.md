# Engineering Agent 2.0 — MariaDB ledger schema proposal

**Date:** 2026-12-30  
**Status:** DESIGN PROPOSAL — no migration/runtime implementation  
**Parent architecture:** PR #244, commit `598787ad9f691458be798cbe64712153455b92f3`  
**Target database:** deployed MariaDB 11.8.x / InnoDB  
**Purpose:** exact schema review before any migration is authorized.

## 1. Decisions and constraints

This proposal turns the transactional-ledger architecture into a concrete relational model. It does not create tables or change application behavior.

Non-negotiable constraints:

- The new engineering ledger is separate from the legacy AI patch queue and its approval routes.
- No dual-write to `storage/ai_patch_queue.json` or `DAODES_STORAGE_PATH`.
- No secrets, API keys, access tokens, private keys, Seed phrases, chat message content, raw prompts or provider payloads in the ledger.
- Agent credentials are referenced by opaque secret-manager/config references only.
- Events are append-only; task status is a current projection, not the audit history.
- Every task mutation, event sequence increment, event append and outgoing DAP message insert occurs in one DB transaction.
- Queue dispatch is recoverable through a transactional outbox; jobs carry stable IDs and re-read authoritative DB state.
- All foreign keys use restrictive deletion semantics unless explicitly documented otherwise.
- MariaDB/InnoDB is the concurrency authority. Application-level checks without row locks/unique constraints are insufficient.

## 2. Identifier and type conventions

- Task/message/run/event/approval/artifact IDs: ULID stored as `CHAR(26) CHARACTER SET ascii COLLATE ascii_bin`.
- Agent IDs and authenticated user IDs: unsigned BIGINT, matching existing Laravel `id()` / `foreignId()` conventions.
- Protocol and state values: `VARCHAR` with application enum validation. Avoid MariaDB `ENUM` so protocol evolution does not require table rebuilds.
- JSON: Laravel `json()` / MariaDB JSON alias, only for bounded, schema-validated non-secret metadata and DAP payloads.
- Hashes: fixed `BINARY(32)` for SHA-256 values; never store the unhashed idempotency secret.
- Timestamps: UTC `DATETIME(6)`; application connections must use UTC.
- Engine: InnoDB; utf8mb4 for human-readable fields.

## 3. Proposed DDL

The following is review SQL, not a migration. Exact names and FK targets must be checked against the live schema before implementation.

### 3.1 engineering_agents

```sql
CREATE TABLE engineering_agents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    agent_key VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    agent_type VARCHAR(40) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    provider_key VARCHAR(60) NULL,
    model_key VARCHAR(100) NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    capabilities JSON NOT NULL,
    project_scopes JSON NOT NULL,
    repository_scopes JSON NOT NULL,
    operation_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_concurrency SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    credential_ref VARCHAR(190) NULL,
    config_version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY engineering_agents_key_unique (agent_key),
    KEY engineering_agents_admission_idx (enabled, operation_level, agent_type),
    CONSTRAINT engineering_agents_level_check CHECK (operation_level BETWEEN 0 AND 4),
    CONSTRAINT engineering_agents_concurrency_check CHECK (max_concurrency BETWEEN 1 AND 32)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes:
- `credential_ref` is a reference such as a secret-manager key name, not a credential.
- Capabilities and scopes are validated against strict application schemas; JSON is not a permission language.
- Disabling an agent prevents new run admission; it does not erase its past runs/events.

### 3.2 engineering_tasks

```sql
CREATE TABLE engineering_tasks (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    project_key VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    repository_full_name VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    title VARCHAR(240) NOT NULL,
    requirements MEDIUMTEXT NOT NULL,
    priority SMALLINT NOT NULL DEFAULT 100,
    status VARCHAR(32) NOT NULL DEFAULT 'DRAFT',
    created_by_user_id BIGINT UNSIGNED NULL,
    author_agent_id BIGINT UNSIGNED NULL,
    reviewer_agent_id BIGINT UNSIGNED NULL,
    branch_name VARCHAR(190) NULL,
    base_sha CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL,
    head_sha CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL,
    version BIGINT UNSIGNED NOT NULL DEFAULT 1,
    event_sequence BIGINT UNSIGNED NOT NULL DEFAULT 0,
    accepted_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY engineering_tasks_status_priority_idx (status, priority, created_at),
    KEY engineering_tasks_repo_status_idx (repository_full_name, status, updated_at),
    KEY engineering_tasks_author_idx (author_agent_id, status),
    KEY engineering_tasks_reviewer_idx (reviewer_agent_id, status),
    CONSTRAINT engineering_tasks_creator_fk FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_tasks_author_fk FOREIGN KEY (author_agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_tasks_reviewer_fk FOREIGN KEY (reviewer_agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_tasks_distinct_reviewers_check CHECK (
        author_agent_id IS NULL OR reviewer_agent_id IS NULL OR author_agent_id <> reviewer_agent_id
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes:
- `requirements` is engineering task specification, not user chat content or agent hidden reasoning.
- Repository/branch/SHA values are references only; source remains GitHub.
- A task is never hard-deleted as a normal lifecycle action.

### 3.3 engineering_runs

```sql
CREATE TABLE engineering_runs (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    task_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    agent_id BIGINT UNSIGNED NOT NULL,
    run_number INT UNSIGNED NOT NULL,
    status VARCHAR(24) NOT NULL,
    provider_key VARCHAR(60) NULL,
    model_key VARCHAR(100) NULL,
    base_sha CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL,
    head_sha CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL,
    lease_owner VARCHAR(120) NULL,
    lease_expires_at DATETIME(6) NULL,
    heartbeat_at DATETIME(6) NULL,
    started_at DATETIME(6) NULL,
    finished_at DATETIME(6) NULL,
    exit_code INT NULL,
    diagnostic_code VARCHAR(80) NULL,
    diagnostic_summary VARCHAR(500) NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY engineering_runs_task_number_unique (task_id, run_number),
    UNIQUE KEY engineering_runs_id_task_unique (id, task_id),
    KEY engineering_runs_agent_status_lease_idx (agent_id, status, lease_expires_at),
    KEY engineering_runs_task_status_idx (task_id, status),
    CONSTRAINT engineering_runs_task_fk FOREIGN KEY (task_id) REFERENCES engineering_tasks(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_runs_agent_fk FOREIGN KEY (agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes:
- Avoid a generated/partial unique index for “one active run” because MariaDB partial-index semantics are not portable. Claim slots by locking the agent row and counting active statuses in the same transaction.
- `diagnostic_summary` must be minimized and scrubbed. Never put full stdout/stderr, prompts or secrets here.
- Leases allow recovery after a worker crash; expiry does not itself mean a task is accepted or failed.

### 3.4 engineering_messages (DAP inbox/outbox)

```sql
CREATE TABLE engineering_messages (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    protocol_version VARCHAR(24) NOT NULL,
    message_type VARCHAR(32) NOT NULL,
    sender_type VARCHAR(24) NOT NULL,
    sender_principal_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sender_agent_id BIGINT UNSIGNED NULL,
    sender_user_id BIGINT UNSIGNED NULL,
    recipient_type VARCHAR(24) NOT NULL,
    recipient_agent_id BIGINT UNSIGNED NULL,
    task_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL,
    correlation_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL,
    idempotency_key_hash BINARY(32) NOT NULL,
    payload JSON NOT NULL,
    evidence JSON NULL,
    delivery_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    delivery_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME(6) NULL,
    delivered_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY engineering_messages_sender_idempotency_unique (sender_principal_key, idempotency_key_hash),
    KEY engineering_messages_outbox_idx (delivery_status, next_attempt_at, created_at),
    KEY engineering_messages_task_created_idx (task_id, created_at),
    KEY engineering_messages_correlation_idx (correlation_id),
    CONSTRAINT engineering_messages_sender_principal_check CHECK (
        (sender_type = 'agent' AND sender_agent_id IS NOT NULL AND sender_user_id IS NULL AND sender_principal_key LIKE 'agent:%')
        OR
        (sender_type = 'user' AND sender_user_id IS NOT NULL AND sender_agent_id IS NULL AND sender_principal_key LIKE 'user:%')
    ),
    CONSTRAINT engineering_messages_sender_agent_fk FOREIGN KEY (sender_agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_messages_sender_user_fk FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_messages_recipient_agent_fk FOREIGN KEY (recipient_agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_messages_task_fk FOREIGN KEY (task_id) REFERENCES engineering_tasks(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes:
- Exactly one authenticated sender identity is required by the CHECK: agent OR user, never both/neither.
- `sender_principal_key` is server-derived and non-null: `agent:<stable agent_key>` or `user:<decimal user id>`. The raw request cannot choose it. Its unique key with the SHA-256 idempotency-key hash avoids MariaDB's multiple-NULL behavior for nullable foreign-key columns.
- The canonical principal key is an index/idempotency namespace, not an authorization grant. Foreign keys and server-side identity resolution remain authoritative.
- The envelope/payload is immutable after insert; only outbox delivery metadata changes.
- Inbound messages use the same validated envelope schema but must not be trusted solely because they were stored.
- Enforce payload size and allowed DAP message types in the application before persistence.

### 3.5 engineering_events

```sql
CREATE TABLE engineering_events (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    task_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sequence BIGINT UNSIGNED NOT NULL,
    run_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL,
    event_type VARCHAR(40) NOT NULL,
    from_status VARCHAR(32) NULL,
    to_status VARCHAR(32) NULL,
    actor_type VARCHAR(24) NOT NULL,
    actor_agent_id BIGINT UNSIGNED NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    reason_code VARCHAR(80) NULL,
    evidence JSON NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY engineering_events_task_sequence_unique (task_id, sequence),
    KEY engineering_events_task_type_sequence_idx (task_id, event_type, sequence),
    KEY engineering_events_run_idx (run_id),
    CONSTRAINT engineering_events_task_fk FOREIGN KEY (task_id) REFERENCES engineering_tasks(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_events_run_task_fk FOREIGN KEY (run_id, task_id) REFERENCES engineering_runs(id, task_id) ON DELETE RESTRICT,
    CONSTRAINT engineering_events_actor_principal_check CHECK (
        (actor_type = 'agent' AND actor_agent_id IS NOT NULL AND actor_user_id IS NULL)
        OR
        (actor_type = 'user' AND actor_user_id IS NOT NULL AND actor_agent_id IS NULL)
    ),
    CONSTRAINT engineering_events_actor_agent_fk FOREIGN KEY (actor_agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_events_actor_user_fk FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes:
- Exactly one actor principal is required and verified from server-side authentication.
- Event sequence is allocated by locking the parent task row, incrementing `event_sequence`, and inserting the event in the same transaction. Do not use `MAX(sequence)+1`.
- No update/delete permission should be granted to ordinary application code for event rows. Corrections are new compensating events.

### 3.6 engineering_decisions

```sql
CREATE TABLE engineering_decisions (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    task_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_sequence BIGINT UNSIGNED NOT NULL,
    actor_type VARCHAR(24) NOT NULL,
    actor_agent_id BIGINT UNSIGNED NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    policy_key VARCHAR(100) NOT NULL,
    policy_version VARCHAR(40) NOT NULL,
    outcome VARCHAR(24) NOT NULL,
    rationale_code VARCHAR(80) NULL,
    rationale_summary VARCHAR(500) NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY engineering_decisions_task_sequence_idx (task_id, event_sequence),
    KEY engineering_decisions_policy_idx (policy_key, policy_version, outcome),
    CONSTRAINT engineering_decisions_task_fk FOREIGN KEY (task_id) REFERENCES engineering_tasks(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_decisions_event_fk FOREIGN KEY (task_id, event_sequence) REFERENCES engineering_events(task_id, sequence) ON DELETE RESTRICT,
    CONSTRAINT engineering_decisions_actor_principal_check CHECK (
        (actor_type = 'agent' AND actor_agent_id IS NOT NULL AND actor_user_id IS NULL)
        OR
        (actor_type = 'user' AND actor_user_id IS NOT NULL AND actor_agent_id IS NULL)
    ),
    CONSTRAINT engineering_decisions_agent_fk FOREIGN KEY (actor_agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_decisions_user_fk FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 3.7 engineering_approvals

```sql
CREATE TABLE engineering_approvals (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    task_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL,
    requested_by_type VARCHAR(24) NOT NULL,
    requested_by_agent_id BIGINT UNSIGNED NULL,
    requested_by_user_id BIGINT UNSIGNED NULL,
    approver_user_id BIGINT UNSIGNED NULL,
    approval_scope VARCHAR(80) NOT NULL,
    target_type VARCHAR(60) NOT NULL,
    target_ref VARCHAR(190) NULL,
    target_sha CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    reason_code VARCHAR(80) NULL,
    reason_summary VARCHAR(500) NULL,
    expires_at DATETIME(6) NULL,
    decided_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY engineering_approvals_pending_expiry_idx (status, expires_at),
    KEY engineering_approvals_task_idx (task_id, status),
    KEY engineering_approvals_approver_idx (approver_user_id, status),
    CONSTRAINT engineering_approvals_requester_principal_check CHECK (
        (requested_by_type = 'agent' AND requested_by_agent_id IS NOT NULL AND requested_by_user_id IS NULL)
        OR
        (requested_by_type = 'user' AND requested_by_user_id IS NOT NULL AND requested_by_agent_id IS NULL)
    ),
    CONSTRAINT engineering_approvals_task_fk FOREIGN KEY (task_id) REFERENCES engineering_tasks(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_approvals_request_agent_fk FOREIGN KEY (requested_by_agent_id) REFERENCES engineering_agents(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_approvals_request_user_fk FOREIGN KEY (requested_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_approvals_approver_fk FOREIGN KEY (approver_user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes:
- Approval is scoped to an exact action/target and expires. It is not a reusable role grant.
- An agent cannot approve its own work or grant itself additional privileges.
- Production, secrets, deletion, paid operations and release actions remain L4 and require a separately authenticated human approver under policy.

### 3.8 engineering_artifacts

```sql
CREATE TABLE engineering_artifacts (
    id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    task_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    run_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL,
    artifact_type VARCHAR(40) NOT NULL,
    provider_key VARCHAR(40) NOT NULL,
    external_ref VARCHAR(190) NOT NULL,
    uri VARCHAR(1000) NULL,
    sha256 BINARY(32) NULL,
    metadata JSON NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY engineering_artifacts_external_unique (provider_key, artifact_type, external_ref),
    KEY engineering_artifacts_task_type_idx (task_id, artifact_type, created_at),
    CONSTRAINT engineering_artifacts_task_fk FOREIGN KEY (task_id) REFERENCES engineering_tasks(id) ON DELETE RESTRICT,
    CONSTRAINT engineering_artifacts_run_task_fk FOREIGN KEY (run_id, task_id) REFERENCES engineering_runs(id, task_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Notes:
- Store GitHub PR/commit/check/log/artifact references and hashes, not duplicated repository files or build archives.
- `uri` must be allow-listed to expected provider domains before rendering as a link.
- Metadata must not include credentials, full logs, prompt text or user message content.

## 4. Required DDL refinements before migration

This proposal resolves the nullable-sender idempotency issue in the DDL, but the following points still require implementation-time verification:

1. **Principal normalization verification:** `engineering_messages.sender_principal_key` is non-null and server-derived as `agent:<agent_key>` or `user:<id>`; unique with the idempotency hash and protected by a CHECK. Confirm exact maximum length, encoding and MariaDB CHECK behavior with integration tests.
2. **Task assignment history:** assignment changes should be represented by immutable events/decisions. Current task columns are only the active projection.
3. **Run active-slot uniqueness:** use agent-row locking and transactional count/claim. Validate status allow-list and lock ordering under MariaDB repeatable-read.
4. **Task event sequence:** parent task row lock, increment, event insert, status/version update and outbox insert in one transaction.
5. **Actor identity:** event, decision and approval requester rows enforce exactly one user/agent principal with CHECK constraints; derive from authenticated server context, never request JSON. Confirm the deployed MariaDB version enforces these CHECK constraints.
6. **Run/task consistency:** event and artifact composite foreign keys bind a referenced run to the same task, preventing a valid run ID from another task being attached accidentally.
7. **Foreign-key target types:** verify `users.id` and `engineering_agents.id` unsigned width exactly before migration.
8. **Index limits:** verify utf8mb4 index byte limits on deployed MariaDB configuration. Keep indexed strings ASCII/binary where possible.
9. **JSON constraints:** JSON payloads require application schema validation and bounded sizes; do not rely on MariaDB JSON alias as full schema validation.
10. **Timestamp policy:** set Laravel DB session timezone to UTC and test microsecond round-tripping.
11. **Retention:** define archive/redaction policy for operational metadata without deleting the immutable event trail needed for audit. Never store sensitive content in the first place.

## 5. Transaction and lock protocol

Use one global lock order to avoid deadlocks:

1. agent row(s), ascending agent ID, when claiming concurrency or validating assignment;
2. task row;
3. run row;
4. approval row (if applicable);
5. insert-only event, decision, message and artifact rows.

A service must not acquire these in a different order. If a transaction needs multiple agents, lock all required rows in ascending ID order.

### 5.1 Task mutation

Within a DB transaction:
1. authenticate actor and resolve server-side identity;
2. lock task row `FOR UPDATE`;
3. validate current status/version and policy;
4. update task projection and increment `version` and `event_sequence`;
5. insert immutable event with that sequence;
6. insert decision if policy evaluation was material;
7. insert outgoing DAP message in pending outbox state;
8. commit;
9. dispatch outbox delivery after commit; scheduled recovery retries pending rows.

A failed transaction leaves no partial status change, event or outgoing message.

### 5.2 Run admission

Within a DB transaction:
1. lock the target agent row;
2. verify enabled, scope, capability and operation level from current authoritative row;
3. count active runs for that agent under the same lock;
4. reject if count >= max_concurrency;
5. lock task row and validate assignment/status/version;
6. allocate next run number under task lock;
7. insert RUNNING run with lease owner/expiry and append event;
8. commit and dispatch worker by stable run ID.

The agent row serializes all run admissions for that agent. A preflight policy object alone is not a concurrency guarantee.

### 5.3 Outbox delivery

- Claim rows in short transactions using `SELECT ... FOR UPDATE SKIP LOCKED` only after verifying the exact MariaDB syntax/version in integration tests; otherwise use a lease claim update.
- Network delivery happens outside DB transaction.
- Update only delivery metadata after success/failure.
- Retry with bounded exponential backoff and stable message ID/idempotency.
- Receiver deduplicates by authenticated sender principal + idempotency hash.
- A crash after external delivery but before local delivered mark is expected; receiver idempotency prevents duplicate effects.

### 5.4 Lease recovery

- Heartbeats extend leases only for the matching run and lease owner.
- Expired RUNNING runs are marked stale/retryable by a recovery job under row lock.
- Recovery appends an event and creates a new run attempt; it never silently marks AUTHOR_PASS or ACCEPTED.
- Worker completion must compare expected run ID, lease owner and base SHA to prevent stale worker writes.

## 6. Status and integrity rules

- Status values are validated by `TaskStatusTransition`; SQL CHECK may be added after final status enum is frozen.
- `AUTHOR_PASS` requires evidence and author identity; it is not acceptance.
- `ACCEPTED` requires an independent authenticated reviewer distinct from the author, with evidence.
- Every state transition increments task version and event sequence.
- Updates use optimistic `WHERE id = ? AND version = ?` in addition to row locking where the API exposes version.
- DAP idempotency keys are hashed with SHA-256 before persistence. Raw keys are not stored.
- Events, decisions and approval decisions are append-only at the application authorization layer.
- No hard delete/cascade from agent/task/user rows. Deactivation and explicit retention workflows preserve audit history.
- The existing legacy patch queue remains independent and is not mirrored into these tables.

## 7. MariaDB integration and concurrency test matrix

Tests must run against the same MariaDB major/minor family as production, not SQLite alone. The 18 scenarios include the actor-principal and cross-task run-reference integrity constraints added during review.

| ID | Scenario | Required invariant |
|---|---|---|
| DB-01 | Two task transitions with same expected version | Exactly one succeeds; one event sequence allocated |
| DB-02 | Concurrent event append for same task | Unique monotonic sequence, no duplicate |
| DB-03 | Concurrent run admission at max concurrency | Active count never exceeds configured limit |
| DB-04 | Two simultaneous run-number allocations | Unique task/run_number |
| DB-05 | Crash before transaction commit | No partial task/event/message state |
| DB-06 | Crash after commit before queue dispatch | Outbox recovery eventually dispatches |
| DB-07 | Duplicate DAP delivery | Receiver applies once |
| DB-08 | Same idempotency key with changed payload | Rejected as conflict |
| DB-09 | Worker lease expires during execution | Stale worker cannot complete new attempt |
| DB-10 | Two-agent lock contention | Global lock order avoids deadlock |
| DB-11 | Agent disabled during admission | Admission follows serialized authoritative state |
| DB-12 | Author attempts ACCEPTED | Rejected; reviewer must be distinct |
| DB-13 | Event update/delete attempt | Denied by application role/policy |
| DB-14 | Foreign-key delete of referenced agent/task | Restricted; audit history remains |
| DB-15 | Invalid JSON schema/oversize payload | Rejected before persistence |
| DB-16 | Timezone/microseconds round-trip | UTC and precision remain stable |
| DB-17 | Event/artifact references a run belonging to another task | Composite foreign keys reject cross-task run references |
| DB-18 | Event/decision/approval requester has both or neither actor principal | CHECK constraints reject ambiguous or missing actor identity |

## 8. Implementation gates

No migration/runtime implementation until:
- [ ] principal normalization and all nullable-principal uniqueness issues are resolved;
- [ ] actor-principal CHECK constraints and run/task composite foreign keys are verified on the exact MariaDB version;
- [ ] exact MariaDB DDL, FK widths, collations, indexes and checks are reviewed;
- [ ] lock order and active-run claim are proven by MariaDB integration tests;
- [ ] outbox delivery and recovery semantics are approved;
- [ ] privacy, retention and event immutability rules are approved;
- [ ] rollback strategy is defined without deleting audit data;
- [ ] PR #244 architecture is reviewed and accepted.

Implementation must be isolated behind feature flags and begin with migrations/models/services/tests only in a non-production environment. No existing AI patch queue, route, middleware or approval UI changes are part of this work.

---

**Current disposition:** exact schema proposal for review only. No migration file, table, model, route, worker, queue or production state was created or changed.
