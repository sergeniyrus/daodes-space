<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class QrVolatileRelayFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_browser_qr_ciphertext_is_relayed_from_volatile_redis_and_acknowledged_once(): void
    {
        $accountPair = sodium_crypto_box_keypair();
        $user = new User();
        $user->name = 'qr_relay_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-qr-relay-keyword';
        $user->save();
        $user->profile()->updateOrCreate([], [
            'public_key' => base64_encode(sodium_crypto_box_publickey($accountPair)),
            'seed_version' => 2,
        ]);

        $browserPair = sodium_crypto_box_keypair();
        $browserPublic = base64_encode(sodium_crypto_box_publickey($browserPair));
        $browserDeviceId = (string) Str::uuid();
        $created = $this->postJson('/login/qr', [
            'browser_public_key' => $browserPublic,
            'browser_device_id' => $browserDeviceId,
        ])->assertOk();

        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $encrypted = base64_encode(random_bytes(48));
        $nonce = base64_encode(random_bytes(24));
        $relayPayload = [
            'encrypted_account_secret' => $encrypted,
            'account_secret_nonce' => $nonce,
            'browser_public_key' => $browserPublic,
            'browser_device_id' => $browserDeviceId,
        ];

        $redis = Mockery::mock();
        $redis->shouldReceive('command')->times(3)->with('CONFIG', ['GET', 'save'])->andReturn(['save' => '']);
        $redis->shouldReceive('command')->times(3)->with('CONFIG', ['GET', 'appendonly'])->andReturn(['appendonly' => 'no']);
        $redis->shouldReceive('command')->times(3)->with('INFO', ['replication'])->andReturn("# Replication\r\nrole:master\r\nconnected_slaves:0\r\n");
        $redis->shouldReceive('command')->once()->withArgs(fn ($command, $arguments) =>
            $command === 'SET'
            && $arguments[0] === 'daodes:qr-relay:v1:' . $challenge
            && $arguments[2] === 'EX'
            && $arguments[3] === 300
            && $arguments[4] === 'NX'
        )->andReturn('OK');
        $redis->shouldReceive('get')->once()->with('daodes:qr-relay:v1:' . $challenge)
            ->andReturn(json_encode($relayPayload, JSON_THROW_ON_ERROR));
        $redis->shouldReceive('del')->once()->with('daodes:qr-relay:v1:' . $challenge)->andReturn(1);
        Redis::shouldReceive('connection')->times(3)->with('qr_relay')->andReturn($redis);

        $this->actingAs($user)->postJson("/login/qr/{$challenge}/approve", [
            'encrypted_account_secret' => $encrypted,
            'account_secret_nonce' => $nonce,
        ])->assertOk()->assertJsonPath('status', 'approved');

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/login/qr/{$challenge}/complete")
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('encrypted_account_secret', $encrypted)
            ->assertJsonPath('account_secret_nonce', $nonce)
            ->assertJsonPath('browser_public_key', $browserPublic)
            ->assertJsonPath('browser_device_id', $browserDeviceId);

        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $browserDeviceId,
            'device_name' => 'Authorized Browser',
            'public_key' => $browserPublic,
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/login/qr/{$challenge}/transfer/ack")
            ->assertOk()
            ->assertJsonPath('status', 'acknowledged');

        $this->assertTrue(Schema::hasColumn('web_qr_login_challenges', 'encrypted_account_secret'));
        $this->assertTrue(Schema::hasColumn('web_qr_login_challenges', 'account_secret_nonce'));
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'encrypted_account_secret' => null,
            'account_secret_nonce' => null,
        ]);
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'consumed',
            'approved_user_id' => $user->id,
        ]);
    }

    public function test_browser_qr_approval_fails_closed_when_volatile_redis_is_unavailable(): void
    {
        $accountPair = sodium_crypto_box_keypair();
        $user = new User();
        $user->name = 'qr_relay_unavailable_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-qr-relay-keyword';
        $user->save();
        $user->profile()->updateOrCreate([], [
            'public_key' => base64_encode(sodium_crypto_box_publickey($accountPair)),
            'seed_version' => 2,
        ]);

        $browserPair = sodium_crypto_box_keypair();
        $created = $this->postJson('/login/qr', [
            'browser_public_key' => base64_encode(sodium_crypto_box_publickey($browserPair)),
            'browser_device_id' => (string) Str::uuid(),
        ])->assertOk();

        $redis = Mockery::mock();
        $redis->shouldReceive('command')->with('CONFIG', ['GET', 'save'])->andReturn(['save' => '900 1']);
        $redis->shouldReceive('command')->with('CONFIG', ['GET', 'appendonly'])->andReturn(['appendonly' => 'no']);
        Redis::shouldReceive('connection')->once()->with('qr_relay')->andReturn($redis);

        $this->actingAs($user)->postJson('/login/qr/' . $created->json('challenge_id') . '/approve', [
            'encrypted_account_secret' => base64_encode(random_bytes(48)),
            'account_secret_nonce' => base64_encode(random_bytes(24)),
        ])->assertStatus(503);

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $created->json('challenge_id'),
            'status' => 'pending',
            'approved_user_id' => null,
        ]);
    }
}
