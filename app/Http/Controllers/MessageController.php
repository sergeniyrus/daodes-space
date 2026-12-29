<?php
// app/Http/Controllers/MessageController.php

namespace App\Http\Controllers;

use App\Events\ChatMessageCreated;
use App\Events\ChatUnreadCountUpdated;
use App\Models\Message;
use App\Models\ChatUpload;
use App\Models\MessageAttachment;
use App\Models\MessageReaction;
use App\Models\Chat;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use App\Jobs\SendMessengerMessagePush;
use App\Services\TelegramNotifier;
use App\Services\IPFSService;

class MessageController extends Controller
{

    private const SAFE_ATTACHMENT_EXTENSIONS = [
        'pdf', 'txt', 'md', 'markdown', 'rtf', 'csv', 'tsv', 'log',
        'json', 'jsonl', 'xml', 'yaml', 'yml', 'toml', 'ini', 'cfg', 'conf',
        'sql', 'patch', 'diff', 'ipynb', 'tex', 'bib',
        'apk', 'aab', 'apks', 'xapk', 'ipa', 'jar', 'war', 'ear',
        'deb', 'rpm', 'appimage', 'dmg', 'pkg',
        'msix', 'appx', 'msixbundle', 'appxbundle',
        'doc', 'docx', 'odt', 'ott', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp',
        'epub', 'mobi', 'azw', 'azw3',
        'zip', '7z', 'rar', 'tar', 'gz', 'bz2', 'xz', 'zst', 'lz4',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'tif', 'tiff',
        'heic', 'heif', 'ico',
        'mp3', 'wav', 'ogg', 'oga', 'opus', 'm4a', 'aac', 'flac', 'aiff', 'aif',
        'mp4', 'm4v', 'mov', 'mkv', 'webm', 'avi', 'mpeg', 'mpg', '3gp', '3g2',
        'mts', 'm2ts',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
        'blend', 'obj', 'stl', 'gltf', 'glb', 'fbx', 'dae',
        'dwg', 'dxf', 'step', 'stp', 'iges', 'igs',
        'psd', 'ai', 'eps', 'indd', 'sketch', 'fig', 'xd', 'xcf', 'kra',
        'vsdx', 'vsd', 'drawio',
        'java', 'kt', 'kts', 'c', 'h', 'cpp', 'hpp', 'cs', 'go', 'rs',
        'rb', 'swift', 'dart', 'vue', 'jsx', 'tsx', 'css', 'scss', 'less',
        'gradle', 'properties', 'ts',
    ];

    private const BLOCKED_ATTACHMENT_EXTENSIONS = [
        'exe', 'com', 'scr', 'msi', 'msp', 'dll', 'so', 'dylib', 'sys', 'drv',
        'bat', 'cmd', 'ps1', 'psm1', 'vbs', 'vbe', 'js', 'jse', 'mjs', 'cjs',
        'hta', 'wsf', 'wsh', 'sh', 'bash', 'zsh', 'fish',
        'php', 'phtml', 'phar', 'asp', 'aspx', 'jsp', 'cgi',
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'xsl', 'xslt',
        'class', 'app',
        'iso', 'img', 'vhd', 'vhdx',
        'reg', 'lnk', 'url', 'desktop', 'crx', 'xpi',
        'docm', 'dotm', 'xlsm', 'xlam', 'pptm', 'ppsm',
    ];

    private function isSafeAttachmentName(string $name): bool
    {
        $name = trim($name);

        if (
            $name === ''
            || mb_strlen($name) > 255
            || str_contains($name, '/')
            || str_contains($name, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $name)
        ) {
            return false;
        }

        $parts = explode('.', strtolower($name));
        $extension = array_pop($parts);

        return in_array($extension, self::SAFE_ATTACHMENT_EXTENSIONS, true)
            && count(array_intersect($parts, self::BLOCKED_ATTACHMENT_EXTENSIONS)) === 0;
    }


    /**
     * TTL кэша для списка сообщений (в секундах)
     * Короткий TTL для активной переписки и быстрой синхронизации
     */
    private const MESSAGES_CACHE_TTL = 3;

    /**
     * TTL кэша для превью ответа
     */
    private const REPLY_INFO_CACHE_TTL = 60;

