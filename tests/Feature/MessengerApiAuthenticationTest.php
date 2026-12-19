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

        $this->assertDatabaseMissing('personal_access_tokens', [
            'token' => hash('sha256', $token),
        ]);

        // Each HTTP request in production gets a fresh guard instance. Reset the
        // cached test guard to model the next independent native-app request.
        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/messenger/v1/me')
            ->assertUnauthorized();
    }

    public function test_authenticated_messenger_app_can_approve_primary_account_web_qr_login(): void
    {
        $user = $this->createUser();
        $challenge = $this->postJson('/login/qr')
            ->assertOk()
            ->json('challenge_id');

        $token = $user->createToken('DESChat QR approval', ['messenger:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/messenger/v1/auth/qr/{$challenge}")
            ->assertOk()
            ->assertJsonPath('status', 'pending');

        $this->withToken($token)
            ->postJson("/api/messenger/v1/auth/qr/{$challenge}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $this->assertDatabaseHas('web_qr_login_challenges', [
            'id' => $challenge,
            'approved_user_id' => $user->id,
            'status' => 'approved',
        ]);
    }

    public function test_messenger_conversation_api_returns_only_member_chats(): void
    {
        $user = $this->createUser();
        $otherUser = $this->createUser();
        $chat = Chat::create([
            'name' => 'DESChat API test room',
            'type' => 'group',
            'initiator_id' => $user->id,
        ]);
        $chat->users()->attach($user->id, ['role' => 'member', 'joined_at' => now()]);
        $chat->users()->attach($otherUser->id, ['role' => 'member', 'joined_at' => now()]);

        $token = $user->createToken('DESChat conversations', ['messenger:access'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/messenger/v1/conversations')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.0.id', $chat->id)
            ->assertJsonPath('data.0.name', 'DESChat API test room')
            ->assertJsonMissingPath('data.0.latest_message.content');

        $this->withToken($token)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}")
            ->assertOk()
            ->assertJsonPath('conversation.id', $chat->id);

        $outsider = $this->createUser();
        $outsiderToken = $outsider->createToken('DESChat outsider', ['messenger:access'])->plainTextToken;
        $this->withToken($outsiderToken)
            ->getJson("/api/messenger/v1/conversations/{$chat->id}")
            ->assertForbidden();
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
