<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Chat;
use Illuminate\Support\Facades\DB;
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

    public function test_revocation_requires_fresh_current_device_proof(): void
    {
        $user = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        $deviceId = (int) DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $payload['device_id'])
            ->value('id');

        $this->actingAs($user)
            ->deleteJson("/messenger/devices/{$deviceId}")
            ->assertForbidden();

        $this->assertDatabaseHas('chat_devices', ['id' => $deviceId, 'revoked_at' => null]);
    }

    public function test_invalid_device_challenge_response_cannot_authorize_revocation(): void
    {
        $user = $this->createUser();
        $keypair = sodium_crypto_box_keypair();
        $payload = $this->devicePayload();
        $payload['public_key'] = base64_encode(sodium_crypto_box_publickey($keypair));

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        $headers = ['X-DAODES-DEVICE-ID' => $payload['device_id']];
        $this->actingAs($user)
            ->withHeaders($headers)
            ->postJson('/messenger/devices/current/challenge')
            ->assertOk();

        $this->actingAs($user)
            ->withHeaders($headers)
            ->postJson('/messenger/devices/current/verify', [
                'challenge_response' => base64_encode(random_bytes(32)),
            ])
            ->assertForbidden();

        $deviceId = (int) DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $payload['device_id'])
            ->value('id');

        $this->actingAs($user)
            ->withHeaders($headers)
            ->deleteJson("/messenger/devices/{$deviceId}")
            ->assertForbidden();

        $this->assertDatabaseHas('chat_devices', ['id' => $deviceId, 'revoked_at' => null]);
    }

    public function test_device_revocation_proof_is_bound_to_the_current_browser(): void
    {
        $user = $this->createUser();
        $firstKeypair = sodium_crypto_box_keypair();
        $secondKeypair = sodium_crypto_box_keypair();
        $firstPayload = $this->devicePayload();
        $firstPayload['public_key'] = base64_encode(sodium_crypto_box_publickey($firstKeypair));
        $secondPayload = $this->devicePayload();
        $secondPayload['public_key'] = base64_encode(sodium_crypto_box_publickey($secondKeypair));

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $firstPayload)
            ->assertCreated();
        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $secondPayload)
            ->assertCreated();

        $this->verifyCurrentDevice(
            $user,
            $firstPayload['device_id'],
            sodium_crypto_box_secretkey($firstKeypair)
        );

        $secondDeviceId = (int) DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $secondPayload['device_id'])
            ->value('id');

        $this->actingAs($user)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $secondPayload['device_id']])
            ->deleteJson("/messenger/devices/{$secondDeviceId}")
            ->assertForbidden();

        $this->assertDatabaseHas('chat_devices', ['id' => $secondDeviceId, 'revoked_at' => null]);
    }

    public function test_revocation_is_account_scoped_and_removes_device_envelopes(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $ownerKeypair = sodium_crypto_box_keypair();
        $ownerSecretKey = sodium_crypto_box_secretkey($ownerKeypair);
        $ownerPayload = $this->devicePayload();
        $ownerPayload['public_key'] = base64_encode(sodium_crypto_box_publickey($ownerKeypair));

        $this->actingAs($owner)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $ownerPayload)
            ->assertCreated();

        $deviceId = (int) DB::table('chat_devices')
            ->where('user_id', $owner->id)
            ->where('device_uuid', $ownerPayload['device_id'])
            ->value('id');

        $chat = Chat::create([
            'name' => 'Device revocation test',
            'type' => 'group',
            'initiator_id' => $owner->id,
        ]);
        $chatId = (int) $chat->id;
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        DB::table('chat_device_keys')->insert([
            'chat_id' => $chatId,
            'user_id' => $owner->id,
            'device_id' => $deviceId,
            'encrypted_key' => base64_encode(str_repeat('e', 48)),
            'nonce' => base64_encode(str_repeat('n', 24)),
            'sender_public_key' => base64_encode(str_repeat('p', 32)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherKeypair = sodium_crypto_box_keypair();
        $otherSecretKey = sodium_crypto_box_secretkey($otherKeypair);
        $otherPayload = $this->devicePayload();
        $otherPayload['public_key'] = base64_encode(sodium_crypto_box_publickey($otherKeypair));

        $this->actingAs($other)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $otherPayload)
            ->assertCreated();
        $this->verifyCurrentDevice($other, $otherPayload['device_id'], $otherSecretKey);

        $this->actingAs($other)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $otherPayload['device_id']])
            ->deleteJson("/messenger/devices/{$deviceId}")
            ->assertNotFound();

        $this->assertDatabaseHas('chat_devices', ['id' => $deviceId, 'revoked_at' => null]);
        $this->assertDatabaseHas('chat_device_keys', ['device_id' => $deviceId]);

        $this->verifyCurrentDevice($owner, $ownerPayload['device_id'], $ownerSecretKey);

        $this->actingAs($owner)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $ownerPayload['device_id']])
            ->deleteJson("/messenger/devices/{$deviceId}")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('deleted_envelopes', 1)
            ->assertJsonPath('affected_chat_ids.0', $chatId);

        $this->assertDatabaseMissing('chat_device_keys', ['device_id' => $deviceId]);
        $this->assertDatabaseHas('chat_key_epochs', ['chat_id' => $chatId, 'rotation_required' => true]);
        $this->assertDatabaseHas('chat_devices', ['id' => $deviceId]);
        $this->assertNotNull(DB::table('chat_devices')->where('id', $deviceId)->value('revoked_at'));
    }

    public function test_revoked_device_is_hidden_from_active_device_public_key_lookup(): void
    {
        $user = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $payload['device_id'])
            ->update(['revoked_at' => now()]);

        $this->actingAs($user)
            ->postJson('/users/device-public-keys', ['user_ids' => [$user->id]])
            ->assertOk()
            ->assertJsonPath((string) $user->id, []);
    }

    public function test_pending_rotation_list_is_limited_to_the_current_users_chats(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $outsider = $this->createUser();
        $chat = Chat::create([
            'name' => 'Pending rotation visibility',
            'type' => 'group',
            'initiator_id' => $owner->id,
        ]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        DB::table('chat_key_epochs')->insert([
            'chat_id' => $chat->id,
            'current_epoch' => 1,
            'rotation_required' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($member)
            ->getJson('/messenger/devices/rotation-pending')
            ->assertOk()
            ->assertJsonCount(1, 'chats')
            ->assertJsonPath('chats.0.id', $chat->id);

        $this->actingAs($outsider)
            ->getJson('/messenger/devices/rotation-pending')
            ->assertOk()
            ->assertJsonCount(0, 'chats');
    }

    private function verifyCurrentDevice(User $user, string $deviceUuid, string $deviceSecretKey): void
    {
        $headers = ['X-DAODES-DEVICE-ID' => $deviceUuid];

        $challengeData = $this->actingAs($user)
            ->withHeaders($headers)
            ->postJson('/messenger/devices/current/challenge')
            ->assertOk()
            ->json();

        $serverPublicKey = base64_decode($challengeData['server_public_key'], true);
        $nonce = base64_decode($challengeData['nonce'], true);
        $encryptedChallenge = base64_decode($challengeData['encrypted_challenge'], true);
        $sharedKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $deviceSecretKey,
            $serverPublicKey
        );
        $challenge = sodium_crypto_box_open($encryptedChallenge, $nonce, $sharedKeypair);

        $this->assertNotFalse($challenge);

        $this->actingAs($user)
            ->withHeaders($headers)
            ->postJson('/messenger/devices/current/verify', [
                'challenge_response' => base64_encode($challenge),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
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
