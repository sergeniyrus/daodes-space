<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Throwable;

/**
 * One-time encrypted QR handoff storage.
 *
 * This service deliberately refuses ordinary Redis instances that have RDB or
 * AOF persistence enabled or are replicated. New transfer ciphertext is never
 * written to SQL, files, queues, logs or the default cache store. Legacy SQL
 * columns remain untouched for compatibility and are not written by this path.
 */
class QrVolatileRelay
{
    private const TTL_SECONDS = 300;
    private const KEY_PREFIX = 'daodes:qr-relay:v1:';

    private function connection()
    {
        try {
            $redis = Redis::connection('qr_relay');
            $save = $redis->command('CONFIG', ['GET', 'save']);
            $appendOnly = $redis->command('CONFIG', ['GET', 'appendonly']);
            $replication = $redis->command('INFO', ['replication']);

            $saveValue = is_array($save) ? (string) ($save['save'] ?? $save[1] ?? '') : '';
            $appendValue = is_array($appendOnly) ? (string) ($appendOnly['appendonly'] ?? $appendOnly[1] ?? '') : '';

            $replicationText = is_string($replication) ? $replication : '';
            $isStandaloneMaster = preg_match('/^role:master$/m', $replicationText) === 1
                && preg_match('/^connected_slaves:0$/m', $replicationText) === 1;

            if (trim($saveValue) !== '' || strtolower(trim($appendValue)) !== 'no' || !$isStandaloneMaster) {
                throw new RuntimeException('QR relay Redis must be non-persistent and standalone with no replicas.');
            }

            return $redis;
        } catch (Throwable $exception) {
            throw new RuntimeException('Volatile QR relay is unavailable or not configured as non-persistent Redis.', 0, $exception);
        }
    }

    /**
     * Store the same approval idempotently; reject any conflicting payload.
     */
    public function put(string $challengeId, array $payload): bool
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $redis = $this->connection();
        $key = self::KEY_PREFIX . $challengeId;
        $result = $redis->command('SET', [$key, $json, 'EX', self::TTL_SECONDS, 'NX']);

        if ($result === true || $result === 'OK') {
            return true;
        }

        $existing = $redis->get($key);

        return is_string($existing) && hash_equals($existing, $json);
    }

    /**
     * Read without deleting so the same browser can safely retry a lost HTTP
     * response. The browser must acknowledge only after local decrypt/enroll.
     */
    public function get(string $challengeId): ?array
    {
        $value = $this->connection()->get(self::KEY_PREFIX . $challengeId);
        if (!is_string($value)) {
            return null;
        }

        try {
            $payload = json_decode($value, true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (!is_array($payload)
            || !isset($payload['encrypted_account_secret'], $payload['account_secret_nonce'], $payload['browser_public_key'], $payload['browser_device_id'])) {
            return null;
        }

        return $payload;
    }

    /**
     * Delete after the intended browser confirms successful local enrollment.
     */
    public function acknowledge(string $challengeId): void
    {
        $this->connection()->del(self::KEY_PREFIX . $challengeId);
    }
}
