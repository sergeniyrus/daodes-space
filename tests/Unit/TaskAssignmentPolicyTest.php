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
    private function identity(
        string $id,
        array $capabilities,
        AgentProvider $provider = AgentProvider::LOCAL_MODEL,
        array $projects = ['daodes-space'],
        array $repositories = ['sergeniyrus/daodes-space'],
        int $level = 2,
        bool $enabled = true,
    ): AgentIdentity {
        return new AgentIdentity(
            id: $id,
            displayName: $id,
            provider: $provider,
            enabled: $enabled,
            capabilities: $capabilities,
            allowedProjects: $projects,
            allowedRepositories: $repositories,
            operationLevel: $level,
        );
    }

    public function test_it_allows_distinct_scoped_author_and_independent_reviewer(): void
    {
        $author = $this->identity(
            'agent:author',
            [AgentCapability::CODE_PROPOSE],
        );
        $reviewer = $this->identity(
            'human:reviewer',
            [AgentCapability::REVIEW_INDEPENDENT],
            AgentProvider::HUMAN,
        );

        TaskAssignmentPolicy::assertAssignable(
            $author,
            $reviewer,
            'daodes-space',
            'sergeniyrus/daodes-space',
        );

        $this->assertTrue(true);
    }

    public function test_it_rejects_self_review(): void
    {
        $identity = $this->identity(
            'agent:same-person',
            [AgentCapability::CODE_PROPOSE, AgentCapability::REVIEW_INDEPENDENT],
        );

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $identity,
            $identity,
            'daodes-space',
            'sergeniyrus/daodes-space',
        );
    }

    public function test_it_requires_author_proposal_capability(): void
    {
        $author = $this->identity('agent:author', [AgentCapability::CODE_ANALYZE]);
        $reviewer = $this->identity('human:reviewer', [AgentCapability::REVIEW_INDEPENDENT], AgentProvider::HUMAN);

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable($author, $reviewer, 'daodes-space');
    }

    public function test_it_requires_independent_review_capability(): void
    {
        $author = $this->identity('agent:author', [AgentCapability::CODE_PROPOSE]);
        $reviewer = $this->identity('human:reviewer', [AgentCapability::TASK_READ], AgentProvider::HUMAN);

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable($author, $reviewer, 'daodes-space');
    }

    public function test_it_rejects_author_outside_project_or_repository_scope(): void
    {
        $author = $this->identity(
            'agent:author',
            [AgentCapability::CODE_PROPOSE],
            projects: ['other-project'],
        );
        $reviewer = $this->identity('human:reviewer', [AgentCapability::REVIEW_INDEPENDENT], AgentProvider::HUMAN);

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable($author, $reviewer, 'daodes-space');
    }

    public function test_it_rejects_reviewer_outside_repository_scope(): void
    {
        $author = $this->identity('agent:author', [AgentCapability::CODE_PROPOSE]);
        $reviewer = $this->identity(
            'human:reviewer',
            [AgentCapability::REVIEW_INDEPENDENT],
            AgentProvider::HUMAN,
            repositories: ['someone/else'],
        );

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $author,
            $reviewer,
            'daodes-space',
            'sergeniyrus/daodes-space',
        );
    }

    public function test_it_rejects_disabled_reviewer(): void
    {
        $author = $this->identity('agent:author', [AgentCapability::CODE_PROPOSE]);
        $reviewer = $this->identity(
            'human:reviewer',
            [AgentCapability::REVIEW_INDEPENDENT],
            AgentProvider::HUMAN,
            enabled: false,
        );

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable($author, $reviewer, 'daodes-space');
    }

    public function test_it_rejects_assignment_above_either_identity_level(): void
    {
        $author = $this->identity('agent:author', [AgentCapability::CODE_PROPOSE], level: 1);
        $reviewer = $this->identity('human:reviewer', [AgentCapability::REVIEW_INDEPENDENT], AgentProvider::HUMAN, level: 1);

        $this->expectException(DomainException::class);

        TaskAssignmentPolicy::assertAssignable(
            $author,
            $reviewer,
            'daodes-space',
            null,
            authorLevel: 2,
            reviewerLevel: 1,
        );
    }
}
