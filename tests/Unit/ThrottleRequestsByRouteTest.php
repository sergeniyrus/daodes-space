<?php

namespace Tests\\Unit;

use App\\Http\\Middleware\\ThrottleRequestsByRoute;
use Illuminate\\Http\\Request;
use Illuminate\\Http\\Response;
use Illuminate\\Routing\\Route;
use Illuminate\\Routing\\UrlGenerator;
use Illuminate\\Cache\\RateLimiter;
use Illuminate\\Http\\Response as HttpResponse;
use Illuminate\\Contracts\\Routing\\ResponseFactory;
use Tests\\TestCase;

class ThrottleRequestsByRouteTest extends TestCase
{
    public function test_numeric_throttle_signatures_are_isolated_by_route(): void
    {
        $middleware = new class(app(RateLimiter::class), app(ResponseFactory::class)) extends ThrottleRequestsByRoute {
            public function signatureFor(Request $request): string
            {
                return $this->resolveRequestSignature($request);
            }
        };

        $stories = $this->requestForRoute('api.messenger.v1.stories.store');
        $calls = $this->requestForRoute('api.messenger.v1.calls.start');
        $storiesAgain = $this->requestForRoute('api.messenger.v1.stories.store');

        $this->assertNotSame(
            $middleware->signatureFor($stories),
            $middleware->signatureFor($calls)
        );
        $this->assertSame(
            $middleware->signatureFor($stories),
            $middleware->signatureFor($storiesAgain)
        );
    }

    private function requestForRoute(string $name): Request
    {
        $request = Request::create('/api/messenger/v1/action', 'POST');
        $route = new Route(['POST'], 'api/messenger/v1/action', fn () => new HttpResponse());
        $route->name($name);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }
}
