<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PostHogAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Support\Str;

class QrLoginController extends Controller
{
    private const LIFETIME_SECONDS = 120;

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'browser_public_key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'browser_device_id' => ['nullable', 'uuid'],
        ]);

        if (!empty($validated['browser_public_key'])) {
            abort_unless(!empty($validated['browser_device_id']), 422, 'Не указан идентификатор нового устройства.');
            $decodedBrowserKey = base64_decode($validated['browser_public_key'], true);
            abort_unless($decodedBrowserKey !== false && strlen($decodedBrowserKey) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 422, 'Некорректный публичный ключ браузера.');
        }

        DB::table('web_qr_login_challenges')->where('expires_at', '<', now()->subDay())->delete();

        $challenge = (string) Str::uuid();
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);

        DB::table('web_qr_login_challenges')->insert([
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey = Str::random(64)),
            'browser_name' => Str::limit((string) $request->userAgent(), 100, ''),
            'browser_public_key' => $validated['browser_public_key'] ?? null,
            'browser_device_id' => $validated['browser_device_id'] ?? null,
            'remember' => $request->boolean('remember', true),
            'status' => 'pending',
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'challenge_id' => $challenge,
            'browser_key' => $browserKey,
            'browser_public_key' => $validated['browser_public_key'] ?? null,
            'confirm_url' => route('login.qr.confirm', ['challenge' => $challenge]),
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in' => self::LIFETIME_SECONDS,
        ]);
    }

    public function confirm(string $challenge): View
    {
        $record = DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($record, 404);

        return view('auth.qr-confirm', [
            'challenge' => $challenge,
            'browserName' => $record->browser_name ?: 'Неизвестный браузер',
            'userName' => auth()->user()->name,
            'expiresAt' => $record->expires_at,
            'isMobileLogin' => str_contains((string) $record->browser_name, 'мобильное приложение'),
        ]);
    }

    public function createMobileChallenge(Request $request): JsonResponse
    {
        DB::table('web_qr_login_challenges')
            ->where('expires_at', '<', now()->subDay())
            ->delete();

        $challenge = (string) Str::uuid();
        $browserKey = Str::random(64);
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);

        DB::table('web_qr_login_challenges')->insert([
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey),
            'browser_name' => 'DAODES DESChat · мобильное приложение',
            'remember' => true,
            'status' => 'pending',
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'status' => 'pending',
            'challenge_id' => $challenge,
            'browser_key' => $browserKey,
            'confirm_url' => route('login.qr.confirm', ['challenge' => $challenge]),
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in' => self::LIFETIME_SECONDS,
        ]);
    }

    /**
     * Exchange a browser-approved mobile QR challenge for a Sanctum token
     * scoped to the DESChat API. The browser secret is never included in the QR.
     */
    public function completeMobileChallenge(Request $request, string $challenge): JsonResponse
    {
        $browserKey = (string) $request->header('X-QR-Browser-Key', '');
        abort_unless(strlen($browserKey) === 64, 404);

        $result = DB::transaction(function () use ($challenge, $browserKey) {
            $record = DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (
                !$record
                || !hash_equals((string) $record->browser_secret_hash, hash('sha256', $browserKey))
            ) {
                return ['status' => 'invalid'];
            }

            if (
                in_array($record->status, ['expired', 'consumed'], true)
                || now()->greaterThanOrEqualTo($record->expires_at)
            ) {
                if (in_array($record->status, ['pending', 'approved'], true)) {
                    DB::table('web_qr_login_challenges')
                        ->where('id', $challenge)
                        ->update(['status' => 'expired', 'updated_at' => now()]);
                }

                return ['status' => 'expired'];
            }

            if ($record->status !== 'approved' || !$record->approved_user_id) {
                return ['status' => 'pending'];
            }

            $user = User::query()->find($record->approved_user_id);
            if (!$user) {
                return ['status' => 'expired'];
            }

            // Create the API token in the same transaction as consuming the challenge.
            // If token creation fails, the challenge remains approved and can be retried.
            $token = $user->createToken('DAODES DESChat · QR', ['messenger:access']);

            DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
                    'status' => 'consumed',
                    'consumed_at' => now(),
                    'updated_at' => now(),
                ]);

            return [
                'status' => 'authenticated',
                'user' => $user,
                'access_token' => $token->plainTextToken,
            ];
        });

        if ($result['status'] === 'invalid') {
            abort(404);
        }

        if ($result['status'] !== 'authenticated') {
            return response()->json(['status' => $result['status']], 200);
        }

        /** @var User $user */
        $user = $result['user'];

        return response()->json([
            'status' => 'authenticated',
            'token_type' => 'Bearer',
            'access_token' => $result['access_token'],
            'user' => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'public_key' => $user->profile?->public_key,
                'seed_version' => (int) ($user->profile?->seed_version ?? 1),
            ],
        ]);
    }

    public function details(Request $request, string $challenge): JsonResponse
    {
        $record = DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->first();

        abort_unless(
            $record
            && $record->status === 'pending'
            && now()->lessThan($record->expires_at),
            410,
            'QR-запрос уже подтверждён, использован или истёк.'
        );

        return response()->json([
            'status' => 'pending',
            'browser_name' => $record->browser_name ?: 'Неизвестный браузер',
            'expires_at' => $record->expires_at,
            'browser_public_key' => $record->browser_public_key,
            'browser_device_id' => $record->browser_device_id,
        ]);
    }

    public function approve(Request $request, string $challenge): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'encrypted_account_secret' => ['required_with:account_secret_nonce', 'nullable', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:128'],
            'account_secret_nonce' => ['required_with:encrypted_account_secret', 'nullable', 'string', 'regex:/^[A-Za-z0-9+\\/=]+$/', 'max:64'],
        ]);

        if (!empty($validated['encrypted_account_secret']) || !empty($validated['account_secret_nonce'])) {
            $ciphertext = base64_decode($validated['encrypted_account_secret'] ?? '', true);
            $nonce = base64_decode($validated['account_secret_nonce'] ?? '', true);
            abort_unless(
                $ciphertext !== false && strlen($ciphertext) === 48
                && $nonce !== false && strlen($nonce) === SODIUM_CRYPTO_BOX_NONCEBYTES,
                422,
                'Некорректный зашифрованный пакет Seed v2.'
            );
        }

        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $approved = DB::transaction(function () use ($challenge, $user, $validated) {
            $record = DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                return false;
            }

            $sameApproval = in_array($record->status, ['approved', 'consumed'], true)
                && (int) $record->approved_user_id === (int) $user->id
                && !empty($record->encrypted_account_secret)
                && !empty($record->account_secret_nonce)
                && hash_equals((string) $record->encrypted_account_secret, (string) ($validated['encrypted_account_secret'] ?? ''))
                && hash_equals((string) $record->account_secret_nonce, (string) ($validated['account_secret_nonce'] ?? ''));

            if ($sameApproval && (
                ($record->status === 'approved' && now()->lessThan($record->expires_at))
                || ($record->status === 'consumed' && $record->consumed_at && now()->diffInSeconds($record->consumed_at) <= 600)
            )) {
                return true;
            }

            if ($record->status !== 'pending' || now()->greaterThanOrEqualTo($record->expires_at)) {
                return false;
            }

            if (!empty($record->browser_public_key)) {
                abort_unless(
                    !empty($validated['encrypted_account_secret']) && !empty($validated['account_secret_nonce']),
                    422,
                    'Для этого QR-запроса требуется зашифрованная передача Seed v2.'
                );
                abort_unless(
                    $user->profile?->public_key && (int) ($user->profile?->seed_version ?? 1) === 2,
                    409,
                    'Для безопасного подключения браузера сначала настройте Seed v2 на телефоне.'
                );
            } elseif (!empty($validated['encrypted_account_secret']) || !empty($validated['account_secret_nonce'])) {
                abort(409, 'QR-запрос браузера не поддерживает передачу Seed v2.');
            }

            DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
                    'encrypted_account_secret' => $validated['encrypted_account_secret'] ?? null,
                    'account_secret_nonce' => $validated['account_secret_nonce'] ?? null,
                    'approved_user_id' => $user->id,
                    'status' => 'approved',
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            return true;
        });

        if (!$approved) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'expired',
                    'message' => 'Запрос входа уже использован или срок его действия истёк. Создайте новый QR-код.',
                ], 410);
            }

            return redirect()->route('login')
                ->withErrors(['qr' => 'Запрос входа уже использован или срок его действия истёк. Создайте новый QR-код.']);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'approved',
                'message' => 'Вход на компьютере подтверждён.',
            ]);
        }

        return redirect()->route('home')
            ->with('status', 'Вход на компьютере подтверждён.');
    }

    public function status(Request $request, string $challenge): JsonResponse
    {
        $record = DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->first();

        abort_unless(
            $this->hasValidBrowserKey($request, $record?->browser_secret_hash),
            404
        );

        abort_unless($record, 404);

        if (in_array($record->status, ['pending', 'approved'], true)
            && now()->greaterThanOrEqualTo($record->expires_at)) {
            DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->whereIn('status', ['pending', 'approved'])
                ->update(['status' => 'expired', 'updated_at' => now()]);

            return response()->json(['status' => 'expired']);
        }

        return response()->json(['status' => $record->status]);
    }

    private function hasValidBrowserKey(Request $request, ?string $storedHash): bool
    {
        $browserKey = (string) $request->header('X-QR-Browser-Key', '');

        return $storedHash !== null
            && strlen($browserKey) === 64
            && hash_equals($storedHash, hash('sha256', $browserKey));
    }

    public function complete(Request $request, string $challenge): JsonResponse
    {
        $user = DB::transaction(function () use ($request, $challenge) {
            $record = DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            $isRetry = $record
                && $record->status === 'consumed'
                && $record->consumed_at !== null
                && now()->diffInSeconds($record->consumed_at) <= 600;

            if (
                !$record
                || !$this->hasValidBrowserKey($request, $record->browser_secret_hash)
                || (!$isRetry && $record->status !== 'approved')
                || (!$isRetry && now()->greaterThanOrEqualTo($record->expires_at))
                || !$record->approved_user_id
            ) {
                return null;
            }

            $user = User::query()->find($record->approved_user_id);

            if (!$user) {
                return null;
            }

            // Allow the same browser secret to safely retry if the first
            // response was lost after the challenge had already been consumed.
            if (!$isRetry) {
                DB::table('web_qr_login_challenges')
                    ->where('id', $challenge)
                    ->update([
                        'status' => 'consumed',
                        'consumed_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            return $user;
        });

        if (!$user) {
            return response()->json(['message' => 'Подтверждение не найдено, истекло или уже использовано.'], 410);
        }

        $remember = (bool) DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->value('remember');

        Auth::guard('web')->setRememberDuration(30 * 24 * 60);
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        app(PostHogAnalytics::class)->capture('logged_in', (string) $user->id, [
            'method' => 'qr',
            'source' => 'web',
        ]);

        $transfer = DB::table('web_qr_login_challenges')
            ->where('id', $challenge)
            ->first(['encrypted_account_secret', 'account_secret_nonce', 'browser_public_key', 'browser_device_id']);

        $transferPayload = $transfer?->encrypted_account_secret && $transfer?->account_secret_nonce
            ? [
                'encrypted_account_secret' => $transfer->encrypted_account_secret,
                'account_secret_nonce' => $transfer->account_secret_nonce,
                'browser_public_key' => $transfer->browser_public_key,
                'browser_device_id' => $transfer->browser_device_id,
            ]
            : [];

        if ($user->profile?->public_key && (int) ($user->profile?->seed_version ?? 1) === 2) {
            return response()->json(array_merge([
                'status' => 'authenticated',
                'user_id' => (int) $user->id,
                'redirect' => route('workspace.index'),
            ], $transferPayload));
        }

        $intended = $request->session()->pull('url.intended', route('home'));
        $request->session()->put('url.intended', $intended);

        return response()->json(array_merge([
            'status' => 'authenticated',
            'user_id' => (int) $user->id,
            'redirect' => route('auth.seed.setup'),
        ], $transferPayload));
    }
}
