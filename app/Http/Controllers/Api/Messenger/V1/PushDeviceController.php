<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use App\Models\MessengerPushDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PushDeviceController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uuid' => ['required', 'uuid'],
        ]);

        $enabled = MessengerPushDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('device_uuid', $validated['device_uuid'])
            ->where('is_active', true)
            ->exists();

        return response()->json(['enabled' => $enabled])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uuid' => ['required', 'uuid'],
            'token' => ['required', 'string', 'max:4096'],
            'platform' => ['required', 'string', 'in:android'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $userId = (int) $request->user()->id;
        $device = DB::table('chat_devices')
            ->where('user_id', $userId)
            ->where('device_uuid', $validated['device_uuid'])
            ->whereNull('revoked_at')
            ->exists();

        abort_unless($device, 409, 'Сначала зарегистрируйте активное криптографическое устройство DESChat.');

        $token = trim($validated['token']);
        abort_if($token === '', 422, 'FCM token is empty.');

        $pushDevice = DB::transaction(function () use ($userId, $validated, $token) {
            // A rotated FCM token replaces the previous token for this device.
            MessengerPushDevice::query()
                ->where('user_id', $userId)
                ->where('device_uuid', $validated['device_uuid'])
                ->delete();

            return MessengerPushDevice::query()->updateOrCreate(
                ['token_hash' => hash('sha256', $token)],
                [
                    'user_id' => $userId,
                    'device_uuid' => $validated['device_uuid'],
                    'push_token' => $token,
                    'platform' => $validated['platform'],
                    'device_name' => $validated['device_name'] ?? null,
                    'is_active' => true,
                    'last_seen_at' => now(),
                ]
            );
        });

        return response()->json([
            'enabled' => true,
            'device_id' => $pushDevice->id,
        ], 201)->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uuid' => ['required', 'uuid'],
        ]);

        MessengerPushDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('device_uuid', $validated['device_uuid'])
            ->update(['is_active' => false, 'updated_at' => now()]);

        return response()->json(['enabled' => false])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
