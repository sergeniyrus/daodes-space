<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\UpdateLastSeenAt;
use App\Http\Middleware\CreatorReleaseAccess;
use App\Http\Middleware\AdminMiddleware;
use App\Services\PostHogAnalytics;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
    web: __DIR__.'/../routes/web.php',
    api: __DIR__.'/../routes/api.php',
    commands: __DIR__.'/../routes/console.php',
    health: '/up',
    apiPrefix: 'api',
)
    ->withBroadcasting(__DIR__.'/../routes/channels.php')
    ->withMiddleware(function (Middleware $middleware) {

        // The consent preference is intentionally readable by the browser analytics gate.
        $middleware->encryptCookies(except: ['cookie_consent']);

        $middleware->web([
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Http\Middleware\HandleCors::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\CheckCookieConsent::class,
        ]);

        $middleware->alias([
            'admin' => AdminMiddleware::class,

            'organization.manager' => \App\Http\Middleware\OrganizationManagerMiddleware::class,
            'organization.member' => \App\Http\Middleware\OrganizationMemberMiddleware::class,

            'employee.auth' => \App\Http\Middleware\AuthenticateEmployee::class,
            'employee.organization' => \App\Http\Middleware\EmployeeOrganizationMiddleware::class,
            'employee.role' => \App\Http\Middleware\EmployeeRoleMiddleware::class,
            'employee.api.access' => \App\Http\Middleware\EnsureEmployeeApiAccess::class,
            'employee.api.token' => \App\Http\Middleware\AuthenticateEmployeeApiToken::class,
            'employee.api.organization' => \App\Http\Middleware\EmployeeApiOrganization::class,
            'employee.api.role' => \App\Http\Middleware\EmployeeApiRole::class,

            'creator.release' => CreatorReleaseAccess::class,

            'throttle.route' => \App\Http\Middleware\ThrottleRequestsByRoute::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->report(function (\Throwable $exception) {
            $httpStatus = method_exists($exception, 'getStatusCode')
                ? (int) $exception->getStatusCode()
                : 500;

            if ($httpStatus < 500) {
                return;
            }

            $request = request();
            $userId = auth()->id();

            app(PostHogAnalytics::class)->capture(
                'server_exception',
                $userId ? (string) $userId : 'anonymous:server',
                [
                    'exception_type' => class_basename($exception),
                    'route' => $request->route()?->getName(),
                    'http_status' => $httpStatus,
                    'file' => basename($exception->getFile()),
                    'line' => $exception->getLine(),
                    'source' => 'web',
                ]
            );
        });
    })
    ->create();
