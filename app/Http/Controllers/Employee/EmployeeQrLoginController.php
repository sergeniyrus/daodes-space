<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\OrganizationEmployee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EmployeeQrLoginController extends Controller
{
    private const LIFETIME_SECONDS = 120;

    public function show(): View|\Illuminate\Http\RedirectResponse
    {
        if (Auth::guard('employee')->check()) {
            return redirect()->route('employee.home');
        }

        return view('employee.auth.login');
    }

    public function home(): View
    {
        $employee = Auth::guard('employee')->user();
        $memberships = $employee->activeMemberships()->with('organization:id,name,status')->get();

        return view('employee.home', compact('employee', 'memberships'));
    }

    public function logout(Request $request): \\Illuminate\\Http\\RedirectResponse
    {
        Auth::guard('employee')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('employee.login')->with('status', 'Вы вышли из рабочего кабинета.');
    }

    public function create(Request $request): JsonResponse
    {
        DB::table('employee_web_qr_login_challenges')
            ->where('expires_at', '<', now()->subDay())
            ->delete();

        $challenge = (string) Str::uuid();
        $browserKey = Str::random(64);
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);

        DB::table('employee_web_qr_login_challenges')->insert([
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey),
            'browser_name' => Str::limit((string) $request->userAgent(), 100, ''),
            'remember' => true,
            'status' => 'pending',
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'challenge_id' => $challenge,
            'browser_key' => $browserKey,
            'confirm_url' => route('employee.login.qr.confirm', ['challenge' => $challenge]),
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in' => self::LIFETIME_SECONDS,
        ]);
    }

    public function confirm(string $challenge): View
    {
        $record = DB::table('employee_web_qr_login_challenges')
            ->where('id', $challenge)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($record, 404);

        return view('employee.auth.qr-confirm', [
            'challenge' => $challenge,
            'browserName' => $record->browser_name ?: 'Неизвестный браузер',
        ]);
    }

    public function status(Request $request, string $challenge): JsonResponse
    {
        $record = DB::table('employee_web_qr_login_challenges')->where('id', $challenge)->first();

        abort_unless($record && $this->hasValidBrowserKey($request, $record->browser_secret_hash), 404);

        if (in_array($record->status, ['pending', 'approved'], true)
            && now()->greaterThanOrEqualTo($record->expires_at)) {
            DB::table('employee_web_qr_login_challenges')
                ->where('id', $challenge)
                ->whereIn('status', ['pending', 'approved'])
                ->update(['status' => 'expired', 'updated_at' => now()]);

            return response()->json(['status' => 'expired']);
        }

        return response()->json(['status' => $record->status]);
    }

    public function complete(Request $request, string $challenge): JsonResponse
    {
        $employee = DB::transaction(function () use ($request, $challenge) {
            $record = DB::table('employee_web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (!$record
                || !$this->hasValidBrowserKey($request, $record->browser_secret_hash)
                || $record->status !== 'approved'
                || $record->consumed_at !== null
                || now()->greaterThanOrEqualTo($record->expires_at)
                || !$record->approved_employee_id) {
                return null;
            }

            $employee = OrganizationEmployee::query()->find($record->approved_employee_id);

            if (!$employee
                || !$employee->phone_verified_at
                || !$employee->activeMemberships()->exists()) {
                return null;
            }

            DB::table('employee_web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
                    'status' => 'consumed',
                    'consumed_at' => now(),
                    'updated_at' => now(),
                ]);

            return $employee;
        });

        if (!$employee) {
            return response()->json([
                'message' => 'Подтверждение не найдено, истекло или уже использовано.',
            ], 410);
        }

        Auth::guard('employee')->login($employee, true);
        $request->session()->regenerate();

        return response()->json([
            'status' => 'authenticated',
            'redirect' => route('employee.home'),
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
