<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $throttleKey = Str::transliterate(
            Str::lower($validated['name']) . '|' . $request->ip()
        );

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return response()->json([
                'message' => 'Слишком много попыток входа. Повторите позже.',
                'retry_after' => RateLimiter::availableIn($throttleKey),
            ], 429);
        }

        $user = User::query()->where('name', $validated['name'])->first();
        if (!$user || !Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'message' => 'Неверный логин или пароль.',
            ], 422);
        }

        RateLimiter::clear($throttleKey);

        $deviceName = trim($validated['device_name'] ?? 'DAODES DESChat');
        $token = $user->createToken(
            'DAODES DESChat · ' . ($deviceName !== '' ? $deviceName : 'Device'),
            ['messenger:access']
        );

        return response()->json([
            'status' => 'success',
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * Passwordless Seed v2 login. The mnemonic never leaves the client.
     * A one-time encrypted challenge proves ownership of the registered account key.
     */
    public function seedChallenge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $throttleKey = 'messenger-seed-login:' . hash('sha256', $request->ip() . '|' . $validated['public_key']);
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return response()->json([
                'message' => 'Слишком много попыток входа по Seed. Повторите позже.',
                'retry_after' => RateLimiter::availableIn($throttleKey),
            ], 429);
        }

        $user = User::query()
            ->whereHas('profile', fn ($query) => $query
                ->where('public_key', $validated['public_key'])
                ->where('seed_version', 2))
            ->first();

        if (!$user) {
            RateLimiter::hit($throttleKey, 60);
            return response()->json(['message' => 'Аккаунт с таким Seed v2 не найден.'], 422);
        }

        $publicKey = base64_decode($validated['public_key'], true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        $challengeId = (string) Str::uuid();
        $challenge = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $serverSecretKey = sodium_crypto_box_secretkey($serverKeypair);
        $recipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey($serverSecretKey, $publicKey);
        $encryptedChallenge = sodium_crypto_box($challenge, $nonce, $recipientKeypair);

        RateLimiter::hit($throttleKey, 60);

        Cache::put('messenger:seed-login:' . $challengeId, [
            'user_id' => (int) $user->id,
            'public_key' => $validated['public_key'],
            'challenge' => base64_encode($challenge),
            'throttle_key' => $throttleKey,
        ], now()->addMinutes(3));

        return response()->json([
            'status' => 'success',
            'challenge_id' => $challengeId,
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
            'expires_in' => 180,
        ]);
    }

    public function seedVerify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $record = Cache::pull('messenger:seed-login:' . $validated['challenge_id']);
        if (!is_array($record)
            || !isset($record['user_id'], $record['public_key'], $record['challenge'], $record['throttle_key'])
            || !hash_equals((string) $record['public_key'], $validated['public_key'])) {
            return response()->json(['message' => 'Запрос входа истёк или уже использован.'], 410);
        }

        $expected = base64_decode((string) $record['challenge'], true);
        $actual = base64_decode($validated['challenge_response'], true);
        if ($expected === false || $actual === false || !hash_equals($expected, $actual)) {
            RateLimiter::hit((string) $record['throttle_key'], 60);
            return response()->json(['message' => 'Seed v2 не прошёл проверку владения ключом.'], 403);
        }

        $user = User::query()->whereKey((int) $record['user_id'])
            ->whereHas('profile', fn ($query) => $query
                ->where('public_key', $validated['public_key'])
                ->where('seed_version', 2))
            ->first();

        if (!$user) {
            return response()->json(['message' => 'Аккаунт Seed v2 больше недоступен.'], 409);
        }

        RateLimiter::clear((string) $record['throttle_key']);
        $deviceName = trim($validated['device_name'] ?? 'DAODES DESChat');
        $token = $user->createToken(
            'DAODES DESChat · ' . ($deviceName !== '' ? $deviceName : 'Device'),
            ['messenger:access']
        );

        return response()->json([
            'status' => 'success',
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'user' => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['status' => 'success']);
    }

    private function userPayload(User $user): array
    {
        $profile = $user->profile;

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'public_key' => $profile?->public_key,
            'seed_version' => (int) ($profile?->seed_version ?? 1),
        ];
    }
}
