<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Agents;

/**
 * Pure preflight check for an agent execution slot.
 *
 * The caller must obtain the active-run count from an authoritative,
 * transactionally locked store. This policy alone is not a concurrency lock
 * and must never be used as a substitute for an atomic database claim.
 */
final class AgentRunAdmissionPolicy
{
    public static function allows(AgentIdentity $agent, int $claimedActiveRunCount): bool
    {
        if (!$agent->enabled || $claimedActiveRunCount < 0) {
            return false;
        }

        return $claimedActiveRunCount < $agent->maxConcurrency;
    }
}
