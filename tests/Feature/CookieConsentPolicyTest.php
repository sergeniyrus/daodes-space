<?php

namespace Tests\Feature;

use Tests\TestCase;

class CookieConsentPolicyTest extends TestCase
{
    public function test_cookie_policy_page_is_available_and_discloses_analytics_consent(): void
    {
        $this->get(route('cookies.policy'))
            ->assertOk()
            ->assertSee('PostHog')
            ->assertSee('cookie_consent')
            ->assertSee('Анонимная аналитика');
    }
}
