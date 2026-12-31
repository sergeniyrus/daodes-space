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

    public function test_seed_verified_owner_can_fetch_only_their_active_device_recovery_backup(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($owner)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        $url = '/messenger/devices/' . $payload['device_id'] . '/recovery-backup';

        $this->actingAs($owner)->getJson($url)->assertForbidden();

        $this->actingAs($owner)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->getJson($url)
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('device_uuid', $payload['device_id'])
            ->assertJsonPath('public_key', $payload['public_key'])
            ->assertJsonPath('encrypted_private_key', $payload['encrypted_private_key'])
            ->assertJsonPath('nonce', $payload['nonce']);

        $this->actingAs($other)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->getJson($url)
            ->assertNotFound();

        DB::table('chat_devices')
            ->where('user_id', $owner->id)
            ->where('device_uuid', $payload['device_id'])
            ->update(['revoked_at' => now()]);

        $this->actingAs($owner)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->getJson($url)
            ->assertNotFound();
    }

    public function test_recovery_backup_requires_recent_seed_verification(): void
    {
        $user = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        $this->actingAs($user)
            ->withSession(['messenger_device_seed_verified_at' => now()->subMinutes(6)->timestamp])
            ->getJson('/messenger/devices/' . $payload['device_id'] . '/recovery-backup')
            ->assertForbidden();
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

    public function test_revocation_requires_fresh_account_key_proof(): void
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

    public function test_revocation_is_account_scoped_and_removes_device_envelopes(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $payload = $this->devicePayload();

        $this->actingAs($owner)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->postJson('/messenger/devices', $payload)
            ->assertCreated();

        $deviceId = (int) DB::table('chat_devices')
            ->where('user_id', $owner->id)
            ->where('device_uuid', $payload['device_id'])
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

        $this->actingAs($other)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
            ->deleteJson("/messenger/devices/{$deviceId}")
            ->assertNotFound();

        $this->assertDatabaseHas('chat_devices', ['id' => $deviceId, 'revoked_at' => null]);
        $this->assertDatabaseHas('chat_device_keys', ['device_id' => $deviceId]);

        $this->actingAs($owner)
            ->withSession(['messenger_device_seed_verified_at' => now()->timestamp])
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

    public function test_browser_can_share_device_scoped_epochs_without_seed_unlock_for_legacy_account_epoch(): void
    {
        $user = $this->createUser();
        $sourceUuid = (string) Str::uuid();
        $targetUuid = (string) Str::uuid();
        $sourcePublic = base64_encode(random_bytes(32));
        $targetPublic = base64_encode(random_bytes(32));
        $sourceId = (int) DB::table('chat_devices')->insertGetId([
            'user_id' => $user->id,
            'device_uuid' => $sourceUuid,
            'device_name' => 'Authorized browser',
            'public_key' => $sourcePublic,
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $targetId = (int) DB::table('chat_devices')->insertGetId([
            'user_id' => $user->id,
            'device_uuid' => $targetUuid,
            'device_name' => 'New phone',
            'public_key' => $targetPublic,
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chat = Chat::create([
            'name' => 'Legacy account epoch sharing',
            'type' => 'group',
            'initiator_id' => $user->id,
        ]);
        $chat->users()->attach($user->id, ['role' => 'owner']);

        DB::table('chat_member_keys')->insert([
            'chat_id' => $chat->id,
            'user_id' => $user->id,
            'encrypted_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('chat_key_epochs')->insert([
            'chat_id' => $chat->id,
            'current_epoch' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('chat_device_keys')->insert([
            'chat_id' => $chat->id,
            'user_id' => $user->id,
            'device_id' => $sourceId,
            'key_epoch' => 2,
            'encrypted_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'sender_public_key' => $sourcePublic,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->withHeader('X-DAODES-DEVICE-ID', $sourceUuid)
            ->postJson("/messenger/devices/{$targetId}/chat-keys", [
                'chat_id' => $chat->id,
                'encrypted_device_keys' => [[
                    'key_epoch' => 2,
                    'encrypted_key' => base64_encode(random_bytes(48)),
                    'nonce' => base64_encode(random_bytes(24)),
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('envelopes_saved', 1);

        $this->assertDatabaseHas('chat_device_keys', [
            'chat_id' => $chat->id,
            'user_id' => $user->id,
            'device_id' => $targetId,
            'key_epoch' => 2,
        ]);
        $this->assertDatabaseMissing('chat_device_keys', [
            'chat_id' => $chat->id,
            'device_id' => $targetId,
            'key_epoch' => 1,
        ]);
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
