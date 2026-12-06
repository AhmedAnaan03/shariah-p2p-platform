<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PB-44: the session cookie can't be read by scripts, isn't sent with other sites' requests, is
 * HTTPS-only once SESSION_SECURE_COOKIE is on, and .env.example documents all of it.
 */
class SessionCookieTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc_44_08_the_session_cookie_is_http_only_and_same_site_lax(): void
    {
        $cookie = $this->get('/login')->getCookie(config('session.cookie'), decrypt: false);

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertFalse($cookie->isSecure(), 'Plain HTTP on a developer machine.');

        // The XSRF-TOKEN cookie is readable by design: Inertia sends it back as X-XSRF-TOKEN.
        $this->assertFalse($this->get('/login')->getCookie('XSRF-TOKEN', decrypt: false)->isHttpOnly());
    }

    public function test_tc_44_09_with_secure_cookies_on_both_cookies_are_https_only(): void
    {
        config(['session.secure' => true]);
        $response = $this->get('https://localhost/login');

        $this->assertTrue($response->getCookie(config('session.cookie'), decrypt: false)->isSecure());
        $this->assertTrue($response->getCookie('XSRF-TOKEN', decrypt: false)->isSecure());
    }

    public function test_tc_44_10_env_example_documents_the_secure_cookie_settings(): void
    {
        $example = file_get_contents(base_path('.env.example'));

        foreach (['SESSION_SECURE_COOKIE=', 'SESSION_HTTP_ONLY=true', 'SESSION_SAME_SITE=lax', 'SESSION_ENCRYPT=true'] as $line) {
            $this->assertStringContainsString($line, $example);
        }
    }
}
