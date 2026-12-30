<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_workspace_requires_an_authenticated_primary_account(): void
    {
        $this->get(route('workspace.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_sees_the_unified_daodes_workspace(): void
    {
        $user = new User();
        $user->name = 'workspace_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-workspace-test-keyword';
        $user->save();

        $this->actingAs($user)
            ->get(route('workspace.index'))
            ->assertOk()
            ->assertSee('Рабочий стол')
            ->assertSee('DESChat')
            ->assertSee('DAODES Blockchain + Wallet')
            ->assertSee('DAODES . SPACE')
            ->assertSee('Ёлки Иголки')
            ->assertSee('Калькулятор рецептов')
            ->assertSee('/images/workspace/DESChat-logo.png')
            ->assertSee('/images/workspace/DAO-Wallet.png')
            ->assertSee('/images/workspace/daodes-logo.jpeg')
            ->assertSee('/images/workspace/daodes-logo2.png')
            ->assertSee('/images/workspace/YI-logo.jpg')
            ->assertSee('/images/workspace/calk-logog.png');
    }

    public function test_ecosystem_catalog_is_public_and_lists_integrated_products(): void
    {
        $this->get(route('workspace.ecosystem'))
            ->assertOk()
            ->assertSee('DAODES . SPACE')
            ->assertSee('DESChat');

        $user = new User();
        $user->name = 'ecosystem_' . Str::uuid();
        $user->password = 'test-password';
        $user->keyword = 'synthetic-ecosystem-test-keyword';
        $user->save();

        $this->actingAs($user)
            ->get(route('workspace.ecosystem'))
            ->assertOk()
            ->assertSee('Вся экосистема')
            ->assertSee('DESChat')
            ->assertSee('DAODES Blockchain + Wallet')
            ->assertSee('Ёлки Иголки')
            ->assertSee('Калькулятор рецептов')
            ->assertSee('DES AI Engine')
            ->assertSee('DES Independence');
    }
}
