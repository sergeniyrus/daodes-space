<?php

namespace App\Http\Controllers;

use App\Jobs\SendChatCallPushNotification;
use App\Jobs\SendMessengerCallPush;
use App\Jobs\SendMessengerCallStatePush;
use App\Models\Chat;
use App\Models\MessengerPushDevice;
use App\Models\UserPushDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\FirebaseMessagingService;

class ChatCallController extends Controller
{
    public function iceServers(Chat $chat)
    {
        $this->ensurePersonalMember($chat);

        abort_unless(
            DB::table('chat_user')->where('chat_id', $chat->id)->count() === 2,
            422,
            'Звонки доступны только в личном чате один на один.'
        );

        $stunUrls = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('chat_calls.stun_urls', 'stun:stun.l.google.com:19302'))
        )));

        $iceServers = $stunUrls ? [['urls' => $stunUrls]] : [];
        $turnUrls = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('chat_calls.turn_urls', ''))
        )));
        $turnSecret = (string) config('chat_calls.turn_secret', '');

        if ($turnUrls && $turnSecret !== '') {
            $ttl = max(300, min(86400, (int) config('chat_calls.turn_ttl', 3600)));
            $username = (now()->addSeconds($ttl)->timestamp) . ':' . Auth::id();
            $credential = base64_encode(hash_hmac('sha1', $username, $turnSecret, true));

            $iceServers[] = [
                'urls' => $turnUrls,
                'username' => $username,
                'credential' => $credential,
            ];
        }

        return response()->json([
            'ice_servers' => $iceServers,
            'turn_enabled' => $turnUrls !== [] && $turnSecret !== '',
        ]);
    }

    public function active(Chat $chat)
    {
        $this->ensurePersonalMember($chat);

        $call = DB::table('chat_calls')
            ->where('chat_id', $chat->id)
            ->whereIn('status', ['ringing', 'accepted'])
            ->where('created_at', '>', now()->subHours(2))
            ->where(function ($query) {
                $query->where('caller_id', Auth::id())
                    ->orWhere('callee_id', Auth::id());
            })
            ->orderByDesc('id')
            ->first();

        if ($call && $call->status === 'ringing' && \Illuminate\Support\Carbon::parse($call->created_at)->lt(now()->subSeconds(60))) {
            DB::table('chat_calls')->where('id', $call->id)->update([
                'status' => 'missed',
                'ended_at' => now(),
                'updated_at' => now(),
            ]);
            $call = null;
        } elseif (
            $call
            && $call->status === 'accepted'
            && (!$call->last_activity_at || \Illuminate\Support\Carbon::parse($call->last_activity_at)->lt(now()->subSeconds(25)))
        ) {
            DB::table('chat_calls')->where('id', $call->id)->update([
                'status' => 'ended',
                'ended_at' => now(),
                'updated_at' => now(),
            ]);
            $call = null;
        }

        return response()->json([
            'call' => $call ? [
                'id' => (int) $call->id,
                'chat_id' => (int) $call->chat_id,
                'caller_id' => (int) $call->caller_id,
                'callee_id' => (int) $call->callee_id,
                'call_type' => $call->call_type,
                'status' => $call->status,
                'is_caller' => (int) $call->caller_id === (int) Auth::id(),
                'created_at' => $call->created_at,
            ] : null,
        ]);
    }

    public function activeForUser()
    {
        $userId = (int) Auth::id();
        $staleRingingAt = now()->subSeconds(60);
        $staleActiveAt = now()->subSeconds(25);

        DB::table('chat_calls')
            ->where('status', 'ringing')
            ->where('created_at', '<=', $staleRingingAt)
            ->where(function ($query) use ($userId) {
                $query->where('caller_id', $userId)->orWhere('callee_id', $userId);
            })
            ->update([
                'status' => 'missed',
                'ended_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('chat_calls')
            ->where('status', 'accepted')
            ->where(function ($query) use ($staleActiveAt) {
                $query->whereNull('last_activity_at')
                    ->orWhere('last_activity_at', '<=', $staleActiveAt);
            })
            ->where(function ($query) use ($userId) {
                $query->where('caller_id', $userId)->orWhere('callee_id', $userId);
            })
            ->update([
                'status' => 'ended',
                'ended_at' => now(),
                'updated_at' => now(),
            ]);

        $call = DB::table('chat_calls')
            ->where('status', 'ringing')
            ->where('callee_id', $userId)
            ->where('created_at', '>', now()->subSeconds(60))
            ->orderByDesc('id')
            ->first();

        if ($call) {
            $this->ensureCallParticipant((int) $call->id);
        }

        return response()->json([
            'call' => $call ? [
                'id' => (int) $call->id,
                'chat_id' => (int) $call->chat_id,
                'caller_id' => (int) $call->caller_id,
                'callee_id' => (int) $call->callee_id,
                'call_type' => $call->call_type,
                'status' => $call->status,
                'is_caller' => (int) $call->caller_id === $userId,
                'created_at' => $call->created_at,
            ] : null,
        ]);
    }

    public function start(Request $request, Chat $chat)
    {
        $this->ensurePersonalMember($chat);

        $validated = $request->validate([
            'call_type' => 'required|in:audio,video',
            'encrypted_offer' => 'required|string|max:50000',
        ]);

        $participantIds = DB::table('chat_user')
            ->where('chat_id', $chat->id)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id);

        if ($participantIds->count() !== 2) {
            return response()->json(['status' => 'error', 'message' => 'Личный звонок доступен только в чате один на один.'], 422);
        }

        $calleeId = (int) $participantIds->first(fn ($id) => $id !== (int) Auth::id());

        if (Schema::hasTable('chat_contact_blocks')) {
            $blocked = DB::table('chat_contact_blocks')
                ->where(function ($query) use ($calleeId) {
                    $query->where('user_id', Auth::id())->where('blocked_user_id', $calleeId);
                })
                ->orWhere(function ($query) use ($calleeId) {
                    $query->where('user_id', $calleeId)->where('blocked_user_id', Auth::id());
                })
                ->exists();

            if ($blocked) {
                return response()->json(['status' => 'error', 'message' => 'Звонок недоступен: один из пользователей заблокировал другого.'], 403);
            }
        }

        $callerId = (int) Auth::id();

        $callId = DB::transaction(function () use ($chat, $callerId, $calleeId, $validated) {
            // Lock both users in a stable order so they cannot join overlapping calls from different chats.
            DB::table('users')
                ->whereIn('id', [$callerId, $calleeId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            DB::table('chats')->where('id', $chat->id)->lockForUpdate()->first();

            $participantIds = [$callerId, $calleeId];
            $staleRingingAt = now()->subSeconds(60);
            $staleActiveAt = now()->subSeconds(25);

            DB::table('chat_calls')
                ->where('status', 'ringing')
                ->where('created_at', '<=', $staleRingingAt)
                ->where(function ($query) use ($participantIds) {
                    $query->whereIn('caller_id', $participantIds)
                        ->orWhereIn('callee_id', $participantIds);
                })
                ->update(['status' => 'missed', 'ended_at' => now(), 'updated_at' => now()]);

            DB::table('chat_calls')
                ->where('status', 'accepted')
                ->where(function ($query) use ($staleActiveAt) {
                    $query->whereNull('last_activity_at')
                        ->orWhere('last_activity_at', '<=', $staleActiveAt);
                })
                ->where(function ($query) use ($participantIds) {
                    $query->whereIn('caller_id', $participantIds)
                        ->orWhereIn('callee_id', $participantIds);
                })
                ->update(['status' => 'ended', 'ended_at' => now(), 'updated_at' => now()]);

            $existing = DB::table('chat_calls')
                ->whereIn('status', ['ringing', 'accepted'])
                ->where('created_at', '>', now()->subHours(2))
                ->where(function ($query) use ($participantIds) {
                    $query->whereIn('caller_id', $participantIds)
                        ->orWhereIn('callee_id', $participantIds);
                })
                ->exists();

            if ($existing) {
                return null;
            }

            $callId = DB::table('chat_calls')->insertGetId([
                'chat_id' => $chat->id,
                'caller_id' => Auth::id(),
                'callee_id' => $calleeId,
                'call_type' => $validated['call_type'],
                'status' => 'ringing',
                'last_activity_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('chat_call_signals')->insert([
                'call_id' => $callId,
                'sender_id' => Auth::id(),
                'signal_type' => 'offer',
                'encrypted_payload' => $validated['encrypted_offer'],
                'created_at' => now(),
            ]);

            return $callId;
        });

        if (!$callId) {
            return response()->json(['status' => 'error', 'message' => 'У вас или собеседника уже есть активный звонок.'], 409);
        }

        // Push не блокирует создание звонка: отправка выполняется через очередь.
        if (app(FirebaseMessagingService::class)->isConfigured()) {
            UserPushDevice::query()
                ->where('user_id', $calleeId)
                ->where('is_active', true)
                ->pluck('id')
                ->each(function ($deviceId) use ($callId) {
                    SendChatCallPushNotification::dispatch((int) $deviceId, (int) $callId);
                });

            MessengerPushDevice::query()
                ->join('chat_devices', function ($join) {
                    $join->on('chat_devices.user_id', '=', 'messenger_push_devices.user_id')
                        ->on('chat_devices.device_uuid', '=', 'messenger_push_devices.device_uuid');
                })
                ->where('messenger_push_devices.user_id', $calleeId)
                ->where('messenger_push_devices.platform', 'android')
                ->where('messenger_push_devices.is_active', true)
                ->whereNull('chat_devices.revoked_at')
                ->pluck('messenger_push_devices.id')
                ->each(function ($deviceId) use ($callId) {
                    SendMessengerCallPush::dispatch((int) $deviceId, (int) $callId);
                });
        }

        return response()->json([
            'status' => 'success',
            'call' => [
                'id' => $callId,
                'call_type' => $validated['call_type'],
                'status' => 'ringing',
            ],
        ], 201);
    }

    public function history()
    {
        $userId = (int) Auth::id();
        $calls = DB::table('chat_calls')
            ->join('users as caller', 'caller.id', '=', 'chat_calls.caller_id')
            ->join('users as callee', 'callee.id', '=', 'chat_calls.callee_id')
            ->where(function ($query) use ($userId) {
                $query->where('chat_calls.caller_id', $userId)->orWhere('chat_calls.callee_id', $userId);
            })
            ->orderByDesc('chat_calls.created_at')->orderByDesc('chat_calls.id')->limit(100)
            ->select([
                'chat_calls.id', 'chat_calls.chat_id', 'chat_calls.caller_id', 'chat_calls.callee_id',
                'chat_calls.call_type', 'chat_calls.status', 'chat_calls.created_at', 'chat_calls.accepted_at', 'chat_calls.ended_at',
            ])
            ->selectRaw('CASE WHEN chat_calls.caller_id = ? THEN chat_calls.callee_id ELSE chat_calls.caller_id END AS peer_id', [$userId])
            ->selectRaw('CASE WHEN chat_calls.caller_id = ? THEN callee.name ELSE caller.name END AS peer_name', [$userId])
            ->get()
            ->map(function ($call) use ($userId) {
                $outgoing = (int) $call->caller_id === $userId;
                $call->direction = $outgoing ? 'outgoing' : 'incoming';
                $call->peer_id = (int) $call->peer_id;
                $acceptedAt = $call->accepted_at ? \Illuminate\Support\Carbon::parse($call->accepted_at) : null;
                $endedAt = $call->ended_at ? \Illuminate\Support\Carbon::parse($call->ended_at) : ($acceptedAt && $call->status === 'accepted' ? now() : null);
                $call->duration_seconds = $acceptedAt && $endedAt ? max(0, (int) $acceptedAt->diffInSeconds($endedAt, false)) : 0;
                return $call;
            });
        return response()->json(['calls' => $calls]);
    }

    public function signals(Request $request, int $call)
    {
        $callRow = $this->ensureCallParticipant($call);
        $afterId = max(0, (int) $request->query('after_id', 0));

        DB::table('chat_calls')->where('id', $call)->update([
            'last_activity_at' => now(),
            'updated_at' => now(),
        ]);

        $signals = DB::table('chat_call_signals')
            ->where('call_id', $call)
            ->where('sender_id', '!=', Auth::id())
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'sender_id', 'signal_type', 'encrypted_payload', 'created_at']);

        return response()->json([
            'status' => $callRow->status,
            'signals' => $signals,
        ]);
    }

    public function signal(Request $request, int $call)
    {
        $callRow = $this->ensureCallParticipant($call);

        $validated = $request->validate([
            'signal_type' => 'required|in:answer,ice,reject,end',
            'encrypted_payload' => 'required_if:signal_type,answer,ice|nullable|string|max:50000',
        ]);

        if (!in_array($callRow->status, ['ringing', 'accepted'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Звонок уже завершён.'], 409);
        }

        $signalType = $validated['signal_type'];
        if (in_array($signalType, ['answer', 'reject'], true)) {
            abort_unless((int) $callRow->callee_id === (int) Auth::id(), 403);
        }

        $userId = (int) Auth::id();
        $transitioned = DB::transaction(function () use ($call, $signalType, $userId) {
            $lockedCall = DB::table('chat_calls')->where('id', $call)->lockForUpdate()->first();
            if (!$lockedCall || !in_array($lockedCall->status, ['ringing', 'accepted'], true)) return false;
            if (in_array($signalType, ['answer', 'reject'], true) && $lockedCall->status !== 'ringing') return false;
            $changes = ['last_activity_at' => now(), 'updated_at' => now()];
            if ($signalType === 'answer') {
                $changes['status'] = 'accepted';
                $changes['accepted_at'] = now();
            } elseif ($signalType === 'reject') {
                $changes['status'] = 'rejected';
                $changes['ended_at'] = now();
            } elseif ($signalType === 'end') {
                $changes['status'] = $lockedCall->status === 'ringing'
                    ? ((int) $lockedCall->caller_id === $userId ? 'cancelled' : 'rejected')
                    : 'ended';
                $changes['ended_at'] = now();
            }
            DB::table('chat_calls')->where('id', $call)->update($changes);
            return true;
        });

        abort_unless($transitioned, 409, 'Звонок уже принят или завершён на другом устройстве.');


        DB::table('chat_call_signals')->insert([
            'call_id' => $call,
            'sender_id' => Auth::id(),
            'signal_type' => $validated['signal_type'],
            'encrypted_payload' => $validated['encrypted_payload'] ?? null,
            'created_at' => now(),
        ]);

        if (in_array($signalType, ['answer', 'reject', 'end'], true)) {
            $targetUserId = $signalType === 'answer'
                ? (int) $callRow->callee_id
                : ((int) $callRow->caller_id === $userId
                    ? (int) $callRow->callee_id
                    : (int) $callRow->caller_id);
            $event = $signalType === 'answer' ? 'call.answered' : 'call.ended';

            MessengerPushDevice::query()
                ->where('user_id', $targetUserId)
                ->where('platform', 'android')
                ->where('is_active', true)
                ->pluck('id')
                ->each(fn ($deviceId) => SendMessengerCallStatePush::dispatch(
                    (int) $deviceId,
                    (int) $call,
                    $event
                ));
        }

        return response()->json(['status' => 'success']);
    }

    private function ensurePersonalMember(Chat $chat): void
    {
        abort_unless($chat->type === 'personal', 422, 'Calls are only available in personal chats.');

        abort_unless(
            DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', Auth::id())
                ->exists(),
            403
        );

        if (Schema::hasTable('chat_contact_blocks')) {
            $otherUserId = (int) DB::table('chat_user')
                ->where('chat_id', $chat->id)
                ->where('user_id', '!=', Auth::id())
                ->value('user_id');

            if ($otherUserId > 0) {
                $blocked = DB::table('chat_contact_blocks')
                    ->where(function ($query) use ($otherUserId) {
                        $query->where('user_id', Auth::id())->where('blocked_user_id', $otherUserId);
                    })
                    ->orWhere(function ($query) use ($otherUserId) {
                        $query->where('user_id', $otherUserId)->where('blocked_user_id', Auth::id());
                    })
                    ->exists();

                abort_if($blocked, 403);
            }
        }
    }

    private function ensureCallParticipant(int $callId): object
    {
        $call = DB::table('chat_calls')->where('id', $callId)->first();
        abort_unless($call, 404);

        abort_unless(
            in_array((int) Auth::id(), [(int) $call->caller_id, (int) $call->callee_id], true),
            403
        );

        abort_unless(
            DB::table('chat_user')
                ->where('chat_id', $call->chat_id)
                ->where('user_id', Auth::id())
                ->exists(),
            403
        );

        if (Schema::hasTable('chat_contact_blocks')) {
            $otherUserId = (int) $call->caller_id === (int) Auth::id()
                ? (int) $call->callee_id
                : (int) $call->caller_id;

            $blocked = DB::table('chat_contact_blocks')
                ->where(function ($query) use ($otherUserId) {
                    $query->where('user_id', Auth::id())->where('blocked_user_id', $otherUserId);
                })
                ->orWhere(function ($query) use ($otherUserId) {
                    $query->where('user_id', $otherUserId)->where('blocked_user_id', Auth::id());
                })
                ->exists();

            abort_if($blocked, 403);
        }

        return $call;
    }
}
