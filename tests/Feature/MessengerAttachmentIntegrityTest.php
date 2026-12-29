<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatUpload;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Services\IPFSService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerAttachmentIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_download_rejects_a_same_size_attachment_with_the_wrong_sha256(): void
    {
        [$user, $chat, $message, $attachment] = $this->createAttachment(
            expectedBytes: 'encrypted-file-A',
            sha256: hash('sha256', 'encrypted-file-A')
        );

        $ipfs = $this->mock(IPFSService::class);
        $ipfs->shouldReceive('downloadFileToStream')
            ->once()
            ->with($attachment->ipfs_cid)
            ->andReturnUsing(fn () => $this->stream('encrypted-file-B'));

        $this->actingAs($user)
            ->get($this->downloadUrl($chat, $message, $attachment))
            ->assertStatus(503)
            ->assertJsonPath('message', 'Attachment unavailable');
    }

    public function test_download_streams_a_matching_encrypted_attachment(): void
    {
        $bytes = 'encrypted-file-content';
        [$user, $chat, $message, $attachment] = $this->createAttachment(
            expectedBytes: $bytes,
            sha256: hash('sha256', $bytes)
        );

        $ipfs = $this->mock(IPFSService::class);
        $ipfs->shouldReceive('downloadFileToStream')
            ->once()
            ->with($attachment->ipfs_cid)
            ->andReturnUsing(fn () => $this->stream($bytes));

        $response = $this->actingAs($user)
            ->get($this->downloadUrl($chat, $message, $attachment));

        $response->assertOk();
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_legacy_attachment_without_sha256_remains_downloadable_when_size_matches(): void
    {
        $bytes = 'legacy-encrypted-bytes';
        [$user, $chat, $message, $attachment] = $this->createAttachment(
            expectedBytes: $bytes,
            sha256: null
        );

        $ipfs = $this->mock(IPFSService::class);
        $ipfs->shouldReceive('downloadFileToStream')
            ->once()
            ->with($attachment->ipfs_cid)
            ->andReturnUsing(fn () => $this->stream($bytes));

        $response = $this->actingAs($user)
            ->get($this->downloadUrl($chat, $message, $attachment));

        $response->assertOk();
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_encrypted_upload_persists_sha256_for_future_download_verification(): void
    {
        $user = $this->createUser();
        $chat = Chat::create([
            'name' => 'Attachment upload integrity',
            'type' => 'group',
            'initiator_id' => $user->id,
        ]);
        $chat->users()->attach($user->id, ['role' => 'owner']);

        $encryptedBytes = 'encrypted-upload-payload';
        $ipfs = $this->mock(IPFSService::class);
        $ipfs->shouldReceive('uploadFile')
            ->once()
            ->andReturn('bafy-test-encrypted-attachment');

        $response = $this->actingAs($user)->post("/chats/{$chat->id}/attachments", [
            'file' => UploadedFile::fake()->createWithContent('attachment.enc', $encryptedBytes),
            'media_type' => 'file',
            'original_file_name' => 'document.pdf',
            'encrypted' => '1',
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('chat_uploads', [
            'id' => $response->json('upload_id'),
            'ipfs_cid' => 'bafy-test-encrypted-attachment',
            'byte_size' => strlen($encryptedBytes),
            'sha256' => hash('sha256', $encryptedBytes),
        ]);
    }

    private function createAttachment(string $expectedBytes, ?string $sha256): array
    {
        $user = $this->createUser();
        $chat = Chat::create([
            'name' => 'Attachment integrity test',
            'type' => 'group',
            'initiator_id' => $user->id,
        ]);
        $chat->users()->attach($user->id, ['role' => 'owner']);

        $message = Message::create([
            'chat_id' => $chat->id,
            'sender_id' => $user->id,
            'ipfs_cid' => 'test-message-cid',
            'message_type' => 'file',
        ]);

        $attachment = MessageAttachment::create([
            'message_id' => $message->id,
            'ipfs_cid' => 'test-attachment-cid-' . Str::uuid(),
            'media_type' => 'file',
            'byte_size' => strlen($expectedBytes),
            'sha256' => $sha256,
            'position' => 0,
        ]);

        return [$user, $chat, $message, $attachment];
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'attachment_integrity_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-attachment-integrity-keyword';
        $user->save();

        return $user;
    }

    private function stream(string $bytes)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $bytes);
        rewind($stream);

        return $stream;
    }

    private function downloadUrl(Chat $chat, Message $message, MessageAttachment $attachment): string
    {
        return "/chats/{$chat->id}/messages/{$message->id}/attachments/{$attachment->id}";
    }
}
