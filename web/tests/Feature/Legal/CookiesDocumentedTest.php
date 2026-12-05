<?php

namespace Tests\Feature\Legal;

use App\Models\User;
use App\Support\GuestTheme;
use App\Support\LandingMode;
use App\Support\Legal\LegalDocuments;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\TestCase;

/**
 * PB-65 review, item 3: every cookie the platform sets is listed in the Privacy Policy's Cookies
 * table, and every listed cookie is real. The server's cookies are collected from real responses
 * (a guest's pages, signing in with Remember me, the portal, signing out); the ones the browser
 * writes are checked by resources/js/lib/cookies-documented.test.js against the same table.
 */
class CookiesDocumentedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The cookie names in the Privacy Policy's table ("remember_web_…" is a prefix).
     *
     * @return list<string>
     */
    public static function documented(): array
    {
        $markdown = file_get_contents(resource_path('legal/privacy-'.LegalDocuments::version(LegalDocuments::PRIVACY).'.md'));
        $section = explode('## Cookies', $markdown)[1];
        $section = explode("\n## ", $section)[0];
        preg_match_all('/^\| `([^`]+)`/m', $section, $names);

        return $names[1];
    }

    private static function isDocumented(string $cookie): bool
    {
        foreach (self::documented() as $name) {
            if ($name === $cookie || (str_ends_with($name, '…') && str_starts_with($cookie, rtrim($name, '…')))) {
                return true;
            }
        }

        return false;
    }

    public function test_tc_65_c01_the_table_lists_the_six_cookies(): void
    {
        $this->assertSame(['amanah-p2p-session', 'XSRF-TOKEN', 'remember_web_…', 'landing_mode', 'theme_choice', 'theme_system_at_choice'], self::documented());
    }

    public function test_tc_65_c02_every_cookie_the_server_sets_is_documented(): void
    {
        $user = User::factory()->investor()->verified()->create(['password' => 'Secure#2026']);
        $responses = [
            $this->get('/'),
            $this->get('/login'),
            $this->get('/register'),
            $this->get('/terms'),
            $this->post('/login', ['email' => $user->email, 'password' => 'Secure#2026', 'remember' => true]),
            $this->get('/individual'),
            $this->get('/individual/settings'),
            $this->post('/logout'),
        ];

        $set = [];
        foreach ($responses as $response) {
            foreach ($response->headers->getCookies() as $cookie) {
                $set[$cookie->getName()] = true;
            }
        }

        $this->assertArrayHasKey(config('session.cookie'), $set);
        $this->assertArrayHasKey('XSRF-TOKEN', $set);
        $this->assertNotEmpty(array_filter(array_keys($set), fn (string $name) => str_starts_with($name, 'remember_web_')), 'Remember me sets its cookie.');
        foreach (array_keys($set) as $name) {
            $this->assertTrue(self::isDocumented($name), "The cookie \"{$name}\" is set but not in the Privacy Policy.");
        }
    }

    public function test_tc_65_c03_the_names_in_the_table_are_the_ones_the_code_uses(): void
    {
        $this->assertSame('amanah-p2p-session', config('session.cookie'));
        $this->assertSame('remember_web_', substr(auth()->guard('web')->getRecallerName(), 0, 13));
        foreach ([LandingMode::COOKIE, GuestTheme::CHOICE_COOKIE, GuestTheme::SYSTEM_COOKIE] as $name) {
            $this->assertContains($name, self::documented());
        }
    }

    public function test_tc_65_c04_the_lifetimes_in_the_table_match_the_configuration(): void
    {
        $markdown = file_get_contents(resource_path('legal/privacy-1.0.md'));

        $this->assertSame(120, config('session.lifetime'));
        $this->assertStringContainsString('| `amanah-p2p-session` | Keeps you signed in and remembers your session | 120 minutes', $markdown);
        $this->assertStringContainsString('| `XSRF-TOKEN` | Security: protects your forms from being sent by another website | 120 minutes', $markdown);
        // Laravel's default Remember me lifetime, in minutes: 400 days (nothing here changes it).
        $this->assertSame(576000, (new ReflectionProperty(SessionGuard::class, 'rememberDuration'))->getValue(auth()->guard('web')));
        $this->assertSame(400, 576000 / 60 / 24);
        $this->assertStringContainsString('400 days', $markdown);
    }
}
