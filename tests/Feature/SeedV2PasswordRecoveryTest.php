<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedV2PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_v2_challenge_grants_one_time_password_reset(): void
    {
        $keyPair = sodium_crypto_box_keypair();
        $publicKey = base64_encode(sodium_crypto_box_publickey($keyPair));
        $user = User::query()->create([
            'name' => 'seedv2user',
            'password' => bcrypt('old-password-123'),
        ]);
        $user->profile()->create(['public_key' => $publicKey, 'seed_version' => 2]);

        $challengeResponse = $this->postJson(route('partner.password.submit'), [
            'username' => $user->name,
        ])->assertOk()->json();

        $challengeKeyPair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            sodium_crypto_box_secretkey($keyPair),
            base64_decode($challengeResponse['server_public_key'], true)
        );
        $challenge = sodium_crypto_box_open(
            base64_decode($challengeResponse['encrypted_challenge'], true),
            base64_decode($challengeResponse['nonce'], true),
            $challengeKeyPair
        );
        $this->assertNotFalse($challenge);

        $this->postJson(route('partner.password.verify'), [
            'challenge_response' => base64_encode($challenge),
        ])->assertOk()->assertJsonPath('redirect', route('partner.password.reset'));

        $this->post(route('partner.password.update'), [
            'password' => 'new-secure-password-123',
            'password_confirmation' => 'new-secure-password-123',
        ])->assertRedirect(route('partner.login'));

        $this->assertTrue(password_verify('new-secure-password-123', $user->fresh()->password));

        $this->post(route('partner.password.update'), [
            'password' => 'another-secure-password-123',
            'password_confirmation' => 'another-secure-password-123',
        ])->assertRedirect(route('password.request'));
    }

    public function test_accounts_without_seed_v2_cannot_start_seed_recovery(): void
    {
        $user = User::query()->create(['name' => 'legacyuser', 'password' => bcrypt('old-password-123')]);
        $this->postJson(route('partner.password.submit'), ['username' => $user->name])->assertStatus(422);
    }
}
