<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerDevicePairingTest extends TestCase
{
    use RefreshDatabase;

    private string $accountSecret;
    private string $accountPublic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_authorized_browser_can_pair_a_new_phone_without_transferring_seed_material(): void
    {
        $user = $this->createSeedV2User();
        $authorizedDevice = sodium_crypto_box_keypair();
        $authorizedPublic = base64_encode(sodium_crypto_box_publickey($authorizedDevice));
        $authorizedUuid = (string) Str::uuid();

        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $authorizedUuid,
            'device_name' => 'Authorized Browser',
            'public_key' => $authorizedPublic,
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $created = $this->actingAs($user)->postJson(route('messenger.device-pairings.create'), [
            'device_id' => $authorizedUuid,
            'device_public_key' => $authorizedPublic,
        ])->assertOk()->assertJsonPath('status', 'created');

        $challenge = $created->json('challenge_id');
        $fragment = parse_url($created->json('qr_payload'), PHP_URL_FRAGMENT);
        parse_str($fragment, $qr);
        $capability = $qr['cap'] ?? null;

        $this->assertSame('v1', $qr['device-pair'] ?? null);
        $this->assertSame(43, strlen((string) $capability));
        $this->assertDatabaseHas('messenger_device_pairings', [
            'id' => $challenge,
            'join_capability_hash' => hash('sha256', $capability),
            'status' => 'created',
        ]);

        $newDevice = sodium_crypto_box_keypair();
        $newDeviceUuid = (string) Str::uuid();
        $newDevicePublic = base64_encode(sodium_crypto_box_publickey($newDevice));
        $clientNonce = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');

        $joined = $this->postJson("/api/messenger/v1/device-pairings/{$challenge}/join", [
            'join_capability' => $capability,
            'device_id' => $newDeviceUuid,
            'device_name' => 'New Android Phone',
            'device_public_key' => $newDevicePublic,
            'client_nonce' => $clientNonce,
        ])->assertOk()->assertJsonPath('status', 'joined');

        $this->assertSame($newDeviceUuid, $joined->json('device.device_id'));
        $this->assertSame($user->profile->public_key, $joined->json('account_public_key'));
        $this->assertArrayNotHasKey('seed', $joined->json());
        $this->assertArrayNotHasKey('account_secret', $joined->json());

        $details = $this->actingAs($user)
            ->getJson(route('messenger.device-pairings.details', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'joined');

        $this->actingAs($user)->postJson(
            route('messenger.device-pairings.approve', ['challenge' => $challenge]),
            ['transcript_hash' => $details->json('transcript_hash')]
        )->assertOk()->assertJsonPath('status', 'approved');

        $seedChallenge = $this->withHeader('X-Device-Pairing-Capability', $capability)
            ->postJson("/api/messenger/v1/device-pairings/{$challenge}/seed-challenge")
            ->assertOk();

        $accountSecret = $this->accountSecret;
        $accountPublic = $this->accountPublic;
        // crypto_box_open needs recipient secret + sender ephemeral public key.
        $serverPublicKey = base64_decode($seedChallenge->json('server_public_key'), true);
        $recipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey($accountSecret, $serverPublicKey);
        $proof = sodium_crypto_box_open(
            base64_decode($seedChallenge->json('encrypted_challenge'), true),
            base64_decode($seedChallenge->json('nonce'), true),
            $recipientKeypair
        );
        $this->assertNotFalse($proof);
        $this->assertSame(32, strlen($proof));
        $deviceServerPublicKey = base64_decode($seedChallenge->json('device_server_public_key'), true);
        $deviceRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            sodium_crypto_box_secretkey($newDevice),
            $deviceServerPublicKey
        );
        $deviceProof = sodium_crypto_box_open(
            base64_decode($seedChallenge->json('encrypted_device_challenge'), true),
            base64_decode($seedChallenge->json('device_nonce'), true),
            $deviceRecipientKeypair
        );
        $this->assertNotFalse($deviceProof);
        $this->assertSame(32, strlen($deviceProof));

        $devicePrivateKey = sodium_crypto_box_secretkey($newDevice);
        $backupNonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $encryptedBackup = sodium_crypto_secretbox($devicePrivateKey, $backupNonce, $accountSecret);

        $completed = $this->postJson("/api/messenger/v1/device-pairings/{$challenge}/complete", [
            'join_capability' => $capability,
            'challenge_response' => base64_encode($proof),
            'device_challenge_response' => base64_encode($deviceProof),
            'account_public_key' => base64_encode($accountPublic),
            'device_public_key' => $newDevicePublic,
            'encrypted_private_key' => base64_encode($encryptedBackup),
            'nonce' => base64_encode($backupNonce),
        ])->assertCreated()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('device_id', $newDeviceUuid)
            ->assertJsonPath('user.id', $user->id);

        $this->assertNotEmpty($completed->json('access_token'));
        $this->assertDatabaseHas('chat_devices', [
            'user_id' => $user->id,
            'device_uuid' => $newDeviceUuid,
            'public_key' => $newDevicePublic,
        ]);
        $this->assertDatabaseHas('messenger_device_pairings', [
            'id' => $challenge,
            'status' => 'completed',
            'proof_challenge_hash' => null,
            'device_proof_challenge_hash' => null,
        ]);

        $this->postJson("/api/messenger/v1/device-pairings/{$challenge}/complete", [
            'join_capability' => $capability,
            'challenge_response' => base64_encode($proof),
            'device_challenge_response' => base64_encode($deviceProof),
            'account_public_key' => base64_encode($accountPublic),
            'device_public_key' => $newDevicePublic,
            'encrypted_private_key' => base64_encode($encryptedBackup),
            'nonce' => base64_encode($backupNonce),
        ])->assertStatus(409);
    }

    public function test_seed_challenge_fails_if_authorized_browser_was_revoked_after_approval(): void
    {
        $user = $this->createSeedV2User();
        $authorizedDevice = sodium_crypto_box_keypair();
        $authorizedPublic = base64_encode(sodium_crypto_box_publickey($authorizedDevice));
        $authorizedUuid = (string) Str::uuid();

        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $authorizedUuid,
            'device_name' => 'Authorized Browser',
            'public_key' => $authorizedPublic,
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $created = $this->actingAs($user)->postJson(route('messenger.device-pairings.create'), [
            'device_id' => $authorizedUuid,
            'device_public_key' => $authorizedPublic,
        ])->assertOk();
        $challenge = $created->json('challenge_id');
        parse_str(parse_url($created->json('qr_payload'), PHP_URL_FRAGMENT), $qr);
        $capability = $qr['cap'];

        $newDevice = sodium_crypto_box_keypair();
        $joined = $this->postJson("/api/messenger/v1/device-pairings/{$challenge}/join", [
            'join_capability' => $capability,
            'device_id' => (string) Str::uuid(),
            'device_name' => 'New Phone',
            'device_public_key' => base64_encode(sodium_crypto_box_publickey($newDevice)),
            'client_nonce' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
        ])->assertOk();

        $this->actingAs($user)->postJson(
            route('messenger.device-pairings.approve', ['challenge' => $challenge]),
            ['transcript_hash' => $joined->json('transcript_hash')]
        )->assertOk();

        DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $authorizedUuid)
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        $this->withHeader('X-Device-Pairing-Capability', $capability)
            ->postJson("/api/messenger/v1/device-pairings/{$challenge}/seed-challenge")
            ->assertStatus(403);
    }

    public function test_pairing_rejects_wrong_transcript_and_both_invalid_possession_proofs(): void
    {
        $user = $this->createSeedV2User();
        $authorizedDevice = sodium_crypto_box_keypair();
        $authorizedPublic = base64_encode(sodium_crypto_box_publickey($authorizedDevice));
        $authorizedUuid = (string) Str::uuid();

        DB::table('chat_devices')->insert([
            'user_id' => $user->id,
            'device_uuid' => $authorizedUuid,
            'device_name' => 'Authorized Browser',
            'public_key' => $authorizedPublic,
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $created = $this->actingAs($user)->postJson(route('messenger.device-pairings.create'), [
            'device_id' => $authorizedUuid,
            'device_public_key' => $authorizedPublic,
        ])->assertOk();
        $challenge = $created->json('challenge_id');
        parse_str(parse_url($created->json('qr_payload'), PHP_URL_FRAGMENT), $qr);
        $capability = $qr['cap'];

        $newDevice = sodium_crypto_box_keypair();
        $joined = $this->postJson("/api/messenger/v1/device-pairings/{$challenge}/join", [
            'join_capability' => $capability,
            'device_id' => (string) Str::uuid(),
            'device_name' => 'New Phone',
            'device_public_key' => base64_encode(sodium_crypto_box_publickey($newDevice)),
            'client_nonce' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
        ])->assertOk();

        $this->actingAs($user)->postJson(
            route('messenger.device-pairings.approve', ['challenge' => $challenge]),
            ['transcript_hash' => str_repeat('0', 64)]
        )->assertStatus(409);

        $this->actingAs($user)->postJson(
            route('messenger.device-pairings.approve', ['challenge' => $challenge]),
            ['transcript_hash' => $joined->json('transcript_hash')]
        )->assertOk();

        $seedChallenge = $this->withHeader('X-Device-Pairing-Capability', $capability)
            ->postJson("/api/messenger/v1/device-pairings/{$challenge}/seed-challenge")
            ->assertOk();

        $serverPublicKey = base64_decode($seedChallenge->json('server_public_key'), true);
        $validSeedProof = sodium_crypto_box_open(
            base64_decode($seedChallenge->json('encrypted_challenge'), true),
            base64_decode($seedChallenge->json('nonce'), true),
            sodium_crypto_box_keypair_from_secretkey_and_publickey($this->accountSecret, $serverPublicKey)
        );
        $this->assertNotFalse($validSeedProof);
        $wrongDeviceProof = base64_encode(random_bytes(32));
        $this->postJson("/api/messenger/v1/device-pairings/{$challenge}/complete", [
            'join_capability' => $capability,
            'challenge_response' => base64_encode($validSeedProof),
            'device_challenge_response' => $wrongDeviceProof,
            'account_public_key' => $user->profile->public_key,
            'device_public_key' => base64_encode(sodium_crypto_box_publickey($newDevice)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
        ])->assertStatus(403);

        $this->postJson("/api/messenger/v1/device-pairings/{$challenge}/complete", [
            'join_capability' => $capability,
            'challenge_response' => base64_encode(random_bytes(32)),
            'device_challenge_response' => base64_encode(sodium_crypto_box_open(
                base64_decode($seedChallenge->json('encrypted_device_challenge'), true),
                base64_decode($seedChallenge->json('device_nonce'), true),
                sodium_crypto_box_keypair_from_secretkey_and_publickey(
                    sodium_crypto_box_secretkey($newDevice),
                    base64_decode($seedChallenge->json('device_server_public_key'), true)
                )
            )),
            'account_public_key' => $user->profile->public_key,
            'device_public_key' => base64_encode(sodium_crypto_box_publickey($newDevice)),
            'encrypted_private_key' => base64_encode(random_bytes(48)),
            'nonce' => base64_encode(random_bytes(24)),
        ])->assertStatus(403);

        $this->assertDatabaseHas('messenger_device_pairings', [
            'id' => $challenge,
            'status' => 'approved',
        ]);
    }

    public function test_legacy_qr_secret_envelope_columns_are_removed_from_durable_storage(): void
    {
        $this->assertFalse(Schema::hasColumn('web_qr_login_challenges', 'encrypted_account_secret'));
        $this->assertFalse(Schema::hasColumn('web_qr_login_challenges', 'account_secret_nonce'));
    }

    private function createSeedV2User(): User
    {
        $keypair = sodium_crypto_box_keypair();
        $this->accountSecret = sodium_crypto_box_secretkey($keypair);
        $this->accountPublic = sodium_crypto_box_publickey($keypair);

        $user = new User();
        $user->name = 'pairing_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-pairing-keyword';
        $user->save();
        $user->profile()->updateOrCreate([], [
            'public_key' => base64_encode($this->accountPublic),
            'seed_version' => 2,
        ]);

        return $user->fresh('profile');
    }
}
