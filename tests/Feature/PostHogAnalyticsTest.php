<?php

namespace Tests\Feature;

use App\Services\PostHogAnalytics;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PostHogAnalyticsTest extends TestCase
{
    public function test_events_are_not_sent_before_cookie_consent(): void
    {
        Http::fake();

        $request = Request::create('/');
        $this->app->instance('request', $request);

        config([
            'services.posthog.project_token' => 'phc_test_project_token',
            'services.posthog.host' => 'https://eu.i.posthog.com',
        ]);

        app(PostHogAnalytics::class)->capture('logged_in', '42', [
            'method' => 'password',
        ]);

        Http::assertNothingSent();
    }

    public function test_consenting_user_events_send_only_allowlisted_metadata(): void
    {
        Http::fake();

        $request = Request::create('/');
        $request->cookies->set('cookie_consent', 'accepted');
        $this->app->instance('request', $request);

        config([
            'services.posthog.project_token' => 'phc_test_project_token',
            'services.posthog.host' => 'https://eu.i.posthog.com',
        ]);

        app(PostHogAnalytics::class)->capture('logged_in', '42', [
            'method' => 'password',
            'source' => 'web',
            'email' => 'must-not-be-sent@example.invalid',
            'name' => 'Must Not Be Sent',
            'message' => 'private message text',
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            $payload = $request->data();
            $properties = $payload['properties'] ?? [];

            return $request->url() === 'https://eu.i.posthog.com/capture/'
                && ($payload['api_key'] ?? null) === 'phc_test_project_token'
                && ($payload['event'] ?? null) === 'logged_in'
                && ($payload['distinct_id'] ?? null) === '42'
                && ($properties['method'] ?? null) === 'password'
                && ($properties['source'] ?? null) === 'web'
                && ($properties['$geoip_disable'] ?? null) === true
                && ($properties['$process_person_profile'] ?? null) === true
                && !array_key_exists('email', $properties)
                && !array_key_exists('name', $properties)
                && !array_key_exists('message', $properties);
        });
    }

    public function test_events_are_not_sent_without_a_project_token(): void
    {
        Http::fake();

        $request = Request::create('/');
        $request->cookies->set('cookie_consent', 'accepted');
        $this->app->instance('request', $request);

        config([
            'services.posthog.project_token' => '',
            'services.posthog.host' => 'https://eu.i.posthog.com',
        ]);

        app(PostHogAnalytics::class)->capture('logged_in', '42', [
            'method' => 'password',
        ]);

        Http::assertNothingSent();
    }
}
