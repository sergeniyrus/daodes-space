<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessengerApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_account_can_login_and_use_a_scoped_messenger_token(): void
    {
        $user = $this->createUser();

        $login = $this->postJson('/api/messenger/v1/auth/login', [
            'name' => $user->name,
            'password' => 'correct-test-password',
            'device_name' => 'DESChat test device',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', $user->name);

        $token = $login->json('access_token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->withToken($token)
            ->postJson('/api/messenger/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertUnauthorized();
    }

    public function test_messenger_login_rejects_invalid_password_without_issuing_token(): void
    {
        $user = $this->createUser();

        $this->postJson('/api/messenger/v1/auth/login', [
            'name' => $user->name,
            'password' => 'incorrect-test-password',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Неверный логин или пароль.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_messenger_api_rejects_tokens_without_messenger_ability(): void
    {
        $user = $this->createUser();
        $token = $user->createToken('wrong-scope', ['customer:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertForbidden();
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = 'deschat_api_' . Str::uuid();
        $user->password = 'correct-test-password';
        $user->keyword = 'synthetic-deschat-api-test';
        $user->save();

        return $user;
    }
}
