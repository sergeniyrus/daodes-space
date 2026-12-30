<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\EngineeringAgent\Agents\AgentCapability;
use App\EngineeringAgent\Agents\AgentIdentity;
use App\EngineeringAgent\Agents\AgentProvider;
use App\EngineeringAgent\Tasks\TaskAssignmentPolicy;
use DomainException;
use PHPUnit\Framework\TestCase;

class TaskAssignmentPolicyTest extends TestCase
{
    private function identity(string $id, array $capabilities, bool $enabled = true, int $level = 2): AgentIdentity
    {
        return new AgentIdentity(
            id: $id,
            displayName: $id,
            provider: AgentProvider::LOCAL_MODEL,
            enabled: $enabled,
            capabilities: $capabilities,
            allowedProjects: ['daodes-space'],
            allowedRepositories: ['sergeniyrus/daodes-space'],
            operationLevel: $level,
        );
    }

    private function author(bool $enabled = true, int $level = 2): AgentIdentity
    {
        return $this->identity(
            'agent:author',
            [AgentCapability::CODE_PROPOSE],
            $enabled,
            $level,
        );
    }

    private function reviewer(bool $enabled = true, int $level = 2): AgentIdentity
    {
        return $this->identity(
            'agent:reviewer',
            [AgentCapability::REVIEW_INDEPENDENT],
            $enabled,
            $level,
        );
    }

    public function test_it_allows_distinct_scoped_author_and_reviewer(): void
    {
        TaskAssignmentPolicy::assertAssignable(
            $this->author(),
            $this->reviewer(),
            'daodes-space',
            'sergeniyrus/daodes-space',
        );

        $this->assertTrue(true);
    }

    public function test_it_rejects_the_same_identity_as_author_and_reviewer(): void
    {
        $identity = $this->identity(
            'agent:single-agent',
            [AgentCapability::CODE_PROPOSE, AgentCapability::REVIEW_INDEPENDENT],
        );

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $identity,
            $identity,
            'daodes-space',
        );
    }

    public function test_it_rejects_an_author_without_proposal_capability(): void
    {
        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $this->identity('agent:reader', [AgentCapability::TASK_READ]),
            $this->reviewer(),
            'daodes-space',
        );
    }

    public function test_it_rejects_a_reviewer_without_independent_review_capability(): void
    {
        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $this->author(),
            $this->identity('agent:reader', [AgentCapability::TASK_READ]),
            'daodes-space',
        );
    }

    public function test_it_rejects_disabled_author_or_reviewer(): void
    {
        try {
            TaskAssignmentPolicy::assertAssignable(
                $this->author(enabled: false),
                $this->reviewer(),
                'daodes-space',
            );
            $this->fail('A disabled author must not be assigned.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $this->author(),
            $this->reviewer(enabled: false),
            'daodes-space',
        );
    }

    public function test_it_rejects_project_or_repository_scope_mismatch(): void
    {
        try {
            TaskAssignmentPolicy::assertAssignable(
                $this->author(),
                $this->reviewer(),
                'another-project',
            );
            $this->fail('An out-of-scope project must be rejected.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $this->author(),
            $this->reviewer(),
            'daodes-space',
            'another/repository',
        );
    }

    public function test_it_rejects_assignment_above_either_identity_operation_level(): void
    {
        try {
            TaskAssignmentPolicy::assertAssignable(
                $this->author(level: 1),
                $this->reviewer(),
                'daodes-space',
                null,
                2,
                1,
            );
            $this->fail('Author operation level must be enforced.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $this->author(),
            $this->reviewer(level: 1),
            'daodes-space',
            null,
            1,
            2,
        );
    }
}
