<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\EngineeringAgent\Agents\AgentCapability;
use App\EngineeringAgent\Agents\AgentIdentity;
use App\EngineeringAgent\Agents\AgentProvider;
use App\EngineeringAgent\Agents\AgentRunAdmissionPolicy;
use PHPUnit\Framework\TestCase;

class AgentRunAdmissionPolicyTest extends TestCase
{
    private function agent(bool $enabled = true, int $maxConcurrency = 2): AgentIdentity
    {
        return new AgentIdentity(
            id: 'agent:runner',
            displayName: 'Runner',
            provider: AgentProvider::LOCAL_MODEL,
            enabled: $enabled,
            capabilities: [AgentCapability::CODE_ANALYZE],
            allowedProjects: ['daodes-space'],
            maxConcurrency: $maxConcurrency,
        );
    }

    public function test_it_admits_a_run_when_a_slot_is_available(): void
    {
        $this->assertTrue(AgentRunAdmissionPolicy::allows($this->agent(), 1));
    }

    public function test_it_admits_the_first_run_when_no_runs_are_active(): void
    {
        $this->assertTrue(AgentRunAdmissionPolicy::allows($this->agent(), 0));
    }

    public function test_it_denies_a_run_when_all_slots_are_claimed(): void
    {
        $this->assertFalse(AgentRunAdmissionPolicy::allows($this->agent(), 2));
    }

    public function test_it_denies_a_run_when_active_count_exceeds_the_limit(): void
    {
        $this->assertFalse(AgentRunAdmissionPolicy::allows($this->agent(), 3));
    }

    public function test_it_denies_disabled_agents(): void
    {
        $this->assertFalse(AgentRunAdmissionPolicy::allows($this->agent(enabled: false), 0));
    }

    public function test_it_denies_invalid_negative_active_counts(): void
    {
        $this->assertFalse(AgentRunAdmissionPolicy::allows($this->agent(), -1));
    }
}
