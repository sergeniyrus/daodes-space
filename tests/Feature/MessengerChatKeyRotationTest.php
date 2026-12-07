<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerChatKeyRotationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rotation_context_returns_only_active_chat_devices(): void
    {
        [$owner, $member, $chat, $ownerDevice, $memberDevice] = $this->chatWithDevices();

        $this->actingAs($owner)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $ownerDevice['uuid']])
            ->getJson("/chats/{$chat->id}/keys/rotation-context")
            ->assertOk()
            ->assertJsonPath('current_epoch', 1)
            ->assertJsonCount(2, 'devices')
            ->assertJsonPath('devices.0.id', $ownerDevice['id'])
            ->assertJsonPath('devices.1.id', $memberDevice['id']);
    }

    public function test_rotation_publishes_a_complete_new_epoch_and_preserves_history(): void
    {
        [$owner, $member, $chat, $ownerDevice, $memberDevice] = $this->chatWithDevices();
        $this->createEpochOneEnvelopes($chat, [
            [$owner, $ownerDevice],
            [$member, $memberDevice],
        ]);
        DB::table('chat_key_epochs')->where('chat_id', $chat->id)->update(['rotation_required' => true]);
        $scheduledId = DB::table('chat_scheduled_messages')->insertGetId([
            'chat_id' => $chat->id,
            'sender_id' => $owner->id,
            'encrypted_message' => base64_encode('scheduled-ciphertext'),
            'nonce' => base64_encode(random_bytes(24)),
            'key_epoch' => 1,
            'scheduled_for' => now()->addHour(),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $ownerDevice['uuid']])
            ->postJson("/chats/{$chat->id}/keys/rotate", [
                'expected_epoch' => 1,
                'encrypted_device_keys' => [
                    $this->envelope($ownerDevice['id']),
                    $this->envelope($memberDevice['id']),
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('current_epoch', 2);

        $this->assertDatabaseHas('chat_key_epochs', [
            'chat_id' => $chat->id,
            'current_epoch' => 2,
        ]);
        $this->assertDatabaseHas('chat_key_epochs', ['chat_id' => $chat->id, 'rotation_required' => false]);
        $this->assertDatabaseCount('chat_device_keys', 4);
        $this->assertDatabaseHas('chat_scheduled_messages', [
            'id' => $scheduledId,
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('chat_device_keys', [
            'chat_id' => $chat->id,
            'device_id' => $ownerDevice['id'],
            'key_epoch' => 1,
        ]);
        $this->assertDatabaseHas('chat_device_keys', [
            'chat_id' => $chat->id,
            'device_id' => $ownerDevice['id'],
            'key_epoch' => 2,
        ]);
    }

    public function test_rotation_rejects_a_partial_active_device_set(): void
    {
        [$owner, $member, $chat, $ownerDevice, $memberDevice] = $this->chatWithDevices();
        $this->createEpochOneEnvelopes($chat, [
            [$owner, $ownerDevice],
            [$member, $memberDevice],
        ]);

        $this->actingAs($owner)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $ownerDevice['uuid']])
            ->postJson("/chats/{$chat->id}/keys/rotate", [
                'expected_epoch' => 1,
                'encrypted_device_keys' => [$this->envelope($ownerDevice['id'])],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('chat_key_epochs', [
            'chat_id' => $chat->id,
            'current_epoch' => 1,
        ]);
        $this->assertDatabaseCount('chat_device_keys', 2);
    }

    public function test_rotation_rejects_a_stale_epoch_without_writing_envelopes(): void
    {
        [$owner, $member, $chat, $ownerDevice, $memberDevice] = $this->chatWithDevices();
        $this->createEpochOneEnvelopes($chat, [
            [$owner, $ownerDevice],
            [$member, $memberDevice],
        ]);
        DB::table('chat_key_epochs')->where('chat_id', $chat->id)->update(['current_epoch' => 2]);

        $this->actingAs($owner)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $ownerDevice['uuid']])
            ->postJson("/chats/{$chat->id}/keys/rotate", [
                'expected_epoch' => 1,
                'encrypted_device_keys' => [
                    $this->envelope($ownerDevice['id']),
                    $this->envelope($memberDevice['id']),
                ],
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('chat_device_keys', 2);
    }

    public function test_non_member_cannot_rotate_chat_keys(): void
    {
        [$owner, $member, $chat, $ownerDevice, $memberDevice] = $this->chatWithDevices();
        $outsider = $this->createUser();

        $this->actingAs($outsider)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $this->createDevice($outsider)['uuid']])
            ->postJson("/chats/{$chat->id}/keys/rotate", [
                'expected_epoch' => 1,
                'encrypted_device_keys' => [
                    $this->envelope($ownerDevice['id']),
                    $this->envelope($memberDevice['id']),
                ],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('chat_key_epochs', ['chat_id' => $chat->id]);
    }

    private function chatWithDevices(): array
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create([
            'name' => 'Key rotation test',
            'type' => 'group',
            'initiator_id' => $owner->id,
        ]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        return [
            $owner,
            $member,
            $chat,
            $this->createDevice($owner),
            $this->createDevice($member),
        ];
    }

    private function createEpochOneEnvelopes(Chat $chat, array $pairs): void
    {
        $now = now();
        DB::table('chat_key_epochs')->insert([
            'chat_id' => $chat->id,
            'current_epoch' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($pairs as [$user, $device]) {
            DB::table('chat_device_keys')->insert([
                'chat_id' => $chat->id,
                'key_epoch' => 1,
                'user_id' => $user->id,
                'device_id' => $device['id'],
                'encrypted_key' => base64_encode(random_bytes(48)),
                'nonce' => base64_encode(random_bytes(24)),
                'sender_public_key' => base64_encode(random_bytes(32)),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function envelope(int $deviceId): array
    {
        return [
            'device_id' => $deviceId,
            'encrypted_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
        ];
    }

    private function createDevice(User $user): array
    {
        $uuid = (string) Str::uuid();
        $id = (int) DB::table('chat_devices')->insertGetId([
            'user_id' => $user->id,
            'device_uuid' => $uuid,
            'device_name' => 'Rotation test browser',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $id, 'uuid' => $uuid];
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'key_rotation_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
