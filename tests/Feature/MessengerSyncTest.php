<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Message;
use App\Models\User;
use App\Services\MessengerSyncEventWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerSyncTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'deschat_sync_test_' . bin2hex(random_bytes(8));
        $user->password = 'correct-test-password';
        $user->keyword = 'synthetic-deschat-sync-test';
        $user->save();

        return $user;
    }

    private function createDevice(User $user, ?string $uuid = null): string
    {
        $uuid ??= (string) Str::uuid();

        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $uuid,
            'device_name' => 'DESChat sync test device',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $uuid;
    }

    private function createChat(User $owner): Chat
    {
        $chat = Chat::create([
            'name' => 'DESChat sync test',
            'type' => 'group',
            'initiator_id' => $owner->id,
        ]);

        $chat->users()->attach($owner->id, [
            'role' => 'owner',
            'joined_at' => now(),
        ]);

        return $chat;
    }

    private function messengerToken(User $user): string
    {
        return $user->createToken('DESChat sync test', ['messenger:access'])->plainTextToken;
    }

    public function test_poll_changes_are_supported_by_the_durable_sync_journal(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);

        DB::transaction(function () use ($chat, $user) {
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'poll.changed',
                $user->id,
                501,
                ['action' => 'vote_changed'],
            );
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'poll.changed',
                $user->id,
                501,
                ['action' => 'closed'],
            );
        });

        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'sequence' => 1,
            'event_type' => 'poll.changed',
            'subject_id' => 501,
        ]);
        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'sequence' => 2,
            'event_type' => 'poll.changed',
            'subject_id' => 501,
        ]);
    }

    public function test_sync_pages_are_ordered_and_resume_from_device_bound_encrypted_cursor(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);

        DB::transaction(function () use ($chat, $user) {
            $writer = app(MessengerSyncEventWriter::class);
            $writer->record($chat->id, 'message.created', $user->id, 101, [
                'topic_id' => null,
                'message_type' => 'text',
                'key_epoch' => 1,
            ]);
            $writer->record($chat->id, 'message.edited', $user->id, 101, [
                'topic_id' => null,
                'key_epoch' => 1,
            ]);
            $writer->record($chat->id, 'message.deleted', $user->id, 101, [
                'topic_id' => null,
            ]);
        });

        $this->assertDatabaseHas('chats', [
            'id' => $chat->id,
            'messenger_sync_sequence' => 3,
        ]);

        $token = $this->messengerToken($user);
        $first = $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?limit=2")
            ->assertOk()
            ->assertJsonPath('events.0.sequence', 1)
            ->assertJsonPath('events.0.event_type', 'message.created')
            ->assertJsonPath('events.1.sequence', 2)
            ->assertJsonPath('has_more', true)
            ->assertJsonPath('server_watermark', 3);

        $cursor = $first->json('next_cursor');
        $this->assertNotEmpty($cursor);

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?limit=2&cursor=" . urlencode($cursor))
            ->assertOk()
            ->assertJsonPath('events.0.sequence', 3)
            ->assertJsonPath('events.0.event_type', 'message.deleted')
            ->assertJsonPath('has_more', false);
    }

    public function test_sync_requires_a_registered_active_device_owned_by_the_token_user(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $chat = $this->createChat($user);
        $foreignDeviceUuid = $this->createDevice($other);
        $revokedDeviceUuid = $this->createDevice($user);
        DB::table('chat_devices')
            ->where('device_uuid', $revokedDeviceUuid)
            ->update(['revoked_at' => now()]);

        $token = $this->messengerToken($user);

        $this->withToken($token)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertForbidden();

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $foreignDeviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertForbidden();

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $revokedDeviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertForbidden();
    }

    public function test_sync_hides_chats_from_non_members(): void
    {
        $owner = $this->createUser();
        $outsider = $this->createUser();
        $chat = $this->createChat($owner);
        $deviceUuid = $this->createDevice($outsider);

        $this->withToken($this->messengerToken($outsider))
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertNotFound();
    }

    public function test_sync_cursor_cannot_be_replayed_for_another_device_or_chat(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $otherChat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $secondDeviceUuid = $this->createDevice($user);

        DB::transaction(function () use ($chat, $user) {
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'message.deleted',
                $user->id,
                99,
                ['topic_id' => null]
            );
        });

        $token = $this->messengerToken($user);
        $first = $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk();

        $cursor = $first->json('next_cursor');
        $this->assertNotEmpty($cursor);

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $secondDeviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?cursor=" . urlencode($cursor))
            ->assertForbidden();

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$otherChat->id}/sync?cursor=" . urlencode($cursor))
            ->assertForbidden();

        DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $deviceUuid)
            ->update(['revoked_at' => now()]);

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?cursor=" . urlencode($cursor))
            ->assertForbidden();
    }

    public function test_message_delete_reaction_and_read_mutations_append_durable_events(): void
    {
        $reader = $this->createUser();
        $sender = $this->createUser();
        $chat = $this->createChat($reader);
        $chat->users()->attach($sender->id, ['role' => 'member', 'joined_at' => now()]);

        $deletedMessage = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $reader->id,
            'ipfs_cid' => 'bafy-sync-delete',
        ]);
        $reactionMessage = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $sender->id,
            'ipfs_cid' => 'bafy-sync-reaction',
        ]);
        $readMessage = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $sender->id,
            'ipfs_cid' => 'bafy-sync-read',
        ]);

        $token = $this->messengerToken($reader);

        $this->withToken($token)
            ->deleteJson("/api/messenger/v1/messages/{$deletedMessage->id}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->withToken($token)
            ->postJson("/api/messenger/v1/messages/{$reactionMessage->id}/reactions", [
                'reaction' => '👍',
            ])
            ->assertOk()
            ->assertJsonPath('active', true);

        $this->withToken($token)
            ->postJson("/api/messenger/v1/conversations/{$chat->id}/read", [
                'message_id' => $readMessage->id,
            ])
            ->assertOk()
            ->assertJsonPath('read_through', $readMessage->id);

        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'sequence' => 1,
            'event_type' => 'message.deleted',
            'subject_id' => $deletedMessage->id,
        ]);
        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'sequence' => 2,
            'event_type' => 'message.reaction_changed',
            'subject_id' => $reactionMessage->id,
        ]);
        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'sequence' => 3,
            'event_type' => 'message.read_through',
            'subject_id' => $readMessage->id,
        ]);
        $this->assertDatabaseHas('chats', [
            'id' => $chat->id,
            'messenger_sync_sequence' => 3,
        ]);
    }

    public function test_pin_and_unpin_mutations_append_durable_sync_events(): void
    {
        $owner = $this->createUser();
        $chat = $this->createChat($owner);
        $deviceUuid = $this->createDevice($owner);
        $message = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $owner->id,
            'ipfs_cid' => 'bafy-sync-pin',
        ]);
        $token = $this->messengerToken($owner);

        $this->withToken($token)
            ->postJson("/api/messenger/v1/messages/{$message->id}/pin")
            ->assertOk()
            ->assertJsonPath('pinned', true);

        $this->withToken($token)
            ->deleteJson("/api/messenger/v1/messages/{$message->id}/pin")
            ->assertOk()
            ->assertJsonPath('pinned', false);

        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'sequence' => 1,
            'event_type' => 'message.pin_changed',
            'subject_id' => $message->id,
        ]);
        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'sequence' => 2,
            'event_type' => 'message.pin_changed',
            'subject_id' => $message->id,
        ]);
        $this->assertDatabaseHas('chats', [
            'id' => $chat->id,
            'messenger_sync_sequence' => 2,
        ]);

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk()
            ->assertJsonPath('events.0.event_type', 'message.pin_changed')
            ->assertJsonPath('events.0.metadata.action', 'pinned')
            ->assertJsonPath('events.1.event_type', 'message.pin_changed')
            ->assertJsonPath('events.1.metadata.action', 'unpinned');
    }

    public function test_changed_message_ids_refresh_reactions_on_messages_from_other_members(): void
    {
        $owner = $this->createUser();
        $reactor = $this->createUser();
        $chat = $this->createChat($owner);
        $chat->users()->attach($reactor->id, ['role' => 'member', 'joined_at' => now()]);
        $message = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $owner->id,
            'ipfs_cid' => 'bafy-sync-targeted-reaction',
        ]);

        \Illuminate\Support\Facades\Cache::put(
            "ipfs:message:{$message->ipfs_cid}",
            'nonce|encrypted-payload',
            now()->addDay(),
        );

        $this->withToken($this->messengerToken($reactor))
            ->postJson("/api/messenger/v1/messages/{$message->id}/reactions", [
                'reaction' => '👍',
            ])
            ->assertOk()
            ->assertJsonPath('active', true);

        $this->withToken($this->messengerToken($owner))
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/messages?changed_ids%5B%5D={$message->id}")
            ->assertOk()
            ->assertJsonPath('0.id', $message->id)
            ->assertJsonPath('0.reactions.0.user_id', $reactor->id)
            ->assertJsonPath('0.reactions.0.reaction', '👍');
    }

    public function test_sync_requests_full_resync_when_cursor_is_ahead_of_restored_server_watermark(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $token = $this->messengerToken($user);

        DB::transaction(function () use ($chat, $user) {
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'message.deleted',
                $user->id,
                404,
                ['topic_id' => null],
            );
        });

        $first = $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk();
        $cursor = $first->json('next_cursor');
        $this->assertNotEmpty($cursor);

        // Simulate restoring an older consistent DB backup.
        DB::table('messenger_sync_events')->where('chat_id', $chat->id)->delete();
        DB::table('chats')->where('id', $chat->id)->update(['messenger_sync_sequence' => 0]);

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?cursor=" . urlencode($cursor))
            ->assertOk()
            ->assertJsonPath('status', 'resync_required')
            ->assertJsonPath('reason', 'cursor_ahead_of_server')
            ->assertJsonPath('server_watermark', 0);
    }

    public function test_missing_journal_sequence_requests_a_full_resync(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $token = $this->messengerToken($user);

        DB::transaction(function () use ($chat, $user) {
            $writer = app(MessengerSyncEventWriter::class);
            $writer->record($chat->id, 'message.deleted', $user->id, 601, ['topic_id' => null]);
            $writer->record($chat->id, 'message.deleted', $user->id, 602, ['topic_id' => null]);
        });

        DB::table('messenger_sync_events')
            ->where('chat_id', $chat->id)
            ->where('sequence', 1)
            ->delete();

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk()
            ->assertJsonPath('status', 'resync_required')
            ->assertJsonPath('reason', 'journal_gap')
            ->assertJsonPath('server_watermark', 2);
    }

    public function test_expired_message_pruning_appends_a_deletion_tombstone(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $message = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $user->id,
            'ipfs_cid' => 'bafy-sync-expired',
            'expires_at' => now()->subMinute(),
        ]);

        $this->mock(\App\Services\IPFSService::class)
            ->shouldReceive('unpinFile')
            ->once()
            ->with('bafy-sync-expired')
            ->andReturn(true);

        $this->artisan('chat:prune-expired-messages')->assertExitCode(0);

        $this->assertDatabaseMissing('messages', ['id' => $message->id]);
        $this->assertDatabaseHas('messenger_sync_events', [
            'chat_id' => $chat->id,
            'event_type' => 'message.deleted',
            'actor_user_id' => null,
            'subject_id' => $message->id,
        ]);

        $this->withToken($this->messengerToken($user))
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk()
            ->assertJsonPath('events.0.event_type', 'message.deleted')
            ->assertJsonPath('events.0.subject_id', $message->id);
    }

    public function test_unreadable_cursor_requests_a_full_resync(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $token = $this->messengerToken($user);

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?cursor=not-an-encrypted-cursor")
            ->assertOk()
            ->assertJsonPath('status', 'resync_required')
            ->assertJsonPath('reason', 'cursor_unreadable')
            ->assertJsonPath('server_watermark', 0);
    }

    public function test_membership_boundary_is_reconciled_after_server_watermark_restore(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $token = $this->messengerToken($user);

        DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', $user->id)
            ->update(['sync_joined_sequence' => 5]);

        $bootstrap = $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?bootstrap=1")
            ->assertOk()
            ->assertJsonPath('server_watermark', 0);
        $this->assertNull($bootstrap->json('next_cursor'));

        DB::transaction(function () use ($chat, $user) {
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'message.created',
                $user->id,
                505,
                ['topic_id' => null, 'message_type' => 'text', 'key_epoch' => 1],
            );
        });

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk()
            ->assertJsonPath('events.0.sequence', 1)
            ->assertJsonPath('events.0.subject_id', 505);

        $this->assertDatabaseHas('chat_user', [
            'chat_id' => $chat->id,
            'user_id' => $user->id,
            'sync_joined_sequence' => 0,
        ]);
    }

    public function test_event_writer_rejects_unapproved_metadata_and_rolls_back_with_mutation(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $writer = app(MessengerSyncEventWriter::class);

        try {
            DB::transaction(function () use ($writer, $chat, $user) {
                $writer->record($chat->id, 'message.deleted', $user->id, 1, [
                    'ipfs_cid' => 'must-not-be-recorded',
                ]);
            });
            $this->fail('Unapproved event metadata should fail.');
        } catch (\InvalidArgumentException) {
            $this->assertDatabaseCount('messenger_sync_events', 0);
        }

        try {
            DB::transaction(function () use ($writer, $chat, $user) {
                $writer->record($chat->id, 'message.deleted', $user->id, 1, ['topic_id' => null]);
                throw new \RuntimeException('rollback test');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('rollback test', $exception->getMessage());
        }

        $this->assertDatabaseCount('messenger_sync_events', 0);
        $this->assertDatabaseHas('chats', [
            'id' => $chat->id,
            'messenger_sync_sequence' => 0,
        ]);
    }



    public function test_empty_bootstrap_cursor_does_not_skip_the_first_future_event(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $token = $this->messengerToken($user);

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?bootstrap=1")
            ->assertOk()
            ->assertJsonCount(0, 'events')
            ->assertJsonPath('next_cursor', null)
            ->assertJsonPath('server_watermark', 0);

        DB::transaction(function () use ($chat, $user) {
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'message.created',
                $user->id,
                303,
                ['topic_id' => null, 'message_type' => 'text', 'key_epoch' => 1]
            );
        });

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.sequence', 1)
            ->assertJsonPath('events.0.subject_id', 303);
    }

    public function test_bootstrap_cursor_starts_at_watermark_and_does_not_skip_racing_events(): void
    {
        $user = $this->createUser();
        $chat = $this->createChat($user);
        $deviceUuid = $this->createDevice($user);
        $token = $this->messengerToken($user);

        DB::transaction(function () use ($chat, $user) {
            $writer = app(MessengerSyncEventWriter::class);
            $writer->record($chat->id, 'message.created', $user->id, 201, [
                'topic_id' => null, 'message_type' => 'text', 'key_epoch' => 1,
            ]);
            $writer->record($chat->id, 'message.edited', $user->id, 201, [
                'topic_id' => null, 'key_epoch' => 1,
            ]);
        });

        $bootstrap = $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?bootstrap=1")
            ->assertOk()
            ->assertJsonCount(0, 'events')
            ->assertJsonPath('server_watermark', 2)
            ->assertJsonPath('has_more', false);
        $cursor = $bootstrap->json('next_cursor');
        $this->assertNotEmpty($cursor);

        DB::transaction(function () use ($chat, $user) {
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'message.created',
                $user->id,
                202,
                ['topic_id' => null, 'message_type' => 'text', 'key_epoch' => 1]
            );
        });

        $this->withToken($token)
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?cursor=" . urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.sequence', 3)
            ->assertJsonPath('events.0.subject_id', 202);
    }

    public function test_new_or_rejoining_member_cannot_read_events_from_before_joining(): void
    {
        $owner = $this->createUser();
        $member = $this->createUser();
        $chat = $this->createChat($owner);
        $deviceUuid = $this->createDevice($member);

        DB::transaction(function () use ($chat, $owner) {
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'message.created',
                $owner->id,
                501,
                ['topic_id' => null, 'message_type' => 'text', 'key_epoch' => 1]
            );
        });

        DB::transaction(function () use ($chat, $member, $owner) {
            $lockedChat = DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first(['messenger_sync_sequence']);
            DB::table('chat_user')->insert([
                'chat_id' => $chat->id,
                'user_id' => $member->id,
                'role' => 'member',
                'joined_at' => now(),
                'sync_joined_sequence' => (int) $lockedChat->messenger_sync_sequence,
            ]);
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'chat.member_changed',
                $owner->id,
                $member->id,
                ['action' => 'added', 'role' => 'member']
            );
        });

        $firstMembershipSync = $this->withToken($this->messengerToken($member))
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync")
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.sequence', 2)
            ->assertJsonPath('events.0.event_type', 'chat.member_changed')
            ->assertJsonPath('events.0.subject_id', $member->id);
        $oldMembershipCursor = $firstMembershipSync->json('next_cursor');

        DB::table('chat_user')->where('chat_id', $chat->id)->where('user_id', $member->id)->delete();
        $this->withToken($this->messengerToken($member))
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?cursor=" . urlencode($oldMembershipCursor))
            ->assertNotFound();
        DB::transaction(function () use ($chat, $member, $owner) {
            $lockedChat = DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first(['messenger_sync_sequence']);
            DB::table('chat_user')->insert([
                'chat_id' => $chat->id,
                'user_id' => $member->id,
                'role' => 'member',
                'joined_at' => now(),
                'sync_joined_sequence' => (int) $lockedChat->messenger_sync_sequence,
            ]);
            app(MessengerSyncEventWriter::class)->record(
                $chat->id,
                'chat.member_changed',
                $owner->id,
                $member->id,
                ['action' => 'added', 'role' => 'member']
            );
        });

        $this->withToken($this->messengerToken($member))
            ->withHeader('X-DAODES-DEVICE-ID', $deviceUuid)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/sync?cursor=" . urlencode($oldMembershipCursor))
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.sequence', 3)
            ->assertJsonPath('events.0.event_type', 'chat.member_changed');
    }
}
