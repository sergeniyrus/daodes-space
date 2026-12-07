<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeedSetupChallengeTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_verification_requires_decrypting_the_one_time_challenge(): void
    {
        $user = $this->createUser();
        $clientKeypair = sodium_crypto_box_keypair();
        $clientPublicKey = sodium_crypto_box_publickey($clientKeypair);
        $clientSecretKey = sodium_crypto_box_secretkey($clientKeypair);
        $publicKeyB64 = base64_encode($clientPublicKey);

        $challengeResponse = $this->actingAs($user)
            ->postJson('/setup-keys/challenge', ['public_key' => $publicKeyB64])
            ->assertOk();

        $challengeData = $challengeResponse->json();
        $serverPublicKey = base64_decode($challengeData['server_public_key'], true);
        $challengeKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $clientSecretKey,
            $serverPublicKey
        );
        $challenge = sodium_crypto_box_open(
            base64_decode($challengeData['encrypted_challenge'], true),
            base64_decode($challengeData['nonce'], true),
            $challengeKeypair
        );

        $this->assertNotFalse($challenge);
        $this->assertSame(32, strlen($challenge));

        $this->actingAs($user)
            ->postJson('/setup-keys/verify', [
                'public_key' => $publicKeyB64,
                'challenge_response' => base64_encode($challenge),
                'current_password' => 'test-password',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertSessionHas('messenger_device_seed_verified_at');

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'public_key' => $publicKeyB64,
        ]);
    }

    public function test_public_key_alone_cannot_verify_seed_phrase(): void
    {
        $user = $this->createUser();
        $clientKeypair = sodium_crypto_box_keypair();
        $publicKeyB64 = base64_encode(sodium_crypto_box_publickey($clientKeypair));

        $this->actingAs($user)
            ->postJson('/setup-keys/verify', [
                'public_key' => $publicKeyB64,
            ])
            ->assertUnprocessable();

        $this->assertDatabaseMissing('user_profiles', [
            'user_id' => $user->id,
            'public_key' => $publicKeyB64,
        ]);
    }

    public function test_challenge_response_cannot_be_replayed_for_a_different_public_key(): void
    {
        $user = $this->createUser();
        $firstKeypair = sodium_crypto_box_keypair();
        $secondKeypair = sodium_crypto_box_keypair();
        $firstPublicKey = base64_encode(sodium_crypto_box_publickey($firstKeypair));
        $secondPublicKey = base64_encode(sodium_crypto_box_publickey($secondKeypair));

        $this->actingAs($user)
            ->postJson('/setup-keys/challenge', ['public_key' => $firstPublicKey])
            ->assertOk();

        $this->actingAs($user)
            ->postJson('/setup-keys/verify', [
                'public_key' => $secondPublicKey,
                'challenge_response' => base64_encode(random_bytes(32)),
                'current_password' => 'test-password',
            ])
            ->assertStatus(400);

        $this->assertDatabaseMissing('user_profiles', [
            'user_id' => $user->id,
            'public_key' => $secondPublicKey,
        ]);
    }

    public function test_expired_challenge_cannot_verify_seed_phrase(): void
    {
        $user = $this->createUser();
        $clientKeypair = sodium_crypto_box_keypair();
        $publicKeyB64 = base64_encode(sodium_crypto_box_publickey($clientKeypair));

        $this->actingAs($user)
            ->withSession([
                'messenger_seed_challenge' => base64_encode(random_bytes(32)),
                'messenger_seed_challenge_expires_at' => now()->subSecond()->timestamp,
            ])
            ->postJson('/setup-keys/verify', [
                'public_key' => $publicKeyB64,
                'challenge_response' => base64_encode(random_bytes(32)),
                'current_password' => 'test-password',
            ])
            ->assertStatus(400);

        $this->assertDatabaseMissing('user_profiles', [
            'user_id' => $user->id,
            'public_key' => $publicKeyB64,
        ]);
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'seed_challenge_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
