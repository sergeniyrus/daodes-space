<?php

namespace App\Jobs;

use App\Exceptions\FirebaseMessagingException;
use App\Services\FirebaseMessagingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendMessengerMessagePush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $chatId,
        public readonly int $messageId,
        public readonly int $senderId,
        public readonly array $recipientIds,
    ) {
    }

    public function handle(FirebaseMessagingService $messaging): void
    {
        if (!$messaging->isConfigured() || $this->recipientIds === []) {
            return;
        }

        $devices = DB::table('messenger_push_devices')
            ->join('chat_devices', function ($join) {
                $join->on('chat_devices.user_id', '=', 'messenger_push_devices.user_id')
                    ->on('chat_devices.device_uuid', '=', 'messenger_push_devices.device_uuid');
            })
            ->whereIn('messenger_push_devices.user_id', $this->recipientIds)
            ->where('messenger_push_devices.is_active', true)
            ->whereNull('chat_devices.revoked_at')
            ->get([
                'messenger_push_devices.id',
                'messenger_push_devices.push_token',
            ]);

        foreach ($devices as $device) {
            try {
                $messaging->sendDataOnly((string) $device->push_token, [
                    'event' => 'message.created',
                    'chat_id' => (string) $this->chatId,
                    'message_id' => (string) $this->messageId,
                    'sender_id' => (string) $this->senderId,
                ]);
            } catch (FirebaseMessagingException $exception) {
                if ($exception->isUnregisteredToken()) {
                    DB::table('messenger_push_devices')
                        ->where('id', $device->id)
                        ->update(['is_active' => false, 'updated_at' => now()]);
                    continue;
                }

                throw $exception;
            } catch (Throwable $exception) {
                Log::warning('DESChat data-only push delivery failed', [
                    'push_device_id' => $device->id,
                    'chat_id' => $this->chatId,
                    'message_id' => $this->messageId,
                    'error' => $exception->getMessage(),
                ]);
                throw $exception;
            }
        }
    }
}
