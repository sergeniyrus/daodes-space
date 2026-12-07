<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerSavedMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    public function test_user_can_create_and_reopen_private_saved_messages_chat(): void
    {
        $user = $this->createUser();
        $user->profile()->create([
            'public_key' => base64_encode(str_repeat('p', 32)),
        ]);

        $deviceUuid = (string) Str::uuid();
        $deviceId = (int) DB::table('chat_devices')->insertGetId([
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'device_name' => 'Saved messages test',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payload = [
            'encrypted_device_keys' => [[
                'device_id' => $deviceId,
                'encrypted_key' => base64_encode(str_repeat('e', 48)),
                'nonce' => base64_encode(str_repeat('n', 24)),
            ]],
        ];

        $first = $this->actingAs($user)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->postJson('/chats/saved', $payload)
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $chatId = (int) DB::table('chats')
            ->where('type', 'saved')
            ->where('initiator_id', $user->id)
            ->value('id');

        $this->assertGreaterThan(0, $chatId);
        $this->assertDatabaseHas('chat_user', [
            'chat_id' => $chatId,
            'user_id' => $user->id,
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('chat_device_keys', [
            'chat_id' => $chatId,
            'user_id' => $user->id,
            'device_id' => $deviceId,
            'encrypted_key' => $payload['encrypted_device_keys'][0]['encrypted_key'],
        ]);

        $this->actingAs($user)
            ->withHeaders(['X-DAODES-DEVICE-ID' => $deviceUuid])
            ->postJson('/chats/saved', $payload)
            ->assertOk()
            ->assertJsonPath('redirect_url', $first->json('redirect_url'));

        $this->assertSame(
            1,
            DB::table('chats')->where('type', 'saved')->where('initiator_id', $user->id)->count()
        );
        $this->assertSame(
            1,
            DB::table('chat_member_keys')->where('chat_id', $chatId)->where('user_id', $user->id)->count()
        );
    }

    public function test_saved_messages_requires_an_authenticated_user_with_a_public_key(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->postJson('/chats/saved', [
                'encrypted_device_keys' => [[
                    'device_id' => 999,
                    'encrypted_key' => base64_encode(str_repeat('e', 48)),
                    'nonce' => base64_encode(str_repeat('n', 24)),
                ]],
            ])
            ->assertUnprocessable();
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'saved_messages_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
