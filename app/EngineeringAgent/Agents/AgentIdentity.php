<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Agents;

use InvalidArgumentException;

final readonly class AgentIdentity
{
    /**
     * @param list<AgentCapability> $capabilities
     * @param list<string> $allowedProjects
     * @param list<string> $allowedRepositories
     */
    public function __construct(
        public string $id,
        public string $displayName,
        public AgentProvider $provider,
        public bool $enabled,
        public array $capabilities,
        public array $allowedProjects,
        public array $allowedRepositories = [],
        public int $operationLevel = 0,
        public int $maxConcurrency = 1,
        public ?string $credentialReference = null,
    ) {
        if (!preg_match('/^(agent|human|system):[a-z0-9][a-z0-9._-]{1,63}$/', $id)) {
            throw new InvalidArgumentException('Agent identity has an invalid stable ID.');
        }

        if (
            trim($displayName) === ''
            || trim($displayName) !== $displayName
            || strlen($displayName) > 120
            || preg_match('/[\x00-\x1F\x7F]/', $displayName)
        ) {
            throw new InvalidArgumentException('Agent identity has an invalid display name.');
        }

        if ($capabilities === [] || !array_is_list($capabilities)) {
            throw new InvalidArgumentException('Agent capabilities must be a non-empty list.');
        }

        foreach ($capabilities as $capability) {
            if (!$capability instanceof AgentCapability) {
                throw new InvalidArgumentException('Agent capabilities must use AgentCapability values.');
            }
        }

        if (count(array_unique(array_map(
            static fn (AgentCapability $capability): string => $capability->value,
            $capabilities
        ))) !== count($capabilities)) {
            throw new InvalidArgumentException('Agent capabilities must not contain duplicates.');
        }

        self::assertStringList($allowedProjects, 'project', 64);
        self::assertStringList($allowedRepositories, 'repository', 200);

        if ($allowedProjects === []) {
            throw new InvalidArgumentException('Agent identity must be scoped to at least one project.');
        }

        if ($operationLevel < 0 || $operationLevel > 4) {
            throw new InvalidArgumentException('Agent operation level must be between L0 and L4.');
        }

        if ($maxConcurrency < 1 || $maxConcurrency > 32) {
            throw new InvalidArgumentException('Agent concurrency must be between 1 and 32.');
        }

        if (
            $credentialReference !== null
            && (
                trim($credentialReference) === ''
                || trim($credentialReference) !== $credentialReference
                || strlen($credentialReference) > 160
                || preg_match('/[\x00-\x1F\x7F]/', $credentialReference)
            )
        ) {
            throw new InvalidArgumentException('Credential reference is invalid.');
        }
    }

    public function hasCapability(AgentCapability $capability): bool
    {
        return $this->enabled && in_array($capability, $this->capabilities, true);
    }

    public function canOperateOn(
        string $project,
        ?string $repository = null,
        int $requiredLevel = 0,
    ): bool {
        if (!$this->enabled || $requiredLevel < 0 || $requiredLevel > $this->operationLevel) {
            return false;
        }

        if (!in_array($project, $this->allowedProjects, true)) {
            return false;
        }

        if ($repository === null) {
            return true;
        }

        return in_array($repository, $this->allowedRepositories, true);
    }

    /**
     * @param array<mixed> $values
     */
    private static function assertStringList(array $values, string $kind, int $maxLength): void
    {
        if (!array_is_list($values)) {
            throw new InvalidArgumentException('Agent ' . $kind . ' scope must be a list.');
        }

        foreach ($values as $value) {
            if (
                !is_string($value)
                || trim($value) === ''
                || trim($value) !== $value
                || strlen($value) > $maxLength
                || preg_match('/[\x00-\x1F\x7F]/', $value)
            ) {
                throw new InvalidArgumentException('Agent ' . $kind . ' scope contains an invalid value.');
            }
        }

        if (count(array_unique($values)) !== count($values)) {
            throw new InvalidArgumentException('Agent ' . $kind . ' scope must not contain duplicates.');
        }
    }
}
