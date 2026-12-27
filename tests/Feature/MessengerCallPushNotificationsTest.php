<?php

namespace Tests\Feature;

use App\Jobs\SendChatCallPushNotification;
use App\Jobs\SendMessengerCallPush;
use App\Models\Chat;
use App\Models\MessengerPushDevice;
use App\Models\User;
use App\Models\UserPushDevice;
use App\Services\FirebaseMessagingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerCallPushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.firebase.project_id' => 'daodes-test',
            'services.firebase.client_email' => 'firebase@daodes-test.iam.gserviceaccount.com',
            'services.firebase.private_key' => 'test-private-key',
            'services.firebase.web.api_key' => 'test-api-key',
            'services.firebase.web.auth_domain' => 'daodes-test.firebaseapp.com',
            'services.firebase.web.project_id' => 'daodes-test',
            'services.firebase.web.messaging_sender_id' => '123456789',
            'services.firebase.web.app_id' => '1:123456789:web:test',
            'services.firebase.web.vapid_key' => 'test-vapid-key',
        ]);
    }

    public function test_user_can_register_check_and_disable_call_push_device(): void
    {
        $user = $this->createUser();
        $token = 'web-push-token-' . Str::uuid();

        $this->actingAs($user)
            ->postJson('/chat-call-push/devices', [
                'token' => $token,
                'device_name' => 'Desktop browser',
            ])
            ->assertCreated()
            ->assertJsonPath('enabled', true);

        $device = UserPushDevice::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($device->is_active);
        $this->assertSame(hash('sha256', $token), $device->token_hash);

        $this->actingAs($user)
            ->postJson('/chat-call-push/devices/status', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('enabled', true);

        $this->actingAs($user)
            ->deleteJson('/chat-call-push/devices', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('enabled', false);

        $this->assertDatabaseHas('user_push_devices', [
            'id' => $device->id,
            'is_active' => 0,
        ]);
    }

    public function test_user_cannot_disable_another_users_call_push_device(): void
    {
        $owner = $this->createUser();
        $otherUser = $this->createUser();
        $token = 'private-token-' . Str::uuid();

        $device = UserPushDevice::query()->create([
            'user_id' => $owner->id,
            'token_hash' => hash('sha256', $token),
            'push_token' => $token,
            'platform' => 'web',
            'is_active' => true,
        ]);

        $this->actingAs($otherUser)
            ->deleteJson('/chat-call-push/devices', ['token' => $token])
            ->assertOk();

        $this->assertDatabaseHas('user_push_devices', [
            'id' => $device->id,
            'user_id' => $owner->id,
            'is_active' => 1,
        ]);
    }

    public function test_starting_a_call_queues_push_only_for_the_callee_devices(): void
    {
        Queue::fake();

        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Call push', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $device = UserPushDevice::query()->create([
            'user_id' => $callee->id,
            'token_hash' => hash('sha256', 'callee-token'),
            'push_token' => 'callee-token',
            'platform' => 'web',
            'is_active' => true,
        ]);

        UserPushDevice::query()->create([
            'user_id' => $caller->id,
            'token_hash' => hash('sha256', 'caller-token'),
            'push_token' => 'caller-token',
            'platform' => 'web',
            'is_active' => true,
        ]);

        $calleeDeviceUuid = (string) Str::uuid();
        DB::table('chat_devices')->insert([
            'user_id' => $callee->id,
            'device_uuid' => $calleeDeviceUuid,
            'device_name' => 'DESChat Android test',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $mobileDevice = MessengerPushDevice::query()->create([
            'user_id' => $callee->id,
            'device_uuid' => $calleeDeviceUuid,
            'token_hash' => hash('sha256', 'callee-mobile-token'),
            'push_token' => 'callee-mobile-token',
            'platform' => 'android',
            'device_name' => 'DESChat Android test',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        $callerDeviceUuid = (string) Str::uuid();
        DB::table('chat_devices')->insert([
            'user_id' => $caller->id,
            'device_uuid' => $callerDeviceUuid,
            'device_name' => 'DESChat Android caller test',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        MessengerPushDevice::query()->create([
            'user_id' => $caller->id,
            'device_uuid' => $callerDeviceUuid,
            'token_hash' => hash('sha256', 'caller-mobile-token'),
            'push_token' => 'caller-mobile-token',
            'platform' => 'android',
            'device_name' => 'DESChat Android caller test',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        $this->actingAs($caller)
            ->postJson('/chats/' . $chat->id . '/calls', [
                'call_type' => 'audio',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        Queue::assertPushed(SendChatCallPushNotification::class, function (SendChatCallPushNotification $job) use ($device) {
            return $job->deviceId === $device->id && $job->callId > 0;
        });

        Queue::assertPushed(SendChatCallPushNotification::class, 1);
        Queue::assertPushed(SendMessengerCallPush::class, function (SendMessengerCallPush $job) use ($mobileDevice) {
            return $job->deviceId === $mobileDevice->id && $job->callId > 0;
        });
        Queue::assertPushed(SendMessengerCallPush::class, 1);
    }

    public function test_web_call_push_includes_caller_identity_without_message_content(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Web call push', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $device = UserPushDevice::query()->create([
            'user_id' => $callee->id,
            'token_hash' => hash('sha256', 'web-call-token'),
            'push_token' => 'web-call-token',
            'platform' => 'web',
            'is_active' => true,
        ]);

        $callId = DB::table('chat_calls')->insertGetId([
            'chat_id' => $chat->id,
            'caller_id' => $caller->id,
            'callee_id' => $callee->id,
            'call_type' => 'audio',
            'status' => 'ringing',
            'last_activity_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $messaging = $this->mock(FirebaseMessagingService::class);
        $messaging->shouldReceive('send')->once()->with(
            'web-call-token',
            'Входящий аудиозвонок',
            $caller->name . ' звонит вам в DAODES DESChat',
            [
                'url' => url('/chats/' . $chat->id),
                'event_type' => 'incoming_call',
                'call_id' => (string) $callId,
                'chat_id' => (string) $chat->id,
                'caller_name' => $caller->name,
            ]
        );

        (new SendChatCallPushNotification($device->id, $callId))->handle($messaging);
    }

    public function test_mobile_call_push_contains_call_identifiers_and_caller_name_and_skips_revoked_devices(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Mobile call push', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $activeUuid = (string) Str::uuid();
        $revokedUuid = (string) Str::uuid();
        $iosUuid = (string) Str::uuid();
        foreach ([[$activeUuid, null, 'android'], [$revokedUuid, now(), 'android'], [$iosUuid, null, 'ios']] as [$uuid, $revokedAt, $platform]) {
            DB::table('chat_devices')->insert([
                'user_id' => $callee->id,
                'device_uuid' => $uuid,
                'device_name' => 'DESChat Android test',
                'public_key' => base64_encode(random_bytes(32)),
                'encrypted_private_key' => base64_encode(random_bytes(48)),
                'nonce' => base64_encode(random_bytes(24)),
                'last_seen_at' => now(),
                'revoked_at' => $revokedAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            MessengerPushDevice::query()->create([
                'user_id' => $callee->id,
                'device_uuid' => $uuid,
                'token_hash' => hash('sha256', 'mobile-token-' . $uuid),
                'push_token' => 'mobile-token-' . $uuid,
                'platform' => $platform,
                'is_active' => true,
                'last_seen_at' => now(),
            ]);
        }

        $callId = DB::table('chat_calls')->insertGetId([
            'chat_id' => $chat->id,
            'caller_id' => $caller->id,
            'callee_id' => $callee->id,
            'call_type' => 'video',
            'status' => 'ringing',
            'last_activity_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $messaging = $this->mock(FirebaseMessagingService::class);
        $messaging->shouldReceive('isConfigured')->times(3)->andReturn(true);
        $messaging->shouldReceive('sendDataOnly')->once()->with('mobile-token-' . $activeUuid, [
            'event' => 'call.incoming',
            'call_id' => (string) $callId,
            'chat_id' => (string) $chat->id,
            'call_type' => 'video',
            'caller_name' => $caller->name,
        ], 60);

        $activeDevice = MessengerPushDevice::query()->where('device_uuid', $activeUuid)->firstOrFail();
        $revokedDevice = MessengerPushDevice::query()->where('device_uuid', $revokedUuid)->firstOrFail();
        $iosDevice = MessengerPushDevice::query()->where('device_uuid', $iosUuid)->firstOrFail();

        (new SendMessengerCallPush($activeDevice->id, $callId))->handle($messaging);
        (new SendMessengerCallPush($revokedDevice->id, $callId))->handle($messaging);
        (new SendMessengerCallPush($iosDevice->id, $callId))->handle($messaging);
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'call_push_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
