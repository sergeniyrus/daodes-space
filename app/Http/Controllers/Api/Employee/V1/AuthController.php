<?php

namespace App\Http\Controllers\Api\Employee\V1;

use App\Http\Controllers\Controller;
use App\Models\OrganizationEmployee;
use App\Support\EmployeePhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $phone = EmployeePhone::normalize($data['phone']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }

        $employee = OrganizationEmployee::query()->where('phone', $phone)->first();
        if (!$employee || !$employee->phone_verified_at || !Hash::check($data['password'], $employee->password)
            || !$employee->activeMemberships()->exists()) {
            return response()->json(['message' => 'Неверный телефон, пароль или нет активного доступа.'], 422);
        }

        $employee->forceFill(['last_seen_at' => now()])->saveQuietly();
        $token = $employee->createToken($data['device_name'] ?? 'DAODES Employee Android', ['employee:access']);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'employee' => $this->employeePayload($employee),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json(['employee' => $this->employeePayload($request->user())]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Выход выполнен.']);
    }

    private function employeePayload(OrganizationEmployee $employee): array
    {
        $memberships = $employee->activeMemberships()->with('organization:id,name,status')->get();

        return [
            'id' => $employee->id,
            'name' => $employee->name,
            'phone' => $employee->phone,
            'organizations' => $memberships->map(fn ($membership) => [
                'id' => $membership->organization_id,
                'name' => $membership->organization?->name,
                'role' => $membership->role,
            ])->values(),
        ];
    }
}
