<?php

namespace App\\Http\\Middleware;

use Illuminate\\Http\\Request;
use Illuminate\\Routing\\Middleware\\ThrottleRequests;

/**
 * Applies the configured numeric throttle limit to an individual route.
 *
 * Laravel's numeric throttle middleware keys authenticated requests only by
 * user ID. This middleware adds the route identity and HTTP method so busy
 * polling/signaling endpoints cannot consume another action's allowance.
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
