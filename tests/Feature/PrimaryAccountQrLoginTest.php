<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
