<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DevicePairingService
{
    private const LIFETIME_SECONDS = 120;
    private const PROOF_LIFETIME_SECONDS = 120;
    private const POST_JOIN_LIFETIME_SECONDS = 300;
    private const ORIGIN = 'https://daodes.space';

    /**
     * Create a QR pairing request from an already authenticated browser/device.
     */
    public function create(User $user, array $validated): array
    {

        $profile = $user->profile;
        abort_unless(
            $profile?->public_key && (int) ($profile->seed_version ?? 1) === 2,
            409,
            'Для добавления устройства требуется настроенный Seed v2.'
        );

        $device = DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $validated['device_id'])
            ->whereNull('revoked_at')
            ->first(['device_uuid', 'device_name', 'public_key']);

        abort_unless(
            $device && hash_equals((string) $device->public_key, $validated['device_public_key']),
            403,
            'Текущий браузер не зарегистрирован как активное устройство.'
        );

        $decoded = base64_decode($validated['device_public_key'], true);
        abort_unless($decoded !== false && strlen($decoded) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        DB::table('messenger_device_pairings')->where('expires_at', '<', now()->subDay())->delete();

        $challengeId = (string) Str::uuid();
        $capability = $this->base64Url(random_bytes(32));
        $joinNonce = $this->base64Url(random_bytes(32));
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);

        DB::table('messenger_device_pairings')->insert([
            'id' => $challengeId,
            'user_id' => $user->id,
            'authorized_device_uuid' => $device->device_uuid,
            'authorized_device_name' => mb_substr(preg_replace('/[\\r\\n\\x00-\\x1F]+/u', ' ', (string) $device->device_name) ?: 'Authorized device', 0, 120),
            'authorized_device_public_key' => $device->public_key,
            'join_capability_hash' => hash('sha256', $capability),
            'account_public_key' => $profile->public_key,
            'join_nonce' => $joinNonce,
            'status' => 'created',
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fragment = http_build_query([
            'device-pair' => 'v1',
            'challenge' => $challengeId,
            'cap' => $capability,
            'expires' => $expiresAt->timestamp,
        ], '', '&', PHP_QUERY_RFC3986);

        return [
            'status' => 'created',
            'challenge_id' => $challengeId,
            'qr_payload' => self::ORIGIN . '/deschat/download#' . $fragment,
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in' => self::LIFETIME_SECONDS,
        ];
    }

    /**
     * Join from an unauthenticated new phone. Only public device material is stored.
     */
    public function join(string $challenge, array $validated): array
    {

        $devicePublicKey = base64_decode($validated['device_public_key'], true);
        abort_unless($devicePublicKey !== false && strlen($devicePublicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        $record = DB::transaction(function () use ($challenge, $validated) {
            $pairing = DB::table('messenger_device_pairings')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $pairing && hash_equals((string) $pairing->join_capability_hash, hash('sha256', $validated['join_capability'])),
                404
            );

            if (now()->greaterThanOrEqualTo($pairing->expires_at)) {
                DB::table('messenger_device_pairings')->where('id', $challenge)->update([
                    'status' => 'expired',
                    'updated_at' => now(),
                ]);
                abort(410, 'Срок действия QR-кода истёк. Создайте новый код на авторизованном устройстве.');
            }

            if ($pairing->status === 'joined') {
                abort_unless(
                    $pairing->new_device_uuid === $validated['device_id']
                    && hash_equals((string) $pairing->new_device_public_key, $validated['device_public_key'])
                    && hash_equals((string) $pairing->new_device_client_nonce, $validated['client_nonce']),
                    409,
                    'Этот QR-код уже связан с другим устройством.'
                );

                return $pairing;
            }

            abort_unless($pairing->status === 'created', 409, 'QR-запрос уже использован или отменён.');

            DB::table('messenger_device_pairings')->where('id', $challenge)->update([
                'new_device_uuid' => $validated['device_id'],
                'new_device_name' => $validated['device_name'],
                'new_device_public_key' => $validated['device_public_key'],
                'new_device_client_nonce' => $validated['client_nonce'],
                'status' => 'joined',
                'expires_at' => now()->addSeconds(self::POST_JOIN_LIFETIME_SECONDS),
                'joined_at' => now(),
                'updated_at' => now(),
            ]);

            return (object) array_merge((array) $pairing, [
                'new_device_uuid' => $validated['device_id'],
                'new_device_name' => $validated['device_name'],
                'new_device_public_key' => $validated['device_public_key'],
                'new_device_client_nonce' => $validated['client_nonce'],
                'status' => 'joined',
                'expires_at' => now()->addSeconds(self::POST_JOIN_LIFETIME_SECONDS),
            ]);
        });

        return $this->publicPairingState($record);
    }

    /**
     * Polling endpoint for the new phone. The join capability is not an API token.
     */
    public function status(string $challenge, string $capability): array
    {
        $record = DB::table('messenger_device_pairings')->where('id', $challenge)->first();

        abort_unless(
            $record && strlen($capability) === 43
            && hash_equals((string) $record->join_capability_hash, hash('sha256', $capability)),
            404
        );

        if (!in_array($record->status, ['completed', 'expired', 'cancelled'], true)
            && now()->greaterThanOrEqualTo($record->expires_at)) {
            DB::table('messenger_device_pairings')->where('id', $challenge)->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);
            $record->status = 'expired';
        }

        return $this->publicPairingState($record);
    }

    /**
     * Authenticated browser polls the joined device and receives the transcript.
     */
    public function details(User $user, string $challenge): array
    {
        $record = DB::table('messenger_device_pairings')
            ->where('id', $challenge)
            ->where('user_id', $user->id)
            ->first();

        abort_unless($record, 404);

        if (!in_array($record->status, ['completed', 'expired', 'cancelled'], true)
            && now()->greaterThanOrEqualTo($record->expires_at)) {
            DB::table('messenger_device_pairings')->where('id', $challenge)->update([
                'status' => 'expired',
                'updated_at' => now(),
            ]);
            $record->status = 'expired';
        }

        return $this->publicPairingState($record);
    }

    /**
     * Explicit approval from the authorized browser after the user compares SAS words.
     */
    public function approve(User $user, string $challenge, string $transcriptHash): array
    {

        $approved = DB::transaction(function () use ($user, $challenge, $transcriptHash) {
            $record = DB::table('messenger_device_pairings')
                ->where('id', $challenge)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            abort_unless($record && $record->status === 'joined', 409, 'Новое устройство ещё не подключилось или запрос уже закрыт.');
            abort_unless(now()->lessThan($record->expires_at), 410, 'Срок действия QR-кода истёк.');
            abort_unless($this->authorizedDeviceIsActive($record), 403, 'Авторизованное устройство было отозвано. Создайте новый запрос с активного устройства.');
            $profile = $user->profile;
            abort_unless(
                $profile?->public_key && hash_equals((string) $record->account_public_key, (string) $profile->public_key),
                409,
                'Ключ аккаунта изменился. Создайте новый запрос подключения.'
            );

            $expected = $this->transcriptHash($record);
            abort_unless(hash_equals($expected, $transcriptHash), 409, 'Данные нового устройства изменились. Сверьте код ещё раз.');

            DB::table('messenger_device_pairings')->where('id', $challenge)->update([
                'status' => 'approved',
                'expires_at' => now()->addSeconds(self::POST_JOIN_LIFETIME_SECONDS),
                'approved_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        });

        return ['status' => $approved ? 'approved' : 'rejected'];
    }

    /**
     * Pairing-scoped Seed proof challenge; it is encrypted to the account public key.
     * Only the challenge hash is persisted.
     */
    public function seedChallenge(string $challenge, string $capability): array
    {
        $record = $this->authorizedPairing($challenge, $capability);
        abort_unless($record->status === 'approved', 409, 'Сначала подтвердите новое устройство на авторизованном компьютере.');

        $publicKey = base64_decode((string) $record->account_public_key, true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 409);

        // Validate both recipients before creating any ephemeral server secrets.
        $devicePublicKey = base64_decode((string) $record->new_device_public_key, true);
        abort_unless($devicePublicKey !== false && strlen($devicePublicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 409);

        $proof = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $serverSecretKey = sodium_crypto_box_secretkey($serverKeypair);
        $senderRecipientKeypair = null;
        try {
            $senderRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey($serverSecretKey, $publicKey);
            $encrypted = sodium_crypto_box($proof, $nonce, $senderRecipientKeypair);
        } finally {
            if (is_string($senderRecipientKeypair)) {
                sodium_memzero($senderRecipientKeypair);
            }
            sodium_memzero($serverSecretKey);
            sodium_memzero($serverKeypair);
        }

        // Independently prove possession of the newly generated device key.
        $deviceProof = random_bytes(32);
        $deviceNonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $deviceServerKeypair = sodium_crypto_box_keypair();
        $deviceServerPublicKey = sodium_crypto_box_publickey($deviceServerKeypair);
        $deviceServerSecretKey = sodium_crypto_box_secretkey($deviceServerKeypair);
        $deviceSenderRecipientKeypair = null;
        try {
            $deviceSenderRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey($deviceServerSecretKey, $devicePublicKey);
            $encryptedDeviceProof = sodium_crypto_box($deviceProof, $deviceNonce, $deviceSenderRecipientKeypair);
        } finally {
            if (is_string($deviceSenderRecipientKeypair)) {
                sodium_memzero($deviceSenderRecipientKeypair);
            }
            sodium_memzero($deviceServerSecretKey);
            sodium_memzero($deviceServerKeypair);
        }
        $expiresAt = now()->addSeconds(self::PROOF_LIFETIME_SECONDS);

        DB::table('messenger_device_pairings')->where('id', $challenge)->update([
            'proof_challenge_hash' => hash('sha256', $proof),
            'proof_expires_at' => $expiresAt,
            'device_proof_challenge_hash' => hash('sha256', $deviceProof),
            'device_proof_expires_at' => $expiresAt,
            'proof_consumed_at' => null,
            'updated_at' => now(),
        ]);

        sodium_memzero($proof);
        sodium_memzero($deviceProof);

        return [
            'status' => 'success',
            'challenge_id' => $challenge,
            'encrypted_challenge' => base64_encode($encrypted),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
            'encrypted_device_challenge' => base64_encode($encryptedDeviceProof),
            'device_nonce' => base64_encode($deviceNonce),
            'device_server_public_key' => base64_encode($deviceServerPublicKey),
            'expires_in' => self::PROOF_LIFETIME_SECONDS,
        ];
    }

    /**
     * Verify local Seed v2 possession, enroll the new device and issue its token
     * atomically. No mnemonic, passphrase or account secret is received.
     */
    public function complete(string $challenge, array $validated): array
    {

        $responseBytes = base64_decode($validated['challenge_response'], true);
        $deviceResponseBytes = base64_decode($validated['device_challenge_response'], true);
        $devicePublicKey = base64_decode($validated['device_public_key'], true);
        $encryptedPrivateKey = base64_decode($validated['encrypted_private_key'], true);
        $nonce = base64_decode($validated['nonce'], true);
        abort_unless(
            $responseBytes !== false && strlen($responseBytes) === 32
            && $deviceResponseBytes !== false && strlen($deviceResponseBytes) === 32
            && $devicePublicKey !== false && strlen($devicePublicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES
            && $encryptedPrivateKey !== false && strlen($encryptedPrivateKey) === 48
            && $nonce !== false && strlen($nonce) === SODIUM_CRYPTO_BOX_NONCEBYTES,
            422,
            'Некорректный формат подтверждения или ключей устройства.'
        );

        $result = DB::transaction(function () use ($challenge, $validated, $responseBytes, $deviceResponseBytes, $devicePublicKey) {
            $pairing = DB::table('messenger_device_pairings')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $pairing && hash_equals((string) $pairing->join_capability_hash, hash('sha256', $validated['join_capability'])),
                404
            );
            abort_unless($pairing->status === 'approved', 409, 'Подключение не подтверждено авторизованным устройством.');
            abort_unless(now()->lessThan($pairing->expires_at), 410, 'Срок действия QR-подключения истёк.');
            abort_unless(
                $pairing->proof_challenge_hash
                && $pairing->proof_expires_at
                && now()->lessThan($pairing->proof_expires_at)
                && !$pairing->proof_consumed_at
                && $pairing->device_proof_challenge_hash
                && $pairing->device_proof_expires_at
                && now()->lessThan($pairing->device_proof_expires_at),
                410,
                'Seed-подтверждение истекло. Запросите новое.'
            );
            abort_unless(
                hash_equals((string) $pairing->proof_challenge_hash, hash('sha256', $responseBytes))
                && hash_equals((string) $pairing->device_proof_challenge_hash, hash('sha256', $deviceResponseBytes)),
                403,
                'Seed v2 не подтвердил владение аккаунтом.'
            );
            abort_unless(
                hash_equals((string) $pairing->account_public_key, $validated['account_public_key'])
                && hash_equals((string) $pairing->new_device_public_key, $validated['device_public_key']),
                409,
                'Публичный ключ аккаунта или устройства не совпадает с QR-подключением.'
            );

            $user = User::query()->with('profile')->findOrFail($pairing->user_id);
            abort_unless($this->authorizedDeviceIsActive($pairing), 403, 'Авторизованное устройство было отозвано до завершения подключения.');
            abort_unless(
                $user->profile?->public_key
                && (int) ($user->profile->seed_version ?? 1) === 2
                && hash_equals((string) $user->profile->public_key, $validated['account_public_key']),
                409,
                'Seed v2 аккаунта изменился. Создайте новый запрос подключения.'
            );

            $existing = DB::table('chat_devices')
                ->where('user_id', $user->id)
                ->where('device_uuid', $pairing->new_device_uuid)
                ->lockForUpdate()
                ->first();
            abort_unless(!$existing, 409, 'Идентификатор нового устройства уже используется.');

            $now = now();
            DB::table('chat_devices')->insert([
                'user_id' => $user->id,
                'device_uuid' => $pairing->new_device_uuid,
                'device_name' => $pairing->new_device_name,
                'public_key' => $validated['device_public_key'],
                'encrypted_private_key' => $validated['encrypted_private_key'],
                'nonce' => $validated['nonce'],
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $token = $user->createToken('DAODES DESChat · Device Pairing', ['messenger:access']);

            DB::table('messenger_device_pairings')->where('id', $challenge)->update([
                'status' => 'completed',
                'proof_consumed_at' => $now,
                'completed_at' => $now,
                'proof_challenge_hash' => null,
                'device_proof_challenge_hash' => null,
                'updated_at' => $now,
            ]);

            return [
                'user' => $user,
                'access_token' => $token->plainTextToken,
                'device_uuid' => $pairing->new_device_uuid,
                'device_public_key' => $validated['device_public_key'],
            ];
        });

        return [
            'status' => 'authenticated',
            'token_type' => 'Bearer',
            'access_token' => $result['access_token'],
            'device_id' => $result['device_uuid'],
            'device_public_key' => $result['device_public_key'],
            'user' => [
                'id' => (int) $result['user']->id,
                'name' => $result['user']->name,
                'public_key' => $result['user']->profile?->public_key,
                'seed_version' => (int) ($result['user']->profile?->seed_version ?? 1),
            ],
        ];
    }


    private function authorizedDeviceIsActive(object $pairing): bool
    {
        return DB::table('chat_devices')
            ->where('user_id', $pairing->user_id)
            ->where('device_uuid', $pairing->authorized_device_uuid)
            ->where('public_key', $pairing->authorized_device_public_key)
            ->whereNull('revoked_at')
            ->exists();
    }

    private function authorizedPairing(string $challenge, string $capability): object
    {
        $record = DB::table('messenger_device_pairings')->where('id', $challenge)->first();

        abort_unless(
            $record && strlen($capability) === 43
            && hash_equals((string) $record->join_capability_hash, hash('sha256', $capability)),
            404
        );
        abort_unless(
            $record->status === 'approved' && now()->lessThan($record->expires_at),
            409,
            'Подключение не подтверждено или срок действия QR-кода истёк.'
        );
        abort_unless(
            $this->authorizedDeviceIsActive($record),
            403,
            'Авторизованное устройство было отозвано. Создайте новый запрос с активного устройства.'
        );

        return $record;
    }

    private function publicPairingState(object $record): array
    {
        $state = [
            'status' => $record->status,
            'authorized_device' => [
                'device_id' => $record->authorized_device_uuid,
                'device_name' => $record->authorized_device_name ?: 'Authorized device',
                'device_public_key' => $record->authorized_device_public_key,
            ],
            'challenge_id' => $record->id,
            'expires_at' => $record->expires_at,
        ];

        if ($record->new_device_uuid && $record->new_device_public_key) {
            $state['device'] = [
                'device_id' => $record->new_device_uuid,
                'device_name' => $record->new_device_name,
                'device_public_key' => $record->new_device_public_key,
                'client_nonce' => $record->new_device_client_nonce,
            ];
            $state['account_public_key'] = $record->account_public_key;
            $state['account_user_id'] = (int) $record->user_id;
            $state['join_nonce'] = $record->join_nonce;
            $state['origin'] = self::ORIGIN;
            $state['transcript_hash'] = $this->transcriptHash($record);
        }

        return $state;
    }

    private function transcriptHash(object $record): string
    {
        $transcript = implode("\n", [
            'DAODES-DESCHAT-PAIRING-V1',
            self::ORIGIN,
            (string) $record->id,
            (string) $record->authorized_device_uuid,
            (string) $record->authorized_device_name,
            (string) $record->authorized_device_public_key,
            (string) $record->join_nonce,
            (string) $record->new_device_uuid,
            (string) $record->new_device_name,
            (string) $record->new_device_public_key,
            (string) $record->new_device_client_nonce,
        ]);

        return hash('sha256', $transcript);
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
