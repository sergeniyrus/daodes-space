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
 * written to SQL, files, queues, logs or the default cache store.
 */
class QrVolatileRelay
{
    private const TTL_SECONDS = 300;
    private const KEY_PREFIX = 'daodes:qr-relay:v1:';

    private function configValue(mixed $response, string $name): string
    {
        if (!is_array($response)) {
            return '';
        }

        return (string) ($response[$name] ?? $response[1] ?? '');
    }

    private function connection()
    {
        try {
            $redis = Redis::connection('qr_relay');

            // Check persistence first. Do not query replication on an instance
            // that has already failed the no-persistence requirement.
            $save = $this->configValue(
                $redis->command('CONFIG', ['GET', 'save']),
                'save'
            );
            $appendOnly = $this->configValue(
                $redis->command('CONFIG', ['GET', 'appendonly']),
                'appendonly'
            );

            if (trim($save) !== '' || strtolower(trim($appendOnly)) !== 'no') {
                throw new RuntimeException('QR relay Redis must have RDB and AOF persistence disabled.');
            }

            $replication = $redis->command('INFO', ['replication']);
            if (is_array($replication)) {
                $replicationLines = [];
                foreach ($replication as $name => $value) {
                    if (is_string($name) && !is_array($value) && !is_object($value)) {
                        $replicationLines[] = trim($name) . ':' . trim((string) $value);
                    }
                }
                $replicationText = implode("\n", $replicationLines);
            } else {
                $replicationText = is_string($replication) ? $replication : '';
            }

            // Redis INFO commonly uses CRLF. Normalize line endings before
            // parsing so the carriage return cannot defeat end-of-line checks.
            $replicationLines = preg_split('/\r\n|\r|\n/', $replicationText) ?: [];
            $replicationValues = [];
            foreach ($replicationLines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, ':')) {
                    continue;
                }
                [$name, $value] = explode(':', $line, 2);
                $replicationValues[trim($name)] = trim($value);
            }

            $isMaster = ($replicationValues['role'] ?? null) === 'master';
            $replicaCount = $replicationValues['connected_slaves']
                ?? $replicationValues['connected_replicas']
                ?? null;
            $hasNoReplicas = $replicaCount !== null && (string) $replicaCount === '0';

            if (!$isMaster || !$hasNoReplicas) {
                throw new RuntimeException('QR relay Redis must be a standalone master with no replicas.');
            }

            return $redis;
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Volatile QR relay is unavailable or not configured as non-persistent Redis.',
                0,
                $exception
            );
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
