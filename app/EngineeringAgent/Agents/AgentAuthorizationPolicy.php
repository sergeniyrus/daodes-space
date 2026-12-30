<?php

declare(strict_types=1);

namespace App\\EngineeringAgent\\Agents;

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

        // This pure policy has no trusted approval-store/verifier dependency.
        // A caller-supplied string is not proof of approval. Keep L4 fail-closed
        // until a separate service verifies a persisted, scoped approval record.
        if ($requiredLevel === 4) {
            return false;
        }

        return true;
    }
}
