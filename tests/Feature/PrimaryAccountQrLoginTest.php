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
            ->assertSee('checked', false);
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
            ->assertJsonPath('redirect', route('auth.seed.setup'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotEmpty($user->fresh()->getRememberToken(), 'QR sign-in must issue a persistent remember token.');
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'consumed',
        ]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson(route('login.qr.complete', ['challenge' => $challenge]))
            ->assertStatus(410);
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

    public function test_native_deschat_can_sign_in_after_a_trusted_browser_approves_its_qr_code(): void
    {
        $created = $this->postJson('/api/messenger/v1/auth/qr/mobile')->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $this->assertSame(64, strlen($browserKey));

        $user = $this->createUser();
        $this->actingAs($user)
            ->get(route('login.qr.confirm', ['challenge' => $challenge]))
            ->assertOk()
            ->assertSee('мобильное приложение DAODES DESChat');

        $this->actingAs($user)
            ->postJson(route('login.qr.approve', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $completed = $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson('/api/messenger/v1/auth/qr/mobile/' . $challenge . '/complete')
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('user.id', $user->id);

        $token = $completed->json('access_token');
        $this->assertNotEmpty($token);

        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson('/api/messenger/v1/auth/qr/mobile/' . $challenge . '/complete')
            ->assertStatus(410);
    }

    public function test_native_qr_login_rejects_an_invalid_browser_key(): void
    {
        $created = $this->postJson('/api/messenger/v1/auth/qr/mobile')->assertOk();
        $challenge = $created->json('challenge_id');

        $this->withHeader('X-QR-Browser-Key', str_repeat('x', 64))
            ->postJson('/api/messenger/v1/auth/qr/mobile/' . $challenge . '/complete')
            ->assertNotFound();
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
