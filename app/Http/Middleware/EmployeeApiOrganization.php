<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmployeeApiOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $employee = $request->user();
        $organizationId = $request->route('organization');
        $organization = $organizationId instanceof Organization
            ? $organizationId
            : Organization::query()->find($organizationId);

        if (!$organization || !$organization->isActive()) {
            return response()->json(['message' => 'Organization not found.'], 404);
        }

        $membership = $employee->activeMemberships()
            ->where('organization_id', $organization->id)->first();

        if (!$membership) {
            return response()->json(['message' => 'Organization access denied.'], 403);
        }

        $request->attributes->set('employee_membership', $membership);
        $request->attributes->set('employee_organization', $organization);

        return $next($request);
    }
}
