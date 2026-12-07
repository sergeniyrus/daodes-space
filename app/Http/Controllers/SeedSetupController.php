<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class SeedSetupController extends Controller
{
    /**
     * Возвращает текущий публичный ключ пользователя.
     * Используется для верификации сид-фразы на клиенте.
     * Маршрут: GET /profile/public-key
     */
    public function getPublicKey()
    {
        $user = Auth::user();
        return response()->json([
            'public_key' => $user->profile?->public_key ?? null,
            'seed_version' => (int) ($user->profile?->seed_version ?? 1),
        ]);
    }

    /**
     * Создаёт одноразовый challenge, который может расшифровать только владелец
     * соответствующего приватного ключа. Публичный ключ сам по себе не является
     * доказательством знания сид-фразы.
     */
    public function challenge(Request $request)
    {
        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $publicKey = base64_decode($validated['public_key'], true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        $challenge = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $serverSecretKey = sodium_crypto_box_secretkey($serverKeypair);
        $senderRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $serverSecretKey,
            $publicKey
        );

        $encryptedChallenge = sodium_crypto_box($challenge, $nonce, $senderRecipientKeypair);

        $request->session()->put('messenger_seed_challenge', base64_encode($challenge));
        $request->session()->put('messenger_seed_challenge_public_key', $validated['public_key']);
        $request->session()->put('messenger_seed_challenge_expires_at', now()->addMinutes(5)->timestamp);

        return response()->json([
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
        ]);
    }

    /**
     * Проверка: есть ли публичный ключ.
     * Маршрут: GET /profile/has-public-key
     */
    public function hasPublicKey()
    {
        $user = Auth::user();
        return response()->json([
            'has_public_key' => (bool) $user->profile?->public_key
                && (int) ($user->profile?->seed_version ?? 1) === 2
        ]);
    }

    /**
     * Показать форму ввода сид-фразы.
     * Маршрут: GET /setup-keys
     */
    public function show()
    {
        $user = Auth::user();

        // Проверка блокировки
        $blockKey = "seed_block_{$user->id}";
        $blockedUntil = Cache::get($blockKey);

        if ($blockedUntil && now()->lt($blockedUntil)) {
            $remaining = now()->diffInMinutes($blockedUntil, false);
            return redirect()->back()->withErrors([
                'seed' => __('auth.seed_blocked_for_minutes', ['minutes' => $remaining])
            ]);
        }

        return view('auth.seed-setup', [
            'needsSeedMigration' => !$user->profile?->public_key
                || (int) ($user->profile?->seed_version ?? 1) !== 2,
        ]);
    }

    /**
 * Проверяет сид-фразу: клиент присылает сгенерированный public_key,
 * сервер сравнивает его с тем, что в БД.
 * Маршрут: POST /setup-keys/verify
 */
public function verifySeedPhrase(Request $request)
{
    $user = Auth::user();

    // Проверка блокировки
    $blockKey = "seed_block_{$user->id}";
    $blockedUntil = Cache::get($blockKey);
    if ($blockedUntil && now()->lt($blockedUntil)) {
        $remaining = now()->diffInMinutes($blockedUntil, false);
        return response()->json([
            'status' => 'error',
            'message' => __('auth.seed_blocked_for_minutes', ['minutes' => $remaining])
        ], 423);
    }

    $profile = $user->profile;
    $needsSeedMigration = !$profile?->public_key
        || (int) ($profile?->seed_version ?? 1) !== 2;

    $validated = $request->validate([
        'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        'current_password' => [$needsSeedMigration ? 'required' : 'nullable', 'string', 'max:255'],
    ]);

    $decodedPublicKey = base64_decode($validated['public_key'], true);
    abort_unless($decodedPublicKey !== false && strlen($decodedPublicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

    $expectedChallenge = $request->session()->get('messenger_seed_challenge');
    $challengePublicKey = $request->session()->get('messenger_seed_challenge_public_key');
    $challengeExpiresAt = (int) $request->session()->get('messenger_seed_challenge_expires_at', 0);
    $request->session()->forget([
        'messenger_seed_challenge',
        'messenger_seed_challenge_public_key',
        'messenger_seed_challenge_expires_at',
    ]);

    if (
        !$expectedChallenge
        || !$challengePublicKey
        || !hash_equals($challengePublicKey, $request->public_key)
        || $challengeExpiresAt < now()->timestamp
        || !hash_equals($expectedChallenge, $request->challenge_response)
    ) {
        return response()->json([
            'status' => 'error',
            'message' => __('auth.invalid_seed_phrase'),
        ], 400);
    }

    $submittedPublicKey = $validated['public_key'];
    $storedPublicKey = $profile?->public_key;

    if (!$needsSeedMigration) {
        if (hash_equals((string) $storedPublicKey, $submittedPublicKey)) {
            $request->session()->put('messenger_device_seed_verified_at', now()->timestamp);
            return response()->json(['status' => 'success', 'seed_version' => 2]);
        }

        $this->reportInvalidSeedInternal($user->id);
        return response()->json([
            'status' => 'error',
            'message' => __('auth.invalid_seed_phrase')
        ], 400);
    }

    // Existing accounts are upgraded only after a fresh password check.
    if (!Hash::check((string) $validated['current_password'], (string) $user->password)) {
        $this->reportInvalidSeedInternal($user->id);
        return response()->json([
            'status' => 'error',
            'message' => 'Неверный пароль аккаунта. Повторите подтверждение.',
        ], 422);
    }

    $user->profile()->updateOrCreate([], [
        'public_key' => $submittedPublicKey,
        'seed_version' => 2,
    ]);

    $request->session()->put('messenger_device_seed_verified_at', now()->timestamp);
    return response()->json(['status' => 'success', 'seed_version' => 2]);
}

    /**
     * Внутренний метод подсчёта неудачных попыток (без HTTP-запроса).
     */
    private function reportInvalidSeedInternal(int $userId)
    {
        $attemptsKey = "seed_attempts_{$userId}";
        $blockKey    = "seed_block_{$userId}";

        $attempts = (int) Cache::get($attemptsKey, 0);
        $attempts++;
        Cache::put($attemptsKey, $attempts, now()->addDay());

        if ($attempts <= 3) {
            // Ничего не блокируем, просто засчитываем
            return;
        }

        if ($attempts <= 6) {
            Cache::put($blockKey, now()->addMinutes(15), 15 * 60);
        } elseif ($attempts <= 9) {
            Cache::put($blockKey, now()->addHour(), 3600);
        } else {
            Cache::put($blockKey, now()->addDay(), 86400);
        }
    }

    /**
     * Отчёт о неверной сид-фразе (вызывается с фронтенда при явной ошибке).
     * Маршрут: POST /setup-keys/report-invalid
     */
    public function reportInvalidSeed(Request $request)
    {
        // Этот метод может быть вызван вручную из JS, если клиент сам определил ошибку
        $this->reportInvalidSeedInternal(Auth::id());
        return response()->json(['message' => 'ok']);
    }
}