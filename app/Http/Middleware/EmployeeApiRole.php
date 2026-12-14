<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmployeeApiRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $membership = $request->attributes->get('employee_membership');
        if (!$membership || !$membership->hasRole($roles)) {
            return response()->json(['message' => 'Insufficient employee role.'], 403);
        }

        return $next($request);
    }
}