    /**
     * Получение списка сообщений чата
     * Кэшируем метаданные в Redis, контент тянем из IPFS
     */
    public function index(Chat $chat)
    {
        if (!$chat->users()->where('user_id', auth()->id())->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        $lastId = (int) request('last_id', 0);
        $beforeId = (int) request('before_id', 0);
        $topicId = (int) request('topic_id', 0);

        if ($topicId > 0 && !$chat->topics()->whereKey($topicId)->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Topic not found'], 404);
        }

        // Ключ кэша учитывает тему и направление пагинации.
        $cacheKey = "chat:{$chat->id}:messages:{$topicId}:{$lastId}:{$beforeId}";

        // Получаем метаданные из кэша или из БД
        $messagesMeta = Cache::remember($cacheKey, self::MESSAGES_CACHE_TTL, function () use ($chat, $lastId, $beforeId, $topicId) {
            $messageQuery = $chat->messages()
                ->when($topicId > 0, fn($query) => $query->where('topic_id', $topicId))
                ->with([
                    'sender:id,name',
                    'attachments:id,message_id,ipfs_cid,media_type,byte_size,position',
                    'reactions:id,message_id,user_id,reaction,created_at',
                    'mentions:id,message_id,user_id',
                ]);

            if ($beforeId > 0) {
                // Подгружаем предыдущую страницу истории при прокрутке вверх.
                $newMessages = $messageQuery
                    ->where('id', '<', $beforeId)
                    ->orderByDesc('id')
                    ->limit(50)
                    ->get()
                    ->reverse()
                    ->values();
            } elseif ($lastId > 0) {
                $newMessages = $messageQuery
                    ->where('id', '>', $lastId)
                    ->orderBy('id', 'asc')
                    ->limit(100)
                    ->get();
            } else {
                // Начальная загрузка: последние 50 сообщений, а не вся история чата.
                $newMessages = $messageQuery
                    ->orderByDesc('id')
                    ->limit(50)
                    ->get()
                    ->reverse()
                    ->values();
            }

            return $newMessages;
        });

        // Изменённые сообщения запрашиваем отдельно по курсору клиента.
        // Это не позволяет повторно отдавать одни и те же правки из кэша
        // при каждом цикле polling и повторно обращаться к IPFS.
        $editedSince = request('edited_since');
        if ($beforeId === 0 && $editedSince && strtotime($editedSince) !== false) {
            $editedMessages = $chat->messages()
                ->when($topicId > 0, fn($query) => $query->where('topic_id', $topicId))
                ->where('edited_at', 1)
                ->where('updated_at', '>', \Illuminate\Support\Carbon::parse($editedSince))
                ->with([
                    'sender:id,name',
                    'attachments:id,message_id,ipfs_cid,media_type,byte_size,position',
                    'reactions:id,message_id,user_id,reaction,created_at',
                    'mentions:id,message_id,user_id',
                ])
                ->get();

            $messagesMeta = $messagesMeta->keyBy('id')
                ->merge($editedMessages->keyBy('id'))
                ->values()
                ->sortBy('id')
                ->values();
        }

        // Refresh exact changed messages from the durable journal, independent of clock drift.
        $changedIds = request()->validate([
            'changed_ids' => ['sometimes', 'array', 'max:500'],
            'changed_ids.*' => ['integer', 'min:1'],
        ])['changed_ids'] ?? [];
        $changedIds = array_values(array_unique(array_map('intval', $changedIds)));

        if ($beforeId === 0 && $changedIds) {
            $changedMessages = $chat->messages()
                ->when($topicId > 0, fn ($query) => $query->where('topic_id', $topicId))
                ->whereIn('id', $changedIds)
                ->with([
                    'sender:id,name',
                    'attachments:id,message_id,ipfs_cid,media_type,byte_size,position',
                    'reactions:id,message_id,user_id,reaction,created_at',
                    'mentions:id,message_id,user_id',
                ])
                ->get();

            $changedIdLookup = array_fill_keys($changedIds, true);
            $messagesMeta = $messagesMeta
                ->reject(fn ($message) => isset($changedIdLookup[(int) $message->id]))
                ->merge($changedMessages)
                ->sortBy('id')
                ->values();
        }

        // Дополнительно проверяем новые реакции на собственные сообщения.
        // Этот запрос не использует кэш, чтобы реакция отображалась в текущем polling.
        $activitySince = request('activity_since');
        if ($activitySince && strtotime($activitySince) !== false) {
            $activitySince = \Illuminate\Support\Carbon::parse($activitySince);

            $existingMessageIds = $messagesMeta->pluck('id')->all();

            $reactionActivity = $chat->messages()
                ->whereNotIn('id', $existingMessageIds)
                ->where('sender_id', auth()->id())
                ->when($topicId > 0, fn($query) => $query->where('topic_id', $topicId))
                ->whereHas('reactions', function ($query) use ($activitySince) {
                    $query->where('created_at', '>=', $activitySince)
                        ->where('user_id', '!=', auth()->id());
                })
                ->with([
                    'sender:id,name',
                    'attachments:id,message_id,ipfs_cid,media_type,byte_size,position',
                    'reactions:id,message_id,user_id,reaction,created_at',
                    'mentions:id,message_id,user_id',
                ])
                ->get();

            $reactionActivity->each(fn($message) => $message->setAttribute('activity_only', true));

            $messagesMeta = $messagesMeta->merge($reactionActivity)
                ->unique('id')
                ->sortBy('id')
                ->values();
        }

        // Expiration is enforced after all cached, edited and activity rows are merged.
        $messagesMeta = $messagesMeta->filter(fn ($message) => !$message->expires_at || $message->expires_at->isFuture())->values();

        $attachmentIds = $messagesMeta->flatMap(fn ($message) => $message->attachments->pluck('id'))->unique()->values();
        $viewedAttachmentIds = $attachmentIds->isEmpty()
            ? collect()
            : DB::table('message_attachment_views')
                ->where('user_id', Auth::id())
                ->whereIn('attachment_id', $attachmentIds)
                ->pluck('attachment_id');

        // Получаем отсутствующие IPFS payload параллельно, ограничивая нагрузку
        // на gateway десятью одновременными запросами.
        $ipfsPayloads = [];
        $pendingMessages = $messagesMeta->filter(function ($message) {
            return !(bool) ($message->activity_only ?? false)
                && $message->ipfs_cid
                && !Cache::has("ipfs:message:{$message->ipfs_cid}");
        });

        if ($pendingMessages->isNotEmpty()) {
            $ipfsClient = new \GuzzleHttp\Client([
                'base_uri' => rtrim(config('services.ipfs.gateway', 'https://daodes.space'), '/'),
                'connect_timeout' => 3.0,
                'timeout' => 10.0,
            ]);

            $requests = function () use ($pendingMessages, $ipfsClient) {
                foreach ($pendingMessages as $message) {
                    yield $message->id => function () use ($ipfsClient, $message) {
                        return $ipfsClient->getAsync("/ipfs/{$message->ipfs_cid}");
                    };
                }
            };

            $pool = new \GuzzleHttp\Pool($ipfsClient, $requests(), [
                'concurrency' => 10,
                'fulfilled' => function ($response, $messageId) use (&$ipfsPayloads, $pendingMessages) {
                    $payload = $response->getBody()->getContents();
                    $message = $pendingMessages->firstWhere('id', $messageId);

                    if ($message) {
                        Cache::put("ipfs:message:{$message->ipfs_cid}", $payload, now()->addDays(7));
                    }

                    $ipfsPayloads[$messageId] = $payload;
                },
                'rejected' => function ($reason, $messageId) use (&$ipfsPayloads, $pendingMessages) {
                    $message = $pendingMessages->firstWhere('id', $messageId);
                    Log::error('IPFS fetch error', [
                        'message_id' => $messageId,
                        'cid' => $message?->ipfs_cid,
                        'error' => (string) $reason,
                    ]);
                    $ipfsPayloads[$messageId] = '[Ошибка загрузки]';
                },
            ]);

            $pool->promise()->wait();
        }

        // Кэшированные payload читаются из Cache; новые уже загружены параллельно.
        $messages = $messagesMeta->map(function ($msg) use ($ipfsPayloads, $viewedAttachmentIds) {
            $activityOnly = (bool) ($msg->activity_only ?? false);
            $payload = null;

            if (!$activityOnly) {
                try {
                    $payload = $ipfsPayloads[$msg->id] ?? $msg->getMessageFromIPFS($msg->ipfs_cid);
                } catch (\Exception $e) {
                    Log::error("Failed to load message {$msg->id} from IPFS: " . $e->getMessage());
                    $payload = $msg->ipfs_cid; // fallback — возвращаем сам CID
                }
            }

            return [
                'id' => $msg->id,
                'activity_only' => $activityOnly,
                'sender' => [
                    'id' => $msg->sender->id,
                    'name' => $msg->sender->name,
                ],
                'message' => $payload,
                'ipfs_cid' => $msg->ipfs_cid,
                'reply_to_message_id' => $msg->reply_to_message_id,
                'topic_id' => $msg->topic_id,
                'message_type' => $msg->message_type ?? 'text',
                'key_epoch' => (int) ($msg->key_epoch ?: 1),
                'view_once' => (bool) $msg->view_once,
                'attachments' => $msg->attachments->map(fn($attachment) => [
                    'id' => $attachment->id,
                    'media_type' => $attachment->media_type,
                    'byte_size' => $attachment->byte_size,
                    'position' => $attachment->position,
                    'view_once' => (bool) $msg->view_once,
                    'viewed_by_me' => $viewedAttachmentIds->contains($attachment->id),
                ])->values(),
                'reactions' => $msg->reactions->map(fn($reaction) => [
                    'user_id' => $reaction->user_id,
                    'reaction' => $reaction->reaction,
                    'created_at' => $reaction->created_at?->toIso8601String(),
                ])->values(),
                'mentions' => $msg->mentions->pluck('user_id')->values(),
                'created_at' => $msg->created_at->toIso8601String(),
                'expires_at' => $msg->expires_at?->toIso8601String(),
                'is_edited' => $msg->edited_at == 1,
            ];
        })->sortBy('id')->values();

        return response()->json($messages);
    }

    /**
     * Отправка нового сообщения
     */
    public function store(Request $request, Chat $chat)
    {
        $membership = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        if (!$membership) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        if (DB::table('chat_key_epochs')->where('chat_id', $chat->id)->where('rotation_required', true)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ключи этого чата обновляются после отзыва устройства. Повторите отправку после завершения ротации.',
            ], 423);
        }

