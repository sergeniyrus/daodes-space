<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\QrLoginController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
// use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
                ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store']);

    // Общая страница выбора типа входа.
    Route::get('login', function () {
        return view('auth.portal');
    })->name('login');

    // Существующая авторизация DAODES для партнёров.
    Route::get('partner/login', [AuthenticatedSessionController::class, 'create'])
                ->name('partner.login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [\App\Http\Controllers\SeedPasswordRecoveryController::class, 'show'])
                ->name('password.request');

    Route::post('forgot-password/challenge', [\App\Http\Controllers\SeedPasswordRecoveryController::class, 'challenge'])
                ->middleware('throttle.route:5,1')
                ->name('partner.password.submit');

    Route::post('forgot-password/verify', [\App\Http\Controllers\SeedPasswordRecoveryController::class, 'verify'])
                ->middleware('throttle.route:5,1')
                ->name('partner.password.verify');

    Route::get('reset-password', [\App\Http\Controllers\SeedPasswordRecoveryController::class, 'showResetForm'])
                ->name('partner.password.reset');

    Route::post('reset-password', [\App\Http\Controllers\SeedPasswordRecoveryController::class, 'updatePassword'])
                ->middleware('throttle.route:5,1')
                ->name('partner.password.update');
});

Route::post('login/qr', [QrLoginController::class, 'create'])
    ->middleware('throttle.route:10,1')
    ->name('login.qr.create');

Route::get('login/qr/{challenge}/status', [QrLoginController::class, 'status'])
    ->whereUuid('challenge')
    ->middleware('throttle.route:60,1')
    ->name('login.qr.status');

Route::post('login/qr/{challenge}/complete', [QrLoginController::class, 'complete'])
    ->whereUuid('challenge')
    ->middleware('throttle.route:10,1')
    ->name('login.qr.complete');

Route::post('login/qr/{challenge}/transfer/ack', [QrLoginController::class, 'acknowledgeTransfer'])
    ->whereUuid('challenge')
    ->middleware('throttle.route:10,1')
    ->name('login.qr.transfer.ack');

Route::middleware('auth')->group(function () {
    Route::post('messenger/device-pairings', [\App\Http\Controllers\Api\Messenger\V1\DevicePairingController::class, 'create'])
        ->middleware('throttle.route:5,1')
        ->name('messenger.device-pairings.create');

    Route::get('messenger/device-pairings/{challenge}', [\App\Http\Controllers\Api\Messenger\V1\DevicePairingController::class, 'details'])
        ->whereUuid('challenge')
        ->middleware('throttle.route:30,1')
        ->name('messenger.device-pairings.details');

    Route::post('messenger/device-pairings/{challenge}/approve', [\App\Http\Controllers\Api\Messenger\V1\DevicePairingController::class, 'approve'])
        ->whereUuid('challenge')
        ->middleware('throttle.route:10,1')
        ->name('messenger.device-pairings.approve');

    Route::get('login/qr/{challenge}', [QrLoginController::class, 'confirm'])
        ->whereUuid('challenge')
        ->name('login.qr.confirm');

    Route::post('login/qr/{challenge}/approve', [QrLoginController::class, 'approve'])
        ->whereUuid('challenge')
        ->middleware('throttle.route:10,1')
        ->name('login.qr.approve');

    // Route::get('verify-email', EmailVerificationPromptController::class)
    //             ->name('verification.notice');

    // Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
    //             ->middleware(['signed', 'throttle:6,1'])
    //             ->name('verification.verify');

    // Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
    //             ->middleware('throttle:6,1')
    //             ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
                ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    // Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
                ->name('logout');
});
