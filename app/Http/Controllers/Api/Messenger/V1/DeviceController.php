<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DeviceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $devices = DB::table('chat_devices')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get([
                'id', 'device_uuid', 'device_name', 'public_key',
                'last_seen_at', 'revoked_at', 'created_at',
            ]);

        return response()->json(['status' => 'success', 'devices' => $devices]);
    }

    /**
     * Issue a one-time proof-of-possession challenge for the account Seed v2 key.
     * The account secret never leaves the client.
     */
    public function challenge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
        ]);

        $storedPublicKey = $request->user()->profile?->public_key;
        abort_unless(
            $storedPublicKey && hash_equals((string) $storedPublicKey, $validated['public_key']),
            409,
            'Публичный ключ не совпадает с Seed v2 этого аккаунта.'
        );

        $publicKey = base64_decode($validated['public_key'], true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        $challengeId = (string) Str::uuid();
        $challenge = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $serverSecretKey = sodium_crypto_box_secretkey($serverKeypair);
        $senderRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $serverSecretKey,
            $publicKey
        );
        $encryptedChallenge = sodium_crypto_box($challenge, $nonce, $senderRecipientKeypair);

        Cache::put(
            $this->challengeCacheKey((int) $request->user()->id, $challengeId),
            [
                'challenge' => base64_encode($challenge),
                'public_key' => $validated['public_key'],
            ],
            now()->addMinutes(5)
        );

        return response()->json([
            'status' => 'success',
            'challenge_id' => $challengeId,
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
            'expires_in' => 300,
        ]);
    }

    /**
     * First-time Seed v2 migration for accounts that do not yet have a v2 public key.
     * The submitted public key is accepted only after password re-authentication and
     * proof that the client owns the corresponding private key.
     */
    public function migrationChallenge(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;
        abort_if(
            $profile?->public_key && (int) ($profile->seed_version ?? 1) === 2,
            409,
            'Seed v2 уже настроен для этого аккаунта.'
        );

        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);
        $publicKey = base64_decode($validated['public_key'], true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        return $this->issueChallenge((int) $request->user()->id, $validated['public_key']);
    }

    public function migrateSeed(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;
        abort_if(
            $profile?->public_key && (int) ($profile->seed_version ?? 1) === 2,
            409,
            'Seed v2 уже настроен для этого аккаунта.'
        );

        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'current_password' => ['required', 'string', 'max:255'],
        ]);

        abort_unless(
            $this->consumeChallenge((int) $request->user()->id, $validated['challenge_id'], $validated['public_key'], $validated['challenge_response']),
            403,
            'Подтверждение Seed v2 недействительно или истекло.'
        );
        abort_unless(
            Hash::check($validated['current_password'], $request->user()->password),
            422,
            'Неверный пароль аккаунта.'
        );

        $request->user()->profile()->updateOrCreate([], [
            'public_key' => $validated['public_key'],
            'seed_version' => 2,
        ]);

        return response()->json(['status' => 'success', 'seed_version' => 2]);
    }

    private function issueChallenge(int $userId, string $publicKey): JsonResponse
    {
        $decodedPublicKey = base64_decode($publicKey, true);
        abort_unless($decodedPublicKey !== false && strlen($decodedPublicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        $challengeId = (string) Str::uuid();
        $challenge = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $serverSecretKey = sodium_crypto_box_secretkey($serverKeypair);
        $recipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey($serverSecretKey, $decodedPublicKey);
        $encryptedChallenge = sodium_crypto_box($challenge, $nonce, $recipientKeypair);

        Cache::put($this->challengeCacheKey($userId, $challengeId), [
            'challenge' => base64_encode($challenge),
            'public_key' => $publicKey,
        ], now()->addMinutes(5));

        return response()->json([
            'status' => 'success',
            'challenge_id' => $challengeId,
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
            'expires_in' => 300,
        ]);
    }

    /**
     * Register or recover an existing device identity after a fresh Seed v2 proof.
     */
    public function enroll(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'device_id' => ['required', 'uuid'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'device_public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'encrypted_private_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:512'],
            'nonce' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
        ]);

        $userId = (int) $request->user()->id;
        $proof = $this->consumeChallenge($userId, $validated['challenge_id'], $validated['public_key'], $validated['challenge_response']);
        abort_unless($proof, 403, 'Подтверждение Seed v2 недействительно или истекло.');

        $storedPublicKey = $request->user()->profile?->public_key;
        abort_unless(
            $storedPublicKey && hash_equals((string) $storedPublicKey, $validated['public_key']),
            409,
            'Публичный ключ не совпадает с Seed v2 этого аккаунта.'
        );

        $devicePublicKey = base64_decode($validated['device_public_key'], true);
        $encryptedPrivateKey = base64_decode($validated['encrypted_private_key'], true);
        $nonce = base64_decode($validated['nonce'], true);
        abort_unless(
            $devicePublicKey !== false && strlen($devicePublicKey) === 32
            && $encryptedPrivateKey !== false && strlen($encryptedPrivateKey) === 48
            && $nonce !== false && strlen($nonce) === 24,
            422,
            'Некорректный формат ключей устройства.'
        );

        $existing = DB::table('chat_devices')
            ->where('user_id', $userId)
            ->where('device_uuid', $validated['device_id'])
            ->first();

        abort_if($existing && $existing->revoked_at, 409, 'Это устройство уже отозвано. Создайте новое устройство.');
        abort_if(
            $existing && !hash_equals((string) $existing->public_key, $validated['device_public_key']),
            409,
            'Идентификатор уже связан с другим ключом устройства.'
        );

        $now = now();
        DB::table('chat_devices')->updateOrInsert(
            ['user_id' => $userId, 'device_uuid' => $validated['device_id']],
            [
                'device_name' => $validated['device_name'] ?? 'DAODES DESChat',
                'public_key' => $validated['device_public_key'],
                'encrypted_private_key' => $validated['encrypted_private_key'],
                'nonce' => $validated['nonce'],
                'last_seen_at' => $now,
                'updated_at' => $now,
                'created_at' => $existing?->created_at ?? $now,
            ]
        );

        return response()->json([
            'status' => 'success',
            'device_id' => $validated['device_id'],
            'device_public_key' => $validated['device_public_key'],
            'recovered_existing_identity' => (bool) $existing,
        ], $existing ? 200 : 201);
    }

    /**
     * Return only the account-seed-encrypted private-key backup after proof.
     * Decryption and public-key matching happen on the client.
     */
    public function recoveryBackup(Request $request, string $deviceUuid): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
        ]);

        $userId = (int) $request->user()->id;
        abort_unless(
            $this->consumeChallenge($userId, $validated['challenge_id'], $validated['public_key'], $validated['challenge_response']),
            403,
            'Подтверждение Seed v2 недействительно или истекло.'
        );

        $storedPublicKey = $request->user()->profile?->public_key;
        abort_unless(
            $storedPublicKey && hash_equals((string) $storedPublicKey, $validated['public_key']),
            409,
            'Публичный ключ не совпадает с Seed v2 этого аккаунта.'
        );

        $device = DB::table('chat_devices')
            ->where('user_id', $userId)
            ->where('device_uuid', $deviceUuid)
            ->whereNull('revoked_at')
            ->first(['device_uuid', 'public_key', 'encrypted_private_key', 'nonce']);

        abort_unless($device, 404, 'Активное устройство для восстановления не найдено.');
        abort_unless(
            $device->encrypted_private_key && $device->nonce && $device->public_key,
            404,
            'Для устройства нет резервной копии ключа.'
        );

        return response()->json([
            'status' => 'success',
            'device_uuid' => $device->device_uuid,
            'device_public_key' => $device->public_key,
            'encrypted_private_key' => $device->encrypted_private_key,
            'nonce' => $device->nonce,
        ]);
    }

    public function revoke(Request $request, int $device): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $userId = (int) $request->user()->id;
        abort_unless(
            $this->consumeChallenge($userId, $validated['challenge_id'], $validated['public_key'], $validated['challenge_response']),
            403,
            'Подтверждение Seed v2 недействительно или истекло.'
        );
        $storedPublicKey = $request->user()->profile?->public_key;
        abort_unless(
            $storedPublicKey && hash_equals((string) $storedPublicKey, $validated['public_key']),
            409,
            'Публичный ключ не совпадает с Seed v2 этого аккаунта.'
        );

        $candidate = DB::table('chat_devices')
            ->where('id', $device)
            ->where('user_id', $userId)
            ->first();
        abort_unless($candidate, 404, 'Устройство не найдено.');
        abort_if($candidate->revoked_at, 409, 'Устройство уже отозвано.');

        $chatIds = DB::table('chat_user')
            ->where('user_id', $userId)
            ->orderBy('chat_id')
            ->pluck('chat_id')
            ->map(fn ($id) => (int) $id)
            ->values();

        $deleted = DB::transaction(function () use ($device, $userId, $chatIds) {
            if ($chatIds->isNotEmpty()) {
                DB::table('chats')->whereIn('id', $chatIds)->orderBy('id')->lockForUpdate()->get(['id']);
            }

            $record = DB::table('chat_devices')
                ->where('id', $device)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();
            abort_unless($record, 404, 'Устройство не найдено.');
            abort_if($record->revoked_at, 409, 'Устройство уже отозвано.');

            $now = now();
            foreach ($chatIds as $chatId) {
                $epoch = DB::table('chat_key_epochs')->where('chat_id', $chatId)->lockForUpdate()->first();
                if (!$epoch) {
                    DB::table('chat_key_epochs')->insert([
                        'chat_id' => $chatId,
                        'current_epoch' => 1,
                        'rotation_required' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('chat_key_epochs')->where('chat_id', $chatId)->update([
                        'rotation_required' => true,
                        'updated_at' => $now,
                    ]);
                }

                app(\App\Services\MessengerSyncEventWriter::class)->record(
                    (int) $chatId,
                    'chat.key_epoch_changed',
                    $userId,
                    (int) $record->id,
                    [
                        'current_epoch' => (int) ($epoch->current_epoch ?? 1),
                        'rotation_required' => true,
                    ]
                );
            }

            DB::table('chat_devices')->where('id', $record->id)->update([
                'revoked_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('messenger_push_devices')
                ->where('user_id', $userId)
                ->where('device_uuid', $record->device_uuid)
                ->update(['is_active' => false, 'updated_at' => $now]);

            return DB::table('chat_device_keys')->where('device_id', $record->id)->delete();
        });

        return response()->json([
            'status' => 'success',
            'deleted_envelopes' => $deleted,
            'affected_chat_count' => $chatIds->count(),
            'message' => 'Устройство отозвано. В затронутых чатах требуется ротация ключей.',
        ]);
    }

    private function consumeChallenge(int $userId, string $challengeId, string $publicKey, string $response): bool
    {
        $key = $this->challengeCacheKey($userId, $challengeId);
        $record = Cache::pull($key);
        if (!is_array($record) || !isset($record['challenge'], $record['public_key'])) return false;
        if (!hash_equals((string) $record['public_key'], $publicKey)) return false;

        $expected = base64_decode((string) $record['challenge'], true);
        $actual = base64_decode($response, true);
        return $expected !== false && $actual !== false && hash_equals($expected, $actual);
    }

    private function challengeCacheKey(int $userId, string $challengeId): string
    {
        return "messenger:api:seed-challenge:{$userId}:{$challengeId}";
    }
}
