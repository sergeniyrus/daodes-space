<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerCallsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_personal_chat_members_can_start_a_call(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $outsider = $this->createUser();

        $chat = Chat::create(['name' => 'Private call', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $this->actingAs($caller)
            ->postJson("/chats/{$chat->id}/calls", [
                'call_type' => 'audio',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'success');

        $this->actingAs($outsider)
            ->getJson("/chats/{$chat->id}/calls/active")
            ->assertForbidden();
    }

    public function test_personal_chat_members_receive_short_lived_turn_credentials(): void
    {
        config([
            'chat_calls.stun_urls' => 'stun:stun.example.test:3478',
            'chat_calls.turn_urls' => 'turn:turn.example.test:3478?transport=udp',
            'chat_calls.turn_secret' => 'test-shared-secret',
            'chat_calls.turn_ttl' => 3600,
        ]);

        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'TURN credentials', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $response = $this->actingAs($caller)
            ->getJson("/chats/{$chat->id}/calls/ice-servers")
            ->assertOk()
            ->assertJsonPath('turn_enabled', true);

        $iceServers = $response->json('ice_servers');
        $this->assertCount(2, $iceServers);
        $this->assertSame('turn:turn.example.test:3478?transport=udp', $iceServers[1]['urls'][0]);
        $expiresAt = (int) explode(':', $iceServers[1]['username'], 2)[0];
        $this->assertGreaterThanOrEqual(now()->addMinutes(59)->timestamp, $expiresAt);
        $this->assertLessThanOrEqual(now()->addHour()->timestamp, $expiresAt);
        $this->assertNotSame('test-shared-secret', $iceServers[1]['credential']);
        $this->assertSame(
            base64_encode(hash_hmac('sha1', $iceServers[1]['username'], 'test-shared-secret', true)),
            $iceServers[1]['credential']
        );
    }

    public function test_non_members_cannot_fetch_turn_credentials(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $outsider = $this->createUser();
        $chat = Chat::create(['name' => 'Private TURN', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $this->actingAs($outsider)
            ->getJson("/chats/{$chat->id}/calls/ice-servers")
            ->assertForbidden();
    }

    public function test_group_chats_cannot_start_calls(): void
    {
        $user = $this->createUser();
        $chat = Chat::create(['name' => 'Group call', 'type' => 'group']);
        $chat->users()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)
            ->postJson("/chats/{$chat->id}/calls", [
                'call_type' => 'video',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertStatus(422);
    }

    public function test_callee_can_discover_an_incoming_call_without_opening_the_chat(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Incoming call discovery', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $created = $this->actingAs($caller)
            ->postJson("/chats/{$chat->id}/calls", [
                'call_type' => 'video',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated();

        $this->actingAs($callee)
            ->getJson('/calls/active')
            ->assertOk()
            ->assertJsonPath('call.id', $created->json('call.id'))
            ->assertJsonPath('call.chat_id', $chat->id)
            ->assertJsonPath('call.call_type', 'video')
            ->assertJsonPath('call.is_caller', false);
    }

    public function test_only_one_recipient_device_can_accept_and_late_reject_cannot_end_the_call(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Single recipient acceptance', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $created = $this->actingAs($caller)
            ->postJson("/chats/{$chat->id}/calls", [
                'call_type' => 'audio',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated();

        $callId = $created->json('call.id');

        $this->actingAs($callee)
            ->postJson("/calls/{$callId}/signals", [
                'signal_type' => 'answer',
                'encrypted_payload' => 'encrypted-answer',
            ])
            ->assertOk();

        $this->actingAs($callee)
            ->postJson("/calls/{$callId}/signals", [
                'signal_type' => 'answer',
                'encrypted_payload' => 'second-device-answer',
            ])
            ->assertStatus(409);

        $this->actingAs($callee)
            ->postJson("/calls/{$callId}/signals", [
                'signal_type' => 'reject',
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('chat_calls', [
            'id' => $callId,
            'status' => 'accepted',
        ]);
    }

    public function test_caller_does_not_discover_its_own_outgoing_call_as_incoming(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Outgoing call discovery', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $this->actingAs($caller)
            ->postJson("/chats/{$chat->id}/calls", [
                'call_type' => 'audio',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated();

        $this->actingAs($caller)
            ->getJson('/calls/active')
            ->assertOk()
            ->assertJsonPath('call', null);
    }

    public function test_a_user_cannot_join_overlapping_calls_in_different_personal_chats(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $other = $this->createUser();

        $firstChat = Chat::create(['name' => 'First call', 'type' => 'personal']);
        $firstChat->users()->attach($caller->id, ['role' => 'member']);
        $firstChat->users()->attach($callee->id, ['role' => 'member']);

        $secondChat = Chat::create(['name' => 'Second call', 'type' => 'personal']);
        $secondChat->users()->attach($caller->id, ['role' => 'member']);
        $secondChat->users()->attach($other->id, ['role' => 'member']);

        $this->actingAs($caller)
            ->postJson("/chats/{$firstChat->id}/calls", [
                'call_type' => 'audio',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated();

        $this->actingAs($caller)
            ->postJson("/chats/{$secondChat->id}/calls", [
                'call_type' => 'video',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertStatus(409);
    }

    public function test_expired_ringing_call_does_not_block_a_new_call(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $other = $this->createUser();

        $firstChat = Chat::create(['name' => 'Expired call', 'type' => 'personal']);
        $firstChat->users()->attach($caller->id, ['role' => 'member']);
        $firstChat->users()->attach($callee->id, ['role' => 'member']);

        $secondChat = Chat::create(['name' => 'Replacement call', 'type' => 'personal']);
        $secondChat->users()->attach($caller->id, ['role' => 'member']);
        $secondChat->users()->attach($other->id, ['role' => 'member']);

        $created = $this->actingAs($caller)
            ->postJson("/chats/{$firstChat->id}/calls", [
                'call_type' => 'audio',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated();

        DB::table('chat_calls')->where('id', $created->json('call.id'))->update([
            'created_at' => now()->subSeconds(61),
            'last_activity_at' => now()->subSeconds(61),
        ]);

        $this->actingAs($caller)
            ->postJson("/chats/{$secondChat->id}/calls", [
                'call_type' => 'video',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('chat_calls', [
            'id' => $created->json('call.id'),
            'status' => 'missed',
        ]);
    }

    public function test_stale_accepted_call_is_closed_during_global_call_discovery(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Stale accepted call', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $created = $this->actingAs($caller)
            ->postJson("/chats/{$chat->id}/calls", [
                'call_type' => 'audio',
                'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
            ])
            ->assertCreated();

        DB::table('chat_calls')->where('id', $created->json('call.id'))->update([
            'status' => 'accepted',
            'last_activity_at' => now()->subSeconds(26),
        ]);

        $this->actingAs($callee)
            ->getJson('/calls/active')
            ->assertOk()
            ->assertJsonPath('call', null);

        $this->assertDatabaseHas('chat_calls', [
            'id' => $created->json('call.id'),
            'status' => 'ended',
        ]);
    }

    public function test_caller_can_cancel_a_ringing_call_and_history_records_the_cancelled_state(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Cancelled call history', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);

        $created = $this->actingAs($caller)->postJson("/chats/{$chat->id}/calls", [
            'call_type' => 'audio',
            'encrypted_offer' => json_encode(['nonce' => 'n', 'ciphertext' => 'c']),
        ])->assertCreated();
        $callId = $created->json('call.id');

        $this->actingAs($caller)->postJson("/calls/{$callId}/signals", ['signal_type' => 'end'])->assertOk();
        $this->assertDatabaseHas('chat_calls', ['id' => $callId, 'status' => 'cancelled']);

        $this->actingAs($caller)->getJson('/calls/history')->assertOk()
            ->assertJsonPath('calls.0.id', $callId)
            ->assertJsonPath('calls.0.status', 'cancelled')
            ->assertJsonPath('calls.0.direction', 'outgoing')
            ->assertJsonPath('calls.0.peer_id', $callee->id);
        $this->actingAs($callee)->getJson('/calls/history')->assertOk()
            ->assertJsonPath('calls.0.id', $callId)
            ->assertJsonPath('calls.0.direction', 'incoming');
    }

    public function test_call_history_calculates_duration_only_from_accepted_call_time(): void
    {
        $caller = $this->createUser();
        $callee = $this->createUser();
        $chat = Chat::create(['name' => 'Call duration history', 'type' => 'personal']);
        $chat->users()->attach($caller->id, ['role' => 'member']);
        $chat->users()->attach($callee->id, ['role' => 'member']);
        $acceptedAt = now()->subMinutes(3);
        $endedAt = now()->subMinutes(2);

        $callId = DB::table('chat_calls')->insertGetId([
            'chat_id' => $chat->id, 'caller_id' => $caller->id, 'callee_id' => $callee->id,
            'call_type' => 'video', 'status' => 'ended', 'accepted_at' => $acceptedAt,
            'ended_at' => $endedAt, 'last_activity_at' => $endedAt,
            'created_at' => now()->subMinutes(4), 'updated_at' => $endedAt,
        ]);

        $this->actingAs($caller)->getJson('/calls/history')->assertOk()
            ->assertJsonPath('calls.0.id', $callId)
            ->assertJsonPath('calls.0.duration_seconds', 60)
            ->assertJsonPath('calls.0.call_type', 'video');

        $outsider = $this->createUser();
        $this->actingAs($outsider)->getJson('/calls/history')->assertOk()->assertJsonCount(0, 'calls');
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'call_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
