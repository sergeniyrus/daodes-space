<?php

namespace App\\Http\\Controllers\\Api\\Mobile\\V1;

use App\\Exceptions\\CustomerOtpRateLimitException;
use App\\Exceptions\\SmsTransportException;
use App\\Http\\Controllers\\Controller;
use App\\Models\\Customer;
use App\\Services\\AccountPasswordRecoveryService;
use App\\Support\\EmployeePhone;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use InvalidArgumentException;

class RegistrationController extends Controller
{
    public function requestCode(Request $request, AccountPasswordRecoveryService $recovery): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $phone = EmployeePhone::normalize($validated['phone']);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['phone' => [$exception->getMessage()]],
            ], 422);
        }

        try {
            $recovery->request('customer', $phone, $validated['name'] ?? null);
        } catch (CustomerOtpRateLimitException $exception) {
            return response()->json(['message' => $exception->getMessage()], 429);
        } catch (SmsTransportException $exception) {
            return response()->json([
                'message' => 'Не удалось отправить SMS. Попробуйте позднее.',
            ], 503);
        }

        return response()->json([
            'message' => 'Если номер телефона доступен для регистрации, SMS-код будет отправлен. Код действует 10 минут.',
            'phone' => $phone,
            'expires_in' => 600,
            'resend_after' => 60,
        ], 202);
    }

    public function verifyCode(Request $request, AccountPasswordRecoveryService $recovery): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $phone = EmployeePhone::normalize($validated['phone']);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['phone' => [$exception->getMessage()]],
            ], 422);
        }

        if (!$recovery->reset('customer', $phone, $validated['code'], $validated['password'])) {
            return response()->json([
                'message' => 'Код неверен, истёк или уже использован. Запросите новый код.',
                'errors' => ['code' => ['Неверный или просроченный SMS-код.']],
            ], 422);
        }

        $customer = Customer::query()->where('phone', $phone)->first();

        if (!$customer || !$customer->phone_verified_at || !$customer->password) {
            return response()->json([
                'message' => 'Не удалось завершить подтверждение номера телефона.',
            ], 409);
        }

        $expiresAt = now()->addDays(30);
        $token = $customer->createToken(
            $validated['device_name'] ?? 'Ёлки Иголки',
            ['mobile'],
            $expiresAt
        );

        return response()->json([
            'message' => 'Номер подтверждён. Аккаунт готов к работе.',
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'phone_verified_at' => $customer->phone_verified_at->toIso8601String(),
            ],
        ], 201);
    }
}
