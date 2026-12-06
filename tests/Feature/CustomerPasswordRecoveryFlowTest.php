<?php

namespace Tests\Feature;

use App\Contracts\SmsTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CustomerPasswordRecoveryFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_sms_request_redirects_to_the_code_form_without_referer(): void
    {
        $phone = '+79996664512';

        $transport = Mockery::mock(SmsTransport::class);
        $transport->shouldReceive('send')
            ->once()
            ->with(
                $phone,
                Mockery::on(fn (string $message): bool =>
                    preg_match('/код подтверждения [0-9]{6}/', $message) === 1
                )
            )
            ->andReturnNull();

        $this->app->instance(SmsTransport::class, $transport);

        $response = $this->post(route('customer.password.email'), [
            'phone' => $phone,
            'name' => 'Тестовый клиент',
        ]);

        $response->assertRedirect(route('customer.password.request'));
        $response->assertSessionHas('recovery_step', 'verify');
        $response->assertSessionHas('recovery_phone', $phone);

        $this->get(route('customer.password.request'))
            ->assertOk()
            ->assertSee('name="code"', false)
            ->assertSee('возьмите код из истории отправок SMS.RU');
    }
}
