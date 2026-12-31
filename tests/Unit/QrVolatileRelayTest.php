<?php

namespace Tests\Unit;

use App\Services\QrVolatileRelay;
use Illuminate\Support\Facades\Redis;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class QrVolatileRelayTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function redisMock(array $save = ['save' => ''], array $appendOnly = ['appendonly' => 'no'], int $calls = 1, int $infoCalls = 1)
    {
        $redis = Mockery::mock();
        $redis->shouldReceive('command')->times($calls)->with('CONFIG', ['GET', 'save'])->andReturn($save);
        $redis->shouldReceive('command')->times($calls)->with('CONFIG', ['GET', 'appendonly'])->andReturn($appendOnly);
        $redis->shouldReceive('command')->times($infoCalls)->with('INFO', ['replication'])->andReturn("# Replication\r\nrole:master\r\nconnected_slaves:0\r\n");

        return $redis;
    }

    public function test_put_uses_a_non_persistent_dedicated_redis_connection_and_short_ttl(): void
    {
        $redis = $this->redisMock();
        $redis->shouldReceive('command')
            ->once()
            ->withArgs(function ($command, $arguments) {
                return $command === 'SET'
                    && $arguments[0] === 'daodes:qr-relay:v1:challenge-1'
                    && $arguments[2] === 'EX'
                    && $arguments[3] === 300
                    && $arguments[4] === 'NX';
            })
            ->andReturn('OK');

        Redis::shouldReceive('connection')->once()->with('qr_relay')->andReturn($redis);

        $this->assertTrue((new QrVolatileRelay())->put('challenge-1', [
            'encrypted_account_secret' => base64_encode(random_bytes(48)),
            'account_secret_nonce' => base64_encode(random_bytes(24)),
            'browser_public_key' => base64_encode(random_bytes(32)),
            'browser_device_id' => '00000000-0000-4000-8000-000000000001',
        ]));
    }

    public function test_put_is_idempotent_for_same_replay_payload(): void
    {
        $payload = [
            'encrypted_account_secret' => base64_encode(random_bytes(48)),
            'account_secret_nonce' => base64_encode(random_bytes(24)),
            'browser_public_key' => base64_encode(random_bytes(32)),
            'browser_device_id' => '00000000-0000-4000-8000-000000000001',
        ];
        $redis = $this->redisMock();
        $redis->shouldReceive('command')->withArgs(fn ($command, $arguments) => $command === 'SET' && is_array($arguments))->andReturn(false);
        $redis->shouldReceive('get')->once()->andReturn(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        Redis::shouldReceive('connection')->once()->with('qr_relay')->andReturn($redis);

        $this->assertTrue((new QrVolatileRelay())->put('challenge-1', $payload));
    }

    public function test_put_fails_closed_when_rdb_persistence_is_enabled(): void
    {
        $redis = $this->redisMock(['save' => '900 1'], ['appendonly' => 'no'], 1, 0);
        Redis::shouldReceive('connection')->once()->with('qr_relay')->andReturn($redis);

        $this->expectException(RuntimeException::class);
        (new QrVolatileRelay())->put('challenge-1', ['ciphertext' => 'opaque']);
    }

    public function test_put_fails_closed_when_aof_persistence_is_enabled(): void
    {
        $redis = $this->redisMock(['save' => ''], ['appendonly' => 'yes'], 1, 0);
        Redis::shouldReceive('connection')->once()->with('qr_relay')->andReturn($redis);

        $this->expectException(RuntimeException::class);
        (new QrVolatileRelay())->put('challenge-aof', ['ciphertext' => 'opaque']);
    }

    public function test_put_fails_closed_when_redis_is_a_replica(): void
    {
        $redis = Mockery::mock();
        $redis->shouldReceive('command')->once()->with('CONFIG', ['GET', 'save'])->andReturn(['save' => '']);
        $redis->shouldReceive('command')->once()->with('CONFIG', ['GET', 'appendonly'])->andReturn(['appendonly' => 'no']);
        $redis->shouldReceive('command')->once()->with('INFO', ['replication'])
            ->andReturn("# Replication\r\nrole:slave\r\nconnected_slaves:0\r\n");
        Redis::shouldReceive('connection')->once()->with('qr_relay')->andReturn($redis);

        $this->expectException(RuntimeException::class);
        (new QrVolatileRelay())->put('challenge-replica', ['ciphertext' => 'opaque']);
    }

    public function test_get_and_acknowledge_use_the_same_volatile_key(): void
    {
        $payload = [
            'encrypted_account_secret' => 'ciphertext',
            'account_secret_nonce' => 'nonce',
            'browser_public_key' => 'public',
            'browser_device_id' => '00000000-0000-4000-8000-000000000001',
        ];
        $redis = $this->redisMock(['save' => ''], ['appendonly' => 'no'], 2, 2);
        $redis->shouldReceive('get')->once()->with('daodes:qr-relay:v1:challenge-2')
            ->andReturn(json_encode($payload, JSON_THROW_ON_ERROR));
        $redis->shouldReceive('del')->once()->with('daodes:qr-relay:v1:challenge-2')->andReturn(1);
        Redis::shouldReceive('connection')->twice()->with('qr_relay')->andReturn($redis);

        $relay = new QrVolatileRelay();
        $this->assertSame($payload, $relay->get('challenge-2'));
        $relay->acknowledge('challenge-2');
    }
}
