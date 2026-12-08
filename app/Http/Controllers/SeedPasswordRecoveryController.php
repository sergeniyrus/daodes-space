<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SeedPasswordRecoveryController extends Controller
{
    private const CHALLENGE_SESSION_KEY = 'seed_password_recovery_challenge';
    private const RESET_SESSION_KEYS = [
        'seed_password_reset_user_id',
        'seed_password_reset_public_key',
        'seed_password_reset_expires_at',
    ];

    public function show(): View
    {
        return view('auth.forgot-password');
    }

    public function challenge(Request $request): JsonResponse
    {
        $validated = $request->validate(['username' => ['required', 'string', 'max:50']]);
        $user = User::query()->with('profile')->where('name', $validated['username'])->first();
        $publicKey = $user?->profile?->public_key;

        if (!$user || !$publicKey || (int) ($user->profile?->seed_version ?? 0) !== 2) {
            return response()->json(['message' => 'Не удалось начать восстановление. Проверьте имя аккаунта и наличие Seed V2.'], 422);
        }

        $decodedPublicKey = base64_decode($publicKey, true);
        if ($decodedPublicKey === false || strlen($decodedPublicKey) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            Log::warning('Seed password recovery skipped: invalid stored public key', ['user_id' => $user->id]);
            return response()->json(['message' => 'Восстановление для этого аккаунта недоступно.'], 422);
        }

        $challenge = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $senderRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            sodium_crypto_box_secretkey($serverKeypair),
            $decodedPublicKey
        );
        $encryptedChallenge = sodium_crypto_box($challenge, $nonce, $senderRecipientKeypair);

        $request->session()->put(self::CHALLENGE_SESSION_KEY, [
            'user_id' => $user->id,
            'public_key' => $publicKey,
            'challenge' => base64_encode($challenge),
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);

        return response()->json([
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);
        $challenge = $request->session()->pull(self::CHALLENGE_SESSION_KEY);

        if (
            !is_array($challenge)
            || empty($challenge['user_id'])
            || empty($challenge['public_key'])
            || empty($challenge['challenge'])
            || (int) ($challenge['expires_at'] ?? 0) < now()->timestamp
            || !hash_equals((string) $challenge['challenge'], $validated['challenge_response'])
        ) {
            return response()->json(['message' => 'Секреты Seed V2 не подтверждены или срок проверки истёк.'], 422);
        }

        $user = User::query()->with('profile')->find($challenge['user_id']);
        if (
            !$user
            || (int) ($user->profile?->seed_version ?? 0) !== 2
            || !hash_equals((string) $user->profile?->public_key, (string) $challenge['public_key'])
        ) {
            return response()->json(['message' => 'Не удалось подтвердить владение аккаунтом.'], 422);
        }

        $request->session()->regenerate();
        $request->session()->put([
            'seed_password_reset_user_id' => $user->id,
            'seed_password_reset_public_key' => $challenge['public_key'],
            'seed_password_reset_expires_at' => now()->addMinutes(10)->timestamp,
        ]);
        Log::info('Seed V2 password recovery verified', ['user_id' => $user->id]);

        return response()->json(['redirect' => route('partner.password.reset')]);
    }

    public function showResetForm(Request $request): View|RedirectResponse
    {
        if (!$this->hasValidResetGrant($request)) {
            $this->clearResetGrant($request);
            return redirect()->route('password.request')
                ->withErrors(['general' => 'Срок восстановления истёк. Повторите проверку Seed V2.']);
        }
        return view('auth.reset-password');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);
        if (!$this->hasValidResetGrant($request)) {
            $this->clearResetGrant($request);
            return redirect()->route('password.request')
                ->withErrors(['general' => 'Срок восстановления истёк. Повторите проверку Seed V2.']);
        }

        $userId = (int) $request->session()->get('seed_password_reset_user_id');
        $publicKey = (string) $request->session()->get('seed_password_reset_public_key');
        $this->clearResetGrant($request);

        $user = User::query()->with('profile')->find($userId);
        if (
            !$user
            || (int) ($user->profile?->seed_version ?? 0) !== 2
            || !hash_equals((string) $user->profile?->public_key, $publicKey)
        ) {
            return redirect()->route('password.request')
                ->withErrors(['general' => 'Не удалось подтвердить владение аккаунтом.']);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();
        $request->session()->regenerate();
        Log::info('Seed V2 password reset completed', ['user_id' => $user->id]);

        return redirect()->route('partner.login')
            ->with('status', 'Пароль успешно изменён. Теперь войдите с новым паролем.');
    }

    private function hasValidResetGrant(Request $request): bool
    {
        return $request->session()->get('seed_password_reset_user_id')
            && $request->session()->get('seed_password_reset_public_key')
            && (int) $request->session()->get('seed_password_reset_expires_at', 0) >= now()->timestamp;
    }

    private function clearResetGrant(Request $request): void
    {
        $request->session()->forget(self::RESET_SESSION_KEYS);
    }
}
