<?php // app/Http/Controllers/ChatController.php

namespace App\Http\Controllers;

use App\Events\ChatUnreadCountUpdated;
use App\Models\Chat;
use App\Models\User;
use App\Models\ChatMemberKey;
use App\Models\ChatDeviceKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ChatController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'q' => 'nullable|string|max:100',
            'filter' => 'nullable|string|in:all,groups,channels,private,unread,favorites',
            'folder' => 'nullable|integer|min:1',
        ]);

        $search = trim((string) ($validated['q'] ?? ''));
        $filter = $validated['filter'] ?? 'all';
        $folderId = (int) ($validated['folder'] ?? 0);
        if ($folderId && !DB::table('chat_folders')->where('id', $folderId)->where('user_id', $user->id)->exists()) {
            $folderId = 0;
        }

        $applySearch = function ($query) use ($search, $user) {
            if ($search === '') {
                return;
            }

            $query->where(function ($nested) use ($search, $user) {
                $nested->where('name', 'like', '%' . $search . '%')
                    ->orWhereHas('participants', function ($participants) use ($search, $user) {
                        $participants->where('users.id', '!=', $user->id)
                            ->where('users.name', 'like', '%' . $search . '%');
                    });
            });
        };

        $applyUnread = function ($query) use ($user) {
            $query->whereHas('messages', function ($messages) use ($user) {
                $messages->whereHas('notifications', function ($notifications) use ($user) {
                    $notifications->where('user_id', $user->id)
                        ->where('is_read', false);
                });
            });
        };

        $showGroupChats = in_array($filter, ['all', 'groups', 'channels', 'unread', 'favorites'], true);
        $showPrivateChats = in_array($filter, ['all', 'private', 'unread', 'favorites'], true);

        $groupQuery = Chat::with(['users.profile', 'latestMessage.sender'])
            ->withMax('messages', 'created_at')
            ->whereIn('type', $filter === 'channels' ? ['channel'] : ['group', 'channel'])
            ->whereHas('participants', fn ($query) => $query->where('user_id', $user->id));

        $privateQuery = Chat::with(['users.profile', 'latestMessage.sender'])
            ->withMax('messages', 'created_at')
            ->whereIn('type', ['personal', 'saved'])
            ->whereHas('participants', fn ($query) => $query->where('user_id', $user->id));

        $applySearch($groupQuery);
        $applySearch($privateQuery);

        if ($folderId) {
            $groupQuery->whereExists(fn ($query) => $query->selectRaw('1')->from('chat_user as cu')->whereColumn('cu.chat_id', 'chats.id')->where('cu.user_id', $user->id)->where('cu.folder_id', $folderId));
            $privateQuery->whereExists(fn ($query) => $query->selectRaw('1')->from('chat_user as cu')->whereColumn('cu.chat_id', 'chats.id')->where('cu.user_id', $user->id)->where('cu.folder_id', $folderId));
        }

        if ($filter === 'groups') {
            $groupQuery->where('type', 'group');
        }

        if ($filter === 'unread') {
            $applyUnread($groupQuery);
            $applyUnread($privateQuery);
        }

        if ($filter === 'favorites') {
            $groupQuery->whereHas('participants', fn ($query) => $query->where('users.id', $user->id)->where('chat_user.is_favorite', true));
            $privateQuery->whereHas('participants', fn ($query) => $query->where('users.id', $user->id)->where('chat_user.is_favorite', true));
        }

        $groupChats = $showGroupChats
            ? $groupQuery->orderByDesc('messages_max_created_at')->orderByDesc('updated_at')->paginate(10, ['*'], 'groups_page')->withQueryString()
            : Chat::whereRaw('1 = 0')->paginate(10, ['*'], 'groups_page')->withQueryString();

        $privateChats = $showPrivateChats
            ? $privateQuery->orderByDesc('messages_max_created_at')->orderByDesc('updated_at')->paginate(10, ['*'], 'private_page')->withQueryString()
            : Chat::whereRaw('1 = 0')->paginate(10, ['*'], 'private_page')->withQueryString();

        $uniqueChats = $this->getUnreadMessagesCount($groupChats->getCollection()->merge($privateChats->getCollection()));

        $displayedChatIds = $groupChats->getCollection()->merge($privateChats->getCollection())
            ->pluck('id')->unique()->values();
        $chatPreferences = $displayedChatIds->isEmpty() ? [] : DB::table('chat_user')
            ->where('user_id', $user->id)
            ->whereIn('chat_id', $displayedChatIds)
            ->pluck('is_favorite', 'chat_id')
            ->map(fn ($value) => (bool) $value)
            ->all();

        $folders = DB::table('chat_folders')->where('user_id', $user->id)->orderBy('position')->orderBy('name')->get();
        $chatFolderPreferences = $displayedChatIds->isEmpty() ? [] : DB::table('chat_user')
            ->where('user_id', $user->id)
            ->whereIn('chat_id', $displayedChatIds)
            ->pluck('folder_id', 'chat_id')
            ->all();

        return view('chats.index', array_merge(compact(
            'groupChats', 'privateChats', 'uniqueChats', 'chatPreferences',
            'chatFolderPreferences', 'folderId', 'search', 'filter',
            'showGroupChats', 'showPrivateChats'
        ), ['folders' => $folders]));
    }
    /**
     * Создаёт или открывает личное пространство «Избранное».
     * Ключ чата шифруется браузером публичным ключом самого пользователя.
     */

    public function folders()
    {
        $folders = DB::table('chat_folders')
            ->where('user_id', Auth::id())
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn ($folder) => [
                'id' => (int) $folder->id,
                'name' => (string) $folder->name,
                'position' => (int) $folder->position,
                'chats_count' => DB::table('chat_user')
                    ->where('user_id', Auth::id())
                    ->where('folder_id', $folder->id)
                    ->count(),
            ])
            ->values();

        return response()->json($folders);
    }

    public function createFolder(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:40',
        ]);
        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json(['status' => 'error', 'message' => 'Введите название папки'], 422);
        }
        if (DB::table('chat_folders')->where('user_id', Auth::id())->count() >= 30) {
            return response()->json(['status' => 'error', 'message' => 'Можно создать не более 30 папок'], 422);
        }
        if (DB::table('chat_folders')->where('user_id', Auth::id())->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Папка с таким названием уже существует'], 422);
        }
        $folderId = DB::table('chat_folders')->insertGetId([
            'user_id' => Auth::id(),
            'name' => $name,
            'position' => (int) DB::table('chat_folders')->where('user_id', Auth::id())->max('position') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return response()->json(['status' => 'success', 'folder' => ['id' => $folderId, 'name' => $name]]);
    }


    public function renameFolder(Request $request, int $folderId)
    {
        $validated = $request->validate(['name' => 'required|string|max:40']);
        $userId = (int) Auth::id();
        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json(['status' => 'error', 'message' => 'Введите название папки'], 422);
        }

        $folder = DB::table('chat_folders')->where('id', $folderId)->where('user_id', $userId)->first();
        abort_unless($folder, 404);
        $duplicate = DB::table('chat_folders')
            ->where('user_id', $userId)
            ->where('id', '<>', $folderId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();
        if ($duplicate) {
            return response()->json(['status' => 'error', 'message' => 'Папка с таким названием уже существует'], 422);
        }

        DB::table('chat_folders')->where('id', $folderId)->where('user_id', $userId)->update([
            'name' => $name,
            'updated_at' => now(),
        ]);

        return response()->json(['status' => 'success', 'folder' => ['id' => $folderId, 'name' => $name]]);
    }

    public function deleteFolder(int $folderId)
    {
        $userId = (int) Auth::id();
        $folder = DB::table('chat_folders')->where('id', $folderId)->where('user_id', $userId)->first();
        abort_unless($folder, 404);

        DB::transaction(function () use ($folderId, $userId) {
            DB::table('chat_user')
                ->where('user_id', $userId)
                ->where('folder_id', $folderId)
                ->update(['folder_id' => null]);
            DB::table('chat_folders')->where('id', $folderId)->where('user_id', $userId)->delete();
        });

        return response()->json(['status' => 'success']);
    }

    public function updateChatFolder(Request $request, Chat $chat)
    {
        $validated = $request->validate(['folder_id' => 'nullable|integer|min:1']);
        $userId = (int) Auth::id();
        $member = DB::table('chat_user')->where('chat_id', $chat->id)->where('user_id', $userId)->exists();
        abort_unless($member, 403);
        $folderId = $validated['folder_id'] ?? null;
        if ($folderId !== null) {
            $owned = DB::table('chat_folders')->where('id', $folderId)->where('user_id', $userId)->exists();
            abort_unless($owned, 404);
        }
        DB::table('chat_user')->where('chat_id', $chat->id)->where('user_id', $userId)->update(['folder_id' => $folderId]);
        return response()->json(['status' => 'success', 'folder_id' => $folderId]);
    }

    public function updateFavorite(Request $request, Chat $chat)
    {
        $validated = $request->validate([
            'is_favorite' => 'required|boolean',
        ]);

        $userId = (int) Auth::id();
        $membership = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', $userId)
            ->exists();

        abort_unless($membership, 403, 'You are not a member of this chat');

        DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', $userId)
            ->update(['is_favorite' => (bool) $validated['is_favorite']]);

        return response()->json([
            'status' => 'success',
            'is_favorite' => (bool) $validated['is_favorite'],
        ]);
    }

    public function createSavedMessages(Request $request)
    {
        $validated = $request->validate([
            'encrypted_device_keys' => 'required|array|min:1',
            'encrypted_device_keys.*.device_id' => 'required|integer|distinct|exists:chat_devices,id',
            'encrypted_device_keys.*.encrypted_key' => 'required|string|max:255',
            'encrypted_device_keys.*.nonce' => 'required|string|max:128',
        ]);

        $user = Auth::user();
        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $senderDevice = DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->where('device_uuid', $deviceUuid)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();
        abort_unless($senderDevice, 403, 'Устройство не зарегистрировано.');

        $devices = DB::table('chat_devices')
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->get(['id', 'public_key']);
        $expectedIds = $devices->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
        $submitted = collect($validated['encrypted_device_keys'])
            ->pluck('device_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();

        if ($expectedIds->isEmpty() || $expectedIds->all() !== $submitted->all()) {
            return response()->json(['status' => 'error', 'message' => 'Необходимо зашифровать ключ для каждого активного устройства.'], 422);
        }

        foreach ($validated['encrypted_device_keys'] as $keyData) {
            $encrypted = base64_decode($keyData['encrypted_key'], true);
            $nonce = base64_decode($keyData['nonce'], true);
            if ($encrypted === false || strlen($encrypted) !== 48 || $nonce === false || strlen($nonce) !== 24) {
                return response()->json(['status' => 'error', 'message' => 'Некорректный формат ключа устройства.'], 422);
            }
        }

        $chat = DB::transaction(function () use ($user, $validated, $devices, $senderDevice) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();

            $existing = Chat::where('type', 'saved')->where('initiator_id', $user->id)->first();
            if ($existing) return $existing;

            $chat = Chat::create([
                'name' => __('chats.saved_messages'),
                'type' => 'saved',
                'initiator_id' => $user->id,
            ]);

            $chat->users()->attach($user->id, ['role' => 'owner', 'joined_at' => now()]);

            DB::table('chat_key_epochs')->insert([
                'chat_id' => $chat->id,
                'current_epoch' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $payloadByDevice = collect($validated['encrypted_device_keys'])->keyBy(fn ($item) => (int) $item['device_id']);

            foreach ($devices as $device) {
                $keyData = $payloadByDevice->get((int) $device->id);
                ChatDeviceKey::create([
                    'chat_id' => $chat->id,
                    'key_epoch' => 1,
                    'user_id' => $user->id,
                    'device_id' => (int) $device->id,
                    'encrypted_key' => $keyData['encrypted_key'],
                    'nonce' => $keyData['nonce'],
                    'sender_public_key' => $senderDevice->public_key,
                ]);
            }

            return $chat;
        });

        return response()->json([
            'status' => 'success',
            'redirect_url' => route('chats.show', $chat->id),
        ]);
    }


    private function getUnreadMessagesCount($chats)
    {
        $userId = Auth::id();
        $counts = [];

        foreach ($chats as $chat) {
            if ($chat->users->contains($userId)) {
                $unread = $chat->messages()
                    ->whereHas('notifications', fn($q) => $q->where('user_id', $userId)->where('is_read', false))
                    ->count();
                $counts[$chat->id] = $unread;
            }
        }

        return $counts;
    }

    /**
     * Publish only the current user's unread count to their private channel.
     */
    private function broadcastUnreadCountForUser(int $userId, int $chatId): void
    {
        try {
            $unreadCount = DB::table('notifications')
                ->join('messages', 'messages.id', '=', 'notifications.message_id')
                ->where('notifications.user_id', $userId)
                ->where('notifications.is_read', false)
                ->where('messages.chat_id', $chatId)
                ->count();

            broadcast(new ChatUnreadCountUpdated(
                userId: $userId,
                chatId: $chatId,
                unreadCount: $unreadCount,
            ));
        } catch (\Throwable $exception) {
            Log::warning('Chat unread-count refresh broadcast failed', [
                'chat_id' => $chatId,
                'user_id' => $userId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function create(Request $request)
    {
        $currentUser = Auth::user();

        $users = User::with('profile')
            ->where('id', '!=', $currentUser->id)
            ->whereNotIn('id', [1, 2])
            ->get()
            ->map(fn($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->profile?->avatar_url ?? '/img/main/default-avatar.png',
            ]);

        $requestedUserId = (int) $request->query('user_id', 0);
        $preselectedUserId = $requestedUserId > 0
            && $requestedUserId !== (int) $currentUser->id
            && $users->contains(fn ($user) => (int) $user['id'] === $requestedUserId)
                ? $requestedUserId
                : null;

        return view('chats.create', compact('users', 'preselectedUserId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'chat_type' => 'required|string|in:group,personal,channel',
            'name' => 'required_if:chat_type,group|required_if:chat_type,channel|nullable|string|max:255',
            'users' => 'required|string|json',
            'sender_device_id' => 'required|uuid',
            'encrypted_device_keys' => 'required|array|min:2',
            'encrypted_device_keys.*.device_id' => 'required|integer|distinct|exists:chat_devices,id',
            'encrypted_device_keys.*.encrypted_key' => 'required|string|max:255',
            'encrypted_device_keys.*.nonce' => 'required|string|max:128',
        ]);

        $selectedUserIds = json_decode($validated['users'], true);
        if (!is_array($selectedUserIds) || !array_is_list($selectedUserIds)) {
            return response()->json(['status' => 'error', 'message' => 'Некорректный список участников чата.'], 422);
        }

        $selectedUserIds = collect($selectedUserIds)
            ->map(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false ? (int) $id : 0)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        $initiatorId = (int) Auth::id();
        $participantIds = $selectedUserIds->push($initiatorId)->unique()->sort()->values();

        if (
            ($validated['chat_type'] === 'personal' && $participantIds->count() !== 2)
            || ($validated['chat_type'] !== 'personal' && $participantIds->count() < 2)
        ) {
            return response()->json(['status' => 'error', 'message' => 'Выберите корректное количество участников.'], 422);
        }

        $existingUserIds = User::whereIn('id', $participantIds)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
        if ($existingUserIds->all() !== $participantIds->all()) {
            return response()->json(['status' => 'error', 'message' => 'Один или несколько участников не найдены.'], 422);
        }

        $submittedDeviceIds = collect($validated['encrypted_device_keys'])
            ->pluck('device_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
        if ($submittedDeviceIds->count() !== count($validated['encrypted_device_keys'])) {
            return response()->json(['status' => 'error', 'message' => 'Повторяется устройство в списке ключей.'], 422);
        }

        $activeDevices = DB::table('chat_devices')
            ->whereIn('user_id', $participantIds)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->get(['id', 'user_id', 'public_key']);
        $activeDeviceIds = $activeDevices->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();

        if ($activeDeviceIds->isEmpty() || $activeDeviceIds->all() !== $submittedDeviceIds->all()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Список ключей не совпадает с зарегистрированными устройствами участников. Попросите участников открыть Messenger и зарегистрировать устройства.',
            ], 422);
        }

        foreach ($validated['encrypted_device_keys'] as $keyData) {
            $encrypted = base64_decode($keyData['encrypted_key'], true);
            $nonce = base64_decode($keyData['nonce'], true);
            if ($encrypted === false || strlen($encrypted) !== 48 || $nonce === false || strlen($nonce) !== 24) {
                return response()->json(['status' => 'error', 'message' => 'Некорректный формат зашифрованного ключа устройства.'], 422);
            }
        }

        $senderDevice = DB::table('chat_devices')
            ->where('user_id', $initiatorId)
            ->where('device_uuid', $validated['sender_device_id'])
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();
        if (!$senderDevice || !$activeDeviceIds->contains((int) $senderDevice->id)) {
            return response()->json(['status' => 'error', 'message' => 'Текущее устройство не зарегистрировано.'], 403);
        }
        $senderPublicKey = $senderDevice->public_key;

        $chat = DB::transaction(function () use ($validated, $participantIds, $initiatorId, $activeDevices, $senderPublicKey) {
            $chat = Chat::create([
                'name' => $validated['chat_type'] === 'personal' ? '' : $validated['name'],
                'type' => $validated['chat_type'],
                'initiator_id' => $initiatorId,
            ]);

            $chat->users()->attach($participantIds->all(), ['role' => 'member', 'joined_at' => now()]);
            $chat->users()->updateExistingPivot($initiatorId, ['role' => 'owner', 'joined_at' => now()]);

            DB::table('chat_key_epochs')->insert([
                'chat_id' => $chat->id,
                'current_epoch' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $payloadByDevice = collect($validated['encrypted_device_keys'])->keyBy(fn ($item) => (int) $item['device_id']);
            foreach ($activeDevices as $device) {
                $keyData = $payloadByDevice->get((int) $device->id);
                ChatDeviceKey::create([
                    'chat_id' => $chat->id,
                    'key_epoch' => 1,
                    'user_id' => (int) $device->user_id,
                    'device_id' => (int) $device->id,
                    'encrypted_key' => $keyData['encrypted_key'],
                    'nonce' => $keyData['nonce'],
                    'sender_public_key' => $senderPublicKey,
                ]);
            }

            return $chat;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'chat_id' => (int) $chat->id,
            ], 201);
        }

        return redirect()->route('chats.show', $chat->id);
    }

    public function show(Request $request, $chatId)
    {
        $userId = Auth::id();

        $chat = Chat::with('users.profile')->findOrFail($chatId);

        $sidebarChats = Chat::with(['users.profile', 'topics'])
            ->withMax('messages', 'created_at')
            ->whereHas('users', fn($query) => $query->where('users.id', $userId))
            ->orderByDesc('messages_max_created_at')
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get();

        $sidebarUnread = $this->getUnreadMessagesCount($sidebarChats);

        // Не загружаем сообщения и их IPFS payload до проверки членства.
        abort_unless(
            $chat->users()->where('users.id', $userId)->exists(),
            403,
            'You are not a member of this chat'
        );

        $otherUser = $chat->type === 'personal'
            ? $chat->users->first(fn($user) => $user->id !== $userId)
            : null;

        $topics = $chat->topics()
            ->orderBy('created_at')
            ->get();

        $requestedTopicId = $request->query('topic_id');
        $initialTopicId = $requestedTopicId && $topics->contains(
            fn ($topic) => (int) $topic->id === (int) $requestedTopicId
        ) ? (int) $requestedTopicId : null;

        $currentMembership = $chat->users->firstWhere('id', $userId)?->pivot;
        $currentRole = $currentMembership?->role ?? 'member';
        $mutedUntil = $currentMembership?->muted_until;

        // Первоначально отображаем только последние 50 сообщений.
        // Более старые сообщения клиент сможет подгружать отдельными страницами.
        $messages = $chat->messages()
            ->with(['sender', 'attachments', 'reactions'])
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->reverse()
            ->values();

        $chat->setRelation('messages', $messages);

        $firstUnreadMessage = \App\Models\Notification::where('user_id', $userId)
            ->whereHas('message', fn($query) => $query->where('chat_id', $chatId))
            ->where('is_read', false)
            ->with('message')
            ->orderBy('created_at', 'asc')
            ->first();

        $firstUnreadMessageId = $firstUnreadMessage?->message?->id;

        // Удаляем только собственные уведомления после проверки доступа.
        \App\Models\Notification::whereHas(
            'message',
            fn($query) => $query->where('chat_id', $chatId)
        )
            ->where('user_id', $userId)
            ->delete();

        $this->broadcastUnreadCountForUser((int) $userId, (int) $chatId);

        return view('chats.show', compact(
            'chat',
            'otherUser',
            'firstUnreadMessageId',
            'topics',
            'initialTopicId',
            'currentRole',
            'mutedUntil',
            'sidebarChats',
            'sidebarUnread'
        ));
    }

    public function notificationsApi()
    {
        $user = Auth::user();
        $notifications = $user->notifications()
            ->where('is_read', false)
            ->with('message.chat', 'message.sender')
            ->latest()
            ->limit(100)
            ->get();

        return response()->json([
            'status' => 'success',
            'unread_count' => $notifications->count(),
            'notifications' => $notifications->map(function ($notification) {
                $message = $notification->message;
                $chat = $message?->chat;

                return [
                    'id' => (int) $notification->id,
                    'message_id' => $message?->id ? (int) $message->id : null,
                    'chat_id' => $chat?->id ? (int) $chat->id : null,
                    'chat_name' => $chat ? $chat->getChatNameForUser((int) Auth::id()) : null,
                    'sender_name' => $message?->sender?->name,
                    'created_at' => $notification->created_at,
                ];
            })->values(),
        ]);
    }

    public function markAsReadApi(int $notificationId)
    {
        $notification = Auth::user()->notifications()->findOrFail($notificationId);
        $chatId = (int) ($notification->message?->chat_id ?? 0);
        $userId = (int) Auth::id();
        $notification->delete();

        if ($chatId > 0) {
            $this->broadcastUnreadCountForUser($userId, $chatId);
        }

        return response()->json(['status' => 'success']);
    }

    public function notifications()
    {
        $user = Auth::user();
        $notifications = $user->notifications()
            ->where('is_read', false)
            ->with('message.chat')
            ->get();

        $grouped = $notifications->groupBy(fn($n) => $n->message?->chat_id);
        $uniqueChats = collect();

        foreach ($grouped as $chatId => $group) {
            if ($chatId && $chat = $group->first()?->message?->chat) {
                $unreadCount = $chat->messages()
                    ->whereHas('notifications', fn($q) => $q->where('user_id', $user->id)->where('is_read', false))
                    ->count();
                $uniqueChats->push(['chat' => $chat, 'unread_count' => $unreadCount]);
            }
        }

        return view('chats.notifications', compact('uniqueChats'));
    }

    public function markAsRead($notificationId)
    {
        $notification = Auth::user()->notifications()->findOrFail($notificationId);
        $chatId = (int) ($notification->message?->chat_id ?? 0);
        $userId = (int) Auth::id();
        $notification->delete();

        if ($chatId > 0) {
            $this->broadcastUnreadCountForUser($userId, $chatId);
        }

        return redirect()->back();
    }

    public function createWithUser($userId)
    {
        $otherUser = User::whereKey($userId)
            ->whereNotIn('id', [1, 2])
            ->firstOrFail();

        abort_if((int) $otherUser->id === (int) Auth::id(), 422);

        $chat = $this->findPersonalChatWithUser((int) $otherUser->id);

        if ($chat) {
            return redirect()->route('chats.show', $chat->id);
        }

        // A new personal chat must be created by the browser after it generates
        // and encrypts the shared chat key for both participants.
        return redirect()->route('chats.create', ['user_id' => $otherUser->id]);
    }

    public function createOrOpen(Request $request, $userId)
    {
        $otherUser = User::whereKey($userId)
            ->whereNotIn('id', [1, 2])
            ->firstOrFail();

        abort_if((int) $otherUser->id === (int) Auth::id(), 422);

        $chat = $this->findPersonalChatWithUser((int) $otherUser->id);
        $redirectUrl = $chat
            ? route('chats.show', $chat->id)
            : route('chats.create', ['user_id' => $otherUser->id]);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $chat ? 'success' : 'setup_required',
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect()->to($redirectUrl);
    }

    private function findPersonalChatWithUser(int $otherUserId): ?Chat
    {
        $participantIds = [(int) Auth::id(), $otherUserId];

        return Chat::where('type', 'personal')
            ->whereHas('users', fn ($query) => $query->where('users.id', $participantIds[0]))
            ->whereHas('users', fn ($query) => $query->where('users.id', $participantIds[1]))
            ->whereDoesntHave('users', fn ($query) => $query->whereNotIn('users.id', $participantIds))
            ->first();
    }

    public function myKey(Request $request, $chatId)
    {
        $userId = (int) auth()->id();
        $chat = Chat::findOrFail($chatId);

        abort_unless(
            $chat->users()->where('users.id', $userId)->exists(),
            403,
            'You are not a member of this chat'
        );

        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        if ($deviceUuid !== '') {
            $device = DB::table('chat_devices')
                ->where('user_id', $userId)
                ->where('device_uuid', $deviceUuid)
                ->whereNull('revoked_at')
                ->first();

            abort_unless($device, 403, 'Устройство не зарегистрировано или доступ отозван.');

            $currentEpoch = (int) (DB::table('chat_key_epochs')->where('chat_id', $chatId)->value('current_epoch') ?: 1);
            $deviceKeys = DB::table('chat_device_keys')
                ->where('chat_id', $chatId)
                ->where('user_id', $userId)
                ->where('device_id', $device->id)
                ->orderBy('key_epoch')
                ->get();

            $deviceKey = $deviceKeys->firstWhere('key_epoch', $currentEpoch);
            if ($deviceKey) {
                DB::table('chat_devices')->where('id', $device->id)->update(['last_seen_at' => now()]);
                $keyEpochs = $deviceKeys->map(fn ($key) => [
                    'key_epoch' => (int) $key->key_epoch,
                    'encrypted_key' => $key->encrypted_key,
                    'nonce' => $key->nonce,
                    'initiator_public_key' => $key->sender_public_key,
                    'key_scope' => 'device',
                ])->values();

                // Legacy epoch-one envelopes remain account-key encrypted. Keep
                // them available to new browsers after a device-key rotation.
                if (!$keyEpochs->contains(fn ($key) => (int) $key['key_epoch'] === 1)) {
                    $legacyKey = DB::table('chat_member_keys')
                        ->where('chat_id', $chatId)
                        ->where('user_id', $userId)
                        ->first();

                    if ($legacyKey) {
                        $chat->loadMissing('initiator.profile');
                        $legacySenderPublicKey = $legacyKey->sender_public_key
                            ?: $chat->initiator?->profile?->public_key;

                        if ($legacySenderPublicKey) {
                            $keyEpochs->prepend([
                                'key_epoch' => 1,
                                'encrypted_key' => $legacyKey->encrypted_key,
                                'nonce' => $legacyKey->nonce,
                                'initiator_public_key' => $legacySenderPublicKey,
                                'key_scope' => 'account',
                            ]);
                        }
                    }
                }

                return response()->json([
                    'encrypted_key' => $deviceKey->encrypted_key,
                    'nonce' => $deviceKey->nonce,
                    'initiator_public_key' => $deviceKey->sender_public_key,
                    'key_scope' => 'device',
                    'device_id' => $deviceUuid,
                    'key_epoch' => $currentEpoch,
                    'key_epochs' => $keyEpochs,
                ]);
            }
        }

        // Compatibility only for chats created before per-device envelopes.
        // Newly created chats never receive this account-wide fallback key.
        $record = DB::table('chat_member_keys')
            ->where('chat_id', $chatId)
            ->where('user_id', $userId)
            ->first();

        if (!$record) {
            return response()->json(['error' => 'Encrypted key for this device was not found'], 404);
        }

        $chat->load('initiator.profile');
        $initiatorPublicKey = $chat->initiator?->profile?->public_key;
        $keySenderPublicKey = $record->sender_public_key ?: $initiatorPublicKey;

        if (!$keySenderPublicKey) {
            Log::error("Публичный ключ отправителя ключа чата отсутствует", [
                'chat_id' => $chatId,
                'initiator_id' => $chat->initiator_id,
            ]);
            return response()->json(['error' => 'Chat key sender public key missing'], 500);
        }

        return response()->json([
            'encrypted_key' => $record->encrypted_key,
            'nonce' => $record->nonce,
            'initiator_public_key' => $keySenderPublicKey,
            'key_scope' => 'account',
            'key_epoch' => 1,
            'key_epochs' => [[
                'key_epoch' => 1,
                'encrypted_key' => $record->encrypted_key,
                'nonce' => $record->nonce,
                'initiator_public_key' => $keySenderPublicKey,
            ]],
        ]);
    }

    public function addParticipant(Request $request, Chat $chat)
    {
        abort_if(
            DB::table('chat_key_epochs')->where('chat_id', $chat->id)->where('rotation_required', true)->exists(),
            423,
            'Сначала завершите ротацию ключей чата.'
        );

        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'key_epoch' => 'nullable|integer|min:1',
            'encrypted_device_keys' => 'required|array|min:1',
            'encrypted_device_keys.*.device_id' => 'required|integer|distinct|exists:chat_devices,id',
            'encrypted_device_keys.*.encrypted_key' => 'required|string|max:255',
            'encrypted_device_keys.*.nonce' => 'required|string|max:128',
        ]);

        $actor = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        if (!$actor || !in_array($actor->role ?? 'member', ['owner', 'admin'], true)) {
            abort(403);
        }

        if (in_array($chat->type, ['personal', 'saved'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Personal chats cannot have extra participants'], 422);
        }

        $senderDeviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');
        $senderDevice = DB::table('chat_devices')
            ->where('user_id', Auth::id())
            ->where('device_uuid', $senderDeviceUuid)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->first();
        if (!$senderDevice) {
            return response()->json(['status' => 'error', 'message' => 'Текущее устройство не зарегистрировано.'], 403);
        }
        $senderPublicKey = $senderDevice->public_key;

        $userId = (int) $validated['user_id'];
        if ($chat->users()->where('users.id', $userId)->exists()) {
            return response()->json(['status' => 'error', 'message' => 'User is already a participant'], 409);
        }

        $devices = DB::table('chat_devices')
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->whereNotNull('public_key')
            ->get(['id', 'public_key']);
        $expectedIds = $devices->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
        $submitted = collect($validated['encrypted_device_keys'])
            ->pluck('device_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();

        if ($expectedIds->isEmpty() || $expectedIds->all() !== $submitted->all()) {
            return response()->json([
                'status' => 'error',
                'message' => 'У участника нет зарегистрированных устройств или список ключей устарел. Попросите его открыть Messenger.',
            ], 422);
        }

        foreach ($validated['encrypted_device_keys'] as $keyData) {
            $encrypted = base64_decode($keyData['encrypted_key'], true);
            $nonce = base64_decode($keyData['nonce'], true);
            if ($encrypted === false || strlen($encrypted) !== 48 || $nonce === false || strlen($nonce) !== 24) {
                return response()->json(['status' => 'error', 'message' => 'Некорректный формат ключа устройства.'], 422);
            }
        }

        $result = DB::transaction(function () use ($chat, $userId, $validated, $devices, $senderPublicKey) {
            $lockedChat = DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first(['id', 'messenger_sync_sequence']);
            $epoch = DB::table('chat_key_epochs')->where('chat_id', $chat->id)->lockForUpdate()->first();

            if (!$epoch) {
                DB::table('chat_key_epochs')->insert([
                    'chat_id' => $chat->id,
                    'current_epoch' => 1,
                    'rotation_required' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $epoch = (object) ['current_epoch' => 1, 'rotation_required' => false];
            }

            $currentEpoch = (int) $epoch->current_epoch;
            if ($epoch->rotation_required) return ['write_blocked' => 'rotation'];
            if ($currentEpoch !== (int) ($validated['key_epoch'] ?? 1)) return ['write_blocked' => 'stale_epoch'];

            $chat->users()->attach($userId, [
                'role' => 'member',
                'joined_at' => now(),
                // New members may read the join event and later events, never earlier history.
                'sync_joined_sequence' => (int) ($lockedChat->messenger_sync_sequence ?? 0),
            ]);
            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $chat->id,
                'chat.member_changed',
                (int) Auth::id(),
                $userId,
                ['action' => 'added', 'role' => 'member']
            );
            $payloadByDevice = collect($validated['encrypted_device_keys'])->keyBy(fn ($item) => (int) $item['device_id']);

            foreach ($devices as $device) {
                $keyData = $payloadByDevice->get((int) $device->id);
                ChatDeviceKey::create([
                    'chat_id' => $chat->id,
                    'key_epoch' => $currentEpoch,
                    'user_id' => $userId,
                    'device_id' => (int) $device->id,
                    'encrypted_key' => $keyData['encrypted_key'],
                    'nonce' => $keyData['nonce'],
                    'sender_public_key' => $senderPublicKey,
                ]);
            }

            return null;
        });

        if (is_array($result) && isset($result['write_blocked'])) {
            $rotationPending = $result['write_blocked'] === 'rotation';
            return response()->json([
                'status' => 'error',
                'message' => $rotationPending
                    ? 'Сначала завершите ротацию ключей чата.'
                    : 'Версия ключа чата изменилась. Обновите страницу и повторите добавление участника.',
            ], $rotationPending ? 423 : 409);
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Исключение участника. Администратор не может исключить владельца
     * или другого администратора.
     */
    public function removeParticipant(Chat $chat, User $user)
    {
        if (in_array($chat->type, ['personal', 'saved'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Personal chat participants cannot be managed'], 422);
        }

        $actor = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        $target = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', $user->id)
            ->first();

        if (!$actor || !$target || !in_array($actor->role ?? 'member', ['owner', 'admin'], true)) {
            abort(403);
        }

        if (($target->role ?? 'member') === 'owner') {
            return response()->json(['status' => 'error', 'message' => 'The owner cannot be removed'], 422);
        }

        if (($actor->role ?? 'member') === 'admin' && ($target->role ?? 'member') === 'admin') {
            abort(403);
        }

        DB::transaction(function () use ($chat, $user, $target) {
            DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first();
            $epoch = DB::table('chat_key_epochs')->where('chat_id', $chat->id)->lockForUpdate()->first();

            if (!$epoch) {
                DB::table('chat_key_epochs')->insert([
                    'chat_id' => $chat->id,
                    'current_epoch' => 1,
                    'rotation_required' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('chat_key_epochs')->where('chat_id', $chat->id)->update([
                    'rotation_required' => true,
                    'updated_at' => now(),
                ]);
            }

            ChatMemberKey::where('chat_id', $chat->id)
                ->where('user_id', $user->id)
                ->delete();

            ChatDeviceKey::where('chat_id', $chat->id)
                ->where('user_id', $user->id)
                ->delete();

            $chat->users()->detach($user->id);
            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $chat->id,
                'chat.member_changed',
                (int) Auth::id(),
                (int) $user->id,
                ['action' => 'removed', 'role' => (string) ($target->role ?? 'member')]
            );
        });

        return response()->json([
            'status' => 'success',
            'rotation_required' => true,
            'message' => 'Участник удалён. Обновите ключи чата на странице управления устройствами перед следующей отправкой.',
        ]);
    }

    /**
     * Назначение администратора или модератора доступно только владельцу.
     */
    public function updateParticipantRole(Request $request, Chat $chat, User $user)
    {
        if (in_array($chat->type, ['personal', 'saved'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Personal chat roles cannot be changed'], 422);
        }

        $validated = $request->validate([
            'role' => 'required|string|in:admin,moderator,member',
        ]);

        $actor = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        $target = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', $user->id)
            ->first();

        if (!$actor || ($actor->role ?? 'member') !== 'owner' || !$target) {
            abort(403);
        }

        if (($target->role ?? 'member') === 'owner') {
            return response()->json(['status' => 'error', 'message' => 'The owner role cannot be changed'], 422);
        }

        DB::transaction(function () use ($chat, $user, $validated) {
            DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first();

            $lockedActor = DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', Auth::id())
                ->lockForUpdate()
                ->first();
            $lockedTarget = DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $lockedActor && ($lockedActor->role ?? 'member') === 'owner'
                && $lockedTarget && ($lockedTarget->role ?? 'member') !== 'owner',
                403
            );

            DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', $user->id)
                ->update(['role' => $validated['role']]);

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $chat->id,
                'chat.member_changed',
                (int) Auth::id(),
                (int) $user->id,
                ['action' => 'role_changed', 'role' => $validated['role']]
            );
        });

        return response()->json(['status' => 'success', 'role' => $validated['role']]);
    }

    /**
     * Настройка персонального отключения уведомлений для участника чата.
     * duration: 60, 480, 1440, 10080 или 43200 минут; null — включить уведомления.
     */
    public function updateMute(Request $request, Chat $chat)
    {
        $validated = $request->validate([
            'duration' => 'present|nullable|integer|in:60,480,1440,10080,43200',
        ]);

        $membership = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        abort_unless($membership, 403);

        $mutedUntil = isset($validated['duration'])
            ? now()->addMinutes((int) $validated['duration'])
            : null;

        DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->update(['muted_until' => $mutedUntil]);

        return response()->json([
            'status' => 'success',
            'muted_until' => $mutedUntil?->toIso8601String(),
        ]);
    }

    /**
     * Возвращает список участников чата для подсказок @упоминаний.
     */
    public function mentionUsers(Chat $chat)
    {
        abort_unless(
            $chat->users()->where('users.id', Auth::id())->exists(),
            403
        );

        $users = $chat->users()
            ->where('users.id', '!=', Auth::id())
            ->with('profile')
            ->get(['users.id', 'users.name']);

        return response()->json($users->map(fn($user) => [
            'id' => $user->id,
            'name' => $user->name,
            'nickname' => $user->profile?->nickname,
        ])->values());
    }

    /**
     * Создание темы внутри группового чата или канала.
     */
    public function createTopic(Request $request, Chat $chat)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:2000',
        ]);

        $actor = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        if (
            !$actor
            || !in_array($actor->role ?? 'member', ['owner', 'admin', 'moderator'], true)
            || $chat->type === 'personal'
        ) {
            abort(403);
        }

        $topic = DB::transaction(function () use ($chat, $validated) {
            DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first();

            $lockedActor = DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', Auth::id())
                ->lockForUpdate()
                ->first();
            abort_unless(
                $lockedActor
                && in_array($lockedActor->role ?? 'member', ['owner', 'admin', 'moderator'], true)
                && $chat->type !== 'personal',
                403
            );

            $topic = $chat->topics()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'created_by' => Auth::id(),
            ]);

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $chat->id,
                'chat.topic_changed',
                (int) Auth::id(),
                (int) $topic->id,
                ['action' => 'created']
            );

            return $topic;
        });

        return response()->json([
            'status' => 'success',
            'topic' => $topic,
        ], 201);
    }

}