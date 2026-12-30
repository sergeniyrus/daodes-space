<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Tasks;

use App\EngineeringAgent\Agents\AgentCapability;
use App\EngineeringAgent\Agents\AgentIdentity;
use DomainException;

final class TaskAssignmentPolicy
{
    /**
     * Validate assignment before any task state is persisted.
     *
     * The author and reviewer must be distinct scoped identities. The author
     * needs proposal capability; the reviewer needs independent-review
     * capability. This policy does not authenticate identities or persist
     * assignments; the service layer must supply server-resolved identities.
     *
     * @throws DomainException
     */
    public static function assertAssignable(
        AgentIdentity $author,
        AgentIdentity $reviewer,
        string $project,
        ?string $repository = null,
        int $authorLevel = 1,
        int $reviewerLevel = 1,
    ): void {
        if (hash_equals($author->id, $reviewer->id)) {
            throw new DomainException('Task author and independent reviewer must be different identities.');
        }

        if (!$author->hasCapability(AgentCapability::CODE_PROPOSE)) {
            throw new DomainException('Assigned author must have code.propose capability.');
        }

        if (!$reviewer->hasCapability(AgentCapability::REVIEW_INDEPENDENT)) {
            throw new DomainException('Assigned reviewer must have review.independent capability.');
        }

        if (!$author->canOperateOn($project, $repository, $authorLevel)) {
            throw new DomainException('Assigned author is outside the task scope or operation level.');
        }

        if (!$reviewer->canOperateOn($project, $repository, $reviewerLevel)) {
            throw new DomainException('Assigned reviewer is outside the task scope or operation level.');
        }
    }
}
