<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\EngineeringAgent\Contracts\DapMessage;
use App\EngineeringAgent\Contracts\DapMessageType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DapMessageTest extends TestCase
{
    public function test_it_accepts_and_round_trips_a_valid_message(): void
    {
        $message = DapMessage::fromArray($this->validMessage());

        $this->assertSame('dap/1.0', $message->protocol);
        $this->assertSame(DapMessageType::TASK, $message->messageType);
        $this->assertSame('task_01jexample000000000001', $message->taskId);
        $this->assertSame($this->validMessage(), $message->toArray());
    }

    public function test_it_rejects_an_unknown_protocol_version(): void
    {
        $data = $this->validMessage();
        $data['protocol'] = 'dap/2.0';

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_unknown_envelope_fields(): void
    {
        $data = $this->validMessage();
        $data['execute_shell'] = true;

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_an_unregistered_sender_identity(): void
    {
        $data = $this->validMessage();
        $data['sender'] = 'root';

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_an_invalid_repository_commit(): void
    {
        $data = $this->validMessage();
        $data['project']['base_sha'] = 'not-a-commit';

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_non_https_evidence_urls(): void
    {
        $data = $this->validMessage();
        $data['evidence'] = [[
            'type' => 'pull_request',
            'url' => 'http://github.com/example/repo/pull/1',
        ]];

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_non_json_payload_values(): void
    {
        $data = $this->validMessage();
        $data['payload']['unexpected'] = new \stdClass();

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_envelopes_over_the_size_limit(): void
    {
        $data = $this->validMessage();
        $data['payload']['description'] = str_repeat('x', 66000);

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_impossible_calendar_dates(): void
    {
        $data = $this->validMessage();
        $data['created_at'] = '2026-02-30T12:00:00Z';

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_null_optional_evidence_instead_of_silently_dropping_it(): void
    {
        $data = $this->validMessage();
        $data['evidence'] = null;

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_null_optional_project_fields(): void
    {
        $data = $this->validMessage();
        $data['project']['base_ref'] = null;

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_null_optional_evidence_hashes(): void
    {
        foreach (['sha256', 'commit_sha'] as $field) {
            $data = $this->validMessage();
            $data['evidence'][0][$field] = null;

            try {
                DapMessage::fromArray($data);
                $this->fail('Expected null evidence hash to be rejected: ' . $field);
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_it_rejects_unknown_message_types(): void
    {
        $data = $this->validMessage();
        $data['message_type'] = 'execute';

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    public function test_it_rejects_whitespace_padded_identity_fields(): void
    {
        $data = $this->validMessage();
        $data['sender'] = ' agent:coordinator';

        $this->expectException(InvalidArgumentException::class);

        DapMessage::fromArray($data);
    }

    private function validMessage(): array
    {
        return [
            'protocol' => 'dap/1.0',
            'message_id' => 'msg_01jexample0000000000000001',
            'message_type' => 'task',
            'task_id' => 'task_01jexample000000000001',
            'correlation_id' => 'corr_01jexample000000000001',
            'idempotency_key' => 'task_01jexample000001:dispatch:1',
            'sender' => 'agent:coordinator',
            'recipient' => 'agent:local-code',
            'created_at' => '2026-12-30T00:00:00Z',
            'project' => [
                'key' => 'daodes-space',
                'repository' => 'sergeniyrus/daodes-space',
                'base_ref' => 'main',
                'base_sha' => 'dea03725fc4b3aaf630a5778b7c53f5a60a8f931',
            ],
            'payload' => [
                'title' => 'Implement a bounded protocol validator',
                'priority' => 'normal',
                'requirements' => ['strict envelope validation'],
            ],
            'evidence' => [[
                'type' => 'commit',
                'commit_sha' => 'dea03725fc4b3aaf630a5778b7c53f5a60a8f931',
                'label' => 'Pinned source baseline',
            ]],
        ];
    }
}
