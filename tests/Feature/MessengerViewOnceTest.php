<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Services\IPFSService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerViewOnceTest extends TestCase
{
    use RefreshDatabase;

    public function test_view_once_media_can_be_opened_once_per_participant(): void
    {
        $sender = $this->createUser();
        $firstViewer = $this->createUser();
        $secondViewer = $this->createUser();

        $chat = Chat::create([
            'name' => 'View once test',
            'type' => 'group',
            'initiator_id' => $sender->id,
        ]);
        $chat->users()->attach($sender->id, ['role' => 'owner']);
        $chat->users()->attach($firstViewer->id, ['role' => 'member']);
        $chat->users()->attach($secondViewer->id, ['role' => 'member']);

        $message = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $sender->id,
            'ipfs_cid' => 'view-once-message-cid',
            'message_type' => 'media',
            'view_once' => true,
        ]);
        $attachment = MessageAttachment::create([
            'message_id' => $message->id,
            'ipfs_cid' => 'view-once-attachment-cid',
            'media_type' => 'image',
            'byte_size' => strlen('encrypted-media-bytes'),
            'position' => 0,
        ]);

        $ipfs = $this->mock(IPFSService::class);
        $ipfs->shouldReceive('downloadFileToStream')
            ->twice()
            ->with('view-once-attachment-cid')
            ->andReturnUsing(function () {
                $stream = fopen('php://temp', 'w+b');
                fwrite($stream, 'encrypted-media-bytes');
                rewind($stream);

                return $stream;
            });

        $url = "/chats/{$chat->id}/messages/{$message->id}/attachments/{$attachment->id}";

        $firstResponse = $this->actingAs($firstViewer)->get($url);
        $firstResponse->assertOk();
        $this->assertSame('encrypted-media-bytes', $firstResponse->streamedContent());

        $this->actingAs($firstViewer)->getJson($url)
            ->assertStatus(410);

        $secondResponse = $this->actingAs($secondViewer)->get($url);
        $secondResponse->assertOk();
        $this->assertSame('encrypted-media-bytes', $secondResponse->streamedContent());

        $this->assertDatabaseCount('message_attachment_views', 2);
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'view_once_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-view-once-keyword';
        $user->save();

        return $user;
    }
}
