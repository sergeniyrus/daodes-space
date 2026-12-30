<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Contracts;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;

final readonly class DapMessage
{
    private const PROTOCOL = 'dap/1.0';

    private const MAX_ENVELOPE_BYTES = 65536;

    private function __construct(
        public string $protocol,
        public string $messageId,
        public DapMessageType $messageType,
        public string $taskId,
        public string $correlationId,
        public string $idempotencyKey,
        public string $sender,
        public string $recipient,
        public string $createdAt,
        public array $project,
        public array $payload,
        public array $evidence,
    ) {
    }

    /**
     * Build a validated immutable DAP message from decoded JSON data.
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $allowedKeys = [
            'protocol',
            'message_id',
            'message_type',
            'task_id',
            'correlation_id',
            'idempotency_key',
            'sender',
            'recipient',
            'created_at',
            'project',
            'payload',
            'evidence',
        ];

        $unknownKeys = array_diff(array_keys($data), $allowedKeys);
        if ($unknownKeys !== []) {
            throw new InvalidArgumentException(
                'DAP envelope contains unsupported fields: ' . implode(', ', $unknownKeys)
            );
        }

        $requiredKeys = array_diff($allowedKeys, ['evidence']);
        foreach ($requiredKeys as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException('DAP envelope is missing field: ' . $key);
            }
        }

        $protocol = self::stringField($data, 'protocol', 16);
        if ($protocol !== self::PROTOCOL) {
            throw new InvalidArgumentException('Unsupported DAP protocol version.');
        }

        $messageId = self::stringField($data, 'message_id', 128);
        $taskId = self::stringField($data, 'task_id', 128);
        $correlationId = self::stringField($data, 'correlation_id', 128);

        foreach ([
            'message_id' => $messageId,
            'task_id' => $taskId,
            'correlation_id' => $correlationId,
        ] as $field => $value) {
            if (!preg_match('/^[a-z][a-z0-9_-]{7,127}$/', $value)) {
                throw new InvalidArgumentException('Invalid DAP identifier: ' . $field);
            }
        }

        $idempotencyKey = self::stringField($data, 'idempotency_key', 256);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,255}$/', $idempotencyKey)) {
            throw new InvalidArgumentException('Invalid DAP idempotency key.');
        }

        $sender = self::stringField($data, 'sender', 96);
        $recipient = self::stringField($data, 'recipient', 96);
        foreach (['sender' => $sender, 'recipient' => $recipient] as $field => $identity) {
            if (!preg_match('/^(agent|human|system):[a-z0-9][a-z0-9._-]{1,63}$/', $identity)) {
                throw new InvalidArgumentException('Invalid DAP identity: ' . $field);
            }
        }

        $messageTypeValue = self::stringField($data, 'message_type', 32);
        $messageType = DapMessageType::tryFrom($messageTypeValue);
        if ($messageType === null) {
            throw new InvalidArgumentException('Unsupported DAP message type.');
        }

        $createdAt = self::stringField($data, 'created_at', 40);
        if (!preg_match(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/',
            $createdAt
        )) {
            throw new InvalidArgumentException('DAP created_at must be an ISO-8601 timestamp with timezone.');
        }

        try {
            new DateTimeImmutable($createdAt);
            $dateErrors = DateTimeImmutable::getLastErrors();

            if (
                $dateErrors !== false &&
                ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)
            ) {
                throw new InvalidArgumentException('DAP created_at contains an invalid calendar date or time.');
            }
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('DAP created_at is not a valid date-time.', 0, $exception);
        }

        $project = self::objectField($data, 'project');
        $projectAllowedKeys = ['key', 'repository', 'base_ref', 'base_sha'];
        if (array_diff(array_keys($project), $projectAllowedKeys) !== []) {
            throw new InvalidArgumentException('DAP project contains unsupported fields.');
        }

        $projectKey = self::stringField($project, 'key', 64);
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $projectKey)) {
            throw new InvalidArgumentException('Invalid DAP project key.');
        }

        if (array_key_exists('repository', $project)) {
            $repository = self::stringField($project, 'repository', 200);
            if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repository)) {
                throw new InvalidArgumentException('Invalid DAP repository name.');
            }
        }

        if (array_key_exists('base_ref', $project)) {
            self::stringField($project, 'base_ref', 255);
        }

        if (array_key_exists('base_sha', $project)) {
            $baseSha = self::stringField($project, 'base_sha', 64);
            if (!preg_match('/^[a-f0-9]{40,64}$/i', $baseSha)) {
                throw new InvalidArgumentException('Invalid DAP base commit SHA.');
            }
        }

        $payload = self::objectField($data, 'payload');
        $evidence = array_key_exists('evidence', $data) ? $data['evidence'] : [];
        if (!is_array($evidence) || !array_is_list($evidence) || count($evidence) > 100) {
            throw new InvalidArgumentException('DAP evidence must be a list with at most 100 entries.');
        }

        foreach ($evidence as $index => $item) {
            if (!is_array($item) || $item === [] || array_is_list($item)) {
                throw new InvalidArgumentException('Invalid DAP evidence item at index ' . $index . '.');
            }

            $allowedEvidenceKeys = ['type', 'url', 'sha256', 'commit_sha', 'label', 'status'];
            if (array_diff(array_keys($item), $allowedEvidenceKeys) !== []) {
                throw new InvalidArgumentException('DAP evidence item contains unsupported fields.');
            }

            self::stringField($item, 'type', 32);

            foreach (['label' => 160, 'status' => 32] as $field => $maxLength) {
                if (array_key_exists($field, $item)) {
                    self::stringField($item, $field, $maxLength);
                }
            }

            if (array_key_exists('url', $item)) {
                $url = self::stringField($item, 'url', 2048);
                if (filter_var($url, FILTER_VALIDATE_URL) === false || parse_url($url, PHP_URL_SCHEME) !== 'https') {
                    throw new InvalidArgumentException('DAP evidence URLs must use HTTPS.');
                }
            }

            foreach (['sha256' => 64, 'commit_sha' => 64] as $field => $maxLength) {
                if (array_key_exists($field, $item)) {
                    $hash = self::stringField($item, $field, $maxLength);
                    $pattern = $field === 'sha256' ? '/^[a-f0-9]{64}$/i' : '/^[a-f0-9]{40,64}$/i';
                    if (!preg_match($pattern, $hash)) {
                        throw new InvalidArgumentException('Invalid DAP evidence hash: ' . $field);
                    }
                }
            }
        }

        self::assertJsonValue($data);

        try {
            $encoded = json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('DAP envelope is not valid JSON data.', 0, $exception);
        }

        if (strlen($encoded) > self::MAX_ENVELOPE_BYTES) {
            throw new InvalidArgumentException('DAP envelope exceeds the 64 KiB size limit.');
        }

        return new self(
            $protocol,
            $messageId,
            $messageType,
            $taskId,
            $correlationId,
            $idempotencyKey,
            $sender,
            $recipient,
            $createdAt,
            $project,
            $payload,
            $evidence,
        );
    }

    public function toArray(): array
    {
        return [
            'protocol' => $this->protocol,
            'message_id' => $this->messageId,
            'message_type' => $this->messageType->value,
            'task_id' => $this->taskId,
            'correlation_id' => $this->correlationId,
            'idempotency_key' => $this->idempotencyKey,
            'sender' => $this->sender,
            'recipient' => $this->recipient,
            'created_at' => $this->createdAt,
            'project' => $this->project,
            'payload' => $this->payload,
            'evidence' => $this->evidence,
        ];
    }

    private static function stringField(array $data, string $field, int $maxLength): string
    {
        $value = $data[$field] ?? null;

        if (
            !is_string($value) ||
            trim($value) === '' ||
            trim($value) !== $value ||
            strlen($value) > $maxLength ||
            preg_match('/[\x00-\x1F\x7F]/', $value)
        ) {
            throw new InvalidArgumentException('Invalid DAP field: ' . $field);
        }

        return $value;
    }

    private static function objectField(array $data, string $field): array
    {
        $value = $data[$field] ?? null;

        if (!is_array($value) || $value === [] || array_is_list($value)) {
            throw new InvalidArgumentException('DAP field must be a non-empty object: ' . $field);
        }

        return $value;
    }

    private static function assertJsonValue(mixed $value): void
    {
        if (is_object($value) || is_resource($value)) {
            throw new InvalidArgumentException('DAP payload may contain only JSON scalar and array values.');
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                self::assertJsonValue($item);
            }
        }
    }
}
