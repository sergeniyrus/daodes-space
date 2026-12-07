<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EncryptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeedRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_persists_public_key_only_after_private_key_proof(): void
    {
        $keypair = sodium_crypto_box_keypair();
        $publicKey = base64_encode(sodium_crypto_box_publickey($keypair));
        $secretKey = sodium_crypto_box_secretkey($keypair);
        $session = $this->pendingRegistrationSession();

        $this->mock(EncryptionService::class)
            ->shouldReceive('encrypt')
            ->once()
            ->with('password-reset-key')
            ->andReturn('encrypted-password-reset-key');

        $challengeResponse = $this->withSession($session)
            ->postJson(route('seed.challenge'), ['public_key' => $publicKey])
            ->assertOk();

        $challengeData = $challengeResponse->json();
        $challengeKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $secretKey,
            base64_decode($challengeData['server_public_key'], true)
        );
        $challenge = sodium_crypto_box_open(
            base64_decode($challengeData['encrypted_challenge'], true),
            base64_decode($challengeData['nonce'], true),
            $challengeKeypair
        );

        $this->assertNotFalse($challenge);
        $this->assertSame(32, strlen($challenge));

        $response = $this->post(route('seed.save'), [
            'public_key' => $publicKey,
            'challenge_response' => base64_encode($challenge),
        ]);

        $response->assertRedirect(route('login'));

        $user = User::where('name', 'seedv2_registration')->firstOrFail();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'keyword' => 'encrypted-password-reset-key',
        ]);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'public_key' => $publicKey,
            'seed_version' => 2,
        ]);

        $response->assertSessionMissing('pending_user');
    }

    public function test_registration_rejects_a_malformed_public_key_without_creating_user(): void
    {
        $this->mock(EncryptionService::class);

        $response = $this->withSession($this->pendingRegistrationSession())
            ->postJson(route('seed.save'), [
                'public_key' => base64_encode(random_bytes(12)),
                'challenge_response' => base64_encode(random_bytes(32)),
            ]);

        $response->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['name' => 'seedv2_registration']);
    }

    public function test_registration_rejects_a_public_key_without_a_session_challenge(): void
    {
        $this->mock(EncryptionService::class);

        $keypair = sodium_crypto_box_keypair();
        $response = $this->withSession($this->pendingRegistrationSession())
            ->postJson(route('seed.save'), [
                'public_key' => base64_encode(sodium_crypto_box_publickey($keypair)),
                'challenge_response' => base64_encode(random_bytes(32)),
            ]);

        $response->assertStatus(400);
        $this->assertDatabaseMissing('users', ['name' => 'seedv2_registration']);
    }

    private function pendingRegistrationSession(): array
    {
        return [
            'pending_user' => [
                'name' => 'seedv2_registration',
                'keyword' => 'password-reset-key',
                'password' => Hash::make('registration-password'),
            ],
        ];
    }
}
