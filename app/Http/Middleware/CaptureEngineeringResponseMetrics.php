<?php

namespace App\Http\Middleware;

use App\Jobs\SendPostHogEngineeringEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class CaptureEngineeringResponseMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up')) {
            return $next($request);
        }

        $startedAt = hrtime(true);
        $response = $next($request);
        $durationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);

        if (!config('services.posthog.engineering_enabled')) {
            return $response;
        }

        $routeName = $request->route()?->getName();
        if (!is_string($routeName) || !preg_match('/^[A-Za-z0-9_.:-]{1,120}$/D', $routeName)) {
            $routeName = 'unmatched';
        }

        $method = strtoupper($request->method());
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'], true)) {
            $method = 'OTHER';
        }

        $durationBucket = match (true) {
            $durationMs < 250 => 'lt_250ms',
            $durationMs < 1000 => '250_999ms',
            $durationMs < 3000 => '1_2_9s',
            $durationMs < 10000 => '3_9_9s',
            default => 'gte_10s',
        };

        if ($response->getStatusCode() >= 500) {
            $this->dispatch('daodes_backend_http_failure', [
                'daodes_service' => 'daodes-web',
                'daodes_component' => 'laravel',
                'route_name' => $routeName,
                'http_method' => $method,
                'http_status' => $response->getStatusCode(),
                'duration_bucket' => $durationBucket,
                'environment' => app()->environment(),
                'daodes_release' => config('services.posthog.release', 'unknown'),
            ]);
        } elseif ($durationMs >= 3000) {
            $this->dispatch('daodes_backend_slow_request', [
                'daodes_service' => 'daodes-web',
                'daodes_component' => 'laravel',
                'route_name' => $routeName,
                'http_method' => $method,
                'http_status' => $response->getStatusCode(),
                'duration_bucket' => $durationBucket,
                'environment' => app()->environment(),
                'daodes_release' => config('services.posthog.release', 'unknown'),
            ]);
        }

        return $response;
    }

    private function dispatch(string $eventName, array $properties): void
    {
        try {
            SendPostHogEngineeringEvent::dispatch($eventName, $properties);
        } catch (Throwable $exception) {
            Log::warning('PostHog engineering telemetry dispatch failed', [
                'error_type' => class_basename($exception),
            ]);
        }
    }
}
