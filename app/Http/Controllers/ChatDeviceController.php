<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatDeviceController extends Controller
{
    /**
     * List this account's enrolled devices without exposing encrypted key backups.
     */
    public function index()
    {
        $devices = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get([
                'id',
                'device_uuid',
                'device_name',
                'public_key',
                'last_seen_at',
                'revoked_at',
                'created_at',
            ]);

        return response()->json([
            'status' => 'success',
            'devices' => $devices,
        ]);
    }

    /**
     * Browser page for managing enrolled Messenger devices.
     */
    public function pendingRotations()
    {
        $chats = DB::table('chat_key_epochs as epochs')
            ->join('chats', 'chats.id', '=', 'epochs.chat_id')
            ->join('chat_user', 'chat_user.chat_id', '=', 'chats.id')
            ->where('chat_user.user_id', auth()->id())
            ->where('epochs.rotation_required', true)
            ->orderBy('chats.name')
            ->get([
                'chats.id',
                'chats.name',
                'epochs.current_epoch',
            ])
            ->unique('id')
            ->values();

        return response()->json([
            'status' => 'success',
            'chats' => $chats,
        ]);
    }

    public function manage()
    {
        $devices = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get([
                'id',
                'device_uuid',
                'device_name',
                'last_seen_at',
                'revoked_at',
                'created_at',
            ]);

        return view('chats.devices', compact('devices'));
    }

    /**
     * Create a one-time challenge encrypted to the current registered device.
     * Only that device's private key can open it.
     */
    public function currentChallenge(Request $request)
    {
        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $device = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->where('device_uuid', $deviceUuid)
            ->whereNull('revoked_at')
            ->first();

        abort_unless($device, 403, 'Текущее устройство не зарегистрировано.');

        $publicKey = base64_decode($device->public_key, true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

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

        $request->session()->forget([
            'messenger_device_verified_at',
            'messenger_device_verified_device_id',
        ]);
        $request->session()->put('messenger_device_challenge', base64_encode($challenge));
        $request->session()->put('messenger_device_challenge_device_id', (int) $device->id);
        $request->session()->put('messenger_device_challenge_expires_at', now()->addMinutes(5)->timestamp);

        return response()->json([
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
        ]);
    }

    /**
     * Accept the plaintext challenge only from the same active device that
     * received the encrypted challenge, then authorize revocation for 5 minutes.
     */
    public function verifyCurrentDevice(Request $request)
    {
        $validated = $request->validate([
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $expectedChallenge = $request->session()->get('messenger_device_challenge');
        $challengeDeviceId = (int) $request->session()->get('messenger_device_challenge_device_id', 0);
        $challengeExpiresAt = (int) $request->session()->get('messenger_device_challenge_expires_at', 0);
        $request->session()->forget([
            'messenger_device_challenge',
            'messenger_device_challenge_device_id',
            'messenger_device_challenge_expires_at',
        ]);

        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $device = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->where('device_uuid', $deviceUuid)
            ->whereNull('revoked_at')
            ->first();

        if (
            !$expectedChallenge
            || !$device
            || $challengeDeviceId !== (int) $device->id
            || $challengeExpiresAt < now()->timestamp
            || !hash_equals($expectedChallenge, $validated['challenge_response'])
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Не удалось подтвердить владение текущим устройством.',
            ], 403);
        }

        $request->session()->put('messenger_device_verified_at', now()->timestamp);
        $request->session()->put('messenger_device_verified_device_id', (int) $device->id);

        return response()->json(['status' => 'success']);
    }

    /**
     * Revoke one device after a fresh proof of current-device private-key possession.
     * Keep the device row for audit; remove only its server-side chat-key envelopes.
     */
    public function revoke(Request $request, int $device)
    {
        $verifiedAt = (int) $request->session()->get('messenger_device_verified_at', 0);
        $verifiedDeviceId = (int) $request->session()->get('messenger_device_verified_device_id', 0);
        $currentDeviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $currentDevice = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->where('device_uuid', $currentDeviceUuid)
            ->whereNull('revoked_at')
            ->first();

        abort_if(
            $verifiedAt < now()->subMinutes(5)->timestamp
            || $verifiedAt > now()->timestamp
            || !$currentDevice
            || $verifiedDeviceId !== (int) $currentDevice->id,
            403,
            'Повторно подтвердите владение текущим устройством.'
        );

        $candidate = DB::table('chat_devices')
            ->where('id', $device)
            ->where('user_id', auth()->id())
            ->first();

        abort_unless($candidate, 404, 'Устройство не найдено.');
        abort_if($candidate->revoked_at, 409, 'Устройство уже отозвано.');

        // Lock chat rows before the device row. Key rotation uses the same order,
        // preventing a revoke/rotation deadlock while both operations are active.
        $affectedChatIds = DB::table('chat_user')
            ->where('user_id', $candidate->user_id)
            ->orderBy('chat_id')
            ->pluck('chat_id')
            ->map(fn ($id) => (int) $id)
            ->values();

        $result = DB::transaction(function () use ($device, $affectedChatIds) {
            if ($affectedChatIds->isNotEmpty()) {
                DB::table('chats')
                    ->whereIn('id', $affectedChatIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);
            }

            $record = DB::table('chat_devices')
                ->where('id', $device)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->first();

            abort_unless($record, 404, 'Устройство не найдено.');
            abort_if($record->revoked_at, 409, 'Устройство уже отозвано.');

            $now = now();
            foreach ($affectedChatIds as $chatId) {
                $epoch = DB::table('chat_key_epochs')
                    ->where('chat_id', $chatId)
                    ->lockForUpdate()
                    ->first();

                if (!$epoch) {
                    DB::table('chat_key_epochs')->insert([
                        'chat_id' => $chatId,
                        'current_epoch' => 1,
                        'rotation_required' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('chat_key_epochs')
                        ->where('chat_id', $chatId)
                        ->update([
                            'rotation_required' => true,
                            'updated_at' => $now,
                        ]);
                }
            }

            DB::table('chat_devices')
                ->where('id', $record->id)
                ->update([
                    'revoked_at' => $now,
                    'updated_at' => $now,
                ]);

            $deletedEnvelopes = DB::table('chat_device_keys')
                ->where('device_id', $record->id)
                ->delete();

            return [
                'device_name' => $record->device_name ?: 'DAODES Web',
                'deleted_envelopes' => $deletedEnvelopes,
                'affected_chat_ids' => $affectedChatIds->all(),
            ];
        });

        $request->session()->forget(['messenger_device_verified_at', 'messenger_device_verified_device_id']);

        return response()->json([
            'status' => 'success',
            'message' => 'Устройство отозвано. В затронутых чатах требуется обновить ключи перед следующей отправкой.',
            'deleted_envelopes' => $result['deleted_envelopes'],
            'affected_chat_ids' => $result['affected_chat_ids'],
        ]);
    }

    /**
     * Store a device public key and its private-key backup encrypted client-side
     * with the account seed-derived key. The server never receives plaintext keys.
     */
    public function store(Request $request)
    {
        $verifiedAt = (int) $request->session()->get('messenger_device_seed_verified_at', 0);
        abort_if($verifiedAt < now()->subMinutes(10)->timestamp, 403, 'Подтвердите сид-фразу перед регистрацией устройства.');

        $validated = $request->validate([
            'device_id' => ['required', 'uuid'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
            'encrypted_private_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:512'],
            'nonce' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
        ]);

        $publicKey = base64_decode($validated['public_key'], true);
        $encryptedPrivateKey = base64_decode($validated['encrypted_private_key'], true);
        $nonce = base64_decode($validated['nonce'], true);

        abort_unless(
            $publicKey !== false && strlen($publicKey) === 32
            && $encryptedPrivateKey !== false && strlen($encryptedPrivateKey) === 48
            && $nonce !== false && strlen($nonce) === 24,
            422,
            'Некорректный формат ключей устройства.'
        );

        $existing = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->where('device_uuid', $validated['device_id'])
            ->first();

        abort_if($existing && $existing->revoked_at, 409, 'Это устройство уже отозвано. Зарегистрируйте его как новое устройство.');

        $now = now();
        DB::table('chat_devices')->updateOrInsert(
            [
                'user_id' => auth()->id(),
                'device_uuid' => $validated['device_id'],
            ],
            [
                'device_name' => $validated['device_name'] ?? 'DAODES Web',
                'public_key' => $validated['public_key'],
                'encrypted_private_key' => $validated['encrypted_private_key'],
                'nonce' => $validated['nonce'],
                'last_seen_at' => $now,
                'updated_at' => $now,
                'created_at' => $existing?->created_at ?? $now,
            ]
        );

        $request->session()->forget('messenger_device_seed_verified_at');

        return response()->json([
            'status' => 'success',
            'device_id' => $validated['device_id'],
        ], 201);
    }
}
