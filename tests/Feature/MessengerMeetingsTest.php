<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerMeetingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_member_can_schedule_meeting_for_chat_participants(): void
    {
        $organizer = $this->createUser();
        $invitee = $this->createUser();
        $outsider = $this->createUser();
        $chat = Chat::create(['name' => 'Meeting test', 'type' => 'personal']);
        $chat->users()->attach($organizer->id, ['role' => 'member']);
        $chat->users()->attach($invitee->id, ['role' => 'member']);

        $this->actingAs($organizer)->postJson("/chats/{$chat->id}/meetings", [
            'encrypted_title' => base64_encode('encrypted title'),
            'title_nonce' => base64_encode(str_repeat('n', 24)),
            'starts_at' => now()->addHour()->toIso8601String(),
            'duration_minutes' => 30,
            'participant_ids' => [$invitee->id],
        ])->assertCreated()->assertJsonPath('status', 'success');

        $this->actingAs($invitee)->getJson("/chats/{$chat->id}/meetings")
            ->assertOk()->assertJsonCount(1);

        $this->actingAs($outsider)->getJson("/chats/{$chat->id}/meetings")
            ->assertForbidden();
    }

    public function test_member_can_change_rsvp_to_maybe_and_counts_are_returned(): void
    {
        $organizer = $this->createUser();
        $invitee = $this->createUser();
        $chat = Chat::create(['name' => 'RSVP test', 'type' => 'group']);
        $chat->users()->attach($organizer->id, ['role' => 'owner']);
        $chat->users()->attach($invitee->id, ['role' => 'member']);

        $this->actingAs($organizer)->postJson("/chats/{$chat->id}/meetings", [
            'encrypted_title' => base64_encode('encrypted title'),
            'title_nonce' => base64_encode(str_repeat('n', 24)),
            'starts_at' => now()->addHour()->toIso8601String(),
            'duration_minutes' => 30,
        ])->assertCreated();

        $meeting = \\Illuminate\\Support\\Facades\\DB::table('chat_meetings')
            ->where('chat_id', $chat->id)
            ->first();

        $this->actingAs($invitee)
            ->postJson("/meetings/{$meeting->id}/response", ['response' => 'maybe'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAs($invitee)
            ->getJson("/chats/{$chat->id}/meetings")
            ->assertOk()
            ->assertJsonPath('0.response', 'maybe')
            ->assertJsonPath('0.response_counts.accepted', 1)
            ->assertJsonPath('0.response_counts.maybe', 1)
            ->assertJsonPath('0.response_counts.declined', 0);

        $this->actingAs($invitee)
            ->postJson("/meetings/{$meeting->id}/response", ['response' => 'accepted'])
            ->assertOk();
    }

    public function test_non_participant_cannot_change_meeting_rsvp(): void
    {
        $organizer = $this->createUser();
        $outsider = $this->createUser();
        $chat = Chat::create(['name' => 'RSVP access test', 'type' => 'group']);
        $chat->users()->attach($organizer->id, ['role' => 'owner']);

        $this->actingAs($organizer)->postJson("/chats/{$chat->id}/meetings", [
            'encrypted_title' => base64_encode('encrypted title'),
            'title_nonce' => base64_encode(str_repeat('n', 24)),
            'starts_at' => now()->addHour()->toIso8601String(),
            'duration_minutes' => 30,
        ])->assertCreated();

        $meeting = \\Illuminate\\Support\\Facades\\DB::table('chat_meetings')
            ->where('chat_id', $chat->id)
            ->first();

        $this->actingAs($outsider)
            ->postJson("/meetings/{$meeting->id}/response", ['response' => 'maybe'])
            ->assertNotFound();
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'meeting_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
