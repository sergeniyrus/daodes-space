<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerDeviceEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_enrollment_requires_recent_seed_verification(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->postJson('/messenger/devices', $this->devicePayload())
            ->assertForbidden();

        $this->assertDatabaseCount('chat_devices', 0);
    }

    public function test_verified_user_can_register_device_with_encrypted_private_key_backup(): void
    {
        $user = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('device_id', $payload['device_id']);

        $this->assertDatabaseHas('chat_devices', [
            'user_id' => $user->id,
            'device_uuid' => $payload['device_id'],
            'public_key' => $payload['public_key'],
            'encrypted_private_key' => $payload['encrypted_private_key'],
            'nonce' => $payload['nonce'],
            'revoked_at' => null,
        ]);
    }

    public function test_device_listing_is_account_scoped_and_never_returns_private_key_backup(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($owner)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        $ownerResponse = $this->actingAs($owner)->getJson('/messenger/devices')->assertOk();
        $ownerResponse->assertJsonCount(1, 'devices')
            ->assertJsonPath('devices.0.device_uuid', $payload['device_id'])
            ->assertJsonPath('devices.0.public_key', $payload['public_key']);
        $this->assertStringNotContainsString('encrypted_private_key', $ownerResponse->getContent());

        $otherResponse = $this->actingAs($other)->getJson('/messenger/devices')->assertOk();
        $otherResponse->assertJsonCount(0, 'devices');
    }

    public function test_expired_seed_verification_cannot_register_a_device(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->subMinutes(11)->timestamp])
            ->postJson('/messenger/devices', $this->devicePayload())
            ->assertForbidden();

        $this->assertDatabaseCount('chat_devices', 0);
    }

    public function test_revoked_device_uuid_cannot_be_reenrolled(): void
    {
        $user = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        \Illuminate\Support\Facades\DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $payload['device_id'])
            ->update(['revoked_at' => now()]);

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertStatus(409);
    }

    private function devicePayload(): array
    {
        return [
            'device_id' => (string) Str::uuid(),
            'device_name' => 'Test browser',
            'public_key' => base64_encode(str_repeat('p', 32)),
            'encrypted_private_key' => base64_encode(str_repeat('e', 48)),
            'nonce' => base64_encode(str_repeat('n', 24)),
        ];
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'device_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
