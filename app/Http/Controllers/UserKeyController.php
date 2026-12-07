<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserKeyController extends Controller
{
    public function getPublicKeys(Request $request)
    {
        $request->validate([
            'user_ids' => 'required|array',
        ]);

        $ids = $request->input('user_ids');

        $keys = User::with('profile')
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(function ($user) {
                return [
                    $user->id => $user->profile?->public_key
                ];
            });

        return response()->json($keys);
    }
    /**
     * Return active device public keys for the requested chat participants.
     * Private-key backups are never exposed by this endpoint.
     */
    public function getDevicePublicKeys(Request $request)
    {
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ]);

        $devices = DB::table('chat_devices')
            ->whereIn('user_id', $validated['user_ids'])
            ->whereNull('revoked_at')
            ->orderBy('id')
            ->get(['id', 'user_id', 'device_uuid', 'device_name', 'public_key']);

        $result = [];
        foreach ($validated['user_ids'] as $userId) {
            $result[(string) $userId] = $devices
                ->where('user_id', $userId)
                ->map(fn ($device) => [
                    'id' => (int) $device->id,
                    'device_uuid' => $device->device_uuid,
                    'device_name' => $device->device_name,
                    'public_key' => $device->public_key,
                ])
                ->values();
        }

        return response()->json($result);
    }

}
