<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatKeyEpochController extends Controller
{
    /**
     * Return the current epoch and active public device keys for a member to
     * prepare a complete client-side rotation envelope set.
     */
    public function rotationContext(Request $request, Chat $chat)
    {
        abort_unless(
            $chat->users()->where('users.id', auth()->id())->exists(),
            403,
            'Вы не являетесь участником этого чата.'
        );

        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $currentDevice = DB::table('chat_devices')
            ->where('user_id', auth()->id())
            ->where('device_uuid', $deviceUuid)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();

        abort_unless($currentDevice, 403, 'Текущее устройство не зарегистрировано.');

        $participantIds = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->pluck('user_id');

        $devices = DB::table('chat_devices')
            ->whereIn('user_id', $participantIds)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->orderBy('id')
            ->get(['id', 'user_id', 'public_key']);

        abort_unless($devices->contains(fn ($device) => (int) $device->id === (int) $currentDevice->id), 403);

        $epoch = DB::table('chat_key_epochs')->where('chat_id', $chat->id)->first();

        return response()->json([
            'status' => 'success',
            'current_epoch' => (int) ($epoch->current_epoch ?? 1),
            'rotation_required' => (bool) ($epoch->rotation_required ?? false),
            'devices' => $devices->map(fn ($device) => [
                'id' => (int) $device->id,
                'user_id' => (int) $device->user_id,
                'public_key' => $device->public_key,
            ])->values(),
        ]);
    }

    /**
     * Publish a new chat-key epoch encrypted for every active device in the chat.
     * Previous envelopes remain available so existing history stays readable.
     */
    public function rotate(Request $request, Chat $chat)
    {
        abort_unless(
            $chat->users()->where('users.id', auth()->id())->exists(),
            403,
            'Вы не являетесь участником этого чата.'
        );

        $validated = $request->validate([
            'expected_epoch' => ['required', 'integer', 'min:1'],
            'encrypted_device_keys' => ['required', 'array', 'min:1', 'max:500'],
            'encrypted_device_keys.*.device_id' => ['required', 'integer', 'distinct'],
            'encrypted_device_keys.*.encrypted_key' => ['required', 'string', 'max:255'],
            'encrypted_device_keys.*.nonce' => ['required', 'string', 'max:128'],
        ]);

        foreach ($validated['encrypted_device_keys'] as $keyData) {
            $encrypted = base64_decode($keyData['encrypted_key'], true);
            $nonce = base64_decode($keyData['nonce'], true);

            abort_unless(
                $encrypted !== false && strlen($encrypted) === 48
                && $nonce !== false && strlen($nonce) === 24,
                422,
                'Некорректный формат зашифрованного ключа устройства.'
            );
        }

        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        abort_if($deviceUuid === '', 403, 'Текущее устройство не указано.');

        $newEpoch = DB::transaction(function () use ($chat, $validated, $deviceUuid) {
            // Serialize rotations and device revocations against the chat row.
            $chatRow = DB::table('chats')
                ->where('id', $chat->id)
                ->lockForUpdate()
                ->first();

            abort_unless($chatRow, 404);

            $epochRecord = DB::table('chat_key_epochs')
                ->where('chat_id', $chat->id)
                ->lockForUpdate()
                ->first();

            if (!$epochRecord) {
                DB::table('chat_key_epochs')->insert([
                    'chat_id' => $chat->id,
                    'current_epoch' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $epochRecord = DB::table('chat_key_epochs')
                    ->where('chat_id', $chat->id)
                    ->lockForUpdate()
                    ->first();
            }

            abort_if(
                (int) $epochRecord->current_epoch !== (int) $validated['expected_epoch'],
                409,
                'Ключ чата уже обновлён на другом устройстве. Обновите страницу и повторите ротацию.'
            );

            $participantIds = DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->pluck('user_id');

            $activeDevices = DB::table('chat_devices')
                ->whereIn('user_id', $participantIds)
                ->whereNull('revoked_at')
                ->whereNotNull('public_key')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'user_id', 'public_key']);

            $activeDeviceIds = $activeDevices->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values();

            $submitted = collect($validated['encrypted_device_keys'])
                ->pluck('device_id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values();

            abort_if(
                $activeDeviceIds->isEmpty() || $activeDeviceIds->all() !== $submitted->all(),
                422,
                'Набор конвертов должен точно соответствовать всем активным устройствам участников чата.'
            );

            $senderDevice = DB::table('chat_devices')
                ->where('user_id', auth()->id())
                ->where('device_uuid', $deviceUuid)
                ->whereNull('revoked_at')
                ->first();

            abort_unless(
                $senderDevice && $activeDeviceIds->contains((int) $senderDevice->id),
                403,
                'Текущее устройство не зарегистрировано среди активных устройств чата.'
            );

            $nextEpoch = (int) $epochRecord->current_epoch + 1;
            $payloadByDevice = collect($validated['encrypted_device_keys'])
                ->keyBy(fn ($item) => (int) $item['device_id']);
            $now = now();

            foreach ($activeDevices as $device) {
                $keyData = $payloadByDevice->get((int) $device->id);

                DB::table('chat_device_keys')->insert([
                    'chat_id' => $chat->id,
                    'key_epoch' => $nextEpoch,
                    'user_id' => (int) $device->user_id,
                    'device_id' => (int) $device->id,
                    'encrypted_key' => $keyData['encrypted_key'],
                    'nonce' => $keyData['nonce'],
                    'sender_public_key' => $senderDevice->public_key,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('chat_key_epochs')
                ->where('chat_id', $chat->id)
                ->update([
                    'current_epoch' => $nextEpoch,
                    'rotation_required' => false,
                    'updated_at' => $now,
                ]);

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $chat->id,
                'chat.key_epoch_changed',
                (int) auth()->id(),
                $nextEpoch,
                [
                    'current_epoch' => $nextEpoch,
                    'rotation_required' => false,
                ]
            );

            // Pending ciphertext was encrypted with the previous key. Keep it
            // available for the sender to edit, but never deliver it after rotation.
            if (DB::getSchemaBuilder()->hasTable('chat_scheduled_messages')) {
                DB::table('chat_scheduled_messages')
                    ->where('chat_id', $chat->id)
                    ->whereIn('status', ['pending', 'processing'])
                    ->update([
                        'status' => 'failed',
                        'last_error' => 'Ключ чата обновлён. Откройте отложенное сообщение и сохраните его заново.',
                        'updated_at' => $now,
                    ]);
            }

            return $nextEpoch;
        });

        return response()->json([
            'status' => 'success',
            'current_epoch' => $newEpoch,
            'message' => 'Новая версия ключа чата сохранена для всех активных устройств.',
        ]);
    }
}
