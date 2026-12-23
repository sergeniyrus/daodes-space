<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\CustomerCartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerQrLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_customer_login_page_offers_qr_and_remember_me(): void
    {
        $this->get(route('customer.login'))
            ->assertOk()
            ->assertSee('Войти по QR-коду')
            ->assertSee('Запомнить меня')
            ->assertSee('customer-qr-login-start')
            ->assertSee('js/vendor/qrcode.min.js');
    }

    public function test_password_login_can_remember_customer_for_thirty_days(): void
    {
        $customer = $this->createCustomer();

        $cartService = \Mockery::mock(CustomerCartService::class);
        $cartService->shouldReceive('loadForOrganization')->once();
        $this->app->instance(CustomerCartService::class, $cartService);

        $this->post(route('customer.login.store'), [
            'phone' => $customer->phone,
            'password' => 'test-password',
            'remember' => '1',
        ])->assertRedirect(route('customer.organizations.index'));

        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertNotNull($customer->fresh()->remember_token);
    }

    public function test_customer_qr_challenge_is_bound_to_browser_secret_and_remember_preference(): void
    {
        $response = $this->postJson(route('customer.login.qr.create'), ['remember' => true])->assertOk();
        $challenge = $response->json('challenge_id');
        $browserKey = $response->json('browser_key');

        $this->assertSame(64, strlen($browserKey));
        $this->assertSame(
            route('customer.login.qr.confirm', ['challenge' => $challenge]),
            $response->json('confirm_url')
        );

        $record = DB::table('customer_web_qr_login_challenges')->where('id', $challenge)->first();
        $this->assertSame(hash('sha256', $browserKey), $record->browser_secret_hash);
        $this->assertSame(1, (int) $record->remember);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->getJson(route('customer.login.qr.status', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'pending');
    }

    public function test_customer_qr_status_rejects_missing_or_invalid_browser_secret(): void
    {
        $response = $this->postJson(route('customer.login.qr.create'))->assertOk();
        $challenge = $response->json('challenge_id');

        $this->getJson(route('customer.login.qr.status', ['challenge' => $challenge]))->assertNotFound();

        $this->withHeader('X-QR-Browser-Key', str_repeat('x', 64))
            ->getJson(route('customer.login.qr.status', ['challenge' => $challenge]))
            ->assertNotFound();
    }

    public function test_verified_customer_can_approve_and_complete_qr_login_only_once(): void
    {
        $created = $this->postJson(route('customer.login.qr.create'), ['remember' => true])->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');
        $customer = $this->createCustomer();

        $this->actingAs($customer, 'customer')
            ->get(route('customer.login.qr.confirm', ['challenge' => $challenge]))
            ->assertOk()
            ->assertSee('Подтвердить вход')
            ->assertSee($customer->name);

        $this->post(route('customer.login.qr.approve', ['challenge' => $challenge]))
            ->assertRedirect(route('customer.organizations.index'));

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson(route('customer.login.qr.complete', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('redirect', route('customer.organizations.index'));

        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertNotNull($customer->fresh()->remember_token);
        $this->assertDatabaseHas('customer_web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'consumed',
        ]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson(route('customer.login.qr.complete', ['challenge' => $challenge]))
            ->assertStatus(410);
    }

    public function test_expired_customer_qr_challenge_cannot_be_confirmed(): void
    {
        $created = $this->postJson(route('customer.login.qr.create'))->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');

        DB::table('customer_web_qr_login_challenges')
            ->where('id', $challenge)
            ->update(['expires_at' => now()->subSecond()]);

        $customer = $this->createCustomer();

        $this->actingAs($customer, 'customer')
            ->get(route('customer.login.qr.confirm', ['challenge' => $challenge]))
            ->assertNotFound();

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->getJson(route('customer.login.qr.status', ['challenge' => $challenge]))
            ->assertOk()
            ->assertJsonPath('status', 'expired');
    }

    private function createCustomer(): Customer
    {
        return Customer::query()->create([
            'name' => 'QR customer',
            'phone' => '+7999' . random_int(1000000, 9999999),
            'password' => 'test-password',
            'phone_verified_at' => now(),
        ]);
    }
}
