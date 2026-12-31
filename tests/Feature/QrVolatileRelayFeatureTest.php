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

        $this->assertFalse(Schema::hasColumn('web_qr_login_challenges', 'encrypted_account_secret'));
        $this->assertFalse(Schema::hasColumn('web_qr_login_challenges', 'account_secret_nonce'));
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'consumed',
            'approved_user_id' => $user->id,
        ]);
    }

    public function test_browser_qr_login_can_verify_seed_and_register_device_after_session_rotation(): void
    {
        $accountPair = sodium_crypto_box_keypair();
        $accountSecret = sodium_crypto_box_secretkey($accountPair);
        $accountPublicBytes = sodium_crypto_box_publickey($accountPair);
        $accountPublic = base64_encode($accountPublicBytes);

        $user = new User();
        $user->name = 'qr_enrollment_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-qr-enrollment-keyword';
        $user->save();
        $user->profile()->updateOrCreate([], [
            'public_key' => $accountPublic,
            'seed_version' => 2,
        ]);

        $browserPair = sodium_crypto_box_keypair();
        $browserPublicBytes = sodium_crypto_box_publickey($browserPair);
        $browserPublic = base64_encode($browserPublicBytes);
        $browserDeviceId = (string) Str::uuid();
        $created = $this->postJson('/login/qr', [
            'browser_public_key' => $browserPublic,
            'browser_device_id' => $browserDeviceId,
        ])->assertOk();

        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $relayNonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $phoneToBrowserKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            $browserPublicBytes
        );
        $encryptedAccountSecret = sodium_crypto_box($accountSecret, $relayNonce, $phoneToBrowserKeypair);
        $encrypted = base64_encode($encryptedAccountSecret);
        $nonce = base64_encode($relayNonce);
        sodium_memzero($phoneToBrowserKeypair);

        $redis = Mockery::mock();
        $redis->shouldReceive('command')->times(3)->with('CONFIG', ['GET', 'save'])->andReturn(['save' => '']);
        $redis->shouldReceive('command')->times(3)->with('CONFIG', ['GET', 'appendonly'])->andReturn(['appendonly' => 'no']);
        $redis->shouldReceive('command')->times(3)->with('INFO', ['replication'])->andReturn("# Replication\\r\\nrole:master\\r\\nconnected_slaves:0\\r\\n");
        $redis->shouldReceive('command')->once()->withArgs(fn ($command, $arguments) =>
            $command === 'SET'
            && $arguments[0] === 'daodes:qr-relay:v1:' . $challenge
            && $arguments[2] === 'EX'
            && $arguments[3] === 300
            && $arguments[4] === 'NX'
        )->andReturn('OK');
        $redis->shouldReceive('get')->once()->with('daodes:qr-relay:v1:' . $challenge)
            ->andReturn(json_encode([
                'encrypted_account_secret' => $encrypted,
                'account_secret_nonce' => $nonce,
                'browser_public_key' => $browserPublic,
                'browser_device_id' => $browserDeviceId,
            ], JSON_THROW_ON_ERROR));
        $redis->shouldReceive('del')->once()->with('daodes:qr-relay:v1:' . $challenge)->andReturn(1);
        Redis::shouldReceive('connection')->times(3)->with('qr_relay')->andReturn($redis);

        $this->actingAs($user)
            ->postJson("/login/qr/{$challenge}/approve", [
                'encrypted_account_secret' => $encrypted,
                'account_secret_nonce' => $nonce,
            ])->assertOk()->assertJsonPath('status', 'approved');

        $completed = $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/login/qr/{$challenge}/complete")
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('browser_device_id', $browserDeviceId)
            ->assertHeader('X-CSRF-TOKEN');

        $this->assertAuthenticatedAs($user);
        $this->assertNotEmpty($completed->headers->get('X-CSRF-TOKEN'));

        $this->getJson('/profile/public-key')
            ->assertOk()
            ->assertExactJson($accountPublic);

        $seedChallenge = $this->postJson('/setup-keys/challenge', [
            'public_key' => $accountPublic,
        ])->assertOk();

        $serverPublic = base64_decode($seedChallenge->json('server_public_key'), true);
        $serverNonce = base64_decode($seedChallenge->json('nonce'), true);
        $serverCiphertext = base64_decode($seedChallenge->json('encrypted_challenge'), true);
        $serverRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            $serverPublic
        );
        $proof = sodium_crypto_box_open($serverCiphertext, $serverNonce, $serverRecipientKeypair);
        sodium_memzero($serverRecipientKeypair);
        $this->assertIsString($proof);
        $this->assertSame(32, strlen($proof));

        $this->postJson('/setup-keys/verify', [
            'public_key' => $accountPublic,
            'challenge_response' => base64_encode($proof),
        ])->assertOk()->assertJsonPath('status', 'success');
        sodium_memzero($proof);

        $devicePrivateKey = sodium_crypto_box_secretkey($browserPair);
        $this->postJson('/messenger/devices', [
            'device_id' => $browserDeviceId,
            'device_name' => 'DAODES DESChat · Browser · Test',
            'public_key' => $browserPublic,
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES)),
        ])->assertCreated()->assertJsonPath('device_id', $browserDeviceId);
        sodium_memzero($devicePrivateKey);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/login/qr/{$challenge}/transfer/ack")
            ->assertOk()
            ->assertJsonPath('status', 'acknowledged');

        $this->assertDatabaseHas('chat_devices', [
            'user_id' => $user->id,
            'device_uuid' => $browserDeviceId,
            'public_key' => $browserPublic,
            'revoked_at' => null,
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
