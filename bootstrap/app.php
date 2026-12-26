<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\UpdateLastSeenAt;
use App\Http\Middleware\CreatorReleaseAccess;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\CaptureEngineeringResponseMetrics;
use App\Jobs\SendPostHogEngineeringEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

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
        $middleware->append(CaptureEngineeringResponseMetrics::class);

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
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->report(function (Throwable $exception): void {
            if (!config('services.posthog.engineering_enabled')) {
                return;
            }

            $routeName = request()->route()?->getName();
            if (!is_string($routeName) || !preg_match('/^[A-Za-z0-9_.:-]{1,120}$/D', $routeName)) {
                $routeName = 'unmatched';
            }

            $exceptionFile = $exception->getFile();
            $basePath = base_path().DIRECTORY_SEPARATOR;
            $relativeExceptionFile = str_starts_with($exceptionFile, $basePath)
                ? substr($exceptionFile, strlen($basePath))
                : 'vendor_or_runtime';
            $relativeExceptionFile = preg_replace('/\\b[0-9]{5,}\\b/', '<id>', $relativeExceptionFile) ?? 'unknown';

            $method = strtoupper(request()->method());
            if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'], true)) {
                $method = 'OTHER';
            }

            try {
                SendPostHogEngineeringEvent::dispatch('daodes_backend_exception', [
                    'daodes_service' => 'daodes-web',
                    'daodes_component' => 'laravel',
                    'error_type' => class_basename($exception),
                    'exception_file' => $relativeExceptionFile,
                    'exception_line' => $exception->getLine(),
                    'route_name' => $routeName,
                    'http_method' => $method,
                    'environment' => app()->environment(),
                    'daodes_release' => config('services.posthog.release', 'unknown'),
                ]);
            } catch (Throwable $dispatchException) {
                Log::warning('PostHog engineering exception dispatch failed', [
                    'error_type' => class_basename($dispatchException),
                ]);
            }
        });
    })
    ->create();
