<?php

namespace Tests\Feature;

use App\Contracts\SmsTransport;
use App\Models\Organization;
use App\Models\OrganizationEmployee;
use App\Models\OrganizationEmployeeMembership;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Mockery;
use Tests\TestCase;

class EmployeeMobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('employee-mobile-test-key', 2))]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->createLegacyOrganizationSchema();
    }

    public function test_mobile_activation_is_separate_from_web_challenges_and_does_not_activate_membership(): void
    {
        $organization = $this->createOrganization();
        $employee = $this->createEmployee($organization, '+436601234801', 'cook', 'pending', false);
        $code = null;

        $transport = Mockery::mock(SmsTransport::class);
        $transport->shouldReceive('send')->once()->andReturnUsing(function (string $phone, string $message) use (&$code): void {
            preg_match('/код активации сотрудника ([0-9]{6})/u', $message, $matches);
            $code = $matches[1] ?? null;
        });
        $this->app->instance(SmsTransport::class, $transport);

        $this->postJson('/api/employee/v1/activation/request', [
            'phone' => $employee->phone,
            'organization_id' => $organization->id,
        ])->assertOk();

        $challenge = DB::table('employee_mobile_activation_challenges')->first();
        $this->assertNotNull($code);
        $this->assertNotSame($code, $challenge->code_hash);
        $this->assertNotNull($challenge->sent_at);
        $this->assertSame(0, DB::table('employee_phone_challenges')->count());

        $this->postJson('/api/employee/v1/activation/confirm', [
            'phone' => $employee->phone,
            'organization_id' => $organization->id,
            'code' => $code,
            'password' => 'Employee-Secure-2026!',
            'password_confirmation' => 'Employee-Secure-2026!',
        ])->assertOk();

        $employee->refresh();
        $this->assertNotNull($employee->phone_verified_at);
        $this->assertTrue(Hash::check('Employee-Secure-2026!', $employee->password));
        $this->assertSame('pending', $employee->memberships()->firstOrFail()->status);
    }

    public function test_employee_token_has_separate_ability_and_cannot_use_customer_api(): void
    {
        $organization = $this->createOrganization();
        $employee = $this->createEmployee($organization, '+436601234802', 'cook', 'active', true);
        $employee->forceFill(['password' => 'Employee-Secure-2026!'])->save();

        $login = $this->postJson('/api/employee/v1/auth/login', [
            'phone' => $employee->phone,
            'password' => 'Employee-Secure-2026!',
            'device_name' => 'feature-test',
        ])->assertOk();

        $token = $login->json('token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => OrganizationEmployee::class,
            'tokenable_id' => $employee->id,
        ]);

        $resolvedToken = PersonalAccessToken::findToken($token);
        $this->assertNotNull($resolvedToken);
        $this->assertInstanceOf(OrganizationEmployee::class, $resolvedToken->tokenable);
        $this->getJson('/api/employee/v1/me', ['Authorization' => 'Bearer ' . $token])->assertOk();
        $this->getJson('/api/mobile/v1/me', ['Authorization' => 'Bearer ' . $token])->assertUnauthorized();
    }

    public function test_employee_password_recovery_revokes_all_employee_api_tokens(): void
    {
        $organization = $this->createOrganization();
        $employee = $this->createEmployee($organization, '+436601234803', 'courier', 'active', true);
        $employee->forceFill(['password' => 'Employee-Old-2026!'])->save();
        $employee->createToken('old-phone', ['employee:access']);
        $employee->createToken('old-tablet', ['employee:access']);

        $code = null;
        $transport = Mockery::mock(SmsTransport::class);
        $transport->shouldReceive('send')->once()->andReturnUsing(function (string $phone, string $message) use (&$code): void {
            preg_match('/код восстановления пароля сотрудника ([0-9]{6})/u', $message, $matches);
            $code = $matches[1] ?? null;
        });
        $this->app->instance(SmsTransport::class, $transport);

        $this->postJson('/api/employee/v1/password/recovery/request', ['phone' => $employee->phone])->assertOk();
        $this->assertNotNull($code);

        $this->postJson('/api/employee/v1/password/recovery/reset', [
            'phone' => $employee->phone,
            'code' => $code,
            'password' => 'Employee-New-2026!',
            'password_confirmation' => 'Employee-New-2026!',
        ])->assertOk();

        $employee->refresh();
        $this->assertTrue(Hash::check('Employee-New-2026!', $employee->password));
        $this->assertSame(0, $employee->tokens()->count());
    }

    public function test_verified_employee_can_exchange_messages_only_inside_an_active_organization(): void
    {
        $organization = $this->createOrganization();
        $employee = $this->createEmployee($organization, '+436601234820', 'cook', 'active', true);
        $token = $employee->createToken('chat-test', ['employee:access'])->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->postJson('/api/employee/v1/organizations/' . $organization->id . '/chat', [
            'body' => 'Сообщение кухни',
        ], $headers)->assertCreated()
            ->assertJsonPath('data.employee_id', $employee->id)
            ->assertJsonPath('data.body', 'Сообщение кухни');

        $this->getJson('/api/employee/v1/organizations/' . $organization->id . '/chat', $headers)
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_name', $employee->name);

        $employee->forceFill(['phone_verified_at' => null])->save();
        $this->getJson('/api/employee/v1/organizations/' . $organization->id . '/chat', $headers)
            ->assertForbidden();
    }

    public function test_manager_can_invite_new_staff_and_they_must_verify_phone_before_access(): void
    {
        $organization = $this->createOrganization();
        $manager = $this->createEmployee($organization, '+436601234823', 'admin', 'active', true);
        $token = $manager->createToken('manager-invite-test', ['employee:access'])->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token];

        $invite = $this->postJson('/api/employee/v1/organizations/' . $organization->id . '/admin/team/invite', [
            'name' => 'New kitchen employee',
            'phone' => '+436601234824',
            'role' => 'cook',
        ], $headers)->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $employee = OrganizationEmployee::where('phone', '+436601234824')->firstOrFail();
        $this->assertNull($employee->phone_verified_at);
        $this->assertSame('pending', $employee->memberships()->firstOrFail()->status);

        $code = null;
        $transport = Mockery::mock(SmsTransport::class);
        $transport->shouldReceive('send')->once()->andReturnUsing(function (string $phone, string $message) use (&$code): void {
            preg_match('/код активации сотрудника ([0-9]{6})/u', $message, $matches);
            $code = $matches[1] ?? null;
        });
        $this->app->instance(SmsTransport::class, $transport);

        $this->postJson('/api/employee/v1/activation/request', [
            'phone' => $employee->phone,
            'organization_id' => $organization->id,
        ])->assertOk();
        $this->assertNotNull($code);

        $this->postJson('/api/employee/v1/activation/confirm', [
            'phone' => $employee->phone,
            'organization_id' => $organization->id,
            'code' => $code,
            'password' => 'Employee-Invite-2026!',
            'password_confirmation' => 'Employee-Invite-2026!',
        ])->assertOk();

        $employee->refresh();
        $this->assertNotNull($employee->phone_verified_at);
        $this->assertSame('pending', $employee->memberships()->firstOrFail()->status);
    }

    public function test_manager_can_add_only_a_phone_verified_employee_and_change_membership_access(): void
    {
        $organization = $this->createOrganization();
        $manager = $this->createEmployee($organization, '+436601234821', 'admin', 'active', true);
        $newEmployee = OrganizationEmployee::query()->create([
            'name' => 'Verified courier',
            'phone' => '+436601234822',
            'password' => Str::random(64),
            'phone_verified_at' => now(),
        ]);
        $token = $manager->createToken('manager-test', ['employee:access'])->plainTextToken;
        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->postJson('/api/employee/v1/organizations/' . $organization->id . '/admin/team/invite', [
            'name' => $newEmployee->name,
            'phone' => $newEmployee->phone,
            'role' => 'courier',
        ], $headers)->assertCreated()->assertJsonPath('data.role', 'courier');

        $membership = $newEmployee->memberships()->firstOrFail();
        $this->patchJson('/api/employee/v1/organizations/' . $organization->id . '/admin/team/' . $membership->id, [
            'status' => 'blocked',
        ], $headers)->assertOk();

        $this->assertDatabaseHas('organization_employee_memberships', [
            'id' => $membership->id,
            'status' => 'blocked',
            'role' => 'courier',
        ]);
    }

    private function createOrganization(): Organization
    {
        return Organization::query()->create(['name' => 'Employee mobile test', 'status' => 'active']);
    }

    private function createEmployee(Organization $organization, string $phone, string $role, string $status, bool $verified): OrganizationEmployee
    {
        $employee = OrganizationEmployee::query()->create([
            'name' => 'Mobile test employee',
            'phone' => $phone,
            'password' => Str::random(64),
            'phone_verified_at' => $verified ? now() : null,
        ]);
        OrganizationEmployeeMembership::query()->create([
            'employee_id' => $employee->id,
            'organization_id' => $organization->id,
            'role' => $role,
            'status' => $status,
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
