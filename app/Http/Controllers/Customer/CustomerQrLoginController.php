<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerCartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CustomerQrLoginController extends Controller
{
    private const LIFETIME_SECONDS = 120;

    public function create(Request $request): JsonResponse
    {
        DB::table('customer_web_qr_login_challenges')
            ->where('expires_at', '<', now()->subDay())
            ->delete();

        $challenge = (string) Str::uuid();
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);
        $browserKey = Str::random(64);

        DB::table('customer_web_qr_login_challenges')->insert([
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey),
            'browser_name' => Str::limit((string) $request->userAgent(), 100, ''),
            'remember' => $request->boolean('remember'),
            'status' => 'pending',
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'challenge_id' => $challenge,
            'browser_key' => $browserKey,
            'confirm_url' => route('customer.login.qr.confirm', ['challenge' => $challenge]),
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in' => self::LIFETIME_SECONDS,
        ]);
    }

    public function confirm(string $challenge): View
    {
        $record = DB::table('customer_web_qr_login_challenges')
            ->where('id', $challenge)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($record, 404);

        return view('customer.auth.qr-confirm', [
            'challenge' => $challenge,
            'browserName' => $record->browser_name ?: 'Неизвестный браузер',
            'customerName' => Auth::guard('customer')->user()->name ?: Auth::guard('customer')->user()->phone,
            'expiresAt' => $record->expires_at,
        ]);
    }

    public function approve(Request $request, string $challenge): RedirectResponse
    {
        $customer = Auth::guard('customer')->user();
        abort_unless($customer instanceof Customer && $customer->phone_verified_at, 401);

        $approved = DB::transaction(function () use ($challenge, $customer) {
            $record = DB::table('customer_web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (!$record || $record->status !== 'pending' || now()->greaterThanOrEqualTo($record->expires_at)) {
                return false;
            }

            DB::table('customer_web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
                    'approved_customer_id' => $customer->id,
                    'status' => 'approved',
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            return true;
        });

        if (!$approved) {
            return redirect()->route('customer.login')
                ->withErrors(['qr' => 'Запрос входа уже использован или срок его действия истёк. Создайте новый QR-код.']);
        }

        return redirect()->route('customer.organizations.index')
            ->with('status', 'Вход в клиентский кабинет на компьютере подтверждён.');
    }

    public function status(Request $request, string $challenge): JsonResponse
    {
        $record = DB::table('customer_web_qr_login_challenges')
            ->where('id', $challenge)
            ->first();

        abort_unless($this->hasValidBrowserKey($request, $record?->browser_secret_hash), 404);
        abort_unless($record, 404);

        if (in_array($record->status, ['pending', 'approved'], true) && now()->greaterThanOrEqualTo($record->expires_at)) {
            DB::table('customer_web_qr_login_challenges')
                ->where('id', $challenge)
                ->whereIn('status', ['pending', 'approved'])
                ->update(['status' => 'expired', 'updated_at' => now()]);

            return response()->json(['status' => 'expired']);
        }

        return response()->json(['status' => $record->status]);
    }

    public function complete(Request $request, string $challenge, CustomerCartService $cartService): JsonResponse
    {
        $customer = DB::transaction(function () use ($request, $challenge) {
            $record = DB::table('customer_web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (
                !$record
                || !$this->hasValidBrowserKey($request, $record->browser_secret_hash)
                || $record->status !== 'approved'
                || $record->consumed_at !== null
                || now()->greaterThanOrEqualTo($record->expires_at)
                || !$record->approved_customer_id
            ) {
                return null;
            }

            $customer = Customer::query()->find($record->approved_customer_id);

            if (!$customer || !$customer->phone_verified_at) {
                return null;
            }

            DB::table('customer_web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
                    'status' => 'consumed',
                    'consumed_at' => now(),
                    'updated_at' => now(),
                ]);

            return $customer;
        });

        if (!$customer) {
            return response()->json(['message' => 'Подтверждение не найдено, истекло или уже использовано.'], 410);
        }

        $remember = (bool) DB::table('customer_web_qr_login_challenges')
            ->where('id', $challenge)
            ->value('remember');

        Auth::guard('customer')->setRememberDuration(30 * 24 * 60);
        Auth::guard('customer')->login($customer, $remember);
        $request->session()->regenerate();

        $sessionCart = session(CustomerCartService::SESSION_KEY, []);
        $cartService->loadForOrganization(
            $customer,
            (int) ($sessionCart['organization_id'] ?? 0) ?: null
        );

        return response()->json([
            'status' => 'authenticated',
            'redirect' => route('customer.organizations.index'),
        ]);
    }

    private function hasValidBrowserKey(Request $request, ?string $storedHash): bool
    {
        $browserKey = (string) $request->header('X-QR-Browser-Key', '');

        return $storedHash !== null
            && strlen($browserKey) === 64
            && hash_equals($storedHash, hash('sha256', $browserKey));
    }
}
