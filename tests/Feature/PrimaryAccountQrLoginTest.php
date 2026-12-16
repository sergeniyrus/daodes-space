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
            ->assertSee('qr-login-start');
    }

    public function test_qr_challenge_is_created_and_bound_to_the_browser_session(): void
    {
        $response = $this->postJson(route('login.qr.create'))->assertOk();

        $challenge = $response->json('challenge_id');

        $this->assertNotEmpty($challenge);
        $this->assertSame(
            route('login.qr.confirm', ['challenge' => $challenge]),
            $response->json('confirm_url')
        );

        $storedSessionHash = DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->value('browser_session_hash');

        $this->assertSame(64, strlen($storedSessionHash));
        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'pending',
        ]);

        $this->getJson(route('login.qr.status', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'pending');
    }

    public function test_authenticated_user_can_approve_and_complete_qr_login_only_once(): void
    {
        $challenge = $this->postJson(route('login.qr.create'))
            ->assertOk()
            ->json('challenge_id');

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

        $this->postJson(route('login.qr.complete', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('redirect', route('auth.seed.setup'));

        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'consumed',
        ]);

        $this->postJson(route('login.qr.complete', ['challenge' => $challenge]))
            ->assertStatus(410);
    }

    public function test_expired_qr_challenge_cannot_be_confirmed(): void
    {
        $challenge = $this->postJson(route('login.qr.create'))
            ->assertOk()
            ->json('challenge_id');

        DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->update(['expires_at' => now()->subSecond()]);

        $user = $this->createUser();

        $this->actingAs($user)
            ->get(route('login.qr.confirm', ['challenge' => $challenge]))
            ->assertNotFound();

        $this->getJson(route('login.qr.status', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'expired');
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
