<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Wallet;
use App\Services\EncryptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SeedController extends Controller
{
    public function index(Request $request)
    {
        if (!$request->session()->has('pending_user')) {
            return redirect()->route('register');
        }

        return view('seed');
    }

    public function challenge(Request $request)
    {
        abort_unless($request->session()->has('pending_user'), 419, 'Сессия регистрации истекла.');

        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $publicKey = base64_decode($validated['public_key'], true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422);

        $challenge = random_bytes(32);
        $nonce = random_bytes(SODIUM_CRYPTO_BOX_NONCEBYTES);
        $serverKeypair = sodium_crypto_box_keypair();
        $serverPublicKey = sodium_crypto_box_publickey($serverKeypair);
        $senderRecipientKeypair = sodium_crypto_box_keypair_from_secretkey_and_publickey(
            sodium_crypto_box_secretkey($serverKeypair),
            $publicKey
        );
        $encryptedChallenge = sodium_crypto_box($challenge, $nonce, $senderRecipientKeypair);

        $request->session()->put('seed_registration_challenge', base64_encode($challenge));
        $request->session()->put('seed_registration_challenge_public_key', $validated['public_key']);
        $request->session()->put('seed_registration_challenge_expires_at', now()->addMinutes(5)->timestamp);

        return response()->json([
            'encrypted_challenge' => base64_encode($encryptedChallenge),
            'nonce' => base64_encode($nonce),
            'server_public_key' => base64_encode($serverPublicKey),
        ]);
    }

    public function saveSeed(Request $request, EncryptionService $encryptionService)
    {
        if (!$request->session()->has('pending_user')) {
            return redirect()->route('register');
        }

        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'challenge_response' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $publicKey = base64_decode($validated['public_key'], true);
        abort_unless($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422, 'Некорректный публичный ключ Seed v2.');

        $expectedChallenge = $request->session()->pull('seed_registration_challenge');
        $challengePublicKey = $request->session()->pull('seed_registration_challenge_public_key');
        $challengeExpiresAt = (int) $request->session()->pull('seed_registration_challenge_expires_at', 0);

        abort_unless(
            $expectedChallenge
            && $challengePublicKey
            && hash_equals($challengePublicKey, $validated['public_key'])
            && $challengeExpiresAt >= now()->timestamp
            && hash_equals($expectedChallenge, $validated['challenge_response']),
            400,
            'Не удалось подтвердить владение приватным ключом Seed v2.'
        );

        $pendingUser = $request->session()->get('pending_user');
        abort_unless(
            is_array($pendingUser)
            && !empty($pendingUser['name'])
            && !empty($pendingUser['password'])
            && !empty($pendingUser['keyword']),
            419,
            'Сессия регистрации истекла. Повторите регистрацию.'
        );

        DB::transaction(function () use ($pendingUser, $validated, $encryptionService) {
            $user = new User();
            $user->name = $pendingUser['name'];
            $user->password = $pendingUser['password'];
            // This is the existing password-reset keyword, not the Seed v2 passphrase.
            $user->keyword = $encryptionService->encrypt($pendingUser['keyword']);
            $user->save();

            $user->profile()->updateOrCreate([], [
                'public_key' => $validated['public_key'],
                'seed_version' => 2,
            ]);

            Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0]);
        });

        $request->session()->forget('pending_user');

        return redirect()->route('login')
            ->with('status', __('auth.registration_complete_message'));
    }
}
