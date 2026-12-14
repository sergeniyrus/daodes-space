<?php

namespace App\Http\Middleware;

use App\Models\OrganizationEmployee;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateEmployeeApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();
        if (!$plainTextToken) {
            return response()->json(['message' => 'Employee bearer token required.'], 401);
        }

        $token = PersonalAccessToken::findToken($plainTextToken);
        if (!$token || !($token->tokenable instanceof OrganizationEmployee)) {
            return response()->json(['message' => 'Invalid employee access token.'], 401);
        }

        if (($token->expires_at && $token->expires_at->isPast())
            || (config('sanctum.expiration') && $token->created_at->lt(now()->subMinutes((int) config('sanctum.expiration'))))) {
            return response()->json(['message' => 'Employee access token expired.'], 401);
        }

        if (!$token->can('employee:access')) {
            return response()->json(['message' => 'Employee access token has insufficient ability.'], 403);
        }

        $employee = $token->tokenable;
        $employee->withAccessToken($token);
        $request->setUserResolver(fn ($guard = null) => $employee);

        $token->forceFill(['last_used_at' => now()])->saveQuietly();

        return $next($request);
    }
}
