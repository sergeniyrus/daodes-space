<?php

namespace App\Services;

use App\Models\MessengerSyncEvent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class MessengerSyncEventWriter
{
    private const ALLOWED_METADATA = [
        'message.created' => ['topic_id', 'message_type', 'key_epoch'],
        'message.edited' => ['topic_id', 'key_epoch'],
        'message.deleted' => ['topic_id'],
        'message.reaction_changed' => ['reaction', 'active'],
        'message.read_through' => ['topic_id', 'read_through'],
        'chat.member_changed' => ['action', 'role'],
        'chat.topic_changed' => ['action'],
        'chat.key_epoch_changed' => ['current_epoch', 'rotation_required'],
        'poll.changed' => ['action'],
        'message.pin_changed' => ['action'],
    ];

    public function record(
        int $chatId,
        string $eventType,
        ?int $actorUserId,
        ?int $subjectId = null,
        array $metadata = [],
    ): MessengerSyncEvent {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Messenger sync events must be written inside the source mutation transaction.');
        }

        if (!array_key_exists($eventType, self::ALLOWED_METADATA)) {
            throw new InvalidArgumentException('Unsupported messenger sync event type.');
        }

        $allowedKeys = self::ALLOWED_METADATA[$eventType];
        if (array_diff(array_keys($metadata), $allowedKeys)) {
            throw new InvalidArgumentException('Messenger sync event metadata contains a non-allow-listed field.');
        }

        foreach ($metadata as $value) {
            if (!is_null($value) && !is_scalar($value)) {
                throw new InvalidArgumentException('Messenger sync event metadata values must be scalar.');
            }
        }

        $chat = DB::table('chats')
            ->where('id', $chatId)
            ->lockForUpdate()
            ->first(['id', 'messenger_sync_sequence']);

        if (!$chat) {
            throw new LogicException('Cannot append a sync event for a missing chat.');
        }

        // The chat-row counter is read under the same row lock as every writer.
        // Unlike MAX(sequence), this remains correct under InnoDB repeatable-read snapshots.
        $sequence = (int) $chat->messenger_sync_sequence + 1;

        DB::table('chats')
            ->where('id', $chatId)
            ->update(['messenger_sync_sequence' => $sequence]);

        return MessengerSyncEvent::query()->create([
            'chat_id' => $chatId,
            'sequence' => $sequence,
            'event_type' => $eventType,
            'actor_user_id' => $actorUserId,
            'subject_id' => $subjectId,
            'metadata' => $metadata ?: null,
            'created_at' => now(),
        ]);
    }
}
