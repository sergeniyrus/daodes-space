<?php

namespace App\Http\Middleware;

use App\Models\OrganizationEmployee;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmployeeApiAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $employee = $request->user();
        $token = $employee?->currentAccessToken();

        if (!$employee instanceof OrganizationEmployee
            || !$token instanceof PersonalAccessToken
            || !$token->can('employee:access')
            || !$employee->phone_verified_at
            || !$employee->activeMemberships()->exists()) {
            return response()->json(['message' => 'Employee access denied.'], 403);
        }

        if (!$employee->last_seen_at || $employee->last_seen_at->lt(now()->subMinutes(5))) {
            $employee->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
