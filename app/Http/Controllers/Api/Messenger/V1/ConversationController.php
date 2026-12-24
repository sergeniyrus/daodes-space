<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    /**
     * Return conversation metadata only. Message payloads remain encrypted in IPFS
     * and are fetched through the existing MessageController endpoint.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'string', 'in:all,groups,channels,private,unread,favorites'],
            'cursor' => ['nullable', 'integer', 'min:0'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $userId = (int) $request->user()->id;
        $filter = $validated['filter'] ?? 'all';
        $query = Chat::query()
            ->with(['users.profile', 'latestMessage.sender'])
            ->withMax('messages', 'created_at')
            ->whereHas('users', fn ($users) => $users->where('users.id', $userId));

        if (!empty($validated['q'])) {
            $search = trim($validated['q']);
            $query->where(function ($nested) use ($search) {
                $nested->where('name', 'like', '%' . $search . '%')
                    ->orWhereHas('users', fn ($users) => $users
                        ->where('users.id', '!=', auth()->id())
                        ->where('users.name', 'like', '%' . $search . '%'));
            });
        }

        if ($filter === 'groups') $query->where('type', 'group');
        if ($filter === 'channels') $query->where('type', 'channel');
        if ($filter === 'private') $query->whereIn('type', ['personal', 'saved']);
        if ($filter === 'favorites') {
            $query->whereHas('users', fn ($users) => $users
                ->where('users.id', $userId)
                ->where('chat_user.is_favorite', true));
        }
        if ($filter === 'unread') {
            $query->whereHas('messages', fn ($messages) => $messages->whereHas('notifications', fn ($notifications) => $notifications
                ->where('user_id', $userId)
                ->where('is_read', false)));
        }

        $perPage = (int) ($validated['per_page'] ?? 50);
        $page = max(1, (int) ($validated['cursor'] ?? 1));
        $paginator = $query
            ->orderByDesc('messages_max_created_at')
            ->orderByDesc('updated_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(function (Chat $chat) use ($userId) {
            $latest = $chat->latestMessage;

            return [
                'id' => (int) $chat->id,
                'type' => $chat->type,
                'name' => $chat->getChatNameForUser($userId),
                'updated_at' => $chat->updated_at?->toISOString(),
                'unread_count' => (int) $chat->unreadMessagesCount($userId),
                'is_favorite' => (bool) ($chat->users->firstWhere('id', $userId)?->pivot?->is_favorite ?? false),
                'folder_id' => $chat->users->firstWhere('id', $userId)?->pivot?->folder_id,
                'participants' => $chat->users->map(fn ($user) => [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'nickname' => $user->profile?->nickname,
                    'avatar_url' => $user->profile?->avatar_url,
                    'role' => $user->pivot?->role,
                ])->values(),
                'latest_message' => $latest ? [
                    'id' => (int) $latest->id,
                    'sender_id' => (int) $latest->sender_id,
                    'sender_name' => $latest->sender?->name,
                    'message_type' => $latest->message_type,
                    'key_epoch' => (int) ($latest->key_epoch ?? 1),
                    'created_at' => $latest->created_at?->toISOString(),
                ] : null,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'data' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function show(Request $request, Chat $chat): JsonResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless(
            $chat->users()->where('users.id', $userId)->exists(),
            403,
            'Вы не состоите в этом чате.'
        );

        $chat->load(['users.profile', 'topics']);
        $membership = $chat->users->firstWhere('id', $userId)?->pivot;
        $epoch = DB::table('chat_key_epochs')->where('chat_id', $chat->id)->first();

        return response()->json([
            'status' => 'success',
            'conversation' => [
                'id' => (int) $chat->id,
                'type' => $chat->type,
                'name' => $chat->getChatNameForUser($userId),
                'current_role' => $membership?->role ?? 'member',
                'muted_until' => $membership?->muted_until,
                'allow_copy_messages' => (bool) ($chat->allow_copy_messages ?? true),
                'allow_forward_messages' => (bool) ($chat->allow_forward_messages ?? true),
                'allow_admin_photo' => (bool) ($chat->allow_admin_photo ?? false),
                'allow_moderator_photo' => (bool) ($chat->allow_moderator_photo ?? false),
                'allow_admin_stories' => (bool) ($chat->allow_admin_stories ?? false),
                'allow_moderator_stories' => (bool) ($chat->allow_moderator_stories ?? false),
                'current_epoch' => (int) ($epoch?->current_epoch ?? 1),
                'rotation_required' => (bool) ($epoch?->rotation_required ?? false),
                'participants' => $chat->users->map(fn ($user) => [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'nickname' => $user->profile?->nickname,
                    'avatar_url' => $user->profile?->avatar_url,
                    'role' => $user->pivot?->role,
                ])->values(),
                'topics' => $chat->topics->map(fn ($topic) => [
                    'id' => (int) $topic->id,
                    'name' => $topic->name,
                    'created_at' => $topic->created_at?->toISOString(),
                ])->values(),
            ],
        ]);
    }
}
