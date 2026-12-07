<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Message;
use App\Models\User;
use App\Services\IPFSService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerExpiringMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_messages_are_deleted_and_unreferenced_ipfs_content_is_unpinned(): void
    {
        $user = $this->createUser();
        $chat = Chat::create([
            'name' => 'Expiry test',
            'type' => 'personal',
            'initiator_id' => $user->id,
        ]);
        $chat->users()->attach($user->id, ['role' => 'member']);

        $expired = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $user->id,
            'ipfs_cid' => 'expired-cid',
            'message_type' => 'text',
            'expires_at' => now()->subMinute(),
        ]);

        $active = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $user->id,
            'ipfs_cid' => 'active-cid',
            'message_type' => 'text',
            'expires_at' => now()->addHour(),
        ]);

        $ipfs = $this->mock(IPFSService::class);
        $ipfs->shouldReceive('unpinFile')->once()->with('expired-cid')->andReturn(true);

        $this->artisan('chat:prune-expired-messages')
            ->expectsOutput('Expired messages deleted: 1')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('messages', ['id' => $expired->id]);
        $this->assertDatabaseHas('messages', ['id' => $active->id]);
    }

    public function test_expired_message_is_not_returned_by_chat_history_endpoint(): void
    {
        $user = $this->createUser();
        $chat = Chat::create([
            'name' => 'Expiry history test',
            'type' => 'personal',
            'initiator_id' => $user->id,
        ]);
        $chat->users()->attach($user->id, ['role' => 'member']);

        $expired = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $user->id,
            'ipfs_cid' => 'expired-history-cid',
            'message_type' => 'text',
            'expires_at' => now()->subSecond(),
        ]);

        $response = $this->actingAs($user)->getJson("/chats/{$chat->id}/messages");

        $response->assertOk()->assertJsonMissing(['id' => $expired->id]);
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'expiry_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-expiry-keyword';
        $user->save();

        return $user;
    }
}
