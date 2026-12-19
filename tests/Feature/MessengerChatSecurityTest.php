<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMemberKey;
use App\Models\ChatDeviceKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerChatSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    public function test_non_member_cannot_fetch_chat_key_even_if_a_key_row_exists(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $outsider = $this->createUser();

        $chat = Chat::create([
            'name' => 'Private key test',
            'type' => 'group',
            'initiator_id' => $owner->id,
        ]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        ChatMemberKey::create([
            'chat_id' => $chat->id,
            'user_id' => $outsider->id,
            'encrypted_key' => base64_encode(str_repeat('e', 48)),
            'nonce' => base64_encode(str_repeat('n', 24)),
            'sender_public_key' => base64_encode(str_repeat('p', 32)),
        ]);

        $this->actingAs($outsider)
            ->getJson("/chats/{$chat->id}/my-key")
            ->assertForbidden();
    }

    public function test_chat_creation_rejects_encryption_keys_for_non_participants(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $outsider = $this->createUser();

        $response = $this->actingAs($owner)->postJson('/chats', [
            'chat_type' => 'group',
            'name' => 'Key scope test',
            'users' => json_encode([$owner->id, $member->id]),
            'encrypted_keys' => [
                $owner->id => [
                    'encrypted_key' => base64_encode(str_repeat('a', 48)),
                    'nonce' => base64_encode(str_repeat('n', 24)),
                ],
                $member->id => [
                    'encrypted_key' => base64_encode(str_repeat('b', 48)),
                    'nonce' => base64_encode(str_repeat('m', 24)),
                ],
                $outsider->id => [
                    'encrypted_key' => base64_encode(str_repeat('c', 48)),
                    'nonce' => base64_encode(str_repeat('o', 24)),
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseMissing('chats', ['name' => 'Key scope test']);
    }

    public function test_personal_chat_creation_stores_device_keys_for_every_active_device(): void
    {
        $this->createUser();
        $this->createUser();

        $owner = $this->createUser();
        $recipient = $this->createUser();
        $ownerDevice = $this->createDevice($owner);
        $recipientDeviceA = $this->createDevice($recipient);
        $recipientDeviceB = $this->createDevice($recipient);

        $encrypted = fn ($deviceId, $marker) => [
            'device_id' => $deviceId,
            'encrypted_key' => base64_encode(str_repeat($marker, 48)),
            'nonce' => base64_encode(str_repeat('n', 24)),
        ];

        $response = $this->actingAs($owner)->post('/chats', [
            'chat_type' => 'personal',
            'users' => json_encode([$recipient->id]),
            'sender_device_id' => DB::table('chat_devices')->where('id', $ownerDevice)->value('device_uuid'),
            'encrypted_device_keys' => [
                $encrypted($ownerDevice, 'a'),
                $encrypted($recipientDeviceA, 'b'),
                $encrypted($recipientDeviceB, 'c'),
            ],
        ]);

        $response->assertStatus(302);
        $chat = Chat::where('type', 'personal')->where('initiator_id', $owner->id)->first();

        $this->assertNotNull($chat);
        $response->assertRedirect(route('chats.show', $chat->id));
        $this->assertDatabaseCount('chat_device_keys', 3);
        $this->assertDatabaseHas('chat_device_keys', ['chat_id' => $chat->id, 'user_id' => $owner->id, 'device_id' => $ownerDevice]);
        $this->assertDatabaseHas('chat_device_keys', ['chat_id' => $chat->id, 'user_id' => $recipient->id, 'device_id' => $recipientDeviceA]);
        $this->assertDatabaseHas('chat_device_keys', ['chat_id' => $chat->id, 'user_id' => $recipient->id, 'device_id' => $recipientDeviceB]);
        $this->assertDatabaseMissing('chat_member_keys', ['chat_id' => $chat->id]);
    }

    public function test_device_can_fetch_only_its_own_chat_key_envelope(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => 'Per-device key test', 'type' => 'group', 'initiator_id' => $owner->id]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        $deviceUuid = (string) Str::uuid();
        $deviceId = $this->createDevice($member, $deviceUuid);
        $senderPublicKey = base64_encode(str_repeat('p', 32));
        $encryptedKey = base64_encode(str_repeat('e', 48));
        $nonce = base64_encode(str_repeat('n', 24));

        ChatDeviceKey::create([
            'chat_id' => $chat->id,
            'user_id' => $member->id,
            'device_id' => $deviceId,
            'encrypted_key' => $encryptedKey,
            'nonce' => $nonce,
            'sender_public_key' => $senderPublicKey,
        ]);

        $this->actingAs($member)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->getJson("/chats/{$chat->id}/my-key")
            ->assertOk()
            ->assertJsonPath('key_scope', 'device')
            ->assertJsonPath('encrypted_key', $encryptedKey)
            ->assertJsonPath('initiator_public_key', $senderPublicKey);

        $this->actingAs($owner)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->getJson("/chats/{$chat->id}/my-key")
            ->assertForbidden();
    }

    public function test_legacy_chat_key_remains_available_during_device_migration(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => 'Legacy compatibility test', 'type' => 'group', 'initiator_id' => $owner->id]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        $encryptedKey = base64_encode(str_repeat('e', 48));
        $nonce = base64_encode(str_repeat('n', 24));
        $senderPublicKey = base64_encode(str_repeat('p', 32));

        ChatMemberKey::create([
            'chat_id' => $chat->id,
            'user_id' => $member->id,
            'encrypted_key' => $encryptedKey,
            'nonce' => $nonce,
            'sender_public_key' => $senderPublicKey,
        ]);

        $this->actingAs($member)
            ->getJson("/chats/{$chat->id}/my-key")
            ->assertOk()
            ->assertJsonPath('key_scope', 'account')
            ->assertJsonPath('encrypted_key', $encryptedKey);
    }

    public function test_revoked_device_cannot_fetch_its_chat_key_envelope(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => 'Revoked device test', 'type' => 'group', 'initiator_id' => $owner->id]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        $deviceUuid = (string) Str::uuid();
        $deviceId = $this->createDevice($member, $deviceUuid);
        DB::table('chat_devices')->where('id', $deviceId)->update(['revoked_at' => now()]);

        $this->actingAs($member)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->getJson("/chats/{$chat->id}/my-key")
            ->assertForbidden();
    }

    public function test_create_or_open_sends_new_personal_chat_through_browser_key_setup(): void
    {
        // IDs 1 and 2 are reserved system accounts and are excluded from chat discovery.
        $this->createUser();
        $this->createUser();

        $owner = $this->createUser();
        $recipient = $this->createUser();

        $response = $this->actingAs($owner)
            ->postJson("/chats/create-or-open/{$recipient->id}")
            ->assertOk()
            ->assertJsonPath('status', 'setup_required');

        $this->assertStringContainsString(
            'user_id=' . $recipient->id,
            $response->json('redirect_url')
        );

        $this->assertDatabaseMissing('chats', [
            'type' => 'personal',
            'initiator_id' => $owner->id,
        ]);
    }

    public function test_contact_block_prevents_new_messages_and_attachment_uploads_in_personal_chat(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();

        $chat = Chat::create([
            'name' => 'Blocked personal chat',
            'type' => 'personal',
            'initiator_id' => $alice->id,
        ]);
        $chat->users()->attach($alice->id, ['role' => 'member']);
        $chat->users()->attach($bob->id, ['role' => 'member']);

        DB::table('chat_contact_blocks')->insert([
            'user_id' => $alice->id,
            'blocked_user_id' => $bob->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($bob)
            ->postJson("/chats/{$chat->id}/messages", [])
            ->assertForbidden();

        $this->actingAs($bob)
            ->postJson("/chats/{$chat->id}/attachments", [])
            ->assertForbidden();
    }

    public function test_my_key_returns_the_current_epoch_without_overwriting_historical_envelopes(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => 'Key epoch test', 'type' => 'group', 'initiator_id' => $owner->id]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        $deviceUuid = (string) Str::uuid();
        $deviceId = $this->createDevice($member, $deviceUuid);
        $senderPublicKey = base64_encode(random_bytes(32));
        $now = now();

        foreach ([1, 2] as $epoch) {
            DB::table('chat_device_keys')->insert([
                'chat_id' => $chat->id,
                'key_epoch' => $epoch,
                'user_id' => $member->id,
                'device_id' => $deviceId,
                'encrypted_key' => base64_encode(random_bytes(48)),
                'nonce' => base64_encode(random_bytes(24)),
                'sender_public_key' => $senderPublicKey,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('chat_key_epochs')->insert([
            'chat_id' => $chat->id,
            'current_epoch' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $currentEnvelope = DB::table('chat_device_keys')
            ->where('chat_id', $chat->id)
            ->where('device_id', $deviceId)
            ->where('key_epoch', 2)
            ->value('encrypted_key');

        $this->actingAs($member)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->getJson("/chats/{$chat->id}/my-key")
            ->assertOk()
            ->assertJsonPath('key_scope', 'device')
            ->assertJsonPath('key_epoch', 2)
            ->assertJsonPath('encrypted_key', $currentEnvelope)
            ->assertJsonCount(2, 'key_epochs')
            ->assertJsonPath('key_epochs.0.key_epoch', 1)
            ->assertJsonPath('key_epochs.1.key_epoch', 2);

        $this->assertDatabaseCount('chat_device_keys', 2);
    }

    public function test_new_messages_are_blocked_until_device_revocation_rotation_finishes(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => 'Rotation send lock test', 'type' => 'group', 'initiator_id' => $owner->id]);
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
            ->postJson("/chats/{$chat->id}/messages", [])
            ->assertStatus(423);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_rotated_legacy_chat_returns_account_envelope_for_old_history_and_device_envelope_for_current_epoch(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => 'Legacy history after rotation', 'type' => 'group', 'initiator_id' => $owner->id]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        $deviceUuid = (string) Str::uuid();
        $deviceId = $this->createDevice($member, $deviceUuid);
        $legacyCiphertext = base64_encode(random_bytes(48));
        $legacyNonce = base64_encode(random_bytes(24));
        $legacySenderKey = base64_encode(random_bytes(32));
        $deviceCiphertext = base64_encode(random_bytes(48));
        $deviceNonce = base64_encode(random_bytes(24));
        $deviceSenderKey = base64_encode(random_bytes(32));

        ChatMemberKey::create([
            'chat_id' => $chat->id,
            'user_id' => $member->id,
            'encrypted_key' => $legacyCiphertext,
            'nonce' => $legacyNonce,
            'sender_public_key' => $legacySenderKey,
        ]);

        ChatDeviceKey::create([
            'chat_id' => $chat->id,
            'key_epoch' => 2,
            'user_id' => $member->id,
            'device_id' => $deviceId,
            'encrypted_key' => $deviceCiphertext,
            'nonce' => $deviceNonce,
            'sender_public_key' => $deviceSenderKey,
        ]);

        DB::table('chat_key_epochs')->insert([
            'chat_id' => $chat->id,
            'current_epoch' => 2,
            'rotation_required' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($member)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->getJson("/chats/{$chat->id}/my-key")
            ->assertOk()
            ->assertJsonPath('key_epoch', 2)
            ->assertJsonCount(2, 'key_epochs')
            ->assertJsonPath('key_epochs.0.key_epoch', 1)
            ->assertJsonPath('key_epochs.0.key_scope', 'account')
            ->assertJsonPath('key_epochs.0.encrypted_key', $legacyCiphertext)
            ->assertJsonPath('key_epochs.1.key_epoch', 2)
            ->assertJsonPath('key_epochs.1.key_scope', 'device')
            ->assertJsonPath('key_epochs.1.encrypted_key', $deviceCiphertext);
    }

    public function test_recovery_inventory_reports_missing_envelopes_without_exposing_or_mutating_keys(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => 'Recovery inventory test', 'type' => 'group', 'initiator_id' => $owner->id]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        $deviceUuid = (string) Str::uuid();
        $this->createDevice($member, $deviceUuid);

        $response = $this->actingAs($member)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->getJson('/messenger/devices/recovery-status')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('current_device_registered', true)
            ->assertJsonPath('active_device_count', 1)
            ->assertJsonPath('chat_count', 1)
            ->assertJsonPath('recoverable_chat_count', 0)
            ->assertJsonPath('chats.0.chat_id', $chat->id)
            ->assertJsonPath('chats.0.current_epoch', 1)
            ->assertJsonPath('chats.0.current_device_has_key', false)
            ->assertJsonPath('chats.0.active_devices_with_current_key', 0)
            ->assertJsonPath('chats.0.legacy_account_key_available', false)
            ->assertJsonPath('chats.0.recoverable_from_registered_device', false)
            ->assertJsonPath('chats.0.recoverable_from_legacy_key', false);

        $this->assertStringNotContainsString('encrypted_key', $response->getContent());
        $this->assertStringNotContainsString('encrypted_private_key', $response->getContent());
        $this->assertDatabaseCount('chat_device_keys', 0);
        $this->assertDatabaseCount('chat_member_keys', 0);
    }

    private function createDevice(User $user, ?string $uuid = null): int
    {
        return (int) DB::table('chat_devices')->insertGetId([
            'user_id' => $user->id,
            'device_uuid' => $uuid ?? (string) Str::uuid(),
            'device_name' => 'Test browser',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'messenger_security_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
