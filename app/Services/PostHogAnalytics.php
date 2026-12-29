<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PostHogAnalytics
{
    private const SAFE_PROPERTIES = [
        'method',
        'route',
        'http_status',
        'exception_type',
        'file',
        'line',
        'version',
        'version_code',
        'source',
    ];

    /**
     * Send a privacy-filtered event only after the visitor accepted analytics cookies.
     * User identifiers are the existing numeric DAODES user IDs shared with DESChat.
     */
    public function capture(string $event, string $distinctId, array $properties = []): void
    {
        if (request()->cookie('cookie_consent') !== 'accepted') {
            return;
        }

        $token = trim((string) config('services.posthog.project_token'));
        $host = rtrim((string) config('services.posthog.host', 'https://eu.i.posthog.com'), '/');
        $distinctId = trim($distinctId);

        if ($token === '' || $host === '' || $distinctId === '' || !preg_match('/^[a-z0-9_]{1,64}$/', $event)) {
            return;
        }

        $safeProperties = array_intersect_key(
            $properties,
            array_flip(self::SAFE_PROPERTIES)
        );

        $safeProperties['$lib'] = 'daodes-laravel';
        $safeProperties['$geoip_disable'] = true;
        $safeProperties['$process_person_profile'] = !str_starts_with($distinctId, 'anonymous:');

        try {
            $response = Http::acceptJson()
                ->connectTimeout(1)
                ->timeout(2)
                ->post($host . '/capture/', [
                    'api_key' => $token,
                    'event' => $event,
                    'distinct_id' => $distinctId,
                    'properties' => $safeProperties,
                ]);

            if (!$response->successful()) {
                Log::warning('PostHog event delivery failed', [
                    'event' => $event,
                    'http_status' => $response->status(),
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('PostHog event delivery failed', [
                'event' => $event,
                'exception_class' => class_basename($exception),
            ]);
        }
    }
}
