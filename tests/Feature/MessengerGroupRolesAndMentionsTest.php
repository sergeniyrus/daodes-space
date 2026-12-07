<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerGroupRolesAndMentionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_assign_and_revoke_group_moderator_role(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = $this->createGroup($owner, $member);

        $this->actingAs($owner)
            ->patchJson("/chats/{$chat->id}/participants/{$member->id}/role", ['role' => 'moderator'])
            ->assertOk()
            ->assertJsonPath('role', 'moderator');

        $this->assertDatabaseHas('chat_user', [
            'chat_id' => $chat->id,
            'user_id' => $member->id,
            'role' => 'moderator',
        ]);

        $this->actingAs($owner)
            ->patchJson("/chats/{$chat->id}/participants/{$member->id}/role", ['role' => 'member'])
            ->assertOk()
            ->assertJsonPath('role', 'member');
    }

    public function test_admin_cannot_assign_roles_or_change_another_admin(): void
    {
        $owner = $this->createUser();
        $admin = $this->createUser();
        $member = $this->createUser();
        $chat = $this->createGroup($owner, $admin, $member);
        $chat->users()->updateExistingPivot($admin->id, ['role' => 'admin']);

        $this->actingAs($admin)
            ->patchJson("/chats/{$chat->id}/participants/{$member->id}/role", ['role' => 'moderator'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patchJson("/chats/{$chat->id}/participants/{$owner->id}/role", ['role' => 'member'])
            ->assertForbidden();
    }

    public function test_owner_role_cannot_be_changed_or_assigned_by_request(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = $this->createGroup($owner, $member);

        $this->actingAs($owner)
            ->patchJson("/chats/{$chat->id}/participants/{$member->id}/role", ['role' => 'owner'])
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->patchJson("/chats/{$chat->id}/participants/{$owner->id}/role", ['role' => 'member'])
            ->assertUnprocessable();
    }

    public function test_regular_member_cannot_send_all_member_mention(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = $this->createGroup($owner, $member);

        $this->actingAs($member)
            ->postJson("/chats/{$chat->id}/messages", [
                'message' => base64_encode('ciphertext'),
                'nonce' => base64_encode(str_repeat('n', 24)),
                'mention_all' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('message_mentions', 0);
    }

    public function test_all_member_mention_is_not_available_in_personal_chats(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = Chat::create(['name' => '', 'type' => 'personal', 'initiator_id' => $owner->id]);
        $chat->users()->attach($owner->id, ['role' => 'owner']);
        $chat->users()->attach($member->id, ['role' => 'member']);

        $this->actingAs($owner)
            ->postJson("/chats/{$chat->id}/messages", [
                'message' => base64_encode('ciphertext'),
                'nonce' => base64_encode(str_repeat('n', 24)),
                'mention_all' => true,
            ])
            ->assertUnprocessable();
    }

    public function test_removing_a_participant_requires_key_rotation_before_more_messages(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = $this->createGroup($owner, $member);

        $this->actingAs($owner)
            ->deleteJson("/chats/{$chat->id}/participants/{$member->id}")
            ->assertOk()
            ->assertJsonPath('rotation_required', true);

        $this->assertDatabaseMissing('chat_user', [
            'chat_id' => $chat->id,
            'user_id' => $member->id,
        ]);
        $this->assertDatabaseHas('chat_key_epochs', [
            'chat_id' => $chat->id,
            'current_epoch' => 1,
            'rotation_required' => true,
        ]);
    }

    private function createGroup(User ...$users): Chat
    {
        $chat = Chat::create([
            'name' => 'Group roles test',
            'type' => 'group',
            'initiator_id' => $users[0]->id,
        ]);

        foreach ($users as $index => $user) {
            $chat->users()->attach($user->id, [
                'role' => $index === 0 ? 'owner' : 'member',
                'joined_at' => now(),
            ]);
        }

        return $chat;
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'group_roles_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
