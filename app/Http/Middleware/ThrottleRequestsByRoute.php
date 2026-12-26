<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Applies numeric throttle limits to individual routes.
 *
 * Laravel's numeric throttle signature for authenticated requests contains
 * only the user ID. Include route identity and HTTP method to prevent busy
 * endpoints from consuming another route's allowance.
 */
class ThrottleRequestsByRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $signature = parent::resolveRequestSignature($request);
        $route = $request->route();

        $routeIdentity = $route
            ? ($route->getName() ?: $route->uri())
            : $request->path();

        return $signature.'|'.strtoupper($request->method()).'|'.$routeIdentity;
    }
}
