<?php

namespace App\Http\Controllers\Api\Messenger\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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
