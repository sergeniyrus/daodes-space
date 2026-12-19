<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Log;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use App\Http\Controllers\UserStatusController;
use App\Http\Controllers\TelegramBotController;
use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\AIController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\AppReleaseController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Middleware\ReleaseAdmin;

/*
|--------------------------------------------------------------------------
| Telegram webhook
|--------------------------------------------------------------------------
*/

// Route::post('/telegram/webhook', [TelegramBotController::class, 'handle']);

/*
|--------------------------------------------------------------------------
| ONLINE API
|--------------------------------------------------------------------------
|
| sendBeacon использует cookie → web-сессия и auth.
| CSRF отключён только для этого endpoint, как в исходной реализации.
|
*/
Route::middleware(['web', 'auth'])->group(function () {
    Route::post('/user/online', function () {
        Log::info('📡 ONLINE ROUTE HIT', [
            'user_id' => auth()->id(),
            'time' => now()->toDateTimeString(),
            'route' => request()->path(),
        ]);

        return app(UserStatusController::class)->online(request());
    })
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('api.user.online');
});

/*
|--------------------------------------------------------------------------
| PAYMENT PROVIDER WEBHOOKS
|--------------------------------------------------------------------------
|
| Отдельный API endpoint без пользовательской сессии и CSRF.
| Онлайн-провайдер должен быть явно зарегистрирован в config/payments.php.
|
*/
Route::post('/webhooks/payments/{provider}', PaymentWebhookController::class)
    ->where('provider', '[a-z0-9_-]{1,64}')
    ->middleware('throttle:120,1')
    ->name('payments.webhook');

Route::get('/app/version', [AppVersionController::class, 'check']);

/*
|--------------------------------------------------------------------------
| DAODES AI ENGINE — ADMIN ONLY
|--------------------------------------------------------------------------
|
| Сохраняем прежние URL, но включаем web session, auth и ReleaseAdmin.
| ReleaseAdmin в текущем проекте разрешает доступ пользователю с ID = 3.
|
*/
Route::middleware(['web', 'auth', ReleaseAdmin::class])->group(function () {
    Route::get('/ai/patches', [AIController::class, 'patches']);
    Route::post('/ai/patch/approve', [AIController::class, 'approve']);
    Route::post('/ai/patch/reject', [AIController::class, 'reject']);
});

Route::get(
    '/organizations/{organization}/menu',
    [MenuController::class, 'index']
);

Route::get(
    '/recipe-calculator/releases/latest',
    [AppReleaseController::class, 'latest']
);

Route::get(
    '/app/releases/{release}/download',
    [AppReleaseController::class, 'download']
)->name('releases.download');

/*
|--------------------------------------------------------------------------
| RELEASE ADMIN PANEL
|--------------------------------------------------------------------------
|
| Управление релизами приложения «Ёлки Иголки».
| Существующие маршруты управления релизами не изменены.
|
*/

// Route::middleware([
//     'auth',
//     ReleaseAdmin::class,
// ])
//     ->prefix('admin/releases')
//     ->name('admin.releases.')
//     ->group(function () {
//
//         Route::get('/', [ReleaseAdminController::class, 'index'])->name('index');
//         Route::get('/create', [ReleaseAdminController::class, 'create'])->name('create');
//         Route::post('/', [ReleaseAdminController::class, 'store'])->name('store');
//         Route::get('/{release}/edit', [ReleaseAdminController::class, 'edit'])->name('edit');
//         Route::put('/{release}', [ReleaseAdminController::class, 'update'])->name('update');
//         Route::delete('/{release}', [ReleaseAdminController::class, 'destroy'])->name('destroy');
//         Route::post('/{release}/activate', [ReleaseAdminController::class, 'activate'])->name('activate');
//     });

