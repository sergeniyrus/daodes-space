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

class SendMessengerCallPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [5, 30, 120];

    public function __construct(
        public readonly int $deviceId,
        public readonly int $callId,
    ) {
    }

    public function handle(FirebaseMessagingService $messaging): void
    {
        if (!$messaging->isConfigured()) {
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
            ->join('users as caller', 'caller.id', '=', 'chat_calls.caller_id')
            ->where('chat_calls.id', $this->callId)
            ->where('chat_calls.callee_id', $device->user_id)
            ->where('chat_calls.status', 'ringing')
            ->where('chat_calls.created_at', '>', now()->subSeconds(60))
            ->first([
                'chat_calls.id',
                'chat_calls.chat_id',
                'chat_calls.call_type',
                'caller.name as caller_name',
            ]);

        if (!$call) {
            return;
        }

        try {
            $messaging->sendDataOnly((string) $device->push_token, [
                'event' => 'call.incoming',
                'call_id' => (string) $call->id,
                'chat_id' => (string) $call->chat_id,
                'call_type' => (string) $call->call_type,
                'caller_name' => filled($call->caller_name) ? (string) $call->caller_name : 'Контакт DESChat',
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
