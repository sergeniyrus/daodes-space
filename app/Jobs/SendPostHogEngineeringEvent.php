<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class SendPostHogEngineeringEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 5;

    public function __construct(
        public readonly string $eventName,
        public readonly array $properties,
    ) {
    }

    public function handle(): void
    {
        if (!config('services.posthog.engineering_enabled')) {
            return;
        }

        $token = (string) config('services.posthog.project_token', '');
        $host = rtrim((string) config('services.posthog.host', 'https://eu.i.posthog.com'), '/');

        if ($token === '' || $host === '') {
            return;
        }

        Http::acceptJson()
            ->timeout(3)
            ->post($host.'/capture/', [
                'api_key' => $token,
                'event' => $this->eventName,
                'distinct_id' => 'daodes-engineering-'.(string) Str::uuid(),
                'timestamp' => now()->toIso8601String(),
                'properties' => array_merge($this->properties, [
                    '$process_person_profile' => false,
                    '$geoip_disable' => true,
                ]),
            ])
            ->throw();
    }
}
