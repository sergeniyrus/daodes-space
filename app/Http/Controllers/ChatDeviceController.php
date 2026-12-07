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

        $result = DB::transaction(function () use ($device) {
            $record = DB::table('chat_devices')
                ->where('id', $device)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->first();

            abort_unless($record, 404, 'Устройство не найдено.');
            abort_if($record->revoked_at, 409, 'Устройство уже отозвано.');

            DB::table('chat_devices')
                ->where('id', $record->id)
                ->update([
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);

            $deletedEnvelopes = DB::table('chat_device_keys')
                ->where('device_id', $record->id)
                ->delete();

            return [
                'device_name' => $record->device_name ?: 'DAODES Web',
                'deleted_envelopes' => $deletedEnvelopes,
            ];
        });

        $request->session()->forget('messenger_device_seed_verified_at');

        return response()->json([
            'status' => 'success',
            'message' => 'Устройство отозвано. Серверные ключи этого устройства удалены.',
            'deleted_envelopes' => $result['deleted_envelopes'],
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
