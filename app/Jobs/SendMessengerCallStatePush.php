<?php

namespace App\Jobs;

use App\Exceptions\FirebaseMessagingException;
use App\Models\MessengerPushDevice;
use App\Services\FirebaseMessagingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendMessengerCallStatePush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [5, 30, 120];

    public function __construct(
        public readonly int $deviceId,
        public readonly int $callId,
        public readonly string $event,
    ) {
    }

    public function handle(FirebaseMessagingService $messaging): void
    {
        if (!$messaging->isConfigured() || !in_array($this->event, ['call.answered', 'call.ended'], true)) {
            return;
        }

        $device = MessengerPushDevice::query()
            ->join('chat_devices', function ($join) {
                $join->on('chat_devices.user_id', '=', 'messenger_push_devices.user_id')
                    ->on('chat_devices.device_uuid', '=', 'messenger_push_devices.device_uuid');
            })
            ->where('messenger_push_devices.id', $this->deviceId)
            ->where('messenger_push_devices.platform', 'android')
            ->where('messenger_push_devices.is_active', true)
            ->whereNull('chat_devices.revoked_at')
            ->first(['messenger_push_devices.*']);

        if (!$device) {
            return;
        }

        $call = DB::table('chat_calls')
            ->where('id', $this->callId)
            ->when($this->event === 'call.answered', fn ($query) => $query->whereIn('status', ['accepted', 'ended']))
            ->when($this->event === 'call.ended', fn ($query) => $query->whereIn('status', ['rejected', 'cancelled', 'ended', 'missed']))
            ->first(['id', 'chat_id']);

        if (!$call) {
            return;
        }

        try {
            $messaging->sendDataOnly((string) $device->push_token, [
                'event' => $this->event,
                'call_id' => (string) $call->id,
                'chat_id' => (string) $call->chat_id,
            ], 60);
        } catch (FirebaseMessagingException $exception) {
            if ($exception->isUnregisteredToken()) {
                DB::table('messenger_push_devices')
                    ->where('id', $device->id)
                    ->update(['is_active' => false, 'updated_at' => now()]);
                return;
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        report($exception);
    }
}
