<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatKeyEpochController extends Controller
{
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
                    'updated_at' => $now,
                ]);

            return $nextEpoch;
        });

        return response()->json([
            'status' => 'success',
            'current_epoch' => $newEpoch,
            'message' => 'Новая версия ключа чата сохранена для всех активных устройств.',
        ]);
    }
}