        if ($this->isBlockedPersonalChat($chat)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Отправка сообщений недоступна: один из участников заблокировал другого.',
            ], 403);
        }

        if (
            $chat->type === 'channel'
            && !in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true)
        ) {
            return response()->json(['status' => 'error', 'message' => 'Only channel moderators can publish'], 403);
        }

        $validated = $request->validate([
            'message' => 'required|string',
            'nonce'   => 'required|string',
            'key_epoch' => 'nullable|integer|min:1',
            'reply_to_message_id' => 'nullable|integer|exists:messages,id',
            'topic_id' => 'nullable|integer|exists:chat_topics,id',
            'message_type' => 'nullable|string|in:text,voice,media,file,poll,video_note',
            'poll_is_anonymous' => 'required_if:message_type,poll|boolean',
            'poll_allows_multiple' => 'required_if:message_type,poll|boolean',
            'poll_option_count' => 'required_if:message_type,poll|integer|min:2|max:10',
            'attachment_upload_ids' => 'nullable|array|max:10',
            'attachment_upload_ids.*' => 'required|integer|distinct|exists:chat_uploads,id',
            'mentioned_user_ids' => 'nullable|array|max:50',
            'mentioned_user_ids.*' => 'required|integer|distinct|exists:users,id',
            'mention_all' => 'nullable|boolean',
            'expires_in' => 'nullable|integer|in:60,3600,86400,604800',
            'view_once' => 'nullable|boolean',
        ]);

        try {
            $mentionAll = (bool) ($validated['mention_all'] ?? false);
            $mentionAllCacheKey = "chat:{$chat->id}:mention-all";
            $mentionAllReserved = false;

            if ($mentionAll) {
                if (!in_array($chat->type, ['group', 'channel'], true)) {
                    return response()->json(['status' => 'error', 'message' => '@all доступно только в группах и каналах.'], 422);
                }

                if (!in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true)) {
                    return response()->json(['status' => 'error', 'message' => 'Упоминать всех могут только владелец, администраторы и модераторы.'], 403);
                }

                if (Cache::has($mentionAllCacheKey)) {
                    return response()->json(['status' => 'error', 'message' => 'В этом чате повторное упоминание всех участников доступно через 10 минут.'], 429);
                }
            }

            $mentionedUserIds = collect($validated['mentioned_user_ids'] ?? [])
                ->map(fn($id) => (int) $id)
                ->unique()
                ->values();

            if ($mentionAll) {
                $mentionedUserIds = $mentionedUserIds
                    ->merge(DB::table('chat_user')->where('chat_id', $chat->id)->where('user_id', '!=', Auth::id())->pluck('user_id')->map(fn($id) => (int) $id))
                    ->unique()
                    ->values();
            }

            if ($mentionedUserIds->isNotEmpty()) {
                $validMentionIds = $chat->users()
                    ->whereIn('users.id', $mentionedUserIds)
                    ->pluck('users.id')
                    ->map(fn($id) => (int) $id);

                if ($validMentionIds->count() !== $mentionedUserIds->count()) {
                    return response()->json(['status' => 'error', 'message' => 'Mentions must target chat participants'], 422);
                }
            }

            // Проверяем тему до загрузки, чтобы не создавать недоступный orphan CID.
            $topicId = null;
            if (!empty($request->topic_id)) {
                $topicExists = $chat->topics()->whereKey($request->topic_id)->exists();
                if (!$topicExists) {
                    return response()->json(['status' => 'error', 'message' => 'Invalid topic'], 422);
                }
                $topicId = (int) $request->topic_id;
            }

            $uploadIds = $validated['attachment_upload_ids'] ?? [];
            $uploads = collect();

            if (!empty($uploadIds)) {
                $uploads = ChatUpload::query()
                    ->whereIn('id', $uploadIds)
                    ->where('chat_id', $chat->id)
                    ->where('user_id', Auth::id())
                    ->where('expires_at', '>', now())
                    ->get();

                if ($uploads->count() !== count($uploadIds)) {
                    return response()->json(['status' => 'error', 'message' => 'Invalid or expired attachment upload'], 422);
                }
            }

            $messageType = $validated['message_type'] ?? 'text';

            if ($uploads->isNotEmpty() && !in_array($messageType, ['voice', 'media', 'file', 'video_note'], true)) {
                return response()->json(['status' => 'error', 'message' => 'Attachment message type is required'], 422);
            }

            if ((bool) ($validated['view_once'] ?? false) && (
                $messageType !== 'media'
                || $uploads->count() !== 1
                || !in_array($uploads->first()->media_type ?? null, ['image', 'video'], true)
            )) {
                return response()->json(['status' => 'error', 'message' => 'Просмотр один раз доступен только для одного изображения или видео.'], 422);
            }

            if ($messageType === 'poll' && $uploads->isNotEmpty()) {
                return response()->json(['status' => 'error', 'message' => 'Poll messages cannot contain file attachments'], 422);
            }

            if ($messageType === 'media' && $uploads->contains(fn($upload) => !in_array($upload->media_type, ['image', 'video'], true))) {
                return response()->json(['status' => 'error', 'message' => 'Media messages support images and videos'], 422);
            }

            if ($messageType === 'voice' && (
                $uploads->count() !== 1
                || $uploads->first()->media_type !== 'audio'
            )) {
                return response()->json(['status' => 'error', 'message' => 'Voice messages require one audio attachment'], 422);
            }

            if (in_array($messageType, ['media', 'file'], true) && $uploads->isEmpty()) {
                return response()->json(['status' => 'error', 'message' => 'Attachment is required'], 422);
            }

            if ($messageType === 'video_note' && (
                $uploads->count() !== 1
                || $uploads->first()->media_type !== 'video'
            )) {
                return response()->json(['status' => 'error', 'message' => 'Video notes require one video attachment'], 422);
            }

            if ($mentionAll) {
                $mentionAllReserved = Cache::add($mentionAllCacheKey, true, now()->addMinutes(10));
                if (!$mentionAllReserved) {
                    return response()->json(['status' => 'error', 'message' => 'Повторное упоминание всех участников доступно через 10 минут.'], 429);
                }
            }

            $fullPayload = $request->nonce . '|' . $request->message;
            $cid = (new Message())->uploadMessageToIPFS($fullPayload);

            // Проверяем, что reply_to_message_id из того же чата
            $replyToId = null;
            if ($request->reply_to_message_id) {
                $replyMessage = Message::where('id', $request->reply_to_message_id)
                    ->where('chat_id', $chat->id)
                    ->first();
                if ($replyMessage) {
                    $replyToId = $replyMessage->id;
                }
            }

            $message = DB::transaction(function () use ($chat, $cid, $replyToId, $topicId, $validated, $uploads, $uploadIds, $mentionedUserIds, $messageType) {
                DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first();
                $epochRecord = DB::table('chat_key_epochs')
                    ->where('chat_id', $chat->id)
                    ->lockForUpdate()
                    ->first();
                $keyEpoch = (int) ($epochRecord->current_epoch ?? 1);

                if ($epochRecord?->rotation_required) {
                    return ['write_blocked' => 'rotation'];
                }
                if ($keyEpoch !== (int) ($validated['key_epoch'] ?? 1)) {
                    return ['write_blocked' => 'stale_epoch'];
                }

                $message = Message::create([
                    'chat_id' => $chat->id,
                    'key_epoch' => $keyEpoch,
                    'sender_id' => Auth::id(),
                    'ipfs_cid' => $cid,
                    'reply_to_message_id' => $replyToId,
                    'topic_id' => $topicId,
                    'message_type' => $messageType,
                    'view_once' => (bool) ($validated['view_once'] ?? false),
                    'expires_at' => !empty($validated['expires_in']) ? now()->addSeconds((int) $validated['expires_in']) : ((bool) ($validated['view_once'] ?? false) ? now()->addDays(7) : null),
                ]);

                app(\App\Services\MessengerSyncEventWriter::class)->record(
                    (int) $chat->id,
                    'message.created',
                    (int) Auth::id(),
                    (int) $message->id,
                    [
                        'topic_id' => $topicId,
                        'message_type' => $messageType,
                        'key_epoch' => $keyEpoch,
                    ]
                );

                if ($messageType === 'poll') {
                    DB::table('chat_polls')->insert([
                        'message_id' => $message->id,
                        'is_anonymous' => (bool) $validated['poll_is_anonymous'],
                        'allows_multiple' => (bool) $validated['poll_allows_multiple'],
                        'option_count' => (int) $validated['poll_option_count'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                foreach ($uploads as $position => $upload) {
                    $message->attachments()->create([
                        'ipfs_cid' => $upload->ipfs_cid,
                        'media_type' => $upload->media_type,
                        'byte_size' => $upload->byte_size,
                        'sha256' => $upload->sha256,
                        'position' => $position,
                    ]);
                }

                if ($mentionedUserIds->isNotEmpty()) {
                    $now = now();
                    foreach ($mentionedUserIds->chunk(500) as $mentionChunk) {
                        DB::table('message_mentions')->insert(
                            $mentionChunk->map(fn ($mentionedUserId) => [
                                'message_id' => $message->id,
                                'user_id' => $mentionedUserId,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ])->all()
                        );
                    }
                }

                if (!empty($uploadIds)) {
                    ChatUpload::whereIn('id', $uploadIds)->delete();
                }

                return $message;
            });

            if (is_array($message) && isset($message['write_blocked'])) {
                try {
                    app(IPFSService::class)->unpinFile($cid);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }

                if (!empty($mentionAllReserved)) {
                    Cache::forget($mentionAllCacheKey);
                }

                $rotationPending = $message['write_blocked'] === 'rotation';
                return response()->json([
                    'status' => 'error',
                    'message' => $rotationPending
                        ? 'Ключи этого чата обновляются. Повторите отправку после завершения ротации.'
                        : 'Версия ключа чата изменилась. Повторите отправку.',
                ], $rotationPending ? 423 : 409);
            }

            // Инвалидируем кэш чата — список сообщений изменился
            $this->invalidateChatCache($chat->id);

            // Уведомления получают только участники, у которых сейчас не действует mute.
            // Настройка персональная: она не влияет на остальных участников чата.
            $recipientIds = DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', '!=', Auth::id())
                ->where(function ($query) {
                    $query->whereNull('muted_until')
                        ->orWhere('muted_until', '<=', now());
                })
                ->pluck('user_id');

            if ($recipientIds->isNotEmpty()) {
                $notifications = $recipientIds->map(fn($id) => [
                    'user_id' => $id,
                    'message_id' => $message->id,
                    'is_read' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->toArray();
                Notification::insert($notifications);

                // Each user receives only their own unread count over a private user channel.
                // Muted members are excluded above and never receive this notification event.
                try {
                    $unreadCounts = DB::table('notifications')
                        ->join('messages', 'messages.id', '=', 'notifications.message_id')
                        ->whereIn('notifications.user_id', $recipientIds)
                        ->where('notifications.is_read', false)
                        ->where('messages.chat_id', $chat->id)
                        ->select('notifications.user_id', DB::raw('COUNT(*) as unread_count'))
                        ->groupBy('notifications.user_id')
                        ->pluck('unread_count', 'notifications.user_id');

                    foreach ($recipientIds as $recipientId) {
                        broadcast(new ChatUnreadCountUpdated(
                            userId: (int) $recipientId,
                            chatId: (int) $chat->id,
                            unreadCount: (int) ($unreadCounts[$recipientId] ?? 0),
                        ));
                    }
                } catch (\Throwable $unreadBroadcastException) {
                    Log::warning('Chat unread-count broadcast failed', [
                        'chat_id' => $chat->id,
                        'error' => $unreadBroadcastException->getMessage(),
                    ]);
                }
            }

            // Queue an opaque data-only wake-up after the message transaction has committed.
            // Muted users and the sender are already excluded from recipientIds above.
            if ($recipientIds->isNotEmpty()) {
                SendMessengerMessagePush::dispatch(
                    (int) $chat->id,
                    (int) $message->id,
                    (int) $message->sender_id,
                    $recipientIds->map(fn ($id) => (int) $id)->values()->all(),
                )->afterCommit();
            }

            // Telegram-уведомления
            $sender = Auth::user();
            $baseUrl = config('app.url');
            $chatUrl = "{$baseUrl}/chats/{$chat->id}";
            $miniAppUrl = "https://t.me/DAODES_Robot/DAODES_Dapp?chat_id={$chat->id}";
            $isPersonal = $chat->type === 'personal';

            foreach ($recipientIds as $recipientId) {
                $payload = [
                    'is_personal' => $isPersonal,
                    'sender_login' => $sender->name,
                    'chat_name' => $isPersonal ? 'личный чат' : $chat->name,
                    'chat_url' => $chatUrl,
                    'mini_app_url' => $miniAppUrl,
                ];
                TelegramNotifier::notifyNewMessage($recipientId, $payload);
            }

            // Отправляем только метаданные события после сохранения сообщения.
            // Если Reverb временно недоступен, само сообщение всё равно считается отправленным.
            try {
                broadcast(new ChatMessageCreated(
                    chatId: (int) $chat->id,
                    messageId: (int) $message->id,
                    senderId: (int) $message->sender_id,
                    senderName: (string) $sender->name,
                    topicId: $message->topic_id ? (int) $message->topic_id : null,
                    createdAt: $message->created_at->toIso8601String(),
                ));
            } catch (\Throwable $broadcastException) {
                Log::warning('Chat message broadcast failed', [
                    'chat_id' => $chat->id,
                    'message_id' => $message->id,
                    'error' => $broadcastException->getMessage(),
                ]);
            }

            return response()->json([
                'status' => 'success',
                'message' => [
                    'id' => $message->id,
                    'sender' => $sender->name,
                    'ipfs_cid' => $message->ipfs_cid,
                    'key_epoch' => (int) ($message->key_epoch ?: 1),
                    'reply_to_message_id' => $message->reply_to_message_id,
                    'topic_id' => $message->topic_id,
                    'message_type' => $message->message_type,
                    'attachments' => $message->attachments()->get(['id', 'media_type', 'byte_size']),
                    'created_at' => now()->toDateTimeString(),
                    'is_edited' => false,
                ]
            ]);
        } catch (\Exception $e) {
            if (!empty($mentionAllReserved)) {
                Cache::forget($mentionAllCacheKey);
            }
            Log::error('Ошибка отправки: ' . $e->getMessage());
            return response()->json(['status' => 'error'], 500);
        }
    }


    /**
     * Contact blocks prevent new messages and uploads in existing personal chats.
     * Historical messages remain available to both participants.
     */
    private function isBlockedPersonalChat(Chat $chat): bool
    {
        if ($chat->type !== 'personal' || !Schema::hasTable('chat_contact_blocks')) {
            return false;
        }

        $otherUserId = (int) DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', '!=', Auth::id())
            ->value('user_id');

        if ($otherUserId <= 0) {
            return false;
        }

        return DB::table('chat_contact_blocks')
            ->where(function ($query) use ($otherUserId) {
                $query->where('user_id', Auth::id())
                    ->where('blocked_user_id', $otherUserId);
            })
            ->orWhere(function ($query) use ($otherUserId) {
                $query->where('user_id', $otherUserId)
                    ->where('blocked_user_id', Auth::id());
            })
            ->exists();
    }

    /**
     * Загружает уже зашифрованное на клиенте вложение в IPFS.
     * Временная запись привязана к чату и автору и может быть использована один раз.
     */
    public function uploadAttachment(Request $request, Chat $chat, IPFSService $ipfs)
    {
        $membership = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        if (!$membership || $this->isBlockedPersonalChat($chat)) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        if (DB::table('chat_key_epochs')->where('chat_id', $chat->id)->where('rotation_required', true)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ключи этого чата обновляются. Загрузка вложений будет доступна после ротации.',
            ], 423);
        }

        if (
            $chat->type === 'channel'
            && !in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true)
        ) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'file' => 'required|file|max:256000',
            'media_type' => 'required|string|in:image,video,audio,file',
            'original_file_name' => 'required|string|max:255',
            'encrypted' => 'required|accepted',
        ]);

        if (!$this->isSafeAttachmentName($validated['original_file_name'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Недопустимый или небезопасный тип файла',
            ], 422);
        }

        $extension = strtolower(pathinfo($validated['original_file_name'], PATHINFO_EXTENSION));
        $mediaExtensions = [
            'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'ico'],
            'video' => ['mp4', 'm4v', 'mov', 'mkv', 'webm', 'avi', 'mpeg', 'mpg', '3gp', '3g2', 'mts', 'm2ts'],
            'audio' => ['mp3', 'wav', 'ogg', 'oga', 'opus', 'webm', 'm4a', 'aac', 'flac', 'aiff', 'aif'],
        ];

        if (
            $validated['media_type'] !== 'file'
            && !in_array($extension, $mediaExtensions[$validated['media_type']], true)
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Расширение файла не соответствует его типу',
            ], 422);
        }

        ChatUpload::where('expires_at', '<=', now())->delete();

        try {
            $file = $request->file('file');
            $sha256 = hash_file('sha256', $file->getRealPath());

            if (!is_string($sha256)) {
                throw new \\RuntimeException('Unable to calculate encrypted attachment SHA-256');
            }

            $cid = $ipfs->uploadFile($file);

            $upload = ChatUpload::create([
                'chat_id' => $chat->id,
                'user_id' => Auth::id(),
                'ipfs_cid' => $cid,
                'media_type' => $validated['media_type'],
                'byte_size' => $file->getSize(),
                'sha256' => $sha256,
                'expires_at' => now()->addHours(2),
            ]);

            return response()->json([
                'status' => 'success',
                'upload_id' => $upload->id,
                'media_type' => $upload->media_type,
                'byte_size' => $upload->byte_size,
            ], 201);
        } catch (\Throwable $exception) {
            Log::error('Encrypted chat attachment upload failed', [
                'chat_id' => $chat->id,
                'user_id' => Auth::id(),
                'error' => $exception->getMessage(),
            ]);

            return response()->json(['status' => 'error', 'message' => 'Attachment upload failed'], 503);
        }
    }


    /**
     * Передаёт аудио на распознавание только по явному действию участника чата.
     * Само аудио на сервере не сохраняется.
     */
    public function transcribeVoice(Request $request, Message $message)
    {
        $chat = $message->chat;

        if (!$chat || !$chat->users()->where('user_id', Auth::id())->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        if ($message->message_type !== 'voice') {
            return response()->json(['status' => 'error', 'message' => 'Это не голосовое сообщение'], 422);
        }

        $validated = $request->validate([
            'audio' => 'required|file|max:25600',
            'file_name' => 'required|string|max:40',
        ]);

        $extension = strtolower(pathinfo($validated['file_name'], PATHINFO_EXTENSION));
        $supportedExtensions = ['webm', 'ogg', 'wav', 'mp3', 'mp4', 'm4a', 'flac', 'mpeg', 'mpga'];

        if (!in_array($extension, $supportedExtensions, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Формат аудио не поддерживается для распознавания',
            ], 422);
        }

        $serviceUrl = rtrim((string) config('services.transcription.url'), '/');
        $serviceToken = (string) config('services.transcription.token');

        if ($serviceUrl === '' || $serviceToken === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Локальный сервис распознавания речи не настроен',
            ], 503);
        }

        try {
            $audioContents = file_get_contents($request->file('audio')->getRealPath());

            if ($audioContents === false || $audioContents === '') {
                throw new \RuntimeException('Unable to read uploaded voice recording');
            }

            $response = Http::withToken($serviceToken)
                ->acceptJson()
                ->timeout(300)
                ->connectTimeout(5)
                ->attach(
                    'file',
                    $audioContents,
                    'voice.' . $extension,
                    ['Content-Type' => $request->file('audio')->getMimeType() ?: 'application/octet-stream']
                )
                ->post($serviceUrl . '/transcribe');

            if (!$response->successful()) {
                Log::warning('Local voice transcription service failed', [
                    'message_id' => $message->id,
                    'http_status' => $response->status(),
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'Локальный сервис распознавания речи вернул ошибку',
                ], 502);
            }

            $transcription = trim((string) $response->json('text', ''));

            if ($transcription === '') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'В аудиозаписи не удалось распознать речь',
                ], 422);
            }

            return response()->json([
                'status' => 'success',
                'text' => $transcription,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Local voice transcription request failed', [
                'message_id' => $message->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Не удалось преобразовать голосовое сообщение в текст',
            ], 502);
        }
    }

    /**
     * Выдаёт зашифрованные байты вложения только участнику исходного чата.
     */
    public function downloadAttachment(Chat $chat, Message $message, MessageAttachment $attachment, IPFSService $ipfs)
    {
        $stream = null;
        $actualSize = null;

        if (
            ($message->expires_at && $message->expires_at->isPast())
            || $message->chat_id !== $chat->id
            || $attachment->message_id !== $message->id
            || !$chat->users()->where('user_id', Auth::id())->exists()
        ) {
            abort(404);
        }

        try {
            $viewOnce = (bool) $message->view_once;
            if ($viewOnce) {
                if (!in_array($attachment->media_type, ['image', 'video'], true)) {
                    return response()->json(['status' => 'error', 'message' => 'Attachment unavailable'], 404);
                }

                if (DB::table('message_attachment_views')
                    ->where('attachment_id', $attachment->id)
                    ->where('user_id', Auth::id())
                    ->exists()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Это вложение уже было просмотрено.',
                    ], 410);
                }
            }

            $stream = $ipfs->downloadFileToStream($attachment->ipfs_cid);
            $streamStat = fstat($stream);

            if (!is_array($streamStat) || !array_key_exists('size', $streamStat)) {
                throw new \\RuntimeException('Unable to inspect downloaded IPFS attachment');
            }

            $actualSize = (int) $streamStat['size'];
            $expectedSize = (int) ($attachment->byte_size ?? 0);

            if ($expectedSize > 0 && $actualSize !== $expectedSize) {
                throw new \\RuntimeException('IPFS attachment byte size mismatch');
            }

            if (!empty($attachment->sha256)) {
                $hashContext = hash_init('sha256');
                $hashedBytes = hash_update_stream($hashContext, $stream);
                $actualSha256 = hash_final($hashContext);

                if (
                    $hashedBytes === false
                    || $hashedBytes !== $actualSize
                    || !hash_equals(strtolower((string) $attachment->sha256), $actualSha256)
                ) {
                    throw new \\RuntimeException('IPFS attachment SHA-256 mismatch');
                }

                if (!rewind($stream)) {
                    throw new \\RuntimeException('Unable to rewind verified IPFS attachment');
                }
            }

            if ($viewOnce) {
                $claimed = DB::table('message_attachment_views')->insertOrIgnore([
                    'attachment_id' => $attachment->id,
                    'user_id' => Auth::id(),
                    'viewed_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($claimed !== 1) {
                    fclose($stream);

                    return response()->json([
                        'status' => 'error',
                        'message' => 'Это вложение уже было просмотрено.',
                    ], 410);
                }
            }

            $headers = [
                'Content-Type' => 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ];

            $headers['Content-Length'] = (string) $actualSize;

            return response()->stream(function () use ($stream) {
                try {
                    fpassthru($stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }, 200, $headers);
        } catch (\Throwable $exception) {
            if (is_resource($stream)) {
                fclose($stream);
            }

            Log::warning('Chat attachment retrieval failed', [
                'chat_id' => $chat->id,
                'message_id' => $message->id,
                'attachment_id' => $attachment->id,
                'exception_class' => class_basename($exception),
                'error' => $exception->getMessage(),
                'expected_byte_size' => (int) ($attachment->byte_size ?? 0),
                'actual_byte_size' => $actualSize,
                'expected_sha256_present' => !empty($attachment->sha256),
            ]);

            return response()->json(['status' => 'error', 'message' => 'Attachment unavailable'], 503);
        }
    }

    /**
     * Редактирование сообщения
     */
    public function update(Request $request, Message $message)
    {
        $validated = $request->validate([
            'message' => 'required|string',
            'nonce'   => 'required|string',
            'key_epoch' => 'nullable|integer|min:1',
        ]);

        if (($message->expires_at && $message->expires_at->isPast()) || !$message->chat || !$message->chat->users()->where('user_id', Auth::id())->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        if ($message->sender_id !== Auth::id()) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        if (DB::table('chat_key_epochs')->where('chat_id', $message->chat_id)->where('rotation_required', true)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ключи этого чата обновляются. Редактирование будет доступно после ротации.',
            ], 423);
        }

        try {
            $newPayload = $request->nonce . '|' . $request->message;
            $newCid = (new Message())->uploadMessageToIPFS($newPayload);

            $updateResult = DB::transaction(function () use ($message, $newCid, $validated) {
                DB::table('chats')->where('id', $message->chat_id)->lockForUpdate()->first();
                $epochRecord = DB::table('chat_key_epochs')
                    ->where('chat_id', $message->chat_id)
                    ->lockForUpdate()
                    ->first();
                $currentEpoch = (int) ($epochRecord->current_epoch ?? 1);

                if ($epochRecord?->rotation_required) {
                    return ['write_blocked' => 'rotation'];
                }
                if ($currentEpoch !== (int) ($validated['key_epoch'] ?? 1)) {
                    return ['write_blocked' => 'stale_epoch'];
                }

                $message->update([
                    'ipfs_cid' => $newCid,
                    'key_epoch' => $currentEpoch,
                    'edited_at' => 1,
                ]);

                app(\App\Services\MessengerSyncEventWriter::class)->record(
                    (int) $message->chat_id,
                    'message.edited',
                    (int) Auth::id(),
                    (int) $message->id,
                    [
                        'topic_id' => $message->topic_id,
                        'key_epoch' => $currentEpoch,
                    ]
                );

                return $message;
            });

            if (is_array($updateResult) && isset($updateResult['write_blocked'])) {
                try {
                    app(IPFSService::class)->unpinFile($newCid);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }

                $rotationPending = $updateResult['write_blocked'] === 'rotation';
                return response()->json([
                    'status' => 'error',
                    'message' => $rotationPending
                        ? 'Ключи этого чата обновляются. Повторите редактирование после завершения ротации.'
                        : 'Версия ключа чата изменилась. Повторите редактирование.',
                ], $rotationPending ? 423 : 409);
            }

            Cache::forget("message:{$message->id}:reply_info");

            // Инвалидируем кэш чата
            $this->invalidateChatCache($message->chat_id);

            return response()->json([
                'status' => 'success',
                'message' => [
                    'id' => $message->id,
                    'sender' => Auth::user()->name,
                    'ipfs_cid' => $message->ipfs_cid,
                    'reply_to_message_id' => $message->reply_to_message_id,
                    'created_at' => $message->created_at->toDateTimeString(),
                    'is_edited' => true,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Ошибка редактирования: ' . $e->getMessage());
            return response()->json(['status' => 'error'], 500);
        }
    }

    /**
     * Удаление сообщения
     */
    public function destroy(Message $message)
    {
        $membership = $message->chat
            ? DB::table('chat_user')
                ->where('chat_id', $message->chat_id)
                ->where('user_id', Auth::id())
                ->first()
            : null;

        if (!$membership) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        $canModerate = in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true);
        if ($message->sender_id !== Auth::id() && !$canModerate) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        $chatId = (int) $message->chat_id;
        DB::transaction(function () use ($message, $chatId) {
            DB::table('chats')->where('id', $chatId)->lockForUpdate()->first();

            $topicId = $message->topic_id;
            $messageId = (int) $message->id;
            $message->delete();

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                $chatId,
                'message.deleted',
                (int) Auth::id(),
                $messageId,
                ['topic_id' => $topicId]
            );
        });

        // Инвалидируем кэш чата
        $this->invalidateChatCache($chatId);

        return response()->json(['status' => 'success']);
    }

    /**
     * Закрепляет сообщение в чате. Содержимое остаётся зашифрованным в IPFS.
     */
    public function pin(Message $message)
    {
        $chatId = (int) $message->chat_id;

        DB::transaction(function () use ($message, $chatId) {
            $chat = DB::table('chats')
                ->where('id', $chatId)
                ->lockForUpdate()
                ->first(['id', 'type']);
            abort_unless($chat, 404);

            $membership = DB::table('chat_user')
                ->where('chat_id', $chatId)
                ->where('user_id', Auth::id())
                ->lockForUpdate()
                ->first();

            abort_unless($membership, 403);
            abort_unless(
                $chat->type === 'personal'
                || in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true),
                403,
                'Only chat moderators can pin messages'
            );

            $alreadyPinned = DB::table('chat_pinned_messages')
                ->where('chat_id', $chatId)
                ->where('message_id', $message->id)
                ->exists();

            if (!$alreadyPinned) {
                $nextPosition = (int) DB::table('chat_pinned_messages')
                    ->where('chat_id', $chatId)
                    ->max('position') + 1;

                DB::table('chat_pinned_messages')->insert([
                    'chat_id' => $chatId,
                    'message_id' => $message->id,
                    'pinned_by' => Auth::id(),
                    'position' => $nextPosition,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                app(\App\Services\MessengerSyncEventWriter::class)->record(
                    $chatId,
                    'message.pin_changed',
                    (int) Auth::id(),
                    (int) $message->id,
                    ['action' => 'pinned']
                );
            }
        });

        return response()->json([
            'status' => 'success',
            'pinned' => true,
            'message_id' => $message->id,
        ]);
    }

    /**
     * Снимает закрепление. Удалять закрепления могут модераторы и автор закрепления.
     */
    public function unpin(Message $message)
    {
        $chatId = (int) $message->chat_id;

        DB::transaction(function () use ($message, $chatId) {
            $chat = DB::table('chats')
                ->where('id', $chatId)
                ->lockForUpdate()
                ->first(['id', 'type']);
            abort_unless($chat, 404);

            $membership = DB::table('chat_user')
                ->where('chat_id', $chatId)
                ->where('user_id', Auth::id())
                ->lockForUpdate()
                ->first();
            abort_unless($membership, 403);

            $pinned = DB::table('chat_pinned_messages')
                ->where('chat_id', $chatId)
                ->where('message_id', $message->id)
                ->lockForUpdate()
                ->first();

            if (!$pinned) {
                return;
            }

            $canModerate = $chat->type === 'personal'
                || in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true);
            abort_unless($canModerate || (int) $pinned->pinned_by === (int) Auth::id(), 403);

            DB::table('chat_pinned_messages')
                ->where('chat_id', $chatId)
                ->where('message_id', $message->id)
                ->delete();

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                $chatId,
                'message.pin_changed',
                (int) Auth::id(),
                (int) $message->id,
                ['action' => 'unpinned']
            );
        });

        return response()->json([
            'status' => 'success',
            'pinned' => false,
            'message_id' => $message->id,
        ]);
    }

    /**
     * Возвращает список закреплений без выдачи CID или зашифрованного содержимого.
     */
    public function pinnedMessages(Chat $chat)
    {
        $membership = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        abort_unless($membership, 403);

        $canManagePins = $chat->type === 'personal'
            || in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true);

        $items = DB::table('chat_pinned_messages as pins')
            ->join('messages', 'messages.id', '=', 'pins.message_id')
            ->join('users', 'users.id', '=', 'messages.sender_id')
            ->where('pins.chat_id', $chat->id)
            ->orderBy('pins.position')
            ->orderByDesc('pins.created_at')
            ->limit(100)
            ->get([
                'messages.id as message_id',
                'messages.topic_id',
                'users.name as sender_name',
                'pins.pinned_by',
                'pins.position',
                'pins.created_at as pinned_at',
            ])
            ->map(function ($item) use ($membership, $canManagePins) {
                $item->can_unpin = $canManagePins || (int) $item->pinned_by === (int) Auth::id();
                return $item;
            });

        return response()->json($items);
    }

    /**
     * Сохраняет пользовательский порядок закреплённых сообщений.
     * Изменять порядок могут владельцы, администраторы и модераторы чата.
     */
    public function reorderPinnedMessages(Request $request, Chat $chat)
    {
        $membership = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->where('user_id', Auth::id())
            ->first();

        abort_unless($membership, 403);

        $canManagePins = $chat->type === 'personal'
            || in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true);

        abort_unless($canManagePins, 403);

        $validated = $request->validate([
            'message_ids' => 'required|array|min:1|max:100',
            'message_ids.*' => 'required|integer|distinct',
        ]);

        $messageIds = array_map('intval', $validated['message_ids']);
        $pinnedQuery = DB::table('chat_pinned_messages')->where('chat_id', $chat->id);
        $pinnedCount = (clone $pinnedQuery)->count();
        $matchedCount = (clone $pinnedQuery)->whereIn('message_id', $messageIds)->count();

        if (count($messageIds) !== $pinnedCount || $matchedCount !== $pinnedCount) {
            return response()->json([
                'status' => 'error',
                'message' => 'The order must contain every pinned message exactly once',
            ], 422);
        }

        DB::transaction(function () use ($chat, $messageIds) {
            foreach ($messageIds as $position => $messageId) {
                DB::table('chat_pinned_messages')
                    ->where('chat_id', $chat->id)
                    ->where('message_id', $messageId)
                    ->update([
                        'position' => $position,
                        'updated_at' => now(),
                    ]);
            }
        });

        return response()->json(['status' => 'success']);
    }

    /**
     * Возвращает агрегированные результаты голосования без раскрытия IPFS CID.
     */
    public function pollResults(Message $message)
    {
        abort_unless($message->chat?->users()->where('users.id', Auth::id())->exists(), 403);

        $poll = DB::table('chat_polls')->where('message_id', $message->id)->first();
        abort_unless($poll, 404);

        return response()->json($this->buildPollResults($poll));
    }

    /**
     * Голосует за один или несколько вариантов. Для анонимного опроса
     * вместо user_id сохраняется HMAC-идентификатор участника.
     */
    public function votePoll(Request $request, Message $message)
    {
        abort_unless($message->chat?->users()->where('users.id', Auth::id())->exists(), 403);

        $poll = DB::table('chat_polls')->where('message_id', $message->id)->first();
        abort_unless($poll, 404);

        if ($poll->closed_at) {
            return response()->json(['status' => 'error', 'message' => 'Poll is closed'], 409);
        }

        $validated = $request->validate([
            'option_ids' => 'required|array|min:1|max:10',
            'option_ids.*' => 'required|integer|min:0|max:9|distinct',
        ]);

        $optionIds = array_values(array_unique(array_map('intval', $validated['option_ids'])));
        if (collect($optionIds)->contains(fn($optionId) => $optionId >= (int) $poll->option_count)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid poll option'], 422);
        }

        if (!$poll->allows_multiple && count($optionIds) !== 1) {
            return response()->json(['status' => 'error', 'message' => 'This poll accepts one answer'], 422);
        }

        $voterHash = $poll->is_anonymous
            ? hash_hmac('sha256', $poll->id . ':' . Auth::id(), (string) config('app.key'))
            : null;

        DB::transaction(function () use ($poll, $optionIds, $voterHash, $message) {
            $votes = DB::table('chat_poll_votes')->where('poll_id', $poll->id);

            if ($poll->is_anonymous) {
                $votes->where('voter_hash', $voterHash);
            } else {
                $votes->where('user_id', Auth::id());
            }

            $votes->delete();

            foreach ($optionIds as $optionId) {
                DB::table('chat_poll_votes')->insert([
                    'poll_id' => $poll->id,
                    'user_id' => $poll->is_anonymous ? null : Auth::id(),
                    'voter_hash' => $voterHash,
                    'option_id' => $optionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $message->chat_id,
                'poll.changed',
                (int) Auth::id(),
                (int) $message->id,
                ['action' => 'vote_changed'],
            );
        });

        return response()->json($this->buildPollResults($poll));
    }

    /**
     * Закрывает опрос его автором или модератором чата.
     */
    public function closePoll(Message $message)
    {
        $membership = DB::table('chat_user')
            ->where('chat_id', $message->chat_id)
            ->where('user_id', Auth::id())
            ->first();

        abort_unless($membership, 403);

        $poll = DB::table('chat_polls')->where('message_id', $message->id)->first();
        abort_unless($poll, 404);

        $canModerate = in_array($membership->role ?? 'member', ['owner', 'admin', 'moderator'], true);
        abort_unless((int) $message->sender_id === (int) Auth::id() || $canModerate, 403);

        DB::transaction(function () use ($poll, $message) {
            DB::table('chat_polls')
                ->where('id', $poll->id)
                ->update(['closed_at' => now(), 'updated_at' => now()]);

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $message->chat_id,
                'poll.changed',
                (int) Auth::id(),
                (int) $message->id,
                ['action' => 'closed'],
            );
        });

        $poll->closed_at = now();

        return response()->json($this->buildPollResults($poll));
    }

    /**
     * Формирует только агрегаты и, для открытого опроса, имена проголосовавших.
     * В анонимном режиме сервер не возвращает личности участников.
     */
    private function buildPollResults(object $poll): array
    {
        $votes = DB::table('chat_poll_votes as votes')
            ->leftJoin('users', 'users.id', '=', 'votes.user_id')
            ->where('votes.poll_id', $poll->id)
            ->get([
                'votes.option_id',
                'votes.user_id',
                'votes.voter_hash',
                'users.name as voter_name',
            ]);

        $counts = $votes->groupBy('option_id')
            ->map(fn($items, $optionId) => [
                'option_id' => (int) $optionId,
                'count' => $items->count(),
            ])->values();

        $mine = $votes->filter(function ($vote) use ($poll) {
            return $poll->is_anonymous
                ? hash_equals((string) $vote->voter_hash, hash_hmac('sha256', $poll->id . ':' . Auth::id(), (string) config('app.key')))
                : (int) $vote->user_id === (int) Auth::id();
        })->pluck('option_id')->map(fn($id) => (int) $id)->sort()->values();

        $voters = [];
        if (!$poll->is_anonymous) {
            $voters = $votes->groupBy('option_id')
                ->map(fn($items) => $items->pluck('voter_name')->filter()->unique()->values())
                ->all();
        }

        $totalVoters = $poll->is_anonymous
            ? $votes->pluck('voter_hash')->filter()->unique()->count()
            : $votes->pluck('user_id')->filter()->unique()->count();

        return [
            'status' => 'success',
            'is_anonymous' => (bool) $poll->is_anonymous,
            'allows_multiple' => (bool) $poll->allows_multiple,
            'option_count' => (int) $poll->option_count,
            'closed_at' => $poll->closed_at,
            'total_voters' => $totalVoters,
            'counts' => $counts,
            'my_option_ids' => $mine,
            'voters' => $voters,
        ];
    }

    /**
     * Переключение реакции участника на сообщении.
     */
    public function toggleReaction(Request $request, Message $message)
    {
        if (!$message->chat || !$message->chat->users()->where('user_id', Auth::id())->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'reaction' => 'required|string|in:👍,❤️,😂,🔥,👏,😮,😢,🎉',
        ]);

        $active = DB::transaction(function () use ($message, $validated) {
            DB::table('chats')->where('id', $message->chat_id)->lockForUpdate()->first();

            $existing = MessageReaction::where('message_id', $message->id)
                ->where('user_id', Auth::id())
                ->where('reaction', $validated['reaction'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->delete();
                $active = false;
            } else {
                MessageReaction::create([
                    'message_id' => $message->id,
                    'user_id' => Auth::id(),
                    'reaction' => $validated['reaction'],
                ]);
                $active = true;
            }

            app(\App\Services\MessengerSyncEventWriter::class)->record(
                (int) $message->chat_id,
                'message.reaction_changed',
                (int) Auth::id(),
                (int) $message->id,
                [
                    'reaction' => $validated['reaction'],
                    'active' => $active,
                ]
            );

            return $active;
        });

        $reactions = MessageReaction::where('message_id', $message->id)
            ->select('reaction', DB::raw('COUNT(*) as total'))
            ->groupBy('reaction')
            ->get()
            ->map(fn($item) => [
                'reaction' => $item->reaction,
                'count' => (int) $item->total,
                'mine' => MessageReaction::where('message_id', $message->id)
                    ->where('user_id', Auth::id())
                    ->where('reaction', $item->reaction)
                    ->exists(),
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'active' => $active,
            'reactions' => $reactions,
        ]);
    }

    /**
     * Получение информации о сообщении для превью ответа
     * Кэшируем в Redis, т.к. превью запрашивается часто
     */
    public function getReplyInfo(Message $message)
    {
        $isParticipant = $message->chat->users()
            ->where('user_id', Auth::id())
            ->exists();

        if (!$isParticipant) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden'
            ], 403);
        }

        // Кэшируем результат (метаданные + контент из IPFS)
        if ($message->expires_at && $message->expires_at->isPast()) {
            return response()->json(['status' => 'error', 'message' => 'Message expired'], 404);
        }

        $cacheKey = "message:{$message->id}:reply_info";

        $data = Cache::remember($cacheKey, self::REPLY_INFO_CACHE_TTL, function () use ($message) {
            try {
                $payload = $message->getMessageFromIPFS($message->ipfs_cid);
            } catch (\Exception $e) {
                Log::error("Failed to load reply message {$message->id} from IPFS: " . $e->getMessage());
                return null;
            }

            return [
                'id' => $message->id,
                'sender' => [
                    'id' => $message->sender->id,
                    'name' => $message->sender->name,
                ],
                'content' => $payload,
                'key_epoch' => (int) ($message->key_epoch ?: 1),
            ];
        });

        if (!$data) {
            return response()->json([
                'status' => 'error',
                'message' => 'IPFS unavailable'
            ], 503);
        }

        return response()->json([
            'status' => 'success',
            'message' => $data,
        ]);
    }

    /**
     * Отмечает входящие сообщения выбранного чата/темы как прочитанные
     * до указанного сообщения. Содержимое сообщений не затрагивается.
     */
    public function markRead(Request $request, Chat $chat)
    {
        abort_unless(
            $chat->users()->where('users.id', Auth::id())->exists(),
            403
        );

        $validated = $request->validate([
            'message_id' => 'required|integer|min:1',
            'topic_id' => 'nullable|integer',
        ]);

        $target = Message::query()
            ->where('chat_id', $chat->id)
            ->whereKey($validated['message_id'])
            ->first();

        if (!$target) {
            return response()->json(['status' => 'error', 'message' => 'Message not found in this chat'], 404);
        }

        $topicId = $validated['topic_id'] ?? null;
        if ($topicId !== null && !$chat->topics()->whereKey($topicId)->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Topic not found'], 404);
        }

        if (($target->topic_id === null) !== ($topicId === null)
            || ($topicId !== null && (int) $target->topic_id !== (int) $topicId)) {
            return response()->json(['status' => 'error', 'message' => 'Message does not belong to this topic'], 422);
        }

        DB::transaction(function () use ($chat, $target, $topicId) {
            DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first();

            $previousReadThrough = (int) DB::table('message_reads')
                ->join('messages', 'messages.id', '=', 'message_reads.message_id')
                ->where('messages.chat_id', $chat->id)
                ->where('message_reads.user_id', Auth::id())
                ->when(
                    $topicId !== null,
                    fn ($query) => $query->where('messages.topic_id', $topicId),
                    fn ($query) => $query->whereNull('messages.topic_id')
                )
                ->max('messages.id');

            Message::query()
                ->where('chat_id', $chat->id)
                ->where('id', '<=', $target->id)
                ->where('sender_id', '!=', Auth::id())
                ->when(
                    $topicId !== null,
                    fn ($query) => $query->where('topic_id', $topicId),
                    fn ($query) => $query->whereNull('topic_id')
                )
                ->orderBy('id')
                ->chunkById(500, function ($messages) {
                    $now = now();
                    $rows = $messages->map(fn ($message) => [
                        'message_id' => $message->id,
                        'user_id' => Auth::id(),
                        'read_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all();

                    if ($rows) {
                        DB::table('message_reads')->insertOrIgnore($rows);
                    }
                });

            // Chat list badges are calculated from unread message notifications.
            // Keep them in sync with the authoritative read-through receipt.
            $readMessageIds = Message::query()
                ->where('chat_id', $chat->id)
                ->where('id', '<=', $target->id)
                ->where('sender_id', '!=', Auth::id())
                ->when(
                    $topicId !== null,
                    fn ($query) => $query->where('topic_id', $topicId),
                    fn ($query) => $query->whereNull('topic_id')
                )
                ->select('id');

            DB::table('notifications')
                ->where('user_id', Auth::id())
                ->whereIn('message_id', $readMessageIds)
                ->where('is_read', false)
                ->update(['is_read' => true, 'updated_at' => now()]);

            if ((int) $target->id > $previousReadThrough) {
                app(\App\Services\MessengerSyncEventWriter::class)->record(
                    (int) $chat->id,
                    'message.read_through',
                    (int) Auth::id(),
                    (int) $target->id,
                    [
                        'topic_id' => $topicId,
                        'read_through' => (int) $target->id,
                    ]
                );
            }
        });

        return response()->json([
            'status' => 'success',
            'read_through' => $target->id,
        ]);
    }

    /**
     * Возвращает статусы прочтения для сообщений текущего пользователя,
     * которые сейчас отображаются в интерфейсе.
     */
    public function readReceipts(Request $request, Chat $chat)
    {
        abort_unless(
            $chat->users()->where('users.id', Auth::id())->exists(),
            403
        );

        $validated = $request->validate([
            'message_ids' => 'required|array|max:100',
            'message_ids.*' => 'required|integer|distinct',
        ]);

        $messageIds = Message::query()
            ->where('chat_id', $chat->id)
            ->where('sender_id', Auth::id())
            ->whereIn('id', $validated['message_ids'])
            ->pluck('id');

        if ($messageIds->isEmpty()) {
            return response()->json([]);
        }

        $receipts = DB::table('message_reads')
            ->whereIn('message_id', $messageIds)
            ->select(['message_id', 'user_id'])
            ->orderBy('message_id')
            ->get()
            ->groupBy('message_id')
            ->map(fn ($items, $messageId) => [
                'message_id' => (int) $messageId,
                'user_ids' => $items->pluck('user_id')->map(fn ($id) => (int) $id)->values(),
            ])
            ->values();

        return response()->json($receipts);
    }

    /**
     * Получение ID всех сообщений чата (для проверки удалений)
     * Лёгкий запрос — только ID, без IPFS
     */
    public function getMessageIds(Chat $chat)
    {
        if (!$chat->users()->where('user_id', auth()->id())->exists()) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        $cacheKey = "chat:{$chat->id}:message_ids";

        $ids = Cache::remember($cacheKey, self::MESSAGES_CACHE_TTL, function () use ($chat) {
            return $chat->messages()->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })->pluck('id')->toArray();
        });

        return response()->json($ids);
    }

    /**
     * Инвалидация всех кэшей, связанных с чатом
     * Вызывается при создании/редактировании/удалении сообщений
     */
    private function invalidateChatCache(int $chatId): void
    {
        // Удаляем кэш списка сообщений для всех last_id
        // Используем tags, если Redis настроен с поддержкой tags
        // Иначе — удаляем по известным ключам
        
        // Основная первая страница истории (общий поток).
        Cache::forget("chat:{$chatId}:messages:0:0:0");
        Cache::forget("chat:{$chatId}:messages:0");
        
        // Кэш ID сообщений
        Cache::forget("chat:{$chatId}:message_ids");
        
        // Можно также использовать паттерн, если Redis настроен:
        // Cache::tags(["chat:{$chatId}"])->flush();
    }
}