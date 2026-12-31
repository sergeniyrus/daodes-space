# DESChat QR volatile relay — server operations

## Purpose

The browser-login QR handoff contains only an encrypted Seed-derived account-secret envelope. It is still sensitive ciphertext and must not be stored in MariaDB, filesystem cache, ordinary Redis with persistence, queues, analytics or logs.

Laravel uses a dedicated Redis connection named `qr_relay` on port `6380` by default. The application checks Redis runtime configuration on every relay operation and fails closed unless RDB snapshots and AOF are disabled and the instance is a standalone master with zero replicas.

## Required dedicated Redis instance

Run a separate loopback-only Redis instance for QR relay data. It must not share a persistent Redis instance with sessions, queues or general cache.

Required settings:

```conf
bind 127.0.0.1
protected-mode yes
port 6380
daemonize yes
pidfile /run/redis-qr-relay/redis.pid
logfile /var/log/redis-qr-relay/redis.log
dir /var/lib/redis-qr-relay
save ""
appendonly no
maxmemory 64mb
maxmemory-policy noeviction
```

- Do not configure RDB snapshots, AOF, replicas, disk-backed persistence, backups or queue consumers for this instance.
- Restrict access to the application host and a dedicated Redis ACL user.
- Permit only the commands required by the application, including `GET`, `SET`, `DEL`, read-only `CONFIG GET` for `save` and `appendonly`, and `INFO replication`. The runtime guard requires `role:master` and `connected_slaves:0`.
- The instance must start empty after a restart. Loss of relay data is an expected fail-closed outcome; the user creates a fresh QR code.
- Do not put this Redis data directory into backup or snapshot jobs.
- Prevent Redis pages from being swapped to disk: disable host swap for this deployment or enforce a service-level zero-swap memory limit. Verify the actual runtime policy before enabling the flow.

## Laravel environment

Set these server-side values only after the dedicated instance is installed and verified:

```dotenv
QR_RELAY_REDIS_HOST=127.0.0.1
QR_RELAY_REDIS_PORT=6380
QR_RELAY_REDIS_DB=0
QR_RELAY_REDIS_USERNAME=daodes-qr-relay
QR_RELAY_REDIS_PASSWORD=<dedicated-secret>
```

Alternatively use `QR_RELAY_REDIS_URL` with the equivalent dedicated endpoint and credentials. Do not reuse the main `REDIS_URL`.

## Protocol behavior

- Ciphertext and nonce are stored as one Redis value with a hard 300-second TTL.
- Redis uses `SET ... NX`; a conflicting payload for an existing challenge is rejected.
- The browser reads the same ciphertext on retry while the challenge remains valid.
- After browser-local decrypt and successful device enrollment, the browser calls the acknowledgement endpoint; the relay value is deleted.
- If Redis is unavailable, persistence is enabled, the value expires, or the payload is missing, the flow fails closed and the user must create a new QR.
- MariaDB stores only challenge metadata, browser public key/device UUID, account approval identity and state for new requests. Migration `2026_12_31_000001_remove_durable_qr_secret_envelopes` deliberately drops the legacy `encrypted_account_secret` and `account_secret_nonce` columns; ciphertext held in those columns is irreversibly discarded. Its rollback recreates the columns empty and cannot restore discarded ciphertext. Pre-upgrade approved QR challenges that depended on the old SQL envelope must be recreated because the new controller intentionally does not read ciphertext from those legacy columns.

## Deployment gate

Do not deploy the migration or enable this QR flow in production until:
1. the dedicated Redis instance has been inspected with `CONFIG GET save` and `CONFIG GET appendonly`;
2. the Laravel application can connect using the dedicated ACL user;
3. restart testing confirms all relay values disappear;
4. automated relay and browser QR tests pass;
5. legacy QR challenge re-creation behavior is verified;
6. the destructive migration is reviewed against the target database and explicitly approved before execution; it permanently discards any legacy ciphertext/nonce values.
