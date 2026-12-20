<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Chat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MessengerApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_account_can_login_and_use_a_scoped_messenger_token(): void
    {
        $user = $this->createUser();

        $login = $this->postJson('/api/messenger/v1/auth/login', [
            'name' => $user->name,
            'password' => 'correct-test-password',
            'device_name' => 'DESChat test device',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', $user->name);

        $token = $login->json('access_token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->withToken($token)
            ->postJson('/api/messenger/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'token' => hash('sha256', $token),
        ]);

        // Each HTTP request in production gets a fresh guard instance. Reset the
        // cached test guard to model the next independent native-app request.
        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertUnauthorized();
    }

    public function test_authenticated_messenger_app_can_approve_primary_account_web_qr_login(): void
    {
        $user = $this->createUser();
        $challenge = $this->postJson('/login/qr')
            ->assertOk()
            ->json('challenge_id');

        $token = $user->createToken('DESChat QR approval', ['messenger:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/messenger/v1/auth/qr/{$challenge}")
            ->assertOk()
            ->assertJsonPath('status', 'pending');

        $this->withToken($token)
            ->postJson("/api/messenger/v1/auth/qr/{$challenge}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'approved_user_id' => $user->id,
            'status' => 'approved',
        ]);
    }

    public function test_qr_web_login_preserves_existing_device_encryption_keys(): void
    {
        $user = $this->createUser();
        $deviceUuid = (string) Str::uuid();
        $publicKey = base64_encode(random_bytes(32));
        $encryptedPrivateKey = base64_encode(random_bytes(64));

        $deviceId = DB::table('chat_devices')->insertGetId([
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'device_name' => 'Trusted DESChat device',
            'public_key' => $publicKey,
            'encrypted_private_key' => $encryptedPrivateKey,
            'nonce' => base64_encode(random_bytes(24)),
            'last_seen_at' => now(),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $created = $this->postJson('/login/qr')->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $token = $user->createToken('DESChat QR preservation', ['messenger:access'])->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/messenger/v1/auth/qr/{$challenge}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        Auth::forgetGuards();

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson("/login/qr/{$challenge}/complete")
            ->assertOk()
            ->assertJsonPath('status', 'authenticated');

        $this->assertDatabaseHas('chat_devices', [
            'id' => $deviceId,
            'user_id' => $user->id,
            'device_uuid' => $deviceUuid,
            'public_key' => $publicKey,
            'encrypted_private_key' => $encryptedPrivateKey,
            'revoked_at' => null,
        ]);
    }

    public function test_messenger_conversation_api_returns_only_member_chats(): void
    {
        $user = $this->createUser();
        $otherUser = $this->createUser();
        $chat = Chat::create([
            'name' => 'DESChat API test room',
            'type' => 'group',
            'initiator_id' => $user->id,
        ]);
        $chat->users()->attach($user->id, ['role' => 'owner', 'joined_at' => now()]);
        $chat->users()->attach($otherUser->id, ['role' => 'member', 'joined_at' => now()]);

        $token = $user->createToken('DESChat conversations', ['messenger:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/messenger/v1/conversations')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.0.id', $chat->id)
            ->assertJsonPath('data.0.name', 'DESChat API test room')
            ->assertJsonMissingPath('data.0.latest_message.content');

        $folder = $this->withToken($token)
            ->postJson('/api/messenger/v1/chat-folders', ['name' => 'Important'])
            ->assertOk()
            ->json('folder');

        $this->withToken($token)
            ->patchJson("/api/messenger/v1/chats/{$chat->id}/favorite", ['is_favorite' => true])
            ->assertOk()
            ->assertJsonPath('is_favorite', true);

        $this->withToken($token)
            ->patchJson("/api/messenger/v1/chats/{$chat->id}/folder", ['folder_id' => $folder['id']])
            ->assertOk()
            ->assertJsonPath('folder_id', $folder['id']);

        $this->withToken($token)
            ->getJson('/api/messenger/v1/chat-folders')
            ->assertOk()
            ->assertJsonPath('0.name', 'Important')
            ->assertJsonPath('0.chats_count', 1);

        $topic = $this->withToken($token)
            ->postJson("/api/messenger/v1/chats/{$chat->id}/topics", ['name' => 'Planning'])
            ->assertCreated()
            ->json('topic');

        $this->withToken($token)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}/messages?topic_id={$topic['id']}")
            ->assertOk();

        $this->withToken($token)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}")
            ->assertOk()
            ->assertJsonPath('conversation.id', $chat->id)
            ->assertJsonPath('conversation.topics.0.name', 'Planning');

        $outsider = $this->createUser();
        $outsiderToken = $outsider->createToken('DESChat outsider', ['messenger:access'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($outsiderToken)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}")
            ->assertForbidden();
    }

    public function test_native_client_can_migrate_a_legacy_account_to_seed_v2(): void
    {
        $user = $this->createUser();
        $accountSecret = random_bytes(SODIUM_CRYPTO_BOX_SECRETKEYBYTES);
        $accountPublic = sodium_crypto_scalarmult_base($accountSecret);
        $token = $user->createToken('DESChat Seed migration', ['messenger:access'])->plainTextToken;

        $challenge = $this->withToken($token)
            ->postJson('/api/messenger/v1/devices/seed-migration-challenge', [
                'public_key' => base64_encode($accountPublic),
            ])
            ->assertOk()
            ->json();

        $keypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            base64_decode($challenge['server_public_key'])
        );
        $proof = sodium_crypto_box_open(
            base64_decode($challenge['encrypted_challenge']),
            base64_decode($challenge['nonce']),
            $keypair
        );
        $this->assertNotFalse($proof);

        $this->withToken($token)
            ->postJson('/api/messenger/v1/devices/seed-migrate', [
                'challenge_id' => $challenge['challenge_id'],
                'public_key' => base64_encode($accountPublic),
                'challenge_response' => base64_encode($proof),
                'current_password' => 'correct-test-password',
            ])
            ->assertOk()
            ->assertJsonPath('seed_version', 2);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'public_key' => base64_encode($accountPublic),
            'seed_version' => 2,
        ]);
    }

    public function test_native_device_can_enroll_and_recover_its_encrypted_backup_with_seed_proof(): void
    {
        $user = $this->createUser();
        $accountSecret = random_bytes(SODIUM_CRYPTO_BOX_SECRETKEYBYTES);
        $accountPublic = sodium_crypto_scalarmult_base($accountSecret);
        $user->profile()->create([
            'public_key' => base64_encode($accountPublic),
            'seed_version' => 2,
        ]);

        $token = $user->createToken('DESChat device enrollment', ['messenger:access'])->plainTextToken;
        $challenge = $this->withToken($token)
            ->postJson('/api/messenger/v1/devices/seed-challenge', [
                'public_key' => base64_encode($accountPublic),
            ])
            ->assertOk()
            ->json();

        $clientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            base64_decode($challenge['server_public_key'])
        );
        $challengePlaintext = sodium_crypto_box_open(
            base64_decode($challenge['encrypted_challenge']),
            base64_decode($challenge['nonce']),
            $clientKeypair
        );
        $this->assertNotFalse($challengePlaintext);

        $deviceKeypair = sodium_crypto_box_keypair();
        $deviceSecret = sodium_crypto_box_secretkey($deviceKeypair);
        $devicePublic = sodium_crypto_box_publickey($deviceKeypair);
        $backupNonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $encryptedPrivateKey = sodium_crypto_secretbox($deviceSecret, $backupNonce, $accountSecret);
        $deviceId = (string) Str::uuid();

        $this->withToken($token)
            ->postJson('/api/messenger/v1/devices/enroll', [
                'challenge_id' => $challenge['challenge_id'],
                'public_key' => base64_encode($accountPublic),
                'challenge_response' => base64_encode($challengePlaintext),
                'device_id' => $deviceId,
                'device_name' => 'DESChat native test',
                'device_public_key' => base64_encode($devicePublic),
                'encrypted_private_key' => base64_encode($encryptedPrivateKey),
                'nonce' => base64_encode($backupNonce),
            ])
            ->assertCreated()
            ->assertJsonPath('device_id', $deviceId);

        $this->assertDatabaseHas('chat_devices', [
            'user_id' => $user->id,
            'device_uuid' => $deviceId,
            'public_key' => base64_encode($devicePublic),
        ]);

        $recoveryChallenge = $this->withToken($token)
            ->postJson('/api/messenger/v1/devices/seed-challenge', [
                'public_key' => base64_encode($accountPublic),
            ])
            ->assertOk()
            ->json();

        $recoveryKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            base64_decode($recoveryChallenge['server_public_key'])
        );
        $recoveryPlaintext = sodium_crypto_box_open(
            base64_decode($recoveryChallenge['encrypted_challenge']),
            base64_decode($recoveryChallenge['nonce']),
            $recoveryKeypair
        );

        $this->withToken($token)
            ->postJson("/api/messenger/v1/devices/{$deviceId}/recovery-backup", [
                'challenge_id' => $recoveryChallenge['challenge_id'],
                'public_key' => base64_encode($accountPublic),
                'challenge_response' => base64_encode($recoveryPlaintext),
            ])
            ->assertOk()
            ->assertJsonPath('device_uuid', $deviceId)
            ->assertJsonPath('encrypted_private_key', base64_encode($encryptedPrivateKey));
    }

    public function test_native_client_can_create_a_personal_chat_with_per_device_envelopes(): void
    {
        $sender = $this->createUser();
        $recipient = $this->createUser();
        $senderPair = sodium_crypto_box_keypair();
        $recipientPair = sodium_crypto_box_keypair();
        $senderDeviceId = (string) Str::uuid();
        $recipientDeviceId = (string) Str::uuid();

        $senderDevice = DB::table('chat_devices')->insertGetId([
            'user_id' => $sender->id,
            'device_uuid' => $senderDeviceId,
            'device_name' => 'Sender test device',
            'public_key' => base64_encode(sodium_crypto_box_publickey($senderPair)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $recipientDevice = DB::table('chat_devices')->insertGetId([
            'user_id' => $recipient->id,
            'device_uuid' => $recipientDeviceId,
            'device_name' => 'Recipient test device',
            'public_key' => base64_encode(sodium_crypto_box_publickey($recipientPair)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $chatKey = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        $senderNonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $senderRecipientPair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            sodium_crypto_box_secretkey($senderPair),
            sodium_crypto_box_publickey($senderPair)
        );
        $senderEncrypted = sodium_crypto_box($chatKey, $senderNonce, $senderRecipientPair);

        $recipientNonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $recipientPairForSender = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            sodium_crypto_box_secretkey($senderPair),
            sodium_crypto_box_publickey($recipientPair)
        );
        $recipientEncrypted = sodium_crypto_box($chatKey, $recipientNonce, $recipientPairForSender);

        $token = $sender->createToken('DESChat create chat', ['messenger:access'])->plainTextToken;
        $response = $this->withToken($token)->postJson('/api/messenger/v1/chats', [
            'chat_type' => 'personal',
            'name' => '',
            'users' => json_encode([$recipient->id]),
            'sender_device_id' => $senderDeviceId,
            'encrypted_device_keys' => [
                [
                    'device_id' => $senderDevice,
                    'encrypted_key' => base64_encode($senderEncrypted),
                    'nonce' => base64_encode($senderNonce),
                ],
                [
                    'device_id' => $recipientDevice,
                    'encrypted_key' => base64_encode($recipientEncrypted),
                    'nonce' => base64_encode($recipientNonce),
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('status', 'success');

        $chatId = $response->json('chat_id');
        $this->assertDatabaseHas('chats', ['id' => $chatId, 'type' => 'personal']);
        $this->assertDatabaseCount('chat_device_keys', 2);
    }

    public function test_messenger_recovery_inventory_is_read_only_and_contains_no_key_material(): void
    {
        $user = $this->createUser();
        $token = $user->createToken('DESChat recovery inventory', ['messenger:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/messenger/v1/devices/recovery-status')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('current_device_registered', false)
            ->assertJsonPath('active_device_count', 0)
            ->assertJsonPath('recoverable_chat_count', 0)
            ->assertJsonMissingPath('private_key')
            ->assertJsonMissingPath('encrypted_private_key');
    }

    public function test_messenger_notifications_endpoint_returns_json_for_native_clients(): void
    {
        $user = $this->createUser();
        $token = $user->createToken('DESChat notifications', ['messenger:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/messenger/v1/notifications')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('unread_count', 0)
            ->assertJsonCount(0, 'notifications');
    }

    public function test_messenger_login_rejects_invalid_password_without_issuing_token(): void
    {
        $user = $this->createUser();

        $this->postJson('/api/messenger/v1/auth/login', [
            'name' => $user->name,
            'password' => 'incorrect-test-password',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Неверный логин или пароль.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_messenger_api_rejects_tokens_without_messenger_ability(): void
    {
        $user = $this->createUser();
        $token = $user->createToken('wrong-scope', ['customer:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertForbidden();
    }

    public function test_user_can_sign_in_with_seed_v2_proof_without_sending_the_mnemonic(): void
    {
        $user = $this->createUser();
        $accountSecret = random_bytes(SODIUM_CRYPTO_BOX_SECRETKEYBYTES);
        $accountPublic = sodium_crypto_scalarmult_base($accountSecret);
        $publicKey = base64_encode($accountPublic);
        $user->profile()->create([
            'public_key' => $publicKey,
            'seed_version' => 2,
        ]);

        $challenge = $this->postJson('/api/messenger/v1/auth/seed/challenge', [
            'public_key' => $publicKey,
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->json();

        $clientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $accountSecret,
            base64_decode($challenge['server_public_key'])
        );
        $proof = sodium_crypto_box_open(
            base64_decode($challenge['encrypted_challenge']),
            base64_decode($challenge['nonce']),
            $clientKeypair
        );
        $this->assertNotFalse($proof);

        $completed = $this->postJson('/api/messenger/v1/auth/seed/verify', [
            'challenge_id' => $challenge['challenge_id'],
            'public_key' => $publicKey,
            'challenge_response' => base64_encode($proof),
            'device_name' => 'DESChat Seed test',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.id', $user->id);

        $token = $completed->json('access_token');
        $this->assertNotEmpty($token);

        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->postJson('/api/messenger/v1/auth/seed/verify', [
            'challenge_id' => $challenge['challenge_id'],
            'public_key' => $publicKey,
            'challenge_response' => base64_encode($proof),
        ])->assertStatus(410);
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'deschat_api_' . Str::uuid();
        $user->password = 'correct-test-password';
        $user->keyword = 'synthetic-deschat-api-test';
        $user->save();

        return $user;
    }
}
