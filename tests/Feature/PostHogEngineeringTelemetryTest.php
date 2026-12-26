<?php

namespace Tests\Feature;

use App\Jobs\SendPostHogEngineeringEvent;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class PostHogEngineeringTelemetryTest extends TestCase
{
    public function test_server_errors_are_queued_with_only_safe_route_metadata(): void
    {
        Queue::fake();
        config(['services.posthog.engineering_enabled' => true]);

        Route::get('/__engineering-test/failure/{record}', static function () {
            return response('failure', 503);
        })->name('engineering.test.failure');

        $this->get('/__engineering-test/failure/987654321')->assertStatus(503);

        Queue::assertPushed(SendPostHogEngineeringEvent::class, static function (SendPostHogEngineeringEvent $job): bool {
            return $job->eventName === 'daodes_backend_http_failure'
                && ($job->properties['route_name'] ?? null) === 'engineering.test.failure'
                && ($job->properties['http_status'] ?? null) === 503
                && !array_key_exists('path', $job->properties)
                && !array_key_exists('url', $job->properties)
                && !array_key_exists('user_id', $job->properties);
        });
    }

    public function test_reported_exceptions_are_queued_without_message_or_stack(): void
    {
        Queue::fake();
        config(['services.posthog.engineering_enabled' => true]);

        Route::get('/__engineering-test/exception', static function () {
            throw new RuntimeException('private payload must never be sent');
        })->name('engineering.test.exception');

        $this->get('/__engineering-test/exception')->assertServerError();

        Queue::assertPushed(SendPostHogEngineeringEvent::class, static function (SendPostHogEngineeringEvent $job): bool {
            return $job->eventName === 'daodes_backend_exception'
                && ($job->properties['error_type'] ?? null) === RuntimeException::class
                && ($job->properties['route_name'] ?? null) === 'engineering.test.exception'
                && isset($job->properties['exception_file'])
                && is_int($job->properties['exception_line'] ?? null)
                && !array_key_exists('message', $job->properties)
                && !array_key_exists('stack', $job->properties);
        });
    }

    public function test_backend_telemetry_is_disabled_by_default(): void
    {
        Queue::fake();
        config(['services.posthog.engineering_enabled' => false]);

        Route::get('/__engineering-test/disabled', static fn () => response('failure', 503))
            ->name('engineering.test.disabled');

        $this->get('/__engineering-test/disabled')->assertStatus(503);

        Queue::assertNothingPushed();
    }
}