/*
|--------------------------------------------------------------------------
| DAODES Mobile API v1
|--------------------------------------------------------------------------
|
| Версионированный API мобильного приложения. Существующие endpoints выше
| остаются без изменений и сохраняют прежние URL и middleware.
|
*/
Route::prefix('mobile/v1')->name('api.mobile.v1.')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'application' => 'DAODES',
        'api_version' => 'v1',
    ]))->name('health');

    Route::post('/auth/login', [\App\Http\Controllers\Api\Mobile\V1\AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('auth.login');

    Route::get('/organizations', [\App\Http\Controllers\Api\Mobile\V1\OrganizationController::class, 'index'])
        ->name('organizations.index');

    Route::get('/organizations/{organization}', [\App\Http\Controllers\Api\Mobile\V1\OrganizationController::class, 'show'])
        ->whereNumber('organization')
        ->name('organizations.show');

    Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureMessengerApiAbility::class])->group(function () {
        Route::get('/me', [\App\Http\Controllers\Api\Messenger\V1\AuthController::class, 'me'])->name('me');
        Route::post('/auth/logout', [\App\Http\Controllers\Api\Messenger\V1\AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/auth/qr/{challenge}', [\App\Http\Controllers\Auth\QrLoginController::class, 'details'])->whereUuid('challenge')->middleware('throttle:30,1')->name('auth.qr.details');
        Route::post('/auth/qr/{challenge}/approve', [\App\Http\Controllers\Auth\QrLoginController::class, 'approve'])->whereUuid('challenge')->middleware('throttle:10,1')->name('auth.qr.approve');

        // Seed v2, device enrollment and recovery.
        Route::get('/devices', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'index'])->middleware('throttle:30,1')->name('devices.index');
        Route::post('/devices/seed-challenge', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'challenge'])->middleware('throttle:10,1')->name('devices.seed-challenge');
        Route::post('/devices/seed-migration-challenge', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'migrationChallenge'])->middleware('throttle:5,1')->name('devices.seed-migration-challenge');
        Route::post('/devices/seed-migrate', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'migrateSeed'])->middleware('throttle:5,1')->name('devices.seed-migrate');
        Route::post('/devices/enroll', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'enroll'])->middleware('throttle:10,1')->name('devices.enroll');
        Route::delete('/devices/{device}', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'revoke'])->whereNumber('device')->middleware('throttle:5,1')->name('devices.revoke');
        Route::get('/devices/rotation-pending', [\App\Http\Controllers\ChatDeviceController::class, 'pendingRotations'])->middleware('throttle:30,1')->name('devices.rotation-pending');
        Route::post('/devices/{deviceUuid}/recovery-backup', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'recoveryBackup'])->whereUuid('deviceUuid')->middleware('throttle:5,1')->name('devices.recovery-backup');
        Route::get('/devices/recovery-status', [\App\Http\Controllers\ChatDeviceController::class, 'recoveryStatus'])->middleware('throttle:30,1')->name('devices.recovery-status');
        Route::get('/devices/shareable-chats', [\App\Http\Controllers\ChatDeviceController::class, 'shareableChats'])->middleware('throttle:30,1')->name('devices.shareable-chats');
        Route::post('/devices/{device}/chat-keys', [\App\Http\Controllers\ChatDeviceController::class, 'shareKeys'])->whereNumber('device')->middleware('throttle:30,1')->name('devices.share-keys');

        // Conversations and encrypted message transport. Existing controllers keep the E2EE/IPFS format.
        Route::get('/conversations', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'index'])->middleware('throttle:60,1')->name('conversations.index');
        Route::get('/conversations/{chat}', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'show'])->whereNumber('chat')->middleware('throttle:60,1')->name('conversations.show');
        Route::get('/conversations/{chat}/key', [\App\Http\Controllers\ChatController::class, 'myKey'])->whereNumber('chat')->middleware('throttle:60,1')->name('conversations.key');
        Route::get('/conversations', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'index'])->name('conversations.index');
        Route::get('/conversations/{chat}', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'show'])->whereNumber('chat')->name('conversations.show');
        Route::get('/conversations/{chat}/messages', [\App\Http\Controllers\MessageController::class, 'index'])->whereNumber('chat')->middleware('throttle:120,1')->name('conversations.messages.index');
        Route::post('/conversations/{chat}/messages', [\App\Http\Controllers\MessageController::class, 'store'])->whereNumber('chat')->middleware('throttle:30,1')->name('conversations.messages.store');
        Route::post('/conversations/{chat}/read', [\App\Http\Controllers\MessageController::class, 'markRead'])->whereNumber('chat')->middleware('throttle:120,1')->name('conversations.read');

        Route::get('/chats/{chat}/keys/rotation-context', [\App\Http\Controllers\ChatKeyEpochController::class, 'rotationContext'])->whereNumber('chat')->middleware('throttle:30,1')->name('keys.rotation-context');
        Route::post('/chats/{chat}/keys/rotate', [\App\Http\Controllers\ChatKeyEpochController::class, 'rotate'])->whereNumber('chat')->middleware('throttle:10,1')->name('keys.rotate');

        // Contacts and relationship management.
        Route::get('/contacts', [\App\Http\Controllers\ChatContactsController::class, 'indexApi'])->middleware('throttle:60,1')->name('contacts.index');
        Route::post('/contacts/{user}/requests', [\App\Http\Controllers\ChatContactsController::class, 'sendRequest'])->name('contacts.requests.store');
        Route::post('/contacts/requests/{contactRequest}/accept', [\App\Http\Controllers\ChatContactsController::class, 'acceptRequest'])->whereNumber('contactRequest')->name('contacts.requests.accept');
        Route::post('/contacts/requests/{contactRequest}/decline', [\App\Http\Controllers\ChatContactsController::class, 'declineRequest'])->whereNumber('contactRequest')->name('contacts.requests.decline');
        Route::delete('/contacts/{user}', [\App\Http\Controllers\ChatContactsController::class, 'destroy'])->name('contacts.destroy');
        Route::post('/contacts/{user}/block', [\App\Http\Controllers\ChatContactsController::class, 'block'])->name('contacts.block');
        Route::delete('/contacts/{user}/block', [\App\Http\Controllers\ChatContactsController::class, 'unblock'])->name('contacts.unblock');

        // Chat creation, folders, preferences, participants and topics.
        Route::post('/chats', [\App\Http\Controllers\ChatController::class, 'store'])->middleware('throttle:20,1')->name('chats.store');
        Route::post('/chats/saved', [\App\Http\Controllers\ChatController::class, 'createSavedMessages'])->middleware('throttle:10,1')->name('chats.saved');
        Route::post('/chats/create-with-user/{userId}', [\App\Http\Controllers\ChatController::class, 'createWithUser'])->whereNumber('userId')->middleware('throttle:20,1')->name('chats.create-with-user');
        Route::post('/chats/create-or-open/{userId}', [\App\Http\Controllers\ChatController::class, 'createOrOpen'])->whereNumber('userId')->middleware('throttle:20,1')->name('chats.create-or-open');
        Route::patch('/chats/{chat}/favorite', [\App\Http\Controllers\ChatController::class, 'updateFavorite'])->whereNumber('chat')->name('chats.favorite');
        Route::patch('/chats/{chat}/folder', [\App\Http\Controllers\ChatController::class, 'updateChatFolder'])->whereNumber('chat')->name('chats.folder');
        Route::get('/chat-folders', [\App\Http\Controllers\ChatController::class, 'folders'])->name('folders.index');
        Route::post('/chat-folders', [\App\Http\Controllers\ChatController::class, 'createFolder'])->name('folders.create');
        Route::patch('/chat-folders/{folderId}', [\App\Http\Controllers\ChatController::class, 'renameFolder'])->whereNumber('folderId')->name('folders.rename');
        Route::delete('/chat-folders/{folderId}', [\App\Http\Controllers\ChatController::class, 'deleteFolder'])->whereNumber('folderId')->name('folders.delete');
        Route::post('/chats/{chat}/mute', [\App\Http\Controllers\ChatController::class, 'updateMute'])->whereNumber('chat')->name('chats.mute');
        Route::get('/chats/{chat}/mention-users', [\App\Http\Controllers\ChatController::class, 'mentionUsers'])->whereNumber('chat')->name('chats.mention-users');
        Route::post('/chats/{chat}/participants', [\App\Http\Controllers\ChatController::class, 'addParticipant'])->whereNumber('chat')->name('chats.participants.add');
        Route::delete('/chats/{chat}/participants/{user}', [\App\Http\Controllers\ChatController::class, 'removeParticipant'])->whereNumber('chat')->whereNumber('user')->name('chats.participants.remove');
        Route::patch('/chats/{chat}/participants/{user}/role', [\App\Http\Controllers\ChatController::class, 'updateParticipantRole'])->whereNumber('chat')->whereNumber('user')->name('chats.participants.role');
        Route::post('/chats/{chat}/topics', [\App\Http\Controllers\ChatController::class, 'createTopic'])->whereNumber('chat')->name('chats.topics.store');

        // Message lifecycle, attachments, polls, reactions, pinned messages and receipts.
        Route::patch('/messages/{message}', [\App\Http\Controllers\MessageController::class, 'update'])->whereNumber('message')->name('messages.update');
        Route::delete('/messages/{message}', [\App\Http\Controllers\MessageController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');
        Route::post('/messages/{message}/reactions', [\App\Http\Controllers\MessageController::class, 'toggleReaction'])->whereNumber('message')->middleware('throttle:60,1')->name('messages.reactions');
        Route::post('/messages/{message}/pin', [\App\Http\Controllers\MessageController::class, 'pin'])->whereNumber('message')->name('messages.pin');
        Route::delete('/messages/{message}/pin', [\App\Http\Controllers\MessageController::class, 'unpin'])->whereNumber('message')->name('messages.unpin');
        Route::get('/conversations/{chat}/pinned-messages', [\App\Http\Controllers\MessageController::class, 'pinnedMessages'])->whereNumber('chat')->name('messages.pinned');
        Route::patch('/conversations/{chat}/pinned-messages/order', [\App\Http\Controllers\MessageController::class, 'reorderPinnedMessages'])->whereNumber('chat')->name('messages.pinned.order');
        Route::get('/messages/{message}/reply-info', [\App\Http\Controllers\MessageController::class, 'getReplyInfo'])->whereNumber('message')->name('messages.reply-info');
        Route::get('/conversations/{chat}/message-ids', [\App\Http\Controllers\MessageController::class, 'getMessageIds'])->whereNumber('chat')->name('messages.ids');
        Route::post('/conversations/{chat}/read-receipts', [\App\Http\Controllers\MessageController::class, 'readReceipts'])->whereNumber('chat')->name('messages.read-receipts');
        Route::post('/conversations/{chat}/attachments', [\App\Http\Controllers\MessageController::class, 'uploadAttachment'])->whereNumber('chat')->middleware('throttle:20,1')->name('attachments.upload');
        Route::get('/conversations/{chat}/messages/{message}/attachments/{attachment}', [\App\Http\Controllers\MessageController::class, 'downloadAttachment'])->whereNumber('chat')->whereNumber('message')->whereNumber('attachment')->name('attachments.download');
        Route::post('/messages/{message}/transcribe', [\App\Http\Controllers\MessageController::class, 'transcribeVoice'])->whereNumber('message')->middleware('throttle:10,1')->name('messages.transcribe');
        Route::get('/messages/{message}/poll-results', [\App\Http\Controllers\MessageController::class, 'pollResults'])->whereNumber('message')->name('polls.results');
        Route::post('/messages/{message}/poll-votes', [\App\Http\Controllers\MessageController::class, 'votePoll'])->whereNumber('message')->name('polls.vote');
        Route::post('/messages/{message}/poll-close', [\App\Http\Controllers\MessageController::class, 'closePoll'])->whereNumber('message')->name('polls.close');

        // Stories and channel stories.
        Route::get('/stories', [\App\Http\Controllers\ChatStoriesController::class, 'index'])->name('stories.index');
        Route::get('/stories/contacts', [\App\Http\Controllers\ChatStoriesController::class, 'contacts'])->name('stories.contacts');
        Route::post('/stories', [\App\Http\Controllers\ChatStoriesController::class, 'store'])->middleware('throttle:10,1')->name('stories.store');
        Route::get('/stories/{story}/key', [\App\Http\Controllers\ChatStoriesController::class, 'key'])->whereNumber('story')->name('stories.key');
        Route::get('/stories/{story}/media', [\App\Http\Controllers\ChatStoriesController::class, 'media'])->whereNumber('story')->name('stories.media');
        Route::post('/stories/{story}/view', [\App\Http\Controllers\ChatStoriesController::class, 'view'])->whereNumber('story')->name('stories.view');
        Route::get('/stories/{story}/views', [\App\Http\Controllers\ChatStoriesController::class, 'views'])->whereNumber('story')->name('stories.views');
        Route::post('/stories/{story}/reactions', [\App\Http\Controllers\ChatStoriesController::class, 'toggleReaction'])->whereNumber('story')->name('stories.reactions');
        Route::delete('/stories/{story}', [\App\Http\Controllers\ChatStoriesController::class, 'destroy'])->whereNumber('story')->name('stories.destroy');
        Route::get('/chats/{chat}/stories', [\App\Http\Controllers\ChatChannelStoriesController::class, 'index'])->whereNumber('chat')->name('channel-stories.index');
        Route::get('/chats/{chat}/stories/contacts', [\App\Http\Controllers\ChatChannelStoriesController::class, 'contacts'])->whereNumber('chat')->name('channel-stories.contacts');
        Route::post('/chats/{chat}/stories', [\App\Http\Controllers\ChatChannelStoriesController::class, 'store'])->whereNumber('chat')->name('channel-stories.store');
        Route::get('/chats/{chat}/stories/{story}/key', [\App\Http\Controllers\ChatChannelStoriesController::class, 'key'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.key');
        Route::get('/chats/{chat}/stories/{story}/media', [\App\Http\Controllers\ChatChannelStoriesController::class, 'media'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.media');
        Route::post('/chats/{chat}/stories/{story}/view', [\App\Http\Controllers\ChatChannelStoriesController::class, 'view'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.view');
        Route::get('/chats/{chat}/stories/{story}/views', [\App\Http\Controllers\ChatChannelStoriesController::class, 'views'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.views');
        Route::post('/chats/{chat}/stories/{story}/reactions', [\App\Http\Controllers\ChatChannelStoriesController::class, 'toggleReaction'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.reactions');
        Route::delete('/chats/{chat}/stories/{story}', [\App\Http\Controllers\ChatChannelStoriesController::class, 'destroy'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.destroy');

        // Scheduled messages, calls, meetings, moderation and channel settings.
        Route::get('/chats/{chat}/scheduled-messages', [\App\Http\Controllers\ChatScheduledMessageController::class, 'index'])->whereNumber('chat')->name('scheduled.index');
        Route::post('/chats/{chat}/scheduled-messages', [\App\Http\Controllers\ChatScheduledMessageController::class, 'store'])->whereNumber('chat')->middleware('throttle:20,1')->name('scheduled.store');
        Route::patch('/chats/{chat}/scheduled-messages/{scheduledMessage}', [\App\Http\Controllers\ChatScheduledMessageController::class, 'update'])->whereNumber('chat')->whereNumber('scheduledMessage')->name('scheduled.update');
        Route::delete('/chats/{chat}/scheduled-messages/{scheduledMessage}', [\App\Http\Controllers\ChatScheduledMessageController::class, 'destroy'])->whereNumber('chat')->whereNumber('scheduledMessage')->name('scheduled.destroy');
        Route::get('/chats/{chat}/calls/ice-servers', [\App\Http\Controllers\ChatCallController::class, 'iceServers'])->whereNumber('chat')->name('calls.ice');
        Route::get('/chats/{chat}/calls/active', [\App\Http\Controllers\ChatCallController::class, 'active'])->whereNumber('chat')->name('calls.active');
        Route::post('/chats/{chat}/calls', [\App\Http\Controllers\ChatCallController::class, 'start'])->whereNumber('chat')->middleware('throttle:10,1')->name('calls.start');
        Route::get('/calls/{call}/signals', [\App\Http\Controllers\ChatCallController::class, 'signals'])->whereNumber('call')->name('calls.signals');
        Route::post('/calls/{call}/signals', [\App\Http\Controllers\ChatCallController::class, 'signal'])->whereNumber('call')->name('calls.signal');
        Route::get('/chats/{chat}/meetings', [\App\Http\Controllers\ChatMeetingController::class, 'index'])->whereNumber('chat')->name('meetings.index');
        Route::post('/chats/{chat}/meetings', [\App\Http\Controllers\ChatMeetingController::class, 'store'])->whereNumber('chat')->name('meetings.store');
        Route::post('/meetings/{meeting}/response', [\App\Http\Controllers\ChatMeetingController::class, 'respond'])->whereNumber('meeting')->name('meetings.respond');
        Route::delete('/meetings/{meeting}', [\App\Http\Controllers\ChatMeetingController::class, 'destroy'])->whereNumber('meeting')->name('meetings.destroy');
        Route::post('/meetings/{meeting}/livekit-token', [\App\Http\Controllers\ChatGroupCallController::class, 'token'])->whereNumber('meeting')->middleware('throttle:10,1')->name('meetings.livekit-token');
        Route::get('/chats/{chat}/moderation', [\App\Http\Controllers\ChatModerationController::class, 'index'])->whereNumber('chat')->name('moderation.index');
        Route::post('/chats/{chat}/messages/{message}/reports', [\App\Http\Controllers\ChatModerationController::class, 'store'])->whereNumber('chat')->whereNumber('message')->name('moderation.reports.store');
        Route::patch('/chats/{chat}/moderation/reports/{report}', [\App\Http\Controllers\ChatModerationController::class, 'update'])->whereNumber('chat')->whereNumber('report')->name('moderation.reports.update');
        Route::put('/chats/{chat}/moderation-settings', [\App\Http\Controllers\ChatChannelSettingsController::class, 'updateModeration'])->whereNumber('chat')->name('moderation.settings');
        Route::put('/chats/{chat}/channel-settings', [\App\Http\Controllers\ChatChannelSettingsController::class, 'update'])->whereNumber('chat')->name('channel.settings');
        Route::post('/chats/{chat}/channel-photo', [\App\Http\Controllers\ChatChannelSettingsController::class, 'photo'])->whereNumber('chat')->middleware('throttle:10,1')->name('channel.photo');

        // Chat notification preferences and public key discovery.
        Route::get('/realtime/config', [\App\Http\Controllers\Api\Messenger\V1\RealtimeController::class, 'config'])->name('realtime.config');
        Route::post('/broadcasting/auth', [\App\Http\Controllers\Api\Messenger\V1\RealtimeController::class, 'auth'])->name('broadcasting.auth');
        Route::get('/notifications', [\App\Http\Controllers\ChatController::class, 'notificationsApi'])->name('notifications.index');
        Route::post('/notifications/{notification}/mark-as-read', [\App\Http\Controllers\ChatController::class, 'markAsReadApi'])->whereNumber('notification')->name('notifications.read');
        Route::post('/chat-call-push/devices/status', [\App\Http\Controllers\ChatCallPushDeviceController::class, 'status'])->middleware('throttle:30,1')->name('call-push.status');
        Route::post('/chat-call-push/devices', [\App\Http\Controllers\ChatCallPushDeviceController::class, 'store'])->middleware('throttle:10,1')->name('call-push.store');
        Route::delete('/chat-call-push/devices', [\App\Http\Controllers\ChatCallPushDeviceController::class, 'destroy'])->middleware('throttle:20,1')->name('call-push.destroy');
        Route::post('/users/public-keys', [\App\Http\Controllers\UserKeyController::class, 'getPublicKeys'])->middleware('throttle:60,1')->name('keys.account');
        Route::post('/users/device-public-keys', [\App\Http\Controllers\UserKeyController::class, 'getDevicePublicKeys'])->middleware('throttle:60,1')->name('keys.devices');
    });;
});

/*
|--------------------------------------------------------------------------
| DESChat API v1 — primary DAODES accounts
|--------------------------------------------------------------------------
*/
Route::prefix('messenger/v1')->name('api.messenger.v1.')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'application' => 'DAODES DESChat',
        'api_version' => 'v1',
    ]))->name('health');

    Route::post('/auth/login', [\App\Http\Controllers\Api\Messenger\V1\AuthController::class, 'login'])
        ->middleware('throttle:10,1')->name('auth.login');

    Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureMessengerApiAbility::class])->group(function () {
        Route::get('/auth/qr/{challenge}', [\App\Http\Controllers\Auth\QrLoginController::class, 'details'])
            ->whereUuid('challenge')->middleware('throttle:30,1')->name('auth.qr.details');
        Route::post('/auth/qr/{challenge}/approve', [\App\Http\Controllers\Auth\QrLoginController::class, 'approve'])
            ->whereUuid('challenge')->middleware('throttle:10,1')->name('auth.qr.approve');
        Route::get('/me', [\App\Http\Controllers\Api\Messenger\V1\AuthController::class, 'me'])
            ->name('me');
        Route::post('/auth/logout', [\App\Http\Controllers\Api\Messenger\V1\AuthController::class, 'logout'])
            ->name('auth.logout');

        // Full DESChat API surface (kept separate from the customer mobile API).
        // Seed v2, device enrollment and recovery.
        Route::get('/devices', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'index'])->middleware('throttle:30,1')->name('devices.index');
        Route::post('/devices/seed-challenge', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'challenge'])->middleware('throttle:10,1')->name('devices.seed-challenge');
        Route::post('/devices/seed-migration-challenge', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'migrationChallenge'])->middleware('throttle:5,1')->name('devices.seed-migration-challenge');
        Route::post('/devices/seed-migrate', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'migrateSeed'])->middleware('throttle:5,1')->name('devices.seed-migrate');
        Route::post('/devices/enroll', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'enroll'])->middleware('throttle:10,1')->name('devices.enroll');
        Route::delete('/devices/{device}', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'revoke'])->whereNumber('device')->middleware('throttle:5,1')->name('devices.revoke');
        Route::get('/devices/rotation-pending', [\App\Http\Controllers\ChatDeviceController::class, 'pendingRotations'])->middleware('throttle:30,1')->name('devices.rotation-pending');
        Route::post('/devices/{deviceUuid}/recovery-backup', [\App\Http\Controllers\Api\Messenger\V1\DeviceController::class, 'recoveryBackup'])->whereUuid('deviceUuid')->middleware('throttle:5,1')->name('devices.recovery-backup');
        Route::get('/devices/recovery-status', [\App\Http\Controllers\ChatDeviceController::class, 'recoveryStatus'])->middleware('throttle:30,1')->name('devices.recovery-status');
        Route::get('/devices/shareable-chats', [\App\Http\Controllers\ChatDeviceController::class, 'shareableChats'])->middleware('throttle:30,1')->name('devices.shareable-chats');
        Route::post('/devices/{device}/chat-keys', [\App\Http\Controllers\ChatDeviceController::class, 'shareKeys'])->whereNumber('device')->middleware('throttle:30,1')->name('devices.share-keys');

        // Conversations and encrypted message transport. Existing controllers keep the E2EE/IPFS format.
        Route::get('/conversations', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'index'])->middleware('throttle:60,1')->name('conversations.index');
        Route::get('/conversations/{chat}', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'show'])->whereNumber('chat')->middleware('throttle:60,1')->name('conversations.show');
        Route::get('/conversations/{chat}/key', [\App\Http\Controllers\ChatController::class, 'myKey'])->whereNumber('chat')->middleware('throttle:60,1')->name('conversations.key');
        Route::get('/conversations', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'index'])->name('conversations.index');
        Route::get('/conversations/{chat}', [\App\Http\Controllers\Api\Messenger\V1\ConversationController::class, 'show'])->whereNumber('chat')->name('conversations.show');
        Route::get('/conversations/{chat}/messages', [\App\Http\Controllers\MessageController::class, 'index'])->whereNumber('chat')->middleware('throttle:120,1')->name('conversations.messages.index');
        Route::post('/conversations/{chat}/messages', [\App\Http\Controllers\MessageController::class, 'store'])->whereNumber('chat')->middleware('throttle:30,1')->name('conversations.messages.store');
        Route::post('/conversations/{chat}/read', [\App\Http\Controllers\MessageController::class, 'markRead'])->whereNumber('chat')->middleware('throttle:120,1')->name('conversations.read');

        Route::get('/chats/{chat}/keys/rotation-context', [\App\Http\Controllers\ChatKeyEpochController::class, 'rotationContext'])->whereNumber('chat')->middleware('throttle:30,1')->name('keys.rotation-context');
        Route::post('/chats/{chat}/keys/rotate', [\App\Http\Controllers\ChatKeyEpochController::class, 'rotate'])->whereNumber('chat')->middleware('throttle:10,1')->name('keys.rotate');

        // Contacts and relationship management.
        Route::get('/contacts', [\App\Http\Controllers\ChatContactsController::class, 'indexApi'])->middleware('throttle:60,1')->name('contacts.index');
        Route::post('/contacts/{user}/requests', [\App\Http\Controllers\ChatContactsController::class, 'sendRequest'])->name('contacts.requests.store');
        Route::post('/contacts/requests/{contactRequest}/accept', [\App\Http\Controllers\ChatContactsController::class, 'acceptRequest'])->whereNumber('contactRequest')->name('contacts.requests.accept');
        Route::post('/contacts/requests/{contactRequest}/decline', [\App\Http\Controllers\ChatContactsController::class, 'declineRequest'])->whereNumber('contactRequest')->name('contacts.requests.decline');
        Route::delete('/contacts/{user}', [\App\Http\Controllers\ChatContactsController::class, 'destroy'])->name('contacts.destroy');
        Route::post('/contacts/{user}/block', [\App\Http\Controllers\ChatContactsController::class, 'block'])->name('contacts.block');
        Route::delete('/contacts/{user}/block', [\App\Http\Controllers\ChatContactsController::class, 'unblock'])->name('contacts.unblock');

        // Chat creation, folders, preferences, participants and topics.
        Route::post('/chats', [\App\Http\Controllers\ChatController::class, 'store'])->middleware('throttle:20,1')->name('chats.store');
        Route::post('/chats/saved', [\App\Http\Controllers\ChatController::class, 'createSavedMessages'])->middleware('throttle:10,1')->name('chats.saved');
        Route::post('/chats/create-with-user/{userId}', [\App\Http\Controllers\ChatController::class, 'createWithUser'])->whereNumber('userId')->middleware('throttle:20,1')->name('chats.create-with-user');
        Route::post('/chats/create-or-open/{userId}', [\App\Http\Controllers\ChatController::class, 'createOrOpen'])->whereNumber('userId')->middleware('throttle:20,1')->name('chats.create-or-open');
        Route::patch('/chats/{chat}/favorite', [\App\Http\Controllers\ChatController::class, 'updateFavorite'])->whereNumber('chat')->name('chats.favorite');
        Route::patch('/chats/{chat}/folder', [\App\Http\Controllers\ChatController::class, 'updateChatFolder'])->whereNumber('chat')->name('chats.folder');
        Route::get('/chat-folders', [\App\Http\Controllers\ChatController::class, 'folders'])->name('folders.index');
        Route::post('/chat-folders', [\App\Http\Controllers\ChatController::class, 'createFolder'])->name('folders.create');
        Route::patch('/chat-folders/{folderId}', [\App\Http\Controllers\ChatController::class, 'renameFolder'])->whereNumber('folderId')->name('folders.rename');
        Route::delete('/chat-folders/{folderId}', [\App\Http\Controllers\ChatController::class, 'deleteFolder'])->whereNumber('folderId')->name('folders.delete');
        Route::post('/chats/{chat}/mute', [\App\Http\Controllers\ChatController::class, 'updateMute'])->whereNumber('chat')->name('chats.mute');
        Route::get('/chats/{chat}/mention-users', [\App\Http\Controllers\ChatController::class, 'mentionUsers'])->whereNumber('chat')->name('chats.mention-users');
        Route::post('/chats/{chat}/participants', [\App\Http\Controllers\ChatController::class, 'addParticipant'])->whereNumber('chat')->name('chats.participants.add');
        Route::delete('/chats/{chat}/participants/{user}', [\App\Http\Controllers\ChatController::class, 'removeParticipant'])->whereNumber('chat')->whereNumber('user')->name('chats.participants.remove');
        Route::patch('/chats/{chat}/participants/{user}/role', [\App\Http\Controllers\ChatController::class, 'updateParticipantRole'])->whereNumber('chat')->whereNumber('user')->name('chats.participants.role');
        Route::post('/chats/{chat}/topics', [\App\Http\Controllers\ChatController::class, 'createTopic'])->whereNumber('chat')->name('chats.topics.store');

        // Message lifecycle, attachments, polls, reactions, pinned messages and receipts.
        Route::patch('/messages/{message}', [\App\Http\Controllers\MessageController::class, 'update'])->whereNumber('message')->name('messages.update');
        Route::delete('/messages/{message}', [\App\Http\Controllers\MessageController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');
        Route::post('/messages/{message}/reactions', [\App\Http\Controllers\MessageController::class, 'toggleReaction'])->whereNumber('message')->middleware('throttle:60,1')->name('messages.reactions');
        Route::post('/messages/{message}/pin', [\App\Http\Controllers\MessageController::class, 'pin'])->whereNumber('message')->name('messages.pin');
        Route::delete('/messages/{message}/pin', [\App\Http\Controllers\MessageController::class, 'unpin'])->whereNumber('message')->name('messages.unpin');
        Route::get('/conversations/{chat}/pinned-messages', [\App\Http\Controllers\MessageController::class, 'pinnedMessages'])->whereNumber('chat')->name('messages.pinned');
        Route::patch('/conversations/{chat}/pinned-messages/order', [\App\Http\Controllers\MessageController::class, 'reorderPinnedMessages'])->whereNumber('chat')->name('messages.pinned.order');
        Route::get('/messages/{message}/reply-info', [\App\Http\Controllers\MessageController::class, 'getReplyInfo'])->whereNumber('message')->name('messages.reply-info');
        Route::get('/conversations/{chat}/message-ids', [\App\Http\Controllers\MessageController::class, 'getMessageIds'])->whereNumber('chat')->name('messages.ids');
        Route::post('/conversations/{chat}/read-receipts', [\App\Http\Controllers\MessageController::class, 'readReceipts'])->whereNumber('chat')->name('messages.read-receipts');
        Route::post('/conversations/{chat}/attachments', [\App\Http\Controllers\MessageController::class, 'uploadAttachment'])->whereNumber('chat')->middleware('throttle:20,1')->name('attachments.upload');
        Route::get('/conversations/{chat}/messages/{message}/attachments/{attachment}', [\App\Http\Controllers\MessageController::class, 'downloadAttachment'])->whereNumber('chat')->whereNumber('message')->whereNumber('attachment')->name('attachments.download');
        Route::post('/messages/{message}/transcribe', [\App\Http\Controllers\MessageController::class, 'transcribeVoice'])->whereNumber('message')->middleware('throttle:10,1')->name('messages.transcribe');
        Route::get('/messages/{message}/poll-results', [\App\Http\Controllers\MessageController::class, 'pollResults'])->whereNumber('message')->name('polls.results');
        Route::post('/messages/{message}/poll-votes', [\App\Http\Controllers\MessageController::class, 'votePoll'])->whereNumber('message')->name('polls.vote');
        Route::post('/messages/{message}/poll-close', [\App\Http\Controllers\MessageController::class, 'closePoll'])->whereNumber('message')->name('polls.close');

        // Stories and channel stories.
        Route::get('/stories', [\App\Http\Controllers\ChatStoriesController::class, 'index'])->name('stories.index');
        Route::get('/stories/contacts', [\App\Http\Controllers\ChatStoriesController::class, 'contacts'])->name('stories.contacts');
        Route::post('/stories', [\App\Http\Controllers\ChatStoriesController::class, 'store'])->middleware('throttle:10,1')->name('stories.store');
        Route::get('/stories/{story}/key', [\App\Http\Controllers\ChatStoriesController::class, 'key'])->whereNumber('story')->name('stories.key');
        Route::get('/stories/{story}/media', [\App\Http\Controllers\ChatStoriesController::class, 'media'])->whereNumber('story')->name('stories.media');
        Route::post('/stories/{story}/view', [\App\Http\Controllers\ChatStoriesController::class, 'view'])->whereNumber('story')->name('stories.view');
        Route::get('/stories/{story}/views', [\App\Http\Controllers\ChatStoriesController::class, 'views'])->whereNumber('story')->name('stories.views');
        Route::post('/stories/{story}/reactions', [\App\Http\Controllers\ChatStoriesController::class, 'toggleReaction'])->whereNumber('story')->name('stories.reactions');
        Route::delete('/stories/{story}', [\App\Http\Controllers\ChatStoriesController::class, 'destroy'])->whereNumber('story')->name('stories.destroy');
        Route::get('/chats/{chat}/stories', [\App\Http\Controllers\ChatChannelStoriesController::class, 'index'])->whereNumber('chat')->name('channel-stories.index');
        Route::get('/chats/{chat}/stories/contacts', [\App\Http\Controllers\ChatChannelStoriesController::class, 'contacts'])->whereNumber('chat')->name('channel-stories.contacts');
        Route::post('/chats/{chat}/stories', [\App\Http\Controllers\ChatChannelStoriesController::class, 'store'])->whereNumber('chat')->name('channel-stories.store');
        Route::get('/chats/{chat}/stories/{story}/key', [\App\Http\Controllers\ChatChannelStoriesController::class, 'key'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.key');
        Route::get('/chats/{chat}/stories/{story}/media', [\App\Http\Controllers\ChatChannelStoriesController::class, 'media'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.media');
        Route::post('/chats/{chat}/stories/{story}/view', [\App\Http\Controllers\ChatChannelStoriesController::class, 'view'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.view');
        Route::get('/chats/{chat}/stories/{story}/views', [\App\Http\Controllers\ChatChannelStoriesController::class, 'views'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.views');
        Route::post('/chats/{chat}/stories/{story}/reactions', [\App\Http\Controllers\ChatChannelStoriesController::class, 'toggleReaction'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.reactions');
        Route::delete('/chats/{chat}/stories/{story}', [\App\Http\Controllers\ChatChannelStoriesController::class, 'destroy'])->whereNumber('chat')->whereNumber('story')->name('channel-stories.destroy');

        // Scheduled messages, calls, meetings, moderation and channel settings.
        Route::get('/chats/{chat}/scheduled-messages', [\App\Http\Controllers\ChatScheduledMessageController::class, 'index'])->whereNumber('chat')->name('scheduled.index');
        Route::post('/chats/{chat}/scheduled-messages', [\App\Http\Controllers\ChatScheduledMessageController::class, 'store'])->whereNumber('chat')->middleware('throttle:20,1')->name('scheduled.store');
        Route::patch('/chats/{chat}/scheduled-messages/{scheduledMessage}', [\App\Http\Controllers\ChatScheduledMessageController::class, 'update'])->whereNumber('chat')->whereNumber('scheduledMessage')->name('scheduled.update');
        Route::delete('/chats/{chat}/scheduled-messages/{scheduledMessage}', [\App\Http\Controllers\ChatScheduledMessageController::class, 'destroy'])->whereNumber('chat')->whereNumber('scheduledMessage')->name('scheduled.destroy');
        Route::get('/chats/{chat}/calls/ice-servers', [\App\Http\Controllers\ChatCallController::class, 'iceServers'])->whereNumber('chat')->name('calls.ice');
        Route::get('/chats/{chat}/calls/active', [\App\Http\Controllers\ChatCallController::class, 'active'])->whereNumber('chat')->name('calls.active');
        Route::post('/chats/{chat}/calls', [\App\Http\Controllers\ChatCallController::class, 'start'])->whereNumber('chat')->middleware('throttle:10,1')->name('calls.start');
        Route::get('/calls/{call}/signals', [\App\Http\Controllers\ChatCallController::class, 'signals'])->whereNumber('call')->name('calls.signals');
        Route::post('/calls/{call}/signals', [\App\Http\Controllers\ChatCallController::class, 'signal'])->whereNumber('call')->name('calls.signal');
        Route::get('/chats/{chat}/meetings', [\App\Http\Controllers\ChatMeetingController::class, 'index'])->whereNumber('chat')->name('meetings.index');
        Route::post('/chats/{chat}/meetings', [\App\Http\Controllers\ChatMeetingController::class, 'store'])->whereNumber('chat')->name('meetings.store');
        Route::post('/meetings/{meeting}/response', [\App\Http\Controllers\ChatMeetingController::class, 'respond'])->whereNumber('meeting')->name('meetings.respond');
        Route::delete('/meetings/{meeting}', [\App\Http\Controllers\ChatMeetingController::class, 'destroy'])->whereNumber('meeting')->name('meetings.destroy');
        Route::post('/meetings/{meeting}/livekit-token', [\App\Http\Controllers\ChatGroupCallController::class, 'token'])->whereNumber('meeting')->middleware('throttle:10,1')->name('meetings.livekit-token');
        Route::get('/chats/{chat}/moderation', [\App\Http\Controllers\ChatModerationController::class, 'index'])->whereNumber('chat')->name('moderation.index');
        Route::post('/chats/{chat}/messages/{message}/reports', [\App\Http\Controllers\ChatModerationController::class, 'store'])->whereNumber('chat')->whereNumber('message')->name('moderation.reports.store');
        Route::patch('/chats/{chat}/moderation/reports/{report}', [\App\Http\Controllers\ChatModerationController::class, 'update'])->whereNumber('chat')->whereNumber('report')->name('moderation.reports.update');
        Route::put('/chats/{chat}/moderation-settings', [\App\Http\Controllers\ChatChannelSettingsController::class, 'updateModeration'])->whereNumber('chat')->name('moderation.settings');
        Route::put('/chats/{chat}/channel-settings', [\App\Http\Controllers\ChatChannelSettingsController::class, 'update'])->whereNumber('chat')->name('channel.settings');
        Route::post('/chats/{chat}/channel-photo', [\App\Http\Controllers\ChatChannelSettingsController::class, 'photo'])->whereNumber('chat')->middleware('throttle:10,1')->name('channel.photo');

        // Chat notification preferences and public key discovery.
        Route::get('/realtime/config', [\App\Http\Controllers\Api\Messenger\V1\RealtimeController::class, 'config'])->name('realtime.config');
        Route::post('/broadcasting/auth', [\App\Http\Controllers\Api\Messenger\V1\RealtimeController::class, 'auth'])->name('broadcasting.auth');
        Route::get('/notifications', [\App\Http\Controllers\ChatController::class, 'notificationsApi'])->name('notifications.index');
        Route::post('/notifications/{notification}/mark-as-read', [\App\Http\Controllers\ChatController::class, 'markAsReadApi'])->whereNumber('notification')->name('notifications.read');
        Route::post('/chat-call-push/devices/status', [\App\Http\Controllers\ChatCallPushDeviceController::class, 'status'])->middleware('throttle:30,1')->name('call-push.status');
        Route::post('/chat-call-push/devices', [\App\Http\Controllers\ChatCallPushDeviceController::class, 'store'])->middleware('throttle:10,1')->name('call-push.store');
        Route::delete('/chat-call-push/devices', [\App\Http\Controllers\ChatCallPushDeviceController::class, 'destroy'])->middleware('throttle:20,1')->name('call-push.destroy');
        Route::post('/users/public-keys', [\App\Http\Controllers\UserKeyController::class, 'getPublicKeys'])->middleware('throttle:60,1')->name('keys.account');
        Route::post('/users/device-public-keys', [\App\Http\Controllers\UserKeyController::class, 'getDevicePublicKeys'])->middleware('throttle:60,1')->name('keys.devices');

    });
});

/*
|--------------------------------------------------------------------------
| DAODES Employee API v1 — INDEPENDENT AUTHENTICATION
|--------------------------------------------------------------------------
*/
Route::prefix('employee/v1')->name('api.employee.v1.')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'application' => 'DAODES Employee',
        'api_version' => 'v1',
    ]))->name('health');

    Route::post('/activation/request', [\App\Http\Controllers\Api\Employee\V1\ActivationController::class, 'requestCode'])
        ->middleware('throttle:5,1')->name('activation.request');
    Route::post('/activation/confirm', [\App\Http\Controllers\Api\Employee\V1\ActivationController::class, 'activate'])
        ->middleware('throttle:10,1')->name('activation.confirm');
    Route::post('/password/recovery/request', [\App\Http\Controllers\Api\Employee\V1\PasswordRecoveryController::class, 'requestCode'])
        ->middleware('throttle:5,1')->name('password.recovery.request');
    Route::post('/password/recovery/reset', [\App\Http\Controllers\Api\Employee\V1\PasswordRecoveryController::class, 'reset'])
        ->middleware('throttle:10,1')->name('password.recovery.reset');
    Route::post('/auth/login', [\App\Http\Controllers\Api\Employee\V1\AuthController::class, 'login'])
        ->middleware('throttle:10,1')->name('auth.login');

    Route::middleware(['employee.api.token', 'employee.api.access'])->group(function () {
        Route::post('/auth/qr/{challenge}/approve', [\App\Http\Controllers\Api\Employee\V1\QrLoginController::class, 'approve'])
            ->whereUuid('challenge')->middleware('throttle:10,1')->name('auth.qr.approve');
        Route::get('/me', [\App\Http\Controllers\Api\Employee\V1\AuthController::class, 'me'])->name('me');
        Route::post('/auth/logout', [\App\Http\Controllers\Api\Employee\V1\AuthController::class, 'logout'])->name('auth.logout');

        Route::middleware('employee.api.organization')->prefix('organizations/{organization}')->group(function () {
            Route::get('/context', fn (\Illuminate\Http\Request $request) => response()->json([
                'organization' => [
                    'id' => $request->attributes->get('employee_organization')->id,
                    'name' => $request->attributes->get('employee_organization')->name,
                ],
                'membership' => ['role' => $request->attributes->get('employee_membership')->role],
            ]))->name('organizations.context');

            Route::get('/notifications', [\App\Http\Controllers\Api\Employee\V1\NotificationController::class, 'index'])->name('notifications.index');
            Route::get('/chat', [\App\Http\Controllers\Api\Employee\V1\OrganizationWorkspaceController::class, 'chatIndex'])->name('chat.index');
            Route::post('/chat', [\App\Http\Controllers\Api\Employee\V1\OrganizationWorkspaceController::class, 'chatStore'])->middleware('throttle:30,1')->name('chat.store');
            Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Api\Employee\V1\NotificationController::class, 'markRead'])
                ->whereNumber('notification')->name('notifications.read');

            Route::middleware('employee.api.role:cook,courier')->prefix('orders')->name('orders.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Employee\V1\OrderController::class, 'index'])->name('index');
                Route::get('/{order}', [\App\Http\Controllers\Api\Employee\V1\OrderController::class, 'show'])->whereNumber('order')->name('show');
                Route::post('/{order}/claim', [\App\Http\Controllers\Api\Employee\V1\OrderController::class, 'claim'])->whereNumber('order')->middleware('employee.api.role:courier')->name('claim');
                Route::patch('/{order}/status', [\App\Http\Controllers\Api\Employee\V1\OrderController::class, 'updateStatus'])->whereNumber('order')->name('status');
                Route::patch('/{order}/payment', [\App\Http\Controllers\Api\Employee\V1\OrderController::class, 'receivePayment'])->whereNumber('order')->middleware('employee.api.role:courier')->name('payment');
            });

            Route::middleware('employee.api.role:admin')->prefix('admin')->name('admin.')->group(function () {
                Route::get('/overview', [\App\Http\Controllers\Api\Employee\V1\AdminController::class, 'overview'])->name('overview');
                Route::get('/team', [\App\Http\Controllers\Api\Employee\V1\AdminController::class, 'team'])->name('team');
                Route::post('/team/invite', [\App\Http\Controllers\Api\Employee\V1\OrganizationWorkspaceController::class, 'invite'])->middleware('throttle:10,1')->name('team.invite');
                Route::patch('/team/{membership}', [\App\Http\Controllers\Api\Employee\V1\OrganizationWorkspaceController::class, 'updateMembership'])->whereNumber('membership')->name('team.update');
                Route::get('/orders', [\App\Http\Controllers\Api\Employee\V1\AdminController::class, 'orders'])->name('orders.index');
                Route::patch('/orders/{order}/status', [\App\Http\Controllers\Api\Employee\V1\AdminController::class, 'updateOrderStatus'])->whereNumber('order')->name('orders.status');
                Route::patch('/orders/{order}/payment', [\App\Http\Controllers\Api\Employee\V1\AdminController::class, 'receiveOrderPayment'])->whereNumber('order')->name('orders.payment');
            });
        });
    });
});
