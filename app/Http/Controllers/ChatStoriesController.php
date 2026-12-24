<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\IPFSService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChatStoriesController extends Controller
{
    /**
     * Список активных историй, доступных текущему пользователю.
     * CID и содержимое историй клиенту не раскрываются.
     */
    public function index(Request $request)
    {
        $device = $this->currentDevice($request);
        $userId = Auth::id();
        $hasReactionsTable = Schema::hasTable('chat_story_reactions');

        $stories = DB::table('chat_stories as stories')
            ->join('chat_story_keys as story_keys', 'story_keys.story_id', '=', 'stories.id')
            ->join('users as authors', 'authors.id', '=', 'stories.user_id')
            ->leftJoin('user_profiles as profiles', 'profiles.user_id', '=', 'authors.id')
            ->leftJoin('chat_story_views as views', function ($join) use ($userId) {
                $join->on('views.story_id', '=', 'stories.id')->where('views.user_id', '=', $userId);
            })
            ->where('story_keys.user_id', $userId)
            ->where('story_keys.recipient_device_uuid', $device->device_uuid)
            ->when($hasReactionsTable, function ($query) use ($userId) {
                $query->leftJoin('chat_story_reactions as reactions', function ($join) use ($userId) {
                    $join->on('reactions.story_id', '=', 'stories.id')->where('reactions.user_id', '=', $userId);
                });
            })
            ->where('stories.expires_at', '>', now())
            ->whereNotExists(function ($query) use ($userId) {
                $query->select(DB::raw(1))->from('chat_contact_blocks as blocks')
                    ->where(function ($pair) use ($userId) {
                        $pair->whereColumn('blocks.user_id', 'stories.user_id')->where('blocks.blocked_user_id', $userId);
                    })
                    ->orWhere(function ($pair) use ($userId) {
                        $pair->where('blocks.user_id', $userId)->whereColumn('blocks.blocked_user_id', 'stories.user_id');
                    });
            })
            ->orderByDesc('stories.created_at')
            ->limit(100)
            ->get([
                'stories.id', 'stories.user_id', 'authors.name as author_name', 'profiles.avatar_url',
                'stories.media_type', 'stories.mime_type', 'stories.file_nonce', 'stories.created_at',
                'stories.expires_at', 'views.id as viewed_id',
                DB::raw('(SELECT direct_chats.id FROM chats AS direct_chats
                    INNER JOIN chat_user AS author_members ON author_members.chat_id = direct_chats.id
                    INNER JOIN chat_user AS viewer_members ON viewer_members.chat_id = direct_chats.id
                    WHERE direct_chats.type = "personal" AND author_members.user_id = stories.user_id
                    AND viewer_members.user_id = ' . (int) $userId . ' LIMIT 1) AS direct_chat_id'),
                $hasReactionsTable ? 'reactions.reaction as my_reaction' : DB::raw('NULL as my_reaction'),
            ])
            ->map(fn ($story) => [
                'id' => (int) $story->id,
                'user_id' => (int) $story->user_id,
                'direct_chat_id' => $story->direct_chat_id ? (int) $story->direct_chat_id : null,
                'author_name' => $story->author_name,
                'avatar_url' => $story->avatar_url,
                'media_type' => $story->media_type,
                'mime_type' => $story->mime_type,
                'file_nonce' => $story->file_nonce,
                'created_at' => $story->created_at,
                'expires_at' => $story->expires_at,
                'viewed' => $story->viewed_id !== null,
                'my_reaction' => $story->my_reaction,
                'is_own' => (int) $story->user_id === (int) $userId,
            ])->values();

        return response()->json($stories);
    }

    public function contacts(Request $request)
    {
        $this->currentDevice($request);
        $contactIds = $this->storyContactIds((int) Auth::id());

        $devices = DB::table('chat_devices as devices')
            ->join('users', 'users.id', '=', 'devices.user_id')
            ->join('user_profiles as profiles', 'profiles.user_id', '=', 'devices.user_id')
            ->whereIn('devices.user_id', $contactIds)
            ->whereNull('devices.revoked_at')
            ->where('profiles.seed_version', 2)
            ->whereNotNull('devices.public_key')
            ->orderBy('devices.user_id')
            ->orderBy('devices.device_uuid')
            ->get([
                'devices.user_id', 'devices.device_uuid', 'devices.public_key',
                'users.name', 'profiles.avatar_url',
            ])
            ->map(fn ($device) => [
                'user_id' => (int) $device->user_id,
                'device_id' => $device->device_uuid,
                'public_key' => $device->public_key,
                'name' => $device->name,
                'avatar_url' => $device->avatar_url,
                'is_self' => (int) $device->user_id === (int) Auth::id(),
            ])->values();

        return response()->json($devices);
    }

    public function store(Request $request, IPFSService $ipfs)
    {
        $validated = $request->validate([
            'file' => 'required|file|max:51200',
            'media_type' => 'required|string|in:image,video',
            'mime_type' => 'required|string|max:150',
            'file_nonce' => 'required|string|max:255',
            'encrypted' => 'required|accepted',
            'expires_hours' => 'required|integer|in:24,48',
            'keys' => 'required|array|min:1|max:500',
            'keys.*.device_id' => 'required|string|max:64|distinct',
            'keys.*.encrypted_key' => 'required|string|max:255',
            'keys.*.nonce' => 'required|string|max:255',
        ]);

        $user = Auth::user();
        $senderDevice = $this->currentDevice($request);
        $allowedIds = $this->storyContactIds((int) $user->id)->all();
        $expectedDevices = DB::table('chat_devices as devices')
            ->join('user_profiles as profiles', 'profiles.user_id', '=', 'devices.user_id')
            ->whereIn('devices.user_id', $allowedIds)
            ->whereNull('devices.revoked_at')
            ->where('profiles.seed_version', 2)
            ->whereNotNull('devices.public_key')
            ->pluck('devices.device_uuid')
            ->sort()->values()->all();

        $keys = collect($validated['keys'])->keyBy('device_id');
        if ($keys->keys()->sort()->values()->all() !== $expectedDevices) {
            return response()->json(['status' => 'error', 'message' => 'An encrypted key for every active Seed v2 contact device is required'], 422);
        }

        $deviceOwners = DB::table('chat_devices')
            ->whereIn('device_uuid', $expectedDevices)
            ->pluck('user_id', 'device_uuid');

        $cid = null;
        try {
            $cid = $ipfs->uploadFile($request->file('file'));
            $storyId = DB::transaction(function () use ($validated, $keys, $deviceOwners, $senderDevice, $user, $cid) {
                $storyId = DB::table('chat_stories')->insertGetId([
                    'user_id' => $user->id,
                    'ipfs_cid' => $cid,
                    'media_type' => $validated['media_type'],
                    'mime_type' => $validated['mime_type'],
                    'file_nonce' => $validated['file_nonce'],
                    'expires_at' => now()->addHours((int) $validated['expires_hours']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($keys as $deviceId => $envelope) {
                    DB::table('chat_story_keys')->insert([
                        'story_id' => $storyId,
                        'user_id' => (int) $deviceOwners[$deviceId],
                        'recipient_device_uuid' => $deviceId,
                        'sender_device_uuid' => $senderDevice->device_uuid,
                        'encrypted_key' => $envelope['encrypted_key'],
                        'nonce' => $envelope['nonce'],
                        'sender_public_key' => $senderDevice->public_key,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                return $storyId;
            });

            return response()->json(['status' => 'success', 'story_id' => $storyId], 201);
        } catch (\Throwable $exception) {
            if ($cid) {
                try { $ipfs->unpinFile($cid); } catch (\Throwable $cleanupException) { report($cleanupException); }
            }
            report($exception);
            return response()->json(['status' => 'error', 'message' => 'Story upload failed'], 503);
        }
    }

    public function key(Request $request, int $story)
    {
        $device = $this->currentDevice($request);
        $storyRecord = DB::table('chat_stories')->where('id', $story)->where('expires_at', '>', now())->first();
        abort_unless($storyRecord, 404);
        $envelope = DB::table('chat_story_keys')
            ->where('story_id', $story)->where('user_id', Auth::id())
            ->where('recipient_device_uuid', $device->device_uuid)->first();
        abort_unless($envelope, 404);
        abort_if($this->isBlockedBetween((int) $storyRecord->user_id, (int) Auth::id()), 404);

        return response()->json([
            'encrypted_key' => $envelope->encrypted_key,
            'nonce' => $envelope->nonce,
            'sender_public_key' => $envelope->sender_public_key,
            'file_nonce' => $storyRecord->file_nonce,
            'mime_type' => $storyRecord->mime_type,
            'media_type' => $storyRecord->media_type,
        ]);
    }

    public function shareKeyToDevice(Request $request, int $story)
    {
        $sourceDevice = $this->currentDevice($request);
        $validated = $request->validate([
            'recipient_device_uuid' => 'required|uuid',
            'encrypted_key' => 'required|string|max:255',
            'nonce' => 'required|string|max:255',
        ]);

        $targetDevice = DB::table('chat_devices')
            ->where('device_uuid', $validated['recipient_device_uuid'])
            ->where('user_id', Auth::id())
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();
        abort_unless($targetDevice && $targetDevice->device_uuid !== $sourceDevice->device_uuid, 404);

        $storyRecord = DB::table('chat_stories')->where('id', $story)->where('expires_at', '>', now())->first();
        abort_unless($storyRecord, 404);
        abort_if($this->isBlockedBetween((int) $storyRecord->user_id, (int) Auth::id()), 404);

        $sourceHasKey = DB::table('chat_story_keys')
            ->where('story_id', $story)->where('user_id', Auth::id())
            ->where('recipient_device_uuid', $sourceDevice->device_uuid)->exists();
        abort_unless($sourceHasKey, 404);

        DB::table('chat_story_keys')->updateOrInsert(
            ['story_id' => $story, 'recipient_device_uuid' => $targetDevice->device_uuid],
            [
                'user_id' => Auth::id(),
                'sender_device_uuid' => $sourceDevice->device_uuid,
                'encrypted_key' => $validated['encrypted_key'],
                'nonce' => $validated['nonce'],
                'sender_public_key' => $sourceDevice->public_key,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        return response()->json(['status' => 'success']);
    }

    public function media(Request $request, int $story, IPFSService $ipfs)
    {
        $device = $this->currentDevice($request);
        $storyRecord = DB::table('chat_stories')->where('id', $story)->where('expires_at', '>', now())->first();
        abort_unless($storyRecord, 404);
        abort_unless(DB::table('chat_story_keys')->where('story_id', $story)
            ->where('user_id', Auth::id())->where('recipient_device_uuid', $device->device_uuid)->exists(), 404);
        abort_if($this->isBlockedBetween((int) $storyRecord->user_id, (int) Auth::id()), 404);

        try {
            return response($ipfs->downloadFile($storyRecord->ipfs_cid), 200, [
                'Content-Type' => 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['status' => 'error', 'message' => 'Story unavailable'], 503);
        }
    }

    public function view(Request $request, int $story)
    {
        $device = $this->currentDevice($request);
        $storyRecord = DB::table('chat_stories')->where('id', $story)->where('expires_at', '>', now())->first();
        abort_unless($storyRecord, 404);
        abort_unless(DB::table('chat_story_keys')->where('story_id', $story)
            ->where('user_id', Auth::id())->where('recipient_device_uuid', $device->device_uuid)->exists(), 404);
        abort_if($this->isBlockedBetween((int) $storyRecord->user_id, (int) Auth::id()), 404);

        DB::table('chat_story_views')->insertOrIgnore([
            'story_id' => $story, 'user_id' => Auth::id(), 'viewed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['status' => 'success']);
    }

    public function toggleReaction(Request $request, int $story)
    {
        if (!Schema::hasTable('chat_story_reactions')) {
            return response()->json(['status' => 'error', 'message' => 'Для реакций на истории требуется применить миграцию DAODES.'], 503);
        }

        $device = $this->currentDevice($request);
        $record = DB::table('chat_stories')->where('id', $story)->where('expires_at', '>', now())->first();
        abort_unless($record, 404);
        abort_unless(DB::table('chat_story_keys')->where('story_id', $story)
            ->where('user_id', Auth::id())->where('recipient_device_uuid', $device->device_uuid)->exists(), 404);
        abort_if($this->isBlockedBetween((int) $record->user_id, (int) Auth::id()), 404);

        $validated = $request->validate(['reaction' => 'required|string|in:❤️,🔥,😂,😮,👏,😢']);
        $existing = DB::table('chat_story_reactions')->where('story_id', $story)->where('user_id', Auth::id())->first();
        if ($existing && $existing->reaction === $validated['reaction']) {
            DB::table('chat_story_reactions')->where('id', $existing->id)->delete();
            $active = false;
        } else {
            DB::table('chat_story_reactions')->updateOrInsert(
                ['story_id' => $story, 'user_id' => Auth::id()],
                ['reaction' => $validated['reaction'], 'created_at' => now(), 'updated_at' => now()]
            );
            $active = true;
        }
        return response()->json(['status' => 'success', 'active' => $active, 'reaction' => $active ? $validated['reaction'] : null]);
    }

    public function views(int $story)
    {
        $storyRecord = DB::table('chat_stories')
            ->where('id', $story)
            ->where('user_id', Auth::id())
            ->first();
        abort_unless($storyRecord, 404);

        $views = DB::table('chat_story_views as views')
            ->join('users', 'users.id', '=', 'views.user_id')
            ->leftJoin('user_profiles as profiles', 'profiles.user_id', '=', 'users.id')
            ->where('views.story_id', $story)
            ->orderByDesc('views.viewed_at')
            ->get([
                'users.id',
                'users.name',
                'profiles.avatar_url',
                'views.viewed_at',
            ]);

        return response()->json($views);
    }

    private function currentDevice(Request $request): object
    {
        $deviceId = (string) $request->header('X-DAODES-DEVICE-ID', '');
        abort_unless($deviceId !== '', 403, 'Messenger device is not registered.');

        $device = DB::table('chat_devices')
            ->join('user_profiles', 'user_profiles.user_id', '=', 'chat_devices.user_id')
            ->where('chat_devices.device_uuid', $deviceId)
            ->where('chat_devices.user_id', Auth::id())
            ->where('user_profiles.seed_version', 2)
            ->whereNull('chat_devices.revoked_at')
            ->first(['chat_devices.*']);

        abort_unless($device && $device->public_key, 403, 'Messenger device is not active.');
        return $device;
    }

    /**
     * Stories are shared with accepted contacts and existing direct-chat contacts.
     * A block in either direction immediately hides existing stories too.
     */
    private function storyContactIds(int $userId)
    {
        $personalIds = DB::table('chat_user as own')
            ->join('chats', 'chats.id', '=', 'own.chat_id')
            ->join('chat_user as other', 'other.chat_id', '=', 'chats.id')
            ->where('chats.type', 'personal')
            ->where('own.user_id', $userId)
            ->where('other.user_id', '!=', $userId)
            ->pluck('other.user_id')
            ->map(fn ($id) => (int) $id);

        $friendIds = DB::table('chat_contact_requests')
            ->where('status', 'accepted')
            ->where(function ($query) use ($userId) {
                $query->where('sender_id', $userId)->orWhere('recipient_id', $userId);
            })
            ->get(['sender_id', 'recipient_id'])
            ->map(fn ($row) => (int) ((int) $row->sender_id === $userId ? $row->recipient_id : $row->sender_id));

        $blockedIds = DB::table('chat_contact_blocks')
            ->where('user_id', $userId)
            ->pluck('blocked_user_id')
            ->merge(DB::table('chat_contact_blocks')->where('blocked_user_id', $userId)->pluck('user_id'))
            ->map(fn ($id) => (int) $id);

        return $personalIds->merge($friendIds)->diff($blockedIds)->push($userId)->unique()->values();
    }

    private function isBlockedBetween(int $firstUserId, int $secondUserId): bool
    {
        return DB::table('chat_contact_blocks')
            ->where(function ($query) use ($firstUserId, $secondUserId) {
                $query->where('user_id', $firstUserId)->where('blocked_user_id', $secondUserId);
            })
            ->orWhere(function ($query) use ($firstUserId, $secondUserId) {
                $query->where('user_id', $secondUserId)->where('blocked_user_id', $firstUserId);
            })
            ->exists();
    }

    public function destroy(int $story, IPFSService $ipfs)
    {
        $storyRecord = DB::table('chat_stories')
            ->where('id', $story)
            ->where('user_id', Auth::id())
            ->first();

        abort_unless($storyRecord, 404);

        try {
            $ipfs->unpinFile($storyRecord->ipfs_cid);
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['status' => 'error', 'message' => 'Could not remove story from IPFS'], 503);
        }

        DB::table('chat_stories')->where('id', $story)->delete();

        return response()->json(['status' => 'success']);
    }
}
