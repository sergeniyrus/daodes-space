<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\EngineeringAgent\Agents\AgentCapability;
use App\EngineeringAgent\Agents\AgentIdentity;
use App\EngineeringAgent\Agents\AgentProvider;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AgentIdentityTest extends TestCase
{
    public function test_it_accepts_a_scoped_agent_identity(): void
    {
        $agent = new AgentIdentity(
            id: 'agent:local-code',
            displayName: 'Local Code Agent',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: true,
            capabilities: [AgentCapability::CODE_ANALYZE, AgentCapability::CODE_PROPOSE],
            allowedProjects: ['daodes-space'],
            allowedRepositories: ['sergeniyrus/daodes-space'],
            operationLevel: 1,
            maxConcurrency: 2,
            credentialReference: 'vault:agents/local-code',
        );

        $this->assertTrue($agent->hasCapability(AgentCapability::CODE_ANALYZE));
        $this->assertTrue($agent->canOperateOn('daodes-space', 'sergeniyrus/daodes-space', 1));
        $this->assertFalse($agent->canOperateOn('other-project', 'sergeniyrus/daodes-space'));
        $this->assertFalse($agent->canOperateOn('daodes-space', 'other/repository'));
        $this->assertFalse($agent->canOperateOn('daodes-space', null, 2));
    }

    public function test_disabled_agent_has_no_effective_capabilities_or_scope(): void
    {
        $agent = new AgentIdentity(
            id: 'agent:disabled',
            displayName: 'Disabled Agent',
            provider: AgentProvider::AUTOMATION,
            enabled: false,
            capabilities: [AgentCapability::TASK_READ],
            allowedProjects: ['daodes-space'],
        );

        $this->assertFalse($agent->hasCapability(AgentCapability::TASK_READ));
        $this->assertFalse($agent->canOperateOn('daodes-space'));
    }

    public function test_it_rejects_an_invalid_identity_id(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AgentIdentity(
            id: 'local-code',
            displayName: 'Local Code',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: true,
            capabilities: [AgentCapability::CODE_ANALYZE],
            allowedProjects: ['daodes-space'],
        );
    }

    public function test_it_rejects_an_empty_project_scope(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AgentIdentity(
            id: 'agent:unscoped',
            displayName: 'Unscoped Agent',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: true,
            capabilities: [AgentCapability::TASK_READ],
            allowedProjects: [],
        );
    }

    public function test_it_rejects_duplicate_capabilities(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AgentIdentity(
            id: 'agent:duplicate',
            displayName: 'Duplicate Agent',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: true,
            capabilities: [AgentCapability::TASK_READ, AgentCapability::TASK_READ],
            allowedProjects: ['daodes-space'],
        );
    }

    public function test_it_rejects_invalid_operation_levels(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AgentIdentity(
            id: 'agent:bad-level',
            displayName: 'Bad Level',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: true,
            capabilities: [AgentCapability::TASK_READ],
            allowedProjects: ['daodes-space'],
            operationLevel: 5,
        );
    }

    public function test_it_rejects_invalid_concurrency_limits(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AgentIdentity(
            id: 'agent:bad-concurrency',
            displayName: 'Bad Concurrency',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: true,
            capabilities: [AgentCapability::TASK_READ],
            allowedProjects: ['daodes-space'],
            maxConcurrency: 0,
        );
    }

    public function test_it_rejects_plain_strings_as_capabilities(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AgentIdentity(
            id: 'agent:untyped',
            displayName: 'Untyped Agent',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: true,
            capabilities: ['code.analyze'],
            allowedProjects: ['daodes-space'],
        );
    }
}
