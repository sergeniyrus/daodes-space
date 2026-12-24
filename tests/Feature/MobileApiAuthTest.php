<?php

namespace Tests\Feature;

use App\Contracts\SmsTransport;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class MobileApiAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);

        RateLimiter::shouldReceive('tooManyAttempts')->andReturnFalse();
        RateLimiter::shouldReceive('hit');
        RateLimiter::shouldReceive('clear');

        $this->createPublicCatalogSchema();
    }

    public function test_mobile_health_endpoint_is_public(): void
    {
        $this->getJson('/api/mobile/v1/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'application' => 'DAODES',
                'api_version' => 'v1',
            ]);
    }

    public function test_verified_customer_can_sign_in_and_receive_a_mobile_token(): void
    {
        $customer = $this->createCustomer();

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'phone' => '+43 660 123 45 67',
            'password' => 'Correct-password-123',
            'device_name' => 'DAODES Android test',
        ]);

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('customer.id', $customer->id)
            ->assertJsonPath('customer.phone', '+436601234567')
            ->assertJsonStructure(['access_token', 'expires_at']);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => Customer::class,
            'tokenable_id' => $customer->id,
            'name' => 'DAODES Android test',
        ]);
    }

    public function test_mobile_customer_can_request_sms_code_and_verify_for_a_mobile_token(): void
    {
        $plainCode = null;

        $transport = Mockery::mock(SmsTransport::class);
        $transport->shouldReceive('send')
            ->once()
            ->with(
                '+436601234567',
                Mockery::on(function (string $message) use (&$plainCode): bool {
                    preg_match('/код входа (\\d{6})/', $message, $matches);
                    $plainCode = $matches[1] ?? null;

                    return $plainCode !== null;
                })
            )
            ->andReturnNull();

        $this->app->instance(SmsTransport::class, $transport);

        $this->postJson('/api/mobile/v1/auth/request-code', [
            'phone' => '+43 660 123 45 67',
            'name' => 'Mobile OTP Test',
        ])->assertAccepted()
            ->assertJsonPath('phone', '+436601234567')
            ->assertJsonPath('resend_after', 60);

        $this->assertNotNull($plainCode);

        $this->postJson('/api/mobile/v1/auth/verify-code', [
            'phone' => '+436601234567',
            'code' => $plainCode,
            'device_name' => 'Yolki Igolki Android test',
        ])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('customer.phone', '+436601234567')
            ->assertJsonStructure(['access_token', 'expires_at']);

        $customer = Customer::query()->where('phone', '+436601234567')->firstOrFail();

        $this->assertNotNull($customer->phone_verified_at);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => Customer::class,
            'tokenable_id' => $customer->id,
            'name' => 'Yolki Igolki Android test',
        ]);
    }

    public function test_mobile_token_can_read_customer_profile(): void
    {
        $customer = $this->createCustomer();
        $createdToken = $customer->createToken('DAODES Mobile test', ['mobile']);
        $customer->withAccessToken($createdToken->accessToken);

        $resolvedToken = PersonalAccessToken::findToken($createdToken->plainTextToken);

        $this->assertNotNull($resolvedToken);
        $this->assertInstanceOf(Customer::class, $resolvedToken->tokenable);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/mobile/v1/me')
            ->assertOk()
            ->assertJsonPath('customer.id', $customer->id)
            ->assertJsonMissingPath('customer.password');
    }

    public function test_mobile_logout_revokes_the_current_device_token(): void
    {
        $customer = $this->createCustomer();
        $createdToken = $customer->createToken('DAODES Mobile test', ['mobile']);
        $customer->withAccessToken($createdToken->accessToken);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/mobile/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }


    public function test_mobile_token_can_access_protected_commerce_endpoints(): void
    {
        $customer = $this->createCustomer();
        $createdToken = $customer->createToken('DAODES Mobile commerce test', ['mobile']);
        $customer->withAccessToken($createdToken->accessToken);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/mobile/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.items', []);
    }

    public function test_non_mobile_customer_token_cannot_access_mobile_endpoints(): void
    {
        $customer = $this->createCustomer();
        $createdToken = $customer->createToken('DAODES website token', ['website']);
        $customer->withAccessToken($createdToken->accessToken);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/mobile/v1/cart')
            ->assertUnauthorized();
    }

    public function test_mobile_login_rejects_an_incorrect_password(): void
    {
        $customer = $this->createCustomer();

        $this->postJson('/api/mobile/v1/auth/login', [
            'phone' => $customer->phone,
            'password' => 'Wrong-password',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Неверный номер телефона или пароль.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_mobile_login_rejects_an_unverified_phone(): void
    {
        $customer = $this->createCustomer(verified: false);

        $this->postJson('/api/mobile/v1/auth/login', [
            'phone' => $customer->phone,
            'password' => 'Correct-password-123',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Сначала подтвердите номер телефона через SMS и установите пароль.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_organizations_endpoint_returns_a_public_data_collection(): void
    {
        $this->getJson('/api/mobile/v1/organizations')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_verified_mobile_customer_can_approve_a_pending_web_qr_login(): void
    {
        $customer = $this->createCustomer();
        $created = $this->postJson('/customer/login/qr', ['remember' => true])->assertOk();
        $challenge = $created->json('challenge_id');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/mobile/v1/auth/qr/' . $challenge . '/approve')
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $this->assertDatabaseHas('customer_web_qr_login_challenges', [
            'id' => $challenge,
            'approved_customer_id' => $customer->id,
            'status' => 'approved',
        ]);
    }

    public function test_unverified_mobile_customer_cannot_approve_a_web_qr_login(): void
    {
        $customer = $this->createCustomer(verified: false);
        $created = $this->postJson('/customer/login/qr')->assertOk();
        $challenge = $created->json('challenge_id');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/mobile/v1/auth/qr/' . $challenge . '/approve')
            ->assertForbidden();

        $this->assertDatabaseHas('customer_web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'pending',
            'approved_customer_id' => null,
        ]);
    }

    public function test_expired_mobile_customer_qr_challenge_cannot_be_approved(): void
    {
        $customer = $this->createCustomer();
        $created = $this->postJson('/customer/login/qr')->assertOk();
        $challenge = $created->json('challenge_id');

        DB::table('customer_web_qr_login_challenges')
            ->where('id', $challenge)
            ->update(['expires_at' => now()->subSecond()]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/mobile/v1/auth/qr/' . $challenge . '/approve')
            ->assertStatus(410);

        $this->assertDatabaseHas('customer_web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'pending',
            'approved_customer_id' => null,
        ]);
    }

    private function createPublicCatalogSchema(): void
    {
        if (!Schema::hasTable('organizations')) {
            Schema::create('organizations', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('status')->default('active');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('menu_sections')) {
            Schema::create('menu_sections', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id');
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->boolean('delivery_enabled')->default(true);
                $table->boolean('pickup_enabled')->default(true);
                $table->boolean('dine_in_enabled')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('menu_items')) {
            Schema::create('menu_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('menu_section_id');
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->boolean('delivery_enabled')->default(true);
                $table->boolean('pickup_enabled')->default(true);
                $table->boolean('dine_in_enabled')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('organization_order_settings')) {
            Schema::create('organization_order_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id');
                $table->timestamps();
            });
        }
    }

    private function createCustomer(bool $verified = true): Customer
    {
        return Customer::query()->create([
            'name' => 'Mobile API Test',
            'phone' => '+436601234567',
            'password' => Hash::make('Correct-password-123'),
            'phone_verified_at' => $verified ? now() : null,
        ]);
    }
}
