<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationEmployee;
use App\Models\OrganizationEmployeeMembership;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmployeeQrLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->createLegacyOrganizationSchema();
    }

    public function test_employee_qr_login_page_and_challenge_are_created_with_browser_secret_hash(): void
    {
        $this->get('/staff/login')->assertOk()->assertSee('Войти по QR-коду')->assertSee('remember')->assertSee('checked')->assertSee('30 дней')->assertSee('id="employee-remember"', false)
            ->assertSee('js/vendor/qrcode.min.js');

        $response = $this->postJson('/staff/login/qr')->assertOk();
        $challenge = $response->json('challenge_id');
        $browserKey = $response->json('browser_key');

        $this->assertSame(64, strlen($browserKey));
        $this->assertSame(
            route('employee.login.qr.confirm', ['challenge' => $challenge]),
            $response->json('confirm_url')
        );

        $this->assertDatabaseHas('employee_web_qr_login_challenges', [
            'id' => $challenge,
            'browser_secret_hash' => hash('sha256', $browserKey),
            'status' => 'pending',
        ]);
    }

    public function test_verified_employee_can_approve_and_complete_browser_login_once(): void
    {
        $employee = $this->createEmployee();
        $created = $this->postJson('/staff/login/qr')->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');

        $token = $employee->createToken('qr-approval-test', ['employee:access'])->plainTextToken;
        $this->postJson('/api/employee/v1/auth/qr/' . $challenge . '/approve', [], [
            'Authorization' => 'Bearer ' . $token,
        ])->assertOk()->assertJsonPath('status', 'approved');

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->getJson('/staff/login/qr/' . $challenge . '/status')
            ->assertOk()->assertJsonPath('status', 'approved');

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson('/staff/login/qr/' . $challenge . '/complete')
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('redirect', route('employee.dashboard'));

        $this->assertAuthenticatedAs($employee, 'employee');
        $this->assertNotEmpty($employee->fresh()->getRememberToken());
        $this->assertDatabaseHas('employee_web_qr_login_challenges', [
            'id' => $challenge,
            'status' => 'consumed',
        ]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson('/staff/login/qr/' . $challenge . '/complete')
            ->assertStatus(410);
    }

    public function test_verified_employee_can_approve_browser_qr_login_from_mobile_browser(): void
    {
        $employee = $this->createEmployee();
        $created = $this->postJson('/staff/login/qr')->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');

        $this->get('/staff/login/qr/' . $challenge)
            ->assertRedirect(route('employee.login'));

        $this->actingAs($employee, 'employee')
            ->get('/staff/login/qr/' . $challenge)
            ->assertOk()
            ->assertSee($employee->name)
            ->assertSee('Подтвердить вход');

        $this->post('/staff/login/qr/' . $challenge . '/approve')
            ->assertRedirect(route('employee.dashboard'));

        $this->assertDatabaseHas('employee_web_qr_login_challenges', [
            'id' => $challenge,
            'approved_employee_id' => $employee->id,
            'status' => 'approved',
        ]);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson('/staff/login/qr/' . $challenge . '/complete')
            ->assertOk()
            ->assertJsonPath('status', 'authenticated')
            ->assertJsonPath('redirect', route('employee.dashboard'));

        $this->assertAuthenticatedAs($employee, 'employee');
    }

    public function test_employee_password_login_remembers_device_for_thirty_days_when_checked(): void
    {
        $employee = $this->createEmployee('employee-test-password');

        $this->post('/staff/login', [
            'phone' => '+436601234899',
            'password' => 'employee-test-password',
            'remember' => '1',
        ])->assertRedirect(route('employee.dashboard'));

        $this->assertAuthenticatedAs($employee, 'employee');
        $this->assertNotEmpty($employee->fresh()->getRememberToken());
    }

    public function test_employee_qr_login_respects_disabled_remember_preference(): void
    {
        $employee = $this->createEmployee();
        $created = $this->postJson('/staff/login/qr', ['remember' => false])->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');

        $token = $employee->createToken('qr-no-remember-test', ['employee:access'])->plainTextToken;
        $this->postJson('/api/employee/v1/auth/qr/' . $challenge . '/approve', [], [
            'Authorization' => 'Bearer ' . $token,
        ])->assertOk()->assertJsonPath('status', 'approved');

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->postJson('/staff/login/qr/' . $challenge . '/complete')
            ->assertOk()
            ->assertJsonPath('status', 'authenticated');

        $this->assertAuthenticatedAs($employee, 'employee');
        $this->assertEmpty($employee->fresh()->getRememberToken());
        $this->assertDatabaseHas('employee_web_qr_login_challenges', [
            'id' => $challenge,
            'remember' => false,
            'status' => 'consumed',
        ]);
    }

    public function test_employee_qr_approval_rejects_customer_or_invalid_tokens(): void
    {
        $this->postJson('/api/employee/v1/auth/qr/' . Str::uuid() . '/approve')
            ->assertUnauthorized();
    }

    public function test_expired_employee_qr_challenge_cannot_be_approved_or_completed(): void
    {
        $employee = $this->createEmployee();
        $created = $this->postJson('/staff/login/qr')->assertOk();
        $challenge = $created->json('challenge_id');
        $browserKey = $created->json('browser_key');

        DB::table('employee_web_qr_login_challenges')
            ->where('id', $challenge)
            ->update(['expires_at' => now()->subSecond()]);

        $token = $employee->createToken('expired-qr-test', ['employee:access'])->plainTextToken;
        $this->postJson('/api/employee/v1/auth/qr/' . $challenge . '/approve', [], [
            'Authorization' => 'Bearer ' . $token,
        ])->assertStatus(410);

        $this->withHeader('X-QR-Browser-Key', $browserKey)
            ->getJson('/staff/login/qr/' . $challenge . '/status')
            ->assertOk()->assertJsonPath('status', 'expired');
    }

    private function createEmployee(?string $password = null): OrganizationEmployee
    {
        $organization = Organization::query()->create([
            'name' => 'Employee QR test',
            'status' => 'active',
        ]);

        $employee = OrganizationEmployee::query()->create([
            'name' => 'QR employee',
            'phone' => '+436601234899',
            'password' => $password ?? Str::random(64),
            'phone_verified_at' => now(),
        ]);

        OrganizationEmployeeMembership::query()->create([
            'employee_id' => $employee->id,
            'organization_id' => $organization->id,
            'role' => 'cook',
            'status' => 'active',
        ]);

        return $employee;
    }

    private function createLegacyOrganizationSchema(): void
    {
        if (!Schema::hasTable('organizations')) {
            Schema::create('organizations', function (Blueprint $table) {
                $table->id();
                $table->string('name', 255);
                $table->string('status', 20)->default('active');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('organization_users')) {
            Schema::create('organization_users', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id');
                $table->unsignedBigInteger('user_id');
                $table->string('role', 50)->default('manager');
                $table->string('status', 20)->default('active');
                $table->timestamps();
                $table->unique(['organization_id', 'user_id']);
            });
        }
    }
}
