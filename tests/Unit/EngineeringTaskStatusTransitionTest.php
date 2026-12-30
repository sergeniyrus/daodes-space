<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\EngineeringAgent\Tasks\EngineeringTaskStatus;
use App\EngineeringAgent\Tasks\TaskStatusTransition;
use DomainException;
use PHPUnit\Framework\TestCase;

class EngineeringTaskStatusTransitionTest extends TestCase
{
    public function test_it_allows_the_normal_task_lifecycle(): void
    {
        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::DRAFT,
            EngineeringTaskStatus::READY
        );
        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::READY,
            EngineeringTaskStatus::ASSIGNED
        );
        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::ASSIGNED,
            EngineeringTaskStatus::ACK
        );
        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::ACK,
            EngineeringTaskStatus::RUNNING
        );
        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::RUNNING,
            EngineeringTaskStatus::AUTHOR_PASS,
            [
                'actor_id' => 'agent:local-code',
                'author_id' => 'agent:local-code',
                'evidence' => [['type' => 'test_report']],
            ]
        );
        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::AUTHOR_PASS,
            EngineeringTaskStatus::ACCEPTED,
            [
                'actor_id' => 'agent:reviewer',
                'author_id' => 'agent:local-code',
                'reviewer_id' => 'agent:reviewer',
                'evidence' => [['type' => 'review_report']],
            ]
        );

        $this->assertSame(
            [],
            TaskStatusTransition::allowedFrom(EngineeringTaskStatus::ACCEPTED)
        );
    }

    public function test_it_rejects_skipping_required_lifecycle_states(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::READY,
            EngineeringTaskStatus::RUNNING
        );
    }

    public function test_it_requires_a_blocker_to_enter_hold(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::RUNNING,
            EngineeringTaskStatus::HOLD
        );
    }

    public function test_it_requires_evidence_for_author_pass(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::RUNNING,
            EngineeringTaskStatus::AUTHOR_PASS,
            [
                'actor_id' => 'agent:local-code',
                'author_id' => 'agent:local-code',
            ]
        );
    }

    public function test_it_rejects_self_acceptance(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::AUTHOR_PASS,
            EngineeringTaskStatus::ACCEPTED,
            [
                'actor_id' => 'agent:local-code',
                'author_id' => 'agent:local-code',
                'reviewer_id' => 'agent:local-code',
                'evidence' => [['type' => 'review_report']],
            ]
        );
    }

    public function test_it_requires_a_distinct_reviewer_and_evidence_for_acceptance(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::AUTHOR_PASS,
            EngineeringTaskStatus::ACCEPTED,
            [
                'actor_id' => 'agent:reviewer',
                'author_id' => 'agent:local-code',
                'reviewer_id' => 'agent:reviewer',
            ]
        );
    }

    public function test_it_rejects_an_author_pass_submitted_by_another_identity(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::RUNNING,
            EngineeringTaskStatus::AUTHOR_PASS,
            [
                'actor_id' => 'agent:reviewer',
                'author_id' => 'agent:local-code',
                'evidence' => [['type' => 'test_report']],
            ]
        );
    }

    public function test_it_rejects_acceptance_when_actor_does_not_match_reviewer(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::AUTHOR_PASS,
            EngineeringTaskStatus::ACCEPTED,
            [
                'actor_id' => 'agent:coordinator',
                'author_id' => 'agent:local-code',
                'reviewer_id' => 'agent:reviewer',
                'evidence' => [['type' => 'review_report']],
            ]
        );
    }

    public function test_it_requires_a_reason_to_reopen_a_held_task(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::HOLD,
            EngineeringTaskStatus::READY
        );
    }

    public function test_it_allows_reopening_a_failed_task_with_a_reason(): void
    {
        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::FAIL,
            EngineeringTaskStatus::READY,
            ['reason' => 'The blocker has been resolved.']
        );

        $this->assertTrue(true);
    }

    public function test_it_requires_a_failure_reason(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::RUNNING,
            EngineeringTaskStatus::FAIL
        );
    }

    public function test_accepted_tasks_are_terminal(): void
    {
        $this->expectException(DomainException::class);

        TaskStatusTransition::assertAllowed(
            EngineeringTaskStatus::ACCEPTED,
            EngineeringTaskStatus::READY
        );
    }
}
