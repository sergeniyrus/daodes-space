<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QrLoginController extends Controller
{
    public function approve(Request $request, string $challenge): JsonResponse
    {
        $customer = $request->user();

        if (!$customer instanceof Customer || !$customer->phone_verified_at) {
            return response()->json(['message' => 'Подтверждённый клиентский аккаунт не найден.'], 403);
        }

        $approved = DB::transaction(function () use ($challenge, $customer): bool {
            $record = DB::table('customer_web_qr_login_challenges')
                ->where('id', $challenge)
                ->lockForUpdate()
                ->first();

            if (
                !$record
                || $record->status !== 'pending'
                || now()->greaterThanOrEqualTo($record->expires_at)
            ) {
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
            return response()->json([
                'message' => 'Запрос входа уже подтверждён или срок его действия истёк.',
            ], 410);
        }

        return response()->json([
            'status' => 'approved',
            'message' => 'Вход в клиентском кабинете подтверждён.',
        ]);
    }
}
