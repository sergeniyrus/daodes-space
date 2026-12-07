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

    public function saveSeed(Request $request, EncryptionService $encryptionService)
    {
        if (!$request->session()->has('pending_user')) {
            return redirect()->route('register');
        }

        $validated = $request->validate([
            'public_key' => ['required', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
        ]);

        $publicKey = base64_decode($validated['public_key'], true);
        abort_unless($publicKey !== false && strlen($publicKey) === 32, 422, 'Некорректный публичный ключ Seed v2.');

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
