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
                'public_key',
                'last_seen_at',
                'revoked_at',
                'created_at',
            ]);

        return view('chats.devices', compact('devices'));
    }

    /**
     * Revoke one device after a fresh proof of account-key possession.
     * Keep the device row for audit; remove only its server-side chat-key envelopes.
     */
    public function revoke(Request $request, int $device)
    {
        $verifiedAt = (int) $request->session()->get('messenger_device_seed_verified_at', 0);
        abort_if(
            $verifiedAt < now()->subMinutes(5)->timestamp || $verifiedAt > now()->timestamp,
            403,
            'Повторно подтвердите владение ключом аккаунта.'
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

        $request->session()->forget('messenger_device_seed_verified_at');

        return response()->json([
            'status' => 'success',
            'message' => 'Устройство отозвано. В затронутых чатах требуется обновить ключи перед следующей отправкой.',
            'deleted_envelopes' => $result['deleted_envelopes'],
            'affected_chat_ids' => $result['affected_chat_ids'],
        ]);
    }

    /**
     * Return one device's account-seed-encrypted private-key backup after a fresh
     * client-side Seed v2 proof. The server never decrypts or receives the seed.
     */
    public function recoveryBackup(Request $request, string $deviceUuid)
    {
        $verifiedAt = (int) $request->session()->get('messenger_device_seed_verified_at', 0);
        abort_if(
            $verifiedAt < now()->subMinutes(5)->timestamp || $verifiedAt > now()->timestamp,
            403,
            'Повторно подтвердите владение ключом аккаунта.'
        );

        $device = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->where('device_uuid', $deviceUuid)
            ->whereNull('revoked_at')
            ->first([
                'device_uuid',
                'public_key',
                'encrypted_private_key',
                'nonce',
            ]);

        abort_unless($device, 404, 'Активное устройство для восстановления не найдено.');
        abort_unless(
            $device->encrypted_private_key && $device->nonce && $device->public_key,
            404,
            'Для устройства нет резервной копии ключа.'
        );

        return response()->json([
            'status' => 'success',
            'device_uuid' => $device->device_uuid,
            'public_key' => $device->public_key,
            'encrypted_private_key' => $device->encrypted_private_key,
            'nonce' => $device->nonce,
        ]);
    }

    /**
     * Read-only recovery inventory. Never returns encrypted key material or message content.
     * This endpoint helps distinguish a missing device envelope from a missing recovery source.
     */
    public function recoveryStatus(Request $request)
    {
        $userId = (int) auth()->id();
        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $currentDevice = $deviceUuid !== ''
            ? DB::table('chat_devices')
                ->where('user_id', $userId)
                ->where('device_uuid', $deviceUuid)
                ->whereNull('revoked_at')
                ->whereNotNull('public_key')
                ->first(['id', 'device_uuid'])
            : null;

        $activeDeviceCount = DB::table('chat_devices')
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->count();

        $chats = DB::table('chat_user as cu')
            ->join('chats', 'chats.id', '=', 'cu.chat_id')
            ->leftJoin('chat_key_epochs as epochs', 'epochs.chat_id', '=', 'chats.id')
            ->where('cu.user_id', $userId)
            ->orderBy('chats.id')
            ->select([
                'chats.id',
                'chats.name',
                DB::raw('COALESCE(epochs.current_epoch, 1) as current_epoch'),
                DB::raw('COALESCE(epochs.rotation_required, 0) as rotation_required'),
            ])
            ->get()
            ->map(function ($chat) use ($userId, $currentDevice) {
                $currentEpoch = (int) $chat->current_epoch;

                $activeDeviceKeyCount = DB::table('chat_device_keys as keys')
                    ->join('chat_devices as devices', 'devices.id', '=', 'keys.device_id')
                    ->where('keys.chat_id', $chat->id)
                    ->where('keys.user_id', $userId)
                    ->where('keys.key_epoch', $currentEpoch)
                    ->whereNull('devices.revoked_at')
                    ->whereNotNull('devices.public_key')
                    ->when($currentDevice, fn ($query) => $query->where('devices.id', '!=', $currentDevice->id))
                    ->count();

                $currentDeviceHasKey = $currentDevice
                    ? DB::table('chat_device_keys')
                        ->where('chat_id', $chat->id)
                        ->where('user_id', $userId)
                        ->where('device_id', $currentDevice->id)
                        ->where('key_epoch', $currentEpoch)
                        ->exists()
                    : false;

                $legacyKeyAvailable = DB::table('chat_member_keys')
                    ->where('chat_id', $chat->id)
                    ->where('user_id', $userId)
                    ->exists();

                return [
                    'chat_id' => (int) $chat->id,
                    'chat_name' => $chat->name,
                    'current_epoch' => $currentEpoch,
                    'rotation_required' => (bool) $chat->rotation_required,
                    'current_device_has_key' => $currentDeviceHasKey,
                    'active_devices_with_current_key' => $activeDeviceKeyCount,
                    'legacy_account_key_available' => $legacyKeyAvailable,
                    'recoverable_from_registered_device' => $activeDeviceKeyCount > 0,
                    'recoverable_from_legacy_key' => $legacyKeyAvailable,
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'current_device_registered' => (bool) $currentDevice,
            'active_device_count' => $activeDeviceCount,
            'chat_count' => $chats->count(),
            'recoverable_chat_count' => $chats->filter(fn ($chat) =>
                $chat['recoverable_from_registered_device'] || $chat['recoverable_from_legacy_key']
            )->count(),
            'chats' => $chats,
        ]);
    }

    /**
     * Return chats for which the current device can securely share existing keys.
     */
    public function shareableChats(Request $request)
    {
        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $device = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->where('device_uuid', $deviceUuid)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();

        abort_unless($device, 403, 'Текущее устройство не зарегистрировано.');

        $chats = DB::table('chat_user as cu')
            ->join('chats', 'chats.id', '=', 'cu.chat_id')
            ->leftJoin('chat_key_epochs as epochs', 'epochs.chat_id', '=', 'chats.id')
            ->join('chat_device_keys as device_keys', function ($join) use ($device) {
                $join->on('device_keys.chat_id', '=', 'chats.id')
                    ->where('device_keys.user_id', '=', auth()->id())
                    ->where('device_keys.device_id', '=', $device->id);
            })
            ->where('cu.user_id', auth()->id())
            ->whereRaw('device_keys.key_epoch = COALESCE(epochs.current_epoch, 1)')
            ->orderBy('chats.name')
            ->get([
                'chats.id',
                'chats.name',
                'chats.type',
                DB::raw('COALESCE(epochs.current_epoch, 1) as current_epoch'),
            ]);

        return response()->json(['status' => 'success', 'chats' => $chats]);
    }

    /**
     * Store client-rewrapped chat keys for another device belonging to this user.
     * Plaintext chat keys never leave the source browser.
     */
    public function shareKeys(Request $request, int $device)
    {
        $userId = (int) auth()->id();
        $sourceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $source = DB::table('chat_devices')
            ->where('user_id', $userId)
            ->where('device_uuid', $sourceUuid)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();

        abort_unless($source, 403, 'Текущее устройство не зарегистрировано.');

        $target = DB::table('chat_devices')
            ->where('id', $device)
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();

        abort_unless($target, 404, 'Целевое устройство не найдено.');
        abort_if((int) $target->id === (int) $source->id, 422, 'Нельзя передать ключи самому себе.');

        $validated = $request->validate([
            'chat_id' => ['required', 'integer', 'exists:chats,id'],
            'encrypted_device_keys' => ['required', 'array', 'min:1', 'max:100'],
            'encrypted_device_keys.*.key_epoch' => ['required', 'integer', 'min:1'],
            'encrypted_device_keys.*.encrypted_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:256'],
            'encrypted_device_keys.*.nonce' => ['required', 'string', 'regex:/^[A-Za-z0-9+\/=]+$/', 'max:128'],
        ]);

        $chatId = (int) $validated['chat_id'];
        abort_unless(
            DB::table('chat_user')->where('chat_id', $chatId)->where('user_id', $userId)->exists(),
            403,
            'Вы не состоите в этом чате.'
        );

        $submitted = collect($validated['encrypted_device_keys']);
        $epochs = $submitted->pluck('key_epoch')->map(fn ($epoch) => (int) $epoch);
        abort_if($epochs->unique()->count() !== $epochs->count(), 422, 'Повторяется версия ключа чата.');

        foreach ($submitted as $keyData) {
            $encrypted = base64_decode($keyData['encrypted_key'], true);
            $nonce = base64_decode($keyData['nonce'], true);
            abort_unless(
                $encrypted !== false && strlen($encrypted) === 48
                && $nonce !== false && strlen($nonce) === 24,
                422,
                'Некорректный формат зашифрованного ключа.'
            );
        }

        $result = DB::transaction(function () use ($chatId, $userId, $source, $target, $submitted, $epochs) {
            DB::table('chats')->where('id', $chatId)->lockForUpdate()->first();

            $sourceStillActive = DB::table('chat_devices')
                ->where('id', $source->id)->where('user_id', $userId)->whereNull('revoked_at')->exists();
            $targetStillActive = DB::table('chat_devices')
                ->where('id', $target->id)->where('user_id', $userId)->whereNull('revoked_at')->exists();
            abort_unless($sourceStillActive && $targetStillActive, 409, 'Одно из устройств было отозвано.');

            $availableDeviceEpochs = DB::table('chat_device_keys')
                ->where('chat_id', $chatId)
                ->where('user_id', $userId)
                ->where('device_id', $source->id)
                ->pluck('key_epoch')
                ->map(fn ($epoch) => (int) $epoch)
                ->all();

            $availableDeviceEpochs = array_values(array_unique($availableDeviceEpochs));
            sort($availableDeviceEpochs);
            $hasLegacyAccountEpoch = DB::table('chat_member_keys')
                ->where('chat_id', $chatId)
                ->where('user_id', $userId)
                ->exists();

            $submittedEpochs = $epochs->map(fn ($epoch) => (int) $epoch)->all();
            sort($submittedEpochs);
            $deviceScopedSubmittedEpochs = $submittedEpochs;
            if ($hasLegacyAccountEpoch && !in_array(1, $availableDeviceEpochs, true)) {
                $deviceScopedSubmittedEpochs = array_values(array_filter(
                    $deviceScopedSubmittedEpochs,
                    fn ($epoch) => $epoch !== 1
                ));
            }
            abort_unless(
                $availableDeviceEpochs === $deviceScopedSubmittedEpochs,
                409,
                'Набор версий ключей изменился. Обновите страницу устройств и повторите передачу.'
            );

            $currentEpoch = (int) (DB::table('chat_key_epochs')->where('chat_id', $chatId)->value('current_epoch') ?: 1);
            $currentEpochAvailable = in_array($currentEpoch, $submittedEpochs, true)
                || ($currentEpoch === 1 && $hasLegacyAccountEpoch && !in_array(1, $availableDeviceEpochs, true));
            abort_unless($currentEpochAvailable, 409, 'Не передан ключ текущей версии чата.');

            foreach ($submitted as $keyData) {
                DB::table('chat_device_keys')->updateOrInsert(
                    [
                        'chat_id' => $chatId,
                        'user_id' => $userId,
                        'device_id' => $target->id,
                        'key_epoch' => (int) $keyData['key_epoch'],
                    ],
                    [
                        'encrypted_key' => $keyData['encrypted_key'],
                        'nonce' => $keyData['nonce'],
                        'sender_public_key' => $source->public_key,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            return count($submitted);
        });

        return response()->json([
            'status' => 'success',
            'chat_id' => $chatId,
            'device_id' => $target->id,
            'envelopes_saved' => $result,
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
