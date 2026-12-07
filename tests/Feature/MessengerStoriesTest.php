<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\User;
use App\Services\IPFSService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerStoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    public function test_story_is_shared_only_with_direct_contact_devices_that_have_key_envelopes(): void
    {
        [$owner, $contact, $outsider, $storyId, $ownerDevice, $contactDevice, $contactOtherDevice, $outsiderDevice] = $this->createStoryWithContact();

        $this->actingAs($contact)
            ->withHeader('X-DAODES-DEVICE-ID', $contactDevice['device_id'])
            ->getJson('/stories')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $storyId)
            ->assertJsonPath('0.author_name', $owner->name);

        $this->actingAs($contact)
            ->withHeader('X-DAODES-DEVICE-ID', $contactOtherDevice['device_id'])
            ->getJson('/stories')
            ->assertOk()
            ->assertJsonCount(0);

        $this->actingAs($outsider)
            ->withHeader('X-DAODES-DEVICE-ID', $outsiderDevice['device_id'])
            ->getJson('/stories')
            ->assertOk()
            ->assertJsonCount(0);

        $this->actingAs($contact)
            ->withHeader('X-DAODES-DEVICE-ID', $contactDevice['device_id'])
            ->getJson("/stories/{$storyId}/key")
            ->assertOk()
            ->assertJsonStructure(['encrypted_key', 'nonce', 'sender_public_key', 'file_nonce', 'mime_type']);
    }

    public function test_story_views_are_recorded_once_and_only_for_recipient_devices(): void
    {
        [$owner, $contact, $outsider, $storyId, $ownerDevice, $contactDevice, $contactOtherDevice, $outsiderDevice] = $this->createStoryWithContact();

        $this->actingAs($contact)
            ->withHeader('X-DAODES-DEVICE-ID', $contactDevice['device_id'])
            ->postJson("/stories/{$storyId}/view")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAs($contact)
            ->withHeader('X-DAODES-DEVICE-ID', $contactDevice['device_id'])
            ->postJson("/stories/{$storyId}/view")
            ->assertOk();

        $this->assertSame(
            1,
            DB::table('chat_story_views')
                ->where('story_id', $storyId)
                ->where('user_id', $contact->id)
                ->count()
        );

        $this->actingAs($contact)
            ->withHeader('X-DAODES-DEVICE-ID', $contactOtherDevice['device_id'])
            ->postJson("/stories/{$storyId}/view")
            ->assertNotFound();

        $this->actingAs($outsider)
            ->withHeader('X-DAODES-DEVICE-ID', $outsiderDevice['device_id'])
            ->postJson("/stories/{$storyId}/view")
            ->assertNotFound();
    }

    public function test_story_owner_can_delete_story_and_unpin_encrypted_media(): void
    {
        [$owner, $contact, $outsider, $storyId, $ownerDevice] = $this->createStoryWithContact();

        $this->mock(IPFSService::class, function ($mock) {
            $mock->shouldReceive('unpinFile')
                ->once()
                ->with('bafy-private-story')
                ->andReturn(true);
        });

        $this->actingAs($owner)
            ->deleteJson("/stories/{$storyId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('chat_stories', ['id' => $storyId]);
        $this->assertDatabaseMissing('chat_story_keys', ['story_id' => $storyId]);
        $this->assertDatabaseMissing('chat_story_views', ['story_id' => $storyId]);
    }

    public function test_story_upload_requires_an_envelope_for_every_active_seed_v2_contact_device(): void
    {
        $owner = $this->createUser();
        $contact = $this->createUser();
        $outsider = $this->createUser();
        $ownerDevice = $this->createSeedV2Device($owner);
        $contactDevice = $this->createSeedV2Device($contact);
        $outsiderDevice = $this->createSeedV2Device($outsider);

        $chat = Chat::create(['name' => 'Story contact', 'type' => 'personal']);
        $chat->users()->attach($owner->id, ['role' => 'member']);
        $chat->users()->attach($contact->id, ['role' => 'member']);

        $this->mock(IPFSService::class, function ($mock) {
            $mock->shouldReceive('uploadFile')->once()->andReturn('bafy-encrypted-story-test');
        });

        $headers = ['X-DAODES-DEVICE-ID' => $ownerDevice['device_id']];

        $this->actingAs($owner)->withHeaders($headers)->post('/stories', [
            'file' => UploadedFile::fake()->create('unauthorized-story.enc', 20, 'application/octet-stream'),
            'media_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_nonce' => base64_encode(str_repeat('n', 24)),
            'encrypted' => '1',
            'expires_hours' => 24,
            'keys' => [
                [
                    'device_id' => $ownerDevice['device_id'],
                    'encrypted_key' => base64_encode(str_repeat('x', 48)),
                    'nonce' => base64_encode(str_repeat('n', 24)),
                ],
                [
                    'device_id' => $outsiderDevice['device_id'],
                    'encrypted_key' => base64_encode(str_repeat('z', 48)),
                    'nonce' => base64_encode(str_repeat('m', 24)),
                ],
            ],
        ])->assertUnprocessable();

        $response = $this->actingAs($owner)->withHeaders($headers)->post('/stories', [
            'file' => UploadedFile::fake()->create('story.enc', 20, 'application/octet-stream'),
            'media_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_nonce' => base64_encode(str_repeat('n', 24)),
            'encrypted' => '1',
            'expires_hours' => 24,
            'keys' => [
                [
                    'device_id' => $ownerDevice['device_id'],
                    'encrypted_key' => base64_encode(str_repeat('x', 48)),
                    'nonce' => base64_encode(str_repeat('n', 24)),
                ],
                [
                    'device_id' => $contactDevice['device_id'],
                    'encrypted_key' => base64_encode(str_repeat('y', 48)),
                    'nonce' => base64_encode(str_repeat('m', 24)),
                ],
            ],
        ]);

        $response->assertCreated()->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('chat_stories', [
            'user_id' => $owner->id,
            'ipfs_cid' => 'bafy-encrypted-story-test',
        ]);

        $this->assertDatabaseHas('chat_story_keys', [
            'user_id' => $contact->id,
            'recipient_device_uuid' => $contactDevice['device_id'],
            'sender_device_uuid' => $ownerDevice['device_id'],
            'sender_public_key' => $ownerDevice['public_key'],
        ]);

        $this->assertSame(2, DB::table('chat_story_keys')->count());
    }

    private function createStoryWithContact(): array
    {
        $owner = $this->createUser();
        $contact = $this->createUser();
        $outsider = $this->createUser();

        $ownerDevice = $this->createSeedV2Device($owner);
        $contactDevice = $this->createSeedV2Device($contact);
        $contactOtherDevice = $this->createSeedV2Device($contact);
        $outsiderDevice = $this->createSeedV2Device($outsider);

        $chat = Chat::create(['name' => 'Story contact', 'type' => 'personal']);
        $chat->users()->attach($owner->id, ['role' => 'member']);
        $chat->users()->attach($contact->id, ['role' => 'member']);

        $storyId = DB::table('chat_stories')->insertGetId([
            'user_id' => $owner->id,
            'ipfs_cid' => 'bafy-private-story',
            'media_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_nonce' => base64_encode(str_repeat('n', 24)),
            'expires_at' => now()->addHours(24),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$ownerDevice, $contactDevice] as $recipientDevice) {
            DB::table('chat_story_keys')->insert([
                'story_id' => $storyId,
                'user_id' => $recipientDevice['user_id'],
                'recipient_device_uuid' => $recipientDevice['device_id'],
                'sender_device_uuid' => $ownerDevice['device_id'],
                'encrypted_key' => base64_encode(str_repeat('e', 48)),
                'nonce' => base64_encode(str_repeat('n', 24)),
                'sender_public_key' => $ownerDevice['public_key'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$owner, $contact, $outsider, $storyId, $ownerDevice, $contactDevice, $contactOtherDevice, $outsiderDevice];
    }

    private function createSeedV2Device(User $user): array
    {
        $publicKey = base64_encode(random_bytes(32));
        $user->profile()->updateOrCreate([], [
            'public_key' => $publicKey,
            'seed_version' => 2,
        ]);

        $deviceId = (string) Str::uuid();
        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $deviceId,
            'device_name' => 'Test device',
            'public_key' => base64_encode(random_bytes(32)),
            'encrypted_private_key' => base64_encode(random_bytes(64)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'user_id' => (int) $user->id,
            'device_id' => $deviceId,
            'public_key' => DB::table('chat_devices')->where('device_uuid', $deviceId)->value('public_key'),
        ];
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'story_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
