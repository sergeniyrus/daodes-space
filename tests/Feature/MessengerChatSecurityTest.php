<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMemberKey;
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

        $this->withoutMiddleware(\App\Http\Middleware\RedirectMessengerToDedicatedHost::class);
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

    public function test_personal_chat_creation_stores_only_keys_for_its_two_participants(): void
    {
        // The application reserves IDs 1 and 2 for system accounts.
        $this->createUser();
        $this->createUser();

        $owner = $this->createUser();
        $recipient = $this->createUser();

        $response = $this->actingAs($owner)->postJson('/chats', [
            'chat_type' => 'personal',
            'users' => json_encode([$recipient->id]),
            'encrypted_keys' => [
                $owner->id => [
                    'encrypted_key' => base64_encode(str_repeat('a', 48)),
                    'nonce' => base64_encode(str_repeat('n', 24)),
                ],
                $recipient->id => [
                    'encrypted_key' => base64_encode(str_repeat('b', 48)),
                    'nonce' => base64_encode(str_repeat('m', 24)),
                ],
            ],
        ]);

        $response->assertStatus(302);

        $chat = Chat::where('type', 'personal')
            ->where('initiator_id', $owner->id)
            ->first();

        $this->assertNotNull($chat);
        $response->assertRedirect(route('chats.show', $chat->id));
        $this->assertDatabaseHas('chat_user', [
            'chat_id' => $chat->id,
            'user_id' => $owner->id,
        ]);
        $this->assertDatabaseHas('chat_user', [
            'chat_id' => $chat->id,
            'user_id' => $recipient->id,
        ]);
        $this->assertDatabaseHas('chat_member_keys', [
            'chat_id' => $chat->id,
            'user_id' => $owner->id,
        ]);
        $this->assertDatabaseHas('chat_member_keys', [
            'chat_id' => $chat->id,
            'user_id' => $recipient->id,
        ]);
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
