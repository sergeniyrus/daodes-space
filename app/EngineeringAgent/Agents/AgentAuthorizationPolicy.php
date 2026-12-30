<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Agents;

final class AgentAuthorizationPolicy
{
    public static function allows(
        AgentIdentity $agent,
        AgentCapability $capability,
        string $project,
        ?string $repository = null,
        int $requiredLevel = 0,
        ?string $verifiedApprovalReference = null,
    ): bool {
        if (!$agent->hasCapability($capability)) {
            return false;
        }

        if (!$agent->canOperateOn($project, $repository, $requiredLevel)) {
            return false;
        }

        // L4 operations are never authorized by an agent profile alone.
        // The caller must supply a reference to an independently verified,
        // persisted approval scoped to this exact operation.
        if ($requiredLevel === 4) {
            return is_string($verifiedApprovalReference)
                && trim($verifiedApprovalReference) !== ''
                && trim($verifiedApprovalReference) === $verifiedApprovalReference
                && strlen($verifiedApprovalReference) <= 128;
        }

        return true;
    }
}
