<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessengerContactsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    public function test_user_can_send_and_accept_contact_request(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();

        $this->actingAs($alice)
            ->post("/contacts/{$bob->id}/requests")
            ->assertRedirect();

        $request = DB::table('chat_contact_requests')
            ->where('sender_id', $alice->id)
            ->where('recipient_id', $bob->id)
            ->first();

        $this->assertNotNull($request);
        $this->assertSame('pending', $request->status);

        $this->actingAs($bob)
            ->post("/contacts/requests/{$request->id}/accept")
            ->assertRedirect();

        $this->assertDatabaseHas('chat_contact_requests', [
            'id' => $request->id,
            'status' => 'accepted',
        ]);

        $this->actingAs($alice)
            ->get('/contacts')
            ->assertOk()
            ->assertSee($bob->name);
    }

    public function test_contacts_page_stays_on_the_main_application_host(): void
    {
        $alice = $this->createUser();

        $this->withServerVariables([
            'HTTP_HOST' => 'daodes.space',
            'SERVER_NAME' => 'daodes.space',
        ])->actingAs($alice)
            ->get('/contacts')
            ->assertOk()
            ->assertDontSee('deschat.daodes.space');
    }

    public function test_reciprocal_request_automatically_confirms_the_contact(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();

        $this->actingAs($alice)->post("/contacts/{$bob->id}/requests")->assertRedirect();
        $this->actingAs($bob)->post("/contacts/{$alice->id}/requests")->assertRedirect();

        $this->assertDatabaseHas('chat_contact_requests', [
            'sender_id' => $alice->id,
            'recipient_id' => $bob->id,
            'status' => 'accepted',
        ]);

        $this->assertSame(
            1,
            DB::table('chat_contact_requests')
                ->where('status', 'accepted')
                ->where(function ($query) use ($alice, $bob) {
                    $query->where('sender_id', $alice->id)->where('recipient_id', $bob->id);
                })
                ->count()
        );
    }

    public function test_blocking_removes_contact_and_prevents_existing_story_access(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $aliceDevice = $this->createSeedV2Device($alice);
        $bobDevice = $this->createSeedV2Device($bob);

        $requestId = DB::table('chat_contact_requests')->insertGetId([
            'sender_id' => $alice->id,
            'recipient_id' => $bob->id,
            'status' => 'accepted',
            'accepted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $storyId = DB::table('chat_stories')->insertGetId([
            'user_id' => $alice->id,
            'ipfs_cid' => 'bafy-contact-block-test',
            'media_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_nonce' => base64_encode(str_repeat('n', 24)),
            'expires_at' => now()->addHours(24),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('chat_story_keys')->insert([
            'story_id' => $storyId,
            'user_id' => $alice->id,
            'recipient_device_uuid' => $aliceDevice['device_id'],
            'sender_device_uuid' => $aliceDevice['device_id'],
            'encrypted_key' => base64_encode(str_repeat('a', 48)),
            'nonce' => base64_encode(str_repeat('n', 24)),
            'sender_public_key' => $aliceDevice['public_key'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('chat_story_keys')->insert([
            'story_id' => $storyId,
            'user_id' => $bob->id,
            'recipient_device_uuid' => $bobDevice['device_id'],
            'sender_device_uuid' => $aliceDevice['device_id'],
            'encrypted_key' => base64_encode(str_repeat('b', 48)),
            'nonce' => base64_encode(str_repeat('m', 24)),
            'sender_public_key' => $aliceDevice['public_key'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($alice)
            ->post("/contacts/{$bob->id}/block")
            ->assertRedirect();

        $this->assertDatabaseMissing('chat_contact_requests', ['id' => $requestId]);
        $this->assertDatabaseHas('chat_contact_blocks', [
            'user_id' => $alice->id,
            'blocked_user_id' => $bob->id,
        ]);

        $this->actingAs($bob)
            ->withHeader('X-DAODES-DEVICE-ID', $bobDevice['device_id'])
            ->getJson('/stories')
            ->assertOk()
            ->assertJsonCount(0);

        $this->actingAs($bob)
            ->withHeader('X-DAODES-DEVICE-ID', $bobDevice['device_id'])
            ->getJson("/stories/{$storyId}/key")
            ->assertNotFound();
    }

    public function test_api_lists_outgoing_contact_requests_and_allows_only_sender_to_cancel(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $requestId = DB::table('chat_contact_requests')->insertGetId([
            'sender_id' => $alice->id,
            'recipient_id' => $bob->id,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($alice, ['messenger:access']);
        $this->getJson('/api/messenger/v1/contacts')
            ->assertOk()
            ->assertJsonPath('outgoing_requests.0.id', $requestId)
            ->assertJsonPath('outgoing_requests.0.user_id', $bob->id)
            ->assertJsonPath('outgoing_requests.0.name', $bob->name);

        $this->deleteJson("/api/messenger/v1/contacts/requests/{$requestId}")
            ->assertOk();

        $this->assertDatabaseHas('chat_contact_requests', [
            'id' => $requestId,
            'status' => 'cancelled',
        ]);

        Sanctum::actingAs($bob, ['messenger:access']);
        $this->deleteJson("/api/messenger/v1/contacts/requests/{$requestId}")
            ->assertNotFound();
    }

    public function test_story_key_can_be_rewrapped_only_to_another_active_device_of_the_same_user(): void
    {
        $alice = $this->createUser();
        $storyAuthor = $this->createUser();
        $source = $this->createSeedV2Device($alice);
        $target = $this->createSeedV2Device($alice);
        $foreign = $this->createSeedV2Device($storyAuthor);

        $storyId = DB::table('chat_stories')->insertGetId([
            'user_id' => $storyAuthor->id,
            'ipfs_cid' => 'bafy-story-device-transfer-test',
            'media_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_nonce' => base64_encode(random_bytes(24)),
            'expires_at' => now()->addHours(24),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('chat_story_keys')->insert([
            'story_id' => $storyId,
            'user_id' => $alice->id,
            'recipient_device_uuid' => $source['device_id'],
            'sender_device_uuid' => $foreign['device_id'],
            'encrypted_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'sender_public_key' => $foreign['public_key'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($alice, ['messenger:access']);
        $this->withHeader('X-DAODES-DEVICE-ID', $source['device_id'])
            ->postJson("/api/messenger/v1/stories/{$storyId}/keys/share", [
                'recipient_device_uuid' => $target['device_id'],
                'encrypted_key' => base64_encode(random_bytes(48)),
                'nonce' => base64_encode(random_bytes(24)),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('chat_story_keys', [
            'story_id' => $storyId,
            'user_id' => $alice->id,
            'recipient_device_uuid' => $target['device_id'],
            'sender_device_uuid' => $source['device_id'],
            'sender_public_key' => $source['public_key'],
        ]);

        $this->withHeader('X-DAODES-DEVICE-ID', $source['device_id'])
            ->postJson("/api/messenger/v1/stories/{$storyId}/keys/share", [
                'recipient_device_uuid' => $foreign['device_id'],
                'encrypted_key' => base64_encode(random_bytes(48)),
                'nonce' => base64_encode(random_bytes(24)),
            ])
            ->assertNotFound();
    }

    private function createSeedV2Device(User $user): array
    {
        $user->profile()->updateOrCreate([], [
            'public_key' => base64_encode(random_bytes(32)),
            'seed_version' => 2,
        ]);

        $deviceId = (string) Str::uuid();
        $devicePublicKey = base64_encode(random_bytes(32));
        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $deviceId,
            'device_name' => 'Test contact device',
            'public_key' => $devicePublicKey,
            'encrypted_private_key' => base64_encode(random_bytes(64)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['device_id' => $deviceId, 'public_key' => $devicePublicKey];
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'contacts_test_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-test-keyword';
        $user->save();

        return $user;
    }
}
