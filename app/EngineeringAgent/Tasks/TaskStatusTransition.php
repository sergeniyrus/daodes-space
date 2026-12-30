<?php

declare(strict_types=1);

namespace App\EngineeringAgent\Tasks;

use DomainException;

final class TaskStatusTransition
{
    /**
     * @var array<string, list<EngineeringTaskStatus>>
     */
    private const TRANSITIONS = [
        'DRAFT' => [
            EngineeringTaskStatus::READY,
            EngineeringTaskStatus::HOLD,
            EngineeringTaskStatus::CANCELLED,
        ],
        'READY' => [
            EngineeringTaskStatus::ASSIGNED,
            EngineeringTaskStatus::HOLD,
            EngineeringTaskStatus::CANCELLED,
        ],
        'ASSIGNED' => [
            EngineeringTaskStatus::ACK,
            EngineeringTaskStatus::HOLD,
            EngineeringTaskStatus::CANCELLED,
        ],
        'ACK' => [
            EngineeringTaskStatus::RUNNING,
            EngineeringTaskStatus::HOLD,
            EngineeringTaskStatus::CANCELLED,
        ],
        'RUNNING' => [
            EngineeringTaskStatus::AUTHOR_PASS,
            EngineeringTaskStatus::HOLD,
            EngineeringTaskStatus::FAIL,
            EngineeringTaskStatus::CANCELLED,
        ],
        'AUTHOR_PASS' => [
            EngineeringTaskStatus::ACCEPTED,
            EngineeringTaskStatus::HOLD,
            EngineeringTaskStatus::FAIL,
        ],
        'ACCEPTED' => [],
        'HOLD' => [
            EngineeringTaskStatus::READY,
            EngineeringTaskStatus::CANCELLED,
        ],
        'FAIL' => [
            EngineeringTaskStatus::READY,
            EngineeringTaskStatus::CANCELLED,
        ],
        'CANCELLED' => [],
    ];

    /**
     * Validate a task status transition without persisting it.
     *
     * Context keys:
     * - blocker: required when entering HOLD
     * - reason: required when entering FAIL or reopening HOLD/FAIL
     * - evidence: non-empty list required for AUTHOR_PASS and ACCEPTED
     * - actor_id / author_id: matching identities required for AUTHOR_PASS
     * - actor_id / author_id / reviewer_id: authenticated reviewer distinct from author for ACCEPTED
     *
     * @throws DomainException
     */
    public static function assertAllowed(
        EngineeringTaskStatus $from,
        EngineeringTaskStatus $to,
        array $context = []
    ): void {
        if (!in_array($to, self::TRANSITIONS[$from->value], true)) {
            throw new DomainException(
                sprintf('Task transition %s -> %s is not allowed.', $from->value, $to->value)
            );
        }

        if ($to === EngineeringTaskStatus::HOLD && self::emptyString($context['blocker'] ?? null)) {
            throw new DomainException('A concrete blocker is required before entering HOLD.');
        }

        if ($to === EngineeringTaskStatus::FAIL && self::emptyString($context['reason'] ?? null)) {
            throw new DomainException('A failure reason is required before entering FAIL.');
        }

        if (
            $from === EngineeringTaskStatus::HOLD ||
            $from === EngineeringTaskStatus::FAIL
        ) {
            if ($to === EngineeringTaskStatus::READY && self::emptyString($context['reason'] ?? null)) {
                throw new DomainException('A reason is required to reopen a held or failed task.');
            }
        }

        if ($to === EngineeringTaskStatus::AUTHOR_PASS) {
            $actorId = $context['actor_id'] ?? null;
            $authorId = $context['author_id'] ?? null;

            if (
                self::emptyString($actorId) ||
                self::emptyString($authorId) ||
                !hash_equals((string) $authorId, (string) $actorId)
            ) {
                throw new DomainException('AUTHOR_PASS must be submitted by the assigned author.');
            }

            if (self::emptyEvidence($context['evidence'] ?? null)) {
                throw new DomainException('AUTHOR_PASS requires verifiable evidence.');
            }
        }

        if ($to === EngineeringTaskStatus::ACCEPTED) {
            $actorId = $context['actor_id'] ?? null;
            $authorId = $context['author_id'] ?? null;
            $reviewerId = $context['reviewer_id'] ?? null;

            if (
                self::emptyString($actorId) ||
                self::emptyString($authorId) ||
                self::emptyString($reviewerId) ||
                !hash_equals((string) $reviewerId, (string) $actorId) ||
                hash_equals((string) $authorId, (string) $reviewerId)
            ) {
                throw new DomainException('ACCEPTED requires the authenticated reviewer, distinct from the author.');
            }

            if (self::emptyEvidence($context['evidence'] ?? null)) {
                throw new DomainException('ACCEPTED requires independent review evidence.');
            }
        }
    }

    /**
     * @return list<EngineeringTaskStatus>
     */
    public static function allowedFrom(EngineeringTaskStatus $status): array
    {
        return self::TRANSITIONS[$status->value];
    }

    private static function emptyString(mixed $value): bool
    {
        return !is_string($value) || trim($value) === '';
    }

    private static function emptyEvidence(mixed $value): bool
    {
        return !is_array($value) || $value === [];
    }
}
