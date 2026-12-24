<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerSeedLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_v2_owner_can_sign_in_without_sending_recovery_material(): void
    {
        $user = $this->createUser();
        $accountSecret = random_bytes(SODIUM_CRYPTO_BOX_SECRETKEYBYTES);
        $accountPublic = sodium_crypto_scalarmult_base($accountSecret);
        $publicKey = base64_encode($accountPublic);

        $user->profile()->updateOrCreate([], [
            'public_key' => $publicKey,
            'seed_version' => 2,
        ]);

        $challenge = $this->postJson('/api/messenger/v1/auth/seed/challenge', [
            'public_key' => $publicKey,
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->json();

        $clientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            base64_decode($challenge['server_public_key'], true)
        );
        $proof = sodium_crypto_box_open(
            base64_decode($challenge['encrypted_challenge'], true),
            base64_decode($challenge['nonce'], true),
            $clientKeypair
        );

        $this->assertNotFalse($proof);

        $login = $this->postJson('/api/messenger/v1/auth/seed/login', [
            'challenge_id' => $challenge['challenge_id'],
            'public_key' => $publicKey,
            'challenge_response' => base64_encode($proof),
            'device_name' => 'DESChat Seed test',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.seed_version', 2);

        $token = $login->json('access_token');
        $this->assertNotEmpty($token);

        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_seed_v2_login_challenge_is_one_time_and_cannot_be_replayed(): void
    {
        $user = $this->createUser();
        $accountSecret = random_bytes(SODIUM_CRYPTO_BOX_SECRETKEYBYTES);
        $publicKey = base64_encode(sodium_crypto_scalarmult_base($accountSecret));

        $user->profile()->updateOrCreate([], [
            'public_key' => $publicKey,
            'seed_version' => 2,
        ]);

        $challenge = $this->postJson('/api/messenger/v1/auth/seed/challenge', [
            'public_key' => $publicKey,
        ])->assertOk()->json();

        $clientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            base64_decode($challenge['server_public_key'], true)
        );
        $proof = sodium_crypto_box_open(
            base64_decode($challenge['encrypted_challenge'], true),
            base64_decode($challenge['nonce'], true),
            $clientKeypair
        );
        $payload = [
            'challenge_id' => $challenge['challenge_id'],
            'public_key' => $publicKey,
            'challenge_response' => base64_encode($proof),
            'device_name' => 'DESChat Seed test',
        ];

        $this->postJson('/api/messenger/v1/auth/seed/login', $payload)
            ->assertOk();

        $this->postJson('/api/messenger/v1/auth/seed/login', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Подтверждение Seed v2 недействительно или истекло.');
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'deschat_seed_login_' . Str::uuid();
        $user->password = 'correct-test-password';
        $user->keyword = 'synthetic-deschat-seed-test';
        $user->save();

        return $user;
    }

    public function test_seed_login_does_not_disclose_unknown_public_keys(): void
    {
        $response = $this->postJson('/api/messenger/v1/auth/seed/challenge', [
            'public_key' => base64_encode(random_bytes(SODIUM_CRYPTO_BOX_PUBLICKEYBYTES)),
        ])->assertUnprocessable();

        $response->assertJsonPath('message', 'Не удалось подтвердить Seed v2.');
    }
}
