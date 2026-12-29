<?php

namespace Tests\Feature;

use Tests\TestCase;

class CookieConsentPolicyTest extends TestCase
{
    public function test_cookie_policy_page_is_available_and_discloses_analytics_consent(): void
    {
        $this->get(route('cookie.policy'))
            ->assertOk()
            ->assertSee('PostHog')
            ->assertSee('cookie_consent')
            ->assertSee('Аналитика использования');
    }

    public function test_accepted_consent_cookie_is_readable_by_the_browser_gate(): void
    {
        $response = $this->post(route('cookies.accept'));

        $cookie = collect($response->headers->getCookies())
            ->first(fn ($item) => $item->getName() === 'cookie_consent');

        $this->assertNotNull($cookie);
        $this->assertSame('accepted', $cookie->getValue());
        $this->assertFalse($cookie->isHttpOnly());
    }
}
