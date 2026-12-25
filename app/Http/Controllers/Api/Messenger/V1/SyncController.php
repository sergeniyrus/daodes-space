<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\MessengerSyncEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncController extends Controller
{
    public function index(Request $request, Chat $chat): JsonResponse
    {
        $validated = $request->validate([
            'cursor' => ['nullable', 'string', 'max:2048'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'bootstrap' => ['sometimes', 'boolean'],
        ]);

        $userId = (int) $request->user()->id;
        $deviceUuid = (string) $request->header('X-DAODES-DEVICE-ID', '');

        abort_unless($deviceUuid !== '', 403, 'Текущее устройство не указано.');
        abort_unless(
            $chat->users()->where('users.id', $userId)->exists(),
            404,
            'Чат не найден.'
        );

        return DB::transaction(function () use ($request, $chat, $validated, $userId, $deviceUuid) {
            // Match device revocation lock order: chat first, then device.
            $chatRow = DB::table('chats')
                ->where('id', $chat->id)
                ->sharedLock()
                ->first(['id', 'messenger_sync_sequence']);
            abort_unless($chatRow, 404, 'Чат не найден.');

            // A shared device-row lock permits parallel chat syncs from this device.
            // Revocation takes the same row exclusively after locking affected chats.
            $device = DB::table('chat_devices')
                ->where('user_id', $userId)
                ->where('device_uuid', $deviceUuid)
                ->whereNull('revoked_at')
                ->sharedLock()
                ->first(['id']);

            abort_unless($device, 403, 'Устройство не зарегистрировано или отозвано.');

            // Re-check membership after taking the chat lock to serialize with member removal.
            abort_unless(
                $chat->users()->where('users.id', $userId)->exists(),
                404,
                'Чат не найден.'
            );

            $membership = DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', $userId)
                ->first(['sync_joined_sequence']);
            abort_unless($membership, 404, 'Чат не найден.');

            $after = $this->decodeCursor(
                $validated['cursor'] ?? null,
                $userId,
                $deviceUuid,
                (int) $chat->id
            );

            if ($after < 0) {
                return response()->json([
                    'status' => 'resync_required',
                    'reason' => 'cursor_unreadable',
                    'server_watermark' => (int) $chatRow->messenger_sync_sequence,
                ])->header('Cache-Control', 'private, no-store, max-age=0');
            }

            $watermark = (int) $chatRow->messenger_sync_sequence;
            $joinedSequence = (int) ($membership->sync_joined_sequence ?? 0);
            if ($joinedSequence > $watermark) {
                // A restored DB can roll the chat watermark back while retaining a
                // newer membership row. Move the boundary to the restored watermark:
                // older rows stay hidden and future events remain deliverable.
                DB::table('chat_user')
                    ->where('chat_id', $chat->id)
                    ->where('user_id', $userId)
                    ->update(['sync_joined_sequence' => $watermark]);
                $membership->sync_joined_sequence = $watermark;
            }

            if ($after > $watermark) {
                return response()->json([
                    'status' => 'resync_required',
                    'reason' => 'cursor_ahead_of_server',
                    'server_watermark' => $watermark,
                ])->header('Cache-Control', 'private, no-store, max-age=0');
            }

            // The first snapshot is loaded separately by the client. Bootstrap a
            // cursor at the current watermark before that snapshot, so changes
            // racing with the snapshot are replayed on the next sync request.
            if (($validated['bootstrap'] ?? false) && empty($validated['cursor'])) {
                $watermark = (int) $chatRow->messenger_sync_sequence;
                return response()->json([
                    'status' => 'success',
                    'events' => [],
                    'next_cursor' => $watermark > 0
                        ? $this->encodeCursor($userId, $deviceUuid, (int) $chat->id, $watermark)
                        : null,
                    'has_more' => false,
                    'server_watermark' => $watermark,
                ])->header('Cache-Control', 'private, no-store, max-age=0');
            }
    
            // Clamp fresh and previously issued cursors to this membership's history boundary.
            $after = max($after, (int) ($membership->sync_joined_sequence ?? 0));
    
            $limit = (int) ($validated['limit'] ?? 100);
            $watermark = (int) $chatRow->messenger_sync_sequence;
    
            $rows = MessengerSyncEvent::query()
                ->where('chat_id', $chat->id)
                ->where('sequence', '>', $after)
                ->orderBy('sequence')
                ->limit($limit + 1)
                ->get([
                    'id',
                    'sequence',
                    'event_type',
                    'actor_user_id',
                    'subject_id',
                    'metadata',
                    'created_at',
                ]);
    
            // Sequence gaps mean journal rows were lost/pruned or the database was
            // restored inconsistently. A full snapshot is safer than silently skipping.
            $expectedSequence = $after + 1;
            foreach ($rows as $row) {
                if ((int) $row->sequence !== $expectedSequence) {
                    return response()->json([
                        'status' => 'resync_required',
                        'reason' => 'journal_gap',
                        'server_watermark' => $watermark,
                    ])->header('Cache-Control', 'private, no-store, max-age=0');
                }
                $expectedSequence++;
            }

            $hasMore = $rows->count() > $limit;
            $events = $rows->take($limit)->values();
            $lastSequence = $events->isNotEmpty()
                ? (int) $events->last()->sequence
                : $after;

            if (!$hasMore && $lastSequence < $watermark) {
                return response()->json([
                    'status' => 'resync_required',
                    'reason' => 'journal_gap',
                    'server_watermark' => $watermark,
                ])->header('Cache-Control', 'private, no-store, max-age=0');
            }
    
            $nextCursor = $lastSequence > 0
                ? $this->encodeCursor($userId, $deviceUuid, (int) $chat->id, $lastSequence)
                : null;
    
            return response()->json([
                'status' => 'success',
                'events' => $events,
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
                'server_watermark' => $watermark,
            ])->header('Cache-Control', 'private, no-store, max-age=0');
        });
    }

    private function encodeCursor(int $userId, string $deviceUuid, int $chatId, int $sequence): string
    {
        return Crypt::encryptString(json_encode([
            'version' => 1,
            'user_id' => $userId,
            'device_uuid' => $deviceUuid,
            'chat_id' => $chatId,
            'sequence' => $sequence,
        ], JSON_THROW_ON_ERROR));
    }

    private function decodeCursor(?string $cursor, int $userId, string $deviceUuid, int $chatId): int
    {
        if (!$cursor) {
            return 0;
        }

        try {
            $payload = json_decode(Crypt::decryptString($cursor), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            // APP_KEY rotation or an older restored key makes the opaque cursor
            // unreadable. The caller must rebuild its snapshot, not retry forever.
            return -1;
        }

        abort_unless(
            is_array($payload)
            && ($payload['version'] ?? null) === 1
            && (int) ($payload['user_id'] ?? 0) === $userId
            && ($payload['device_uuid'] ?? null) === $deviceUuid
            && (int) ($payload['chat_id'] ?? 0) === $chatId
            && is_int($payload['sequence'] ?? null)
            && $payload['sequence'] >= 0,
            403,
            'Курсор не принадлежит этому аккаунту, устройству или чату.'
        );

        return $payload['sequence'];
    }
}
