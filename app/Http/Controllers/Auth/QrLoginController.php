<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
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
        DB::table('web_qr_login_challenges')->where('expires_at', '<', now()->subDay())->delete();

        $challenge = (string) Str::uuid();
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);

        DB::table('web_qr_login_challenges')->insert([
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey = Str::random(64)),
            'browser_name' => Str::limit((string) $request->userAgent(), 100, ''),
            'remember' => $request->boolean('remember', true),
            'status' => 'pending',
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'challenge_id' => $challenge,
            'browser_key' => $browserKey,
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
        ]);
    }

    /**
     * Create a mobile sign-in request. A trusted browser session must approve it.
     * The browser key is returned once and never stored in plaintext.
     */
    public function createMobileChallenge(Request $request): JsonResponse
    {
        DB::table('web_qr_login_challenges')->where('expires_at', '<', now()->subDay())->delete();

        $challenge = (string) Str::uuid();
        $browserKey = Str::random(64);
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);

        DB::table('web_qr_login_challenges')->insert([
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey),
            'browser_name' => 'DAODES DESChat · мобильный вход',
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
     * Complete a mobile QR login after a trusted web session approved the request.
     * The browser key binds polling to the device that created the QR challenge.
     */
    public function completeMobileChallenge(Request $request, string $challenge): JsonResponse
    {
        $browserKey = (string) $request->header('X-QR-Browser-Key', '');
        abort_unless(strlen($browserKey) === 64, 404);

        $record = DB::table('web_qr_login_challenges')->where('id', $challenge)->first();
        abort_unless($record && hash_equals((string) $record->browser_secret_hash, hash('sha256', $browserKey)), 404);

        if (now()->greaterThanOrEqualTo($record->expires_at) || in_array($record->status, ['expired', 'consumed'], true)) {
            return response()->json(['status' => 'expired'], 410);
        }

        if ($record->status !== 'approved' || !$record->approved_user_id) {
            return response()->json(['status' => 'pending'], 202);
        }

        $user = DB::transaction(function () use ($challenge, $browserKey) {
            $record = DB::table('web_qr_login_challenges')->where('id', $challenge)->lockForUpdate()->first();
            if (!$record || !hash_equals((string) $record->browser_secret_hash, hash('sha256', $browserKey)) || $record->status !== 'approved' || $record->consumed_at !== null || now()->greaterThanOrEqualTo($record->expires_at) || !$record->approved_user_id) return null;
            $user = User::query()->find($record->approved_user_id);
            if (!$user) return null;
            DB::table('web_qr_login_challenges')->where('id', $challenge)->update(['status' => 'consumed', 'consumed_at' => now(), 'updated_at' => now()]);
            return $user;
        });

        if (!$user) {
            return response()->json(['status' => 'expired'], 410);
        }

        $token = $user->createToken('DAODES DESChat · QR', ['messenger:access']);

        return response()->json([
            'status' => 'authenticated',
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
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
        ]);
    }

    public function approve(Request $request, string $challenge): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $approved = DB::transaction(function () use ($challenge, $user) {
            $record = DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (!$record || $record->status !== 'pending' || now()->greaterThanOrEqualTo($record->expires_at)) {
                return false;
            }

            DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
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

            if (
                !$record
                || !$this->hasValidBrowserKey($request, $record->browser_secret_hash)
                || $record->status !== 'approved'
                || $record->consumed_at !== null
                || now()->greaterThanOrEqualTo($record->expires_at)
                || !$record->approved_user_id
            ) {
                return null;
            }

            $user = User::query()->find($record->approved_user_id);

            if (!$user) {
                return null;
            }

            DB::table('web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
                    'status' => 'consumed',
                    'consumed_at' => now(),
                    'updated_at' => now(),
                ]);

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

        if ($user->profile?->public_key && (int) ($user->profile?->seed_version ?? 1) === 2) {
            return response()->json(['status' => 'authenticated', 'redirect' => route('home')]);
        }

        $intended = $request->session()->pull('url.intended', route('home'));
        $request->session()->put('url.intended', $intended);

        return response()->json([
            'status' => 'authenticated',
            'redirect' => route('auth.seed.setup'),
        ]);
    }
}
