<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrimaryAccountQrLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_primary_login_page_offers_qr_sign_in(): void
    {
        $this->get(route('partner.login'))
            ->assertOk()
            ->assertSee('Войти по QR-коду')
            ->assertSee('qr-login-start')
            ->assertSee('name="remember"', false)
            ->assertSee('checked', false)
            ->assertSee('js/vendor/qrcode.min.js')
            ->assertSee('data-qr-protocol="seed-v2-device-v1"', false);
        $script = file_get_contents(resource_path('js/chat/qr-login.js'));
        $this->assertIsString($script);
        $this->assertStringContainsString('error.status === 429', $script);
        $this->assertStringContainsString('browser_public_key', $script);
        $this->assertStringContainsString('browser_device_id', $script);
        $this->assertStringContainsString('storeDevicePrivateKey', $script);
    }

    public function test_qr_challenge_is_created_and_bound_to_browser_secret(): void
    {
        $response = $this->postJson(route('login.qr.create'))->assertOk();
        $challenge = $response->json('challenge_id');
        $browserKey = $response->json('browser_key');

        $this->assertNotEmpty($challenge);
        $this->assertSame(64, strlen($browserKey));
        $this->assertSame(
            route('login.qr.confirm', ['challenge' => $challenge]),
            $response->json('confirm_url')
        );

        $storedHash = DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->value('browser_secret_hash');

        $this->assertSame(hash('sha256', $browserKey), $storedHash);
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'pending',
        ]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->getJson(route('login.qr.status', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'pending');
    }

    public function test_primary_qr_challenge_accepts_a_browser_device_key_binding(): void
    {
        $keyPair = sodium_crypto_box_keypair();
        $publicKey = base64_encode(sodium_crypto_box_publickey($keyPair));
        $deviceId = (string) Str::uuid();

        $response = $this->postJson(route('login.qr.create'), [
            'browser_public_key' => $publicKey,
            'browser_device_id' => $deviceId,
        ])->assertOk();

        $challenge = $response->json('challenge_id');
        $this->assertSame($publicKey, $response->json('browser_public_key'));
        $this->assertSame($deviceId, DB::table('web_qr_login_challenges')->where('id', $challenge)->value('browser_device_id'));
        $this->assertSame($publicKey, DB::table('web_qr_login_challenges')->where('id', $challenge)->value('browser_public_key'));
    }

    public function test_qr_status_rejects_missing_or_invalid_browser_secret(): void
    {
        $response = $this->postJson(route('login.qr.create'))->assertOk();
        $challenge = $response->json('challenge_id');

        $this->getJson(route('login.qr.status', ['challenge' => $challenge]))
            ->assertNotFound();

        $this->withHeader('X-QR-Browser-Key', str_repeat('x', 64))
            ->getJson(route('login.qr.status', ['challenge' => $challenge]))
            ->assertNotFound();
    }

    public function test_authenticated_user_can_approve_and_complete_qr_login_only_once(): void
    {
        $created = $this->postJson(route('login.qr.create'))->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $user = $this->createUser();

        $this->actingAs($user)
            ->get(route('login.qr.confirm', ['challenge' => $challenge]))
            ->assertOk()
            ->assertSee($user->name)
            ->assertSee('Подтвердить вход');

        $this->post(route('login.qr.approve', ['challenge' => $challenge]))
            ->assertRedirect(route('home'));

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'approved_user_id' => $user->id,
            'status' => 'approved',
        ]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson(route('login.qr.complete', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('user_id', $user->id)
            ->assertJsonPath('redirect', route('auth.seed.setup'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotEmpty($user->fresh()->getRememberToken(), 'QR sign-in must issue a persistent remember token.');
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'consumed',
        ]);

        // A retry from the same browser is allowed briefly in case the
        // first successful response was lost before the browser received its session cookie.
        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson(route('login.qr.complete', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'authenticated');
    }

    public function test_primary_qr_login_respects_disabled_remember_preference(): void
    {
        $created = $this->postJson(route('login.qr.create'), ['remember' => false])->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $user = $this->createUser();

        $this->actingAs($user)
            ->post(route('login.qr.approve', ['challenge' => $challenge]))
            ->assertRedirect(route('home'));

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson(route('login.qr.complete', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'authenticated');

        $this->assertAuthenticatedAs($user);
        $this->assertEmpty($user->fresh()->getRememberToken());
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'remember' => false,
            'status' => 'consumed',
        ]);
    }

    public function test_expired_qr_challenge_cannot_be_confirmed(): void
    {
        $created = $this->postJson(route('login.qr.create'))->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');

        DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->update(['expires_at' => now()->subSecond()]);

        $user = $this->createUser();
        $this->actingAs($user)
            ->get(route('login.qr.confirm', ['challenge' => $challenge]))
            ->assertNotFound();

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->getJson(route('login.qr.status', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'expired');
    }

    public function test_approved_qr_challenge_transitions_to_expired_after_deadline(): void
    {
        $created = $this->postJson(route('login.qr.create'))->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $user = $this->createUser();

        $this->actingAs($user)
            ->post(route('login.qr.approve', ['challenge' => $challenge]))
            ->assertRedirect(route('home'));

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'approved',
        ]);

        DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->update(['expires_at' => now()->subSecond()]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->getJson(route('login.qr.status', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'expired');

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'expired',
        ]);
    }

    public function test_mobile_qr_challenge_is_created_and_bound_to_mobile_browser_secret(): void
    {
        $response = $this->postJson('/api/messenger/v1/auth/qr/mobile')->assertOk();
        $challenge = $response->json('challenge_id');
        $browserKey = $response->json('browser_key');

        $this->assertSame('pending', $response->json('status'));
        $this->assertSame(64, strlen($browserKey));
        $this->assertSame(
            route('login.qr.confirm', ['challenge' => $challenge]),
            $response->json('confirm_url')
        );
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey),
            'browser_name' => 'DAODES DESChat · мобильное приложение',
            'status' => 'pending',
        ]);
    }

    public function test_mobile_qr_login_requires_approval_and_issues_a_single_messenger_token(): void
    {
        $created = $this->postJson('/api/messenger/v1/auth/qr/mobile')->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $user = $this->createUser();

        $this->actingAs($user)
            ->get(route('login.qr.confirm', ['challenge' => $challenge]))
            ->assertOk()
            ->assertSee('разрешаете приложению DAODES DESChat войти')
            ->assertDontSee('в браузере на компьютере');

        $this->actingAs($user)
            ->post(route('login.qr.approve', ['challenge' => $challenge]))
            ->assertRedirect(route('home'));

        $completed = $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/api/messenger/v1/auth/qr/mobile/{$challenge}/complete")
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('user.id', $user->id);

        $accessToken = $completed->json('access_token');
        $this->assertNotEmpty($accessToken);

        // The browser approval above authenticates the web guard in this test
        // process. Clear that simulated browser session before testing the
        // separate mobile client's bearer-token request.
        $this->app['auth']->forgetGuards();

        $this->withToken($accessToken)
            ->getJson('/api/messenger/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', $user->name);

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'approved_user_id' => $user->id,
            'status' => 'consumed',
        ]);
        $this->assertSame(1, $user->tokens()->where('name', 'DAODES DESChat · QR')->count());

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/api/messenger/v1/auth/qr/mobile/{$challenge}/complete")
            ->assertOk()
            ->assertJsonPath('status', 'expired');

        $this->assertSame(1, $user->fresh()->tokens()->where('name', 'DAODES DESChat · QR')->count());
    }

    public function test_mobile_qr_login_rejects_invalid_browser_secret_and_expired_challenge(): void
    {
        $created = $this->postJson('/api/messenger/v1/auth/qr/mobile')->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');

        $this->withHeader('X-QR-Browser-Key', str_repeat('x', 64))
            ->postJson("/api/messenger/v1/auth/qr/mobile/{$challenge}/complete")
            ->assertNotFound();

        DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->update(['expires_at' => now()->subSecond()]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/api/messenger/v1/auth/qr/mobile/{$challenge}/complete")
            ->assertOk()
            ->assertJsonPath('status', 'expired');

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'expired',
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
        $redis->shouldReceive('command')->times(3)->with('INFO', ['replication'])->andReturn("# Replication\r\nrole:master\r\nconnected_slaves:0\r\n");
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
            ->assertJsonPath('public_key', $accountPublic)
            ->assertJsonPath('seed_version', 2);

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

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'qr_login_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-qr-test-keyword';
        $user->save();

        return $user;
    }
}
