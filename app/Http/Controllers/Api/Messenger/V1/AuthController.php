<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:20', 'regex:/^[a-zA-Z0-9_-]+$/', 'unique:users,name'],
            'password' => ['required', 'string', 'min:8', 'max:30', 'confirmed', Rules\Password::defaults()],
            'agree_to_terms' => ['required', 'accepted'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $throttleKey = 'messenger-register|' . Str::transliterate(Str::lower($validated['name'])) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            return response()->json(['message' => 'Слишком много попыток регистрации. Повторите позже.', 'retry_after' => RateLimiter::availableIn($throttleKey)], 429);
        }
        RateLimiter::hit($throttleKey, 3600);

        $user = DB::transaction(function () use ($validated) {
            $user = new User();
            $user->name = $validated['name'];
            $user->password = Hash::make($validated['password']);
            $user->save();
            Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0]);
            return $user;
        });

        $deviceName = trim($validated['device_name'] ?? 'DAODES DESChat');
        $token = $user->createToken('DAODES DESChat · ' . ($deviceName !== '' ? $deviceName : 'Device'), ['messenger:access']);

        return response()->json([
            'status' => 'success',
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => $this->userPayload($user),
            'next_step' => 'seed_setup',
        ], 201);
    }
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
     * Issue a one-time encrypted proof challenge for passwordless Seed v2 login.
     * The mnemonic, passphrase and account secret never leave the native client.
     */
    public function seedChallenge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $throttleKey = 'messenger-seed-login|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            return response()->json([
                'message' => 'Слишком много попыток входа. Повторите позже.',
                'retry_after' => RateLimiter::availableIn($throttleKey),
            ], 429);
        }
        RateLimiter::hit($throttleKey, 60);

        $publicKey = base64_decode($validated['public_key'], true);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            return response()->json(['message' => 'Не удалось подтвердить Seed v2.'], 422);
        }

        $user = User::query()
            ->whereHas('profile', function ($query) use ($validated) {
                $query->where('public_key', $validated['public_key'])
                    ->where('seed_version', 2);
            })
            ->first();

        if (!$user) {
            return response()->json(['message' => 'Не удалось подтвердить Seed v2.'], 422);
        }

        $challengeId = (string) Str::uuid();
        $challenge = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $serverSecretKey = sodium_crypto_box_secretkey($serverKeypair);
        $recipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            $serverSecretKey,
            $publicKey
        );
        $encryptedChallenge = sodium_crypto_box($challenge, $nonce, $recipientKeypair);

        Cache::put('messenger:seed-login:' . $challengeId, [
            'user_id' => (int) $user->id,
            'public_key' => $validated['public_key'],
            'challenge' => base64_encode($challenge),
        ], now()->addMinutes(5));

        return response()->json([
            'status' => 'success',
            'challenge_id' => $challengeId,
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
            'expires_in' => 300,
        ]);
    }

    /**
     * Consume the one-time Seed v2 proof and issue a scoped Messenger token.
     */
    public function seedLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $throttleKey = 'messenger-seed-login-proof|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            return response()->json([
                'message' => 'Слишком много попыток входа. Повторите позже.',
                'retry_after' => RateLimiter::availableIn($throttleKey),
            ], 429);
        }
        RateLimiter::hit($throttleKey, 60);

        $record = Cache::pull('messenger:seed-login:' . $validated['challenge_id']);
        $response = base64_decode($validated['challenge_response'], true);
        $expected = is_array($record) && isset($record['challenge'])
            ? base64_decode((string) $record['challenge'], true)
            : false;

        if (
            !is_array($record)
            || !isset($record['user_id'], $record['public_key'])
            || !hash_equals((string) $record['public_key'], $validated['public_key'])
            || $response === false
            || $expected === false
            || !hash_equals($expected, $response)
        ) {
            return response()->json(['message' => 'Подтверждение Seed v2 недействительно или истекло.'], 422);
        }

        $user = User::query()->with('profile')->find((int) $record['user_id']);
        if (
            !$user
            || (int) ($user->profile?->seed_version ?? 1) !== 2
            || !hash_equals((string) ($user->profile?->public_key ?? ''), $validated['public_key'])
        ) {
            return response()->json(['message' => 'Не удалось подтвердить Seed v2.'], 422);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear('messenger-seed-login|' . $request->ip());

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
        $deviceUuid = $request->header('X-DAODES-DEVICE-ID');
        if (is_string($deviceUuid) && Str::isUuid($deviceUuid)) {
            DB::table('messenger_push_devices')
                ->where('user_id', $request->user()->id)
                ->where('device_uuid', $deviceUuid)
                ->update(['is_active' => false, 'updated_at' => now()]);
        }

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
