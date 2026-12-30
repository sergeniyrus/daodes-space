<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\EngineeringAgent\Agents\AgentAuthorizationPolicy;
use App\EngineeringAgent\Agents\AgentCapability;
use App\EngineeringAgent\Agents\AgentIdentity;
use App\EngineeringAgent\Agents\AgentProvider;
use PHPUnit\Framework\TestCase;

class AgentAuthorizationPolicyTest extends TestCase
{
    private function agent(
        bool $enabled = true,
        int $level = 3,
        array $capabilities = [AgentCapability::CODE_ANALYZE, AgentCapability::CODE_PROPOSE],
    ): AgentIdentity {
        return new AgentIdentity(
            id: 'agent:policy-test',
            displayName: 'Policy Test Agent',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: $enabled,
            capabilities: $capabilities,
            allowedProjects: ['daodes-space'],
            allowedRepositories: ['sergeniyrus/daodes-space'],
            operationLevel: $level,
        );
    }

    public function test_it_allows_an_enabled_agent_with_capability_and_matching_scope(): void
    {
        $this->assertTrue(AgentAuthorizationPolicy::allows(
            $this->agent(),
            AgentCapability::CODE_ANALYZE,
            'daodes-space',
            'sergeniyrus/daodes-space',
            2,
        ));
    }

    public function test_it_denies_a_capability_not_granted_to_the_agent(): void
    {
        $this->assertFalse(AgentAuthorizationPolicy::allows(
            $this->agent(),
            AgentCapability::GITHUB_PULL_REQUEST,
            'daodes-space',
            'sergeniyrus/daodes-space',
        ));
    }

    public function test_it_denies_disabled_agents(): void
    {
        $this->assertFalse(AgentAuthorizationPolicy::allows(
            $this->agent(enabled: false),
            AgentCapability::CODE_ANALYZE,
            'daodes-space',
        ));
    }

    public function test_it_denies_projects_and_repositories_outside_scope(): void
    {
        $agent = $this->agent();

        $this->assertFalse(AgentAuthorizationPolicy::allows(
            $agent,
            AgentCapability::CODE_ANALYZE,
            'another-project',
        ));
        $this->assertFalse(AgentAuthorizationPolicy::allows(
            $agent,
            AgentCapability::CODE_ANALYZE,
            'daodes-space',
            'someone/other-repository',
        ));
    }

    public function test_it_denies_an_operation_above_the_agent_level(): void
    {
        $this->assertFalse(AgentAuthorizationPolicy::allows(
            $this->agent(level: 2),
            AgentCapability::CODE_ANALYZE,
            'daodes-space',
            null,
            3,
        ));
    }

    public function test_l4_is_denied_without_a_verified_approval_reference(): void
    {
        $this->assertFalse(AgentAuthorizationPolicy::allows(
            $this->agent(level: 4),
            AgentCapability::CODE_PROPOSE,
            'daodes-space',
            null,
            4,
        ));
    }

    public function test_l4_requires_a_non_empty_trimmed_approval_reference(): void
    {
        $agent = $this->agent(level: 4);

        foreach ([null, '', '  ', ' approval-123 '] as $reference) {
            $this->assertFalse(AgentAuthorizationPolicy::allows(
                $agent,
                AgentCapability::CODE_PROPOSE,
                'daodes-space',
                null,
                4,
                $reference,
            ));
        }
    }

    public function test_l4_allows_a_reference_supplied_by_the_verified_approval_layer(): void
    {
        $this->assertTrue(AgentAuthorizationPolicy::allows(
            $this->agent(level: 4),
            AgentCapability::CODE_PROPOSE,
            'daodes-space',
            null,
            4,
            'approval:9f84c1',
        ));
    }
}
