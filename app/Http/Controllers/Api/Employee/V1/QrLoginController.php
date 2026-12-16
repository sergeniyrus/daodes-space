<?php

namespace App\Http\Controllers\Api\Employee\V1;

use App\Http\Controllers\Controller;
use App\Models\OrganizationEmployee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QrLoginController extends Controller
{
    public function approve(Request $request, string $challenge)
    {
        $employee = $request->user();

        if (!$employee instanceof OrganizationEmployee
            || !$employee->phone_verified_at
            || !$employee->activeMemberships()->exists()) {
            return response()->json(['message' => 'Employee access denied.'], 403);
        }

        $approved = DB::transaction(function () use ($challenge, $employee) {
            $record = DB::table('employee_web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (!$record
                || $record->status !== 'pending'
                || now()->greaterThanOrEqualTo($record->expires_at)) {
                return false;
            }

            DB::table('employee_web_qr_login_challenges')
                ->where('id', $challenge)
                ->update([
                    'approved_employee_id' => $employee->id,
                    'status' => 'approved',
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            return true;
        });

        if (!$approved) {
            return response()->json([
                'message' => 'Запрос входа уже подтверждён или срок его действия истёк.',
            ], 410);
        }

        return response()->json([
            'status' => 'approved',
            'message' => 'Вход в браузере подтверждён.',
        ]);
    }
}
