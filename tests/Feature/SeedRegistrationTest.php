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

    public function test_registration_persists_only_the_seed_v2_public_key(): void
    {
        $publicKey = base64_encode(random_bytes(32));

        $encryption = $this->mock(EncryptionService::class);
        $encryption->shouldReceive('encrypt')
            ->once()
            ->with('password-reset-key')
            ->andReturn('encrypted-password-reset-key');

        $response = $this->withSession([
            'pending_user' => [
                'name' => 'seedv2_registration',
                'keyword' => 'password-reset-key',
                'password' => Hash::make('registration-password'),
            ],
        ])->post(route('seed.save'), [
            'public_key' => $publicKey,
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

        $response = $this->withSession([
            'pending_user' => [
                'name' => 'seedv2_invalid',
                'keyword' => 'password-reset-key',
                'password' => Hash::make('registration-password'),
            ],
        ])->postJson(route('seed.save'), [
            'public_key' => base64_encode(random_bytes(12)),
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['name' => 'seedv2_invalid']);
    }
}
