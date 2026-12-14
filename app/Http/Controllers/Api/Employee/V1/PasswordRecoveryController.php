<?php

namespace App\Http\Controllers\Api\Employee\V1;

use App\Exceptions\SmsTransportException;
use App\Http\Controllers\Controller;
use App\Services\EmployeeMobilePasswordRecoveryService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PasswordRecoveryController extends Controller
{
    public function requestCode(Request $request, EmployeeMobilePasswordRecoveryService $service)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:32']]);
        try {
            $service->request($data['phone']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        } catch (SmsTransportException $e) {
            report($e);
            return response()->json(['message' => 'Не удалось отправить код. Попробуйте позднее.'], 503);
        }

        return response()->json(['message' => 'Если номер зарегистрирован и имеет активный доступ, код будет отправлен.']);
    }

    public function reset(Request $request, EmployeeMobilePasswordRecoveryService $service)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);
        try {
            $reset = $service->reset($data['phone'], $data['code'], $data['password']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }
        if (!$reset) return response()->json(['message' => 'Код недействителен или срок его действия истёк.'], 422);
        return response()->json(['message' => 'Пароль изменён. Выполните вход на всех устройствах заново.']);
    }
}
