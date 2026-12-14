<?php

namespace App\Http\Controllers\Api\Employee\V1;

use App\Exceptions\SmsTransportException;
use App\Http\Controllers\Controller;
use App\Services\EmployeeMobileActivationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ActivationController extends Controller
{
    public function requestCode(Request $request, EmployeeMobileActivationService $service)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'organization_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $service->request($data['phone'], (int) $data['organization_id']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        } catch (SmsTransportException $e) {
            report($e);
            return response()->json(['message' => 'Не удалось отправить код. Попробуйте позднее.'], 503);
        }

        return response()->json(['message' => 'Если учётная запись и приглашение существуют, код будет отправлен.']);
    }

    public function activate(Request $request, EmployeeMobileActivationService $service)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'organization_id' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        try {
            $activated = $service->activate($data['phone'], (int) $data['organization_id'], $data['code'], $data['password']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }

        if (!$activated) return response()->json(['message' => 'Код недействителен или срок его действия истёк.'], 422);
        return response()->json(['message' => 'Телефон подтверждён. Доступ появится после активации членства менеджером.']);
    }
}
