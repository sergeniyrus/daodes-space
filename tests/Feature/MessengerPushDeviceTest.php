<?php

namespace Tests\Feature;

use App\Jobs\SendMessengerMessagePush;
use App\Models\MessengerPushDevice;
use App\Models\User;
use App\Services\FirebaseMessagingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MessengerPushDeviceTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'deschat_push_test_' . bin2hex(random_bytes(8));
        $user->password = 'correct-test-password';
        $user->keyword = 'synthetic-deschat-push-test';
        $user->save();

        return $user;
    }

    private function createActiveMessengerDevice(User $user, string $deviceUuid): void
    {
        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'device_name' => 'DESChat Android test',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_push_token_is_bound_to_an_active_messenger_device_and_can_be_revoked(): void
    {
        $user = $this->createUser();
        $deviceUuid = (string) \Illuminate\Support\Str::uuid();
        $this->createActiveMessengerDevice($user, $deviceUuid);
        $this->withToken($user->createToken('push-test', ['messenger:access'])->plainTextToken);

        $token = 'fcm-test-token-' . bin2hex(random_bytes(8));
        $this->postJson('/api/messenger/v1/push/devices/status', [
            'device_uuid' => $deviceUuid,
        ])->assertOk()->assertJson(['enabled' => false]);

        $this->postJson('/api/messenger/v1/push/devices', [
            'device_uuid' => $deviceUuid,
            'token' => $token,
            'platform' => 'android',
            'device_name' => 'DESChat Android test',
        ])->assertCreated()->assertJson(['enabled' => true]);

        $this->assertDatabaseHas('messenger_push_devices', [
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'token_hash' => hash('sha256', $token),
            'is_active' => 1,
        ]);
        $this->postJson('/api/messenger/v1/push/devices/status', [
            'device_uuid' => $deviceUuid,
        ])->assertOk()->assertJson(['enabled' => true]);

        $this->deleteJson('/api/messenger/v1/push/devices', [
            'device_uuid' => $deviceUuid,
        ])->assertOk()->assertJson(['enabled' => false]);

        $this->assertDatabaseHas('messenger_push_devices', [
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'is_active' => 0,
        ]);
    }

    public function test_push_registration_rejects_a_missing_or_revoked_crypto_device(): void
    {
        $user = $this->createUser();
        $deviceUuid = (string) \Illuminate\Support\Str::uuid();
        $this->createActiveMessengerDevice($user, $deviceUuid);
        DB::table('chat_devices')->where('device_uuid', $deviceUuid)->update(['revoked_at' => now()]);
        $this->withToken($user->createToken('push-test', ['messenger:access'])->plainTextToken);

        $this->postJson('/api/messenger/v1/push/devices', [
            'device_uuid' => $deviceUuid,
            'token' => 'fcm-test-token',
            'platform' => 'android',
        ])->assertStatus(409);

        $this->assertDatabaseCount('messenger_push_devices', 0);
    }

    public function test_logout_deactivates_only_the_current_device_push_registration(): void
    {
        $user = $this->createUser();
        $deviceUuid = (string) \Illuminate\Support\Str::uuid();
        $this->createActiveMessengerDevice($user, $deviceUuid);
        MessengerPushDevice::query()->create([
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'token_hash' => hash('sha256', 'fcm-logout-token'),
            'push_token' => 'fcm-logout-token',
            'platform' => 'android',
            'is_active' => true,
        ]);

        $this->withToken($user->createToken('logout-test', ['messenger:access'])->plainTextToken)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->postJson('/api/messenger/v1/auth/logout')
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('messenger_push_devices', [
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'is_active' => 0,
        ]);
    }

    public function test_fcm_data_only_message_has_no_notification_or_plaintext_fields(): void
    {
        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        $this->assertNotFalse($key);
        $privateKey = '';
        $this->assertTrue(openssl_pkey_export($key, $privateKey));

        config([
            'services.firebase.project_id' => 'deschat-test',
            'services.firebase.client_email' => 'deschat-test@example.iam.gserviceaccount.com',
            'services.firebase.private_key' => $privateKey,
            'services.firebase.token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
        Cache::forget('firebase_fcm_access_token_' . hash('sha256', 'deschat-test@example.iam.gserviceaccount.com'));
        Http::fake(function (ClientRequest $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600], 200);
            }
            return Http::response([], 200);
        });

        app(FirebaseMessagingService::class)->sendDataOnly('fcm-test-token', [
            'event' => 'message.created',
            'chat_id' => '42',
            'message_id' => '9001',
            'sender_id' => '7',
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            if (!str_contains($request->url(), 'messages:send')) return false;
            $message = $request->data()['message'] ?? [];
            return !array_key_exists('notification', $message)
                && ($message['data'] ?? []) === [
                    'event' => 'message.created',
                    'chat_id' => '42',
                    'message_id' => '9001',
                    'sender_id' => '7',
                ];
        });
    }

    public function test_message_push_job_sends_only_opaque_event_identifiers(): void
    {
        $user = $this->createUser();
        $deviceUuid = (string) \Illuminate\Support\Str::uuid();
        $this->createActiveMessengerDevice($user, $deviceUuid);
        MessengerPushDevice::query()->create([
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'token_hash' => hash('sha256', 'fcm-test-token'),
            'push_token' => 'fcm-test-token',
            'platform' => 'android',
            'device_name' => 'DESChat Android test',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);
        $this->assertNotSame('fcm-test-token', DB::table('messenger_push_devices')->where('device_uuid', $deviceUuid)->value('push_token'));

        $messaging = $this->mock(FirebaseMessagingService::class);
        $messaging->shouldReceive('isConfigured')->once()->andReturn(true);
        $messaging->shouldReceive('sendDataOnly')->once()->with('fcm-test-token', [
            'event' => 'message.created',
            'chat_id' => '42',
            'message_id' => '9001',
            'sender_id' => '7',
        ]);

        (new SendMessengerMessagePush(42, 9001, 7, [$user->id]))->handle($messaging);
    }
}
