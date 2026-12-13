<?php

namespace Tests\Feature;

use App\Services\AccountPasswordRecoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class MobileSmsRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_registration_code_request_reuses_customer_recovery_service(): void
    {
        $this->mock(AccountPasswordRecoveryService::class)
            ->shouldReceive('request')
            ->once()
            ->with('customer', '+436601234567', null);

        $this->postJson('/api/mobile/v1/auth/register/request-code', [
            'phone' => '+436601234567',
        ])->assertAccepted()
            ->assertJsonPath('phone', '+436601234567')
            ->assertJsonMissingPath('code');
    }

    public function test_registration_verification_rejects_malformed_sms_code(): void
    {
        $this->postJson('/api/mobile/v1/auth/register/verify', [
            'phone' => '+436601234567',
            'code' => '123',
            'password' => 'a-valid-password',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
