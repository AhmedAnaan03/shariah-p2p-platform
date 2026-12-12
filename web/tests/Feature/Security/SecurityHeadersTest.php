<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Inertia\ResponseFactory;
use Tests\TestCase;

/**
 * PB-44: the security headers (App\Http\Middleware\SecurityHeaders) on every response: pages,
 * Inertia's JSON visits, files and the 404 page for an unknown URL.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private const ALWAYS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => SecurityHeaders::PERMISSIONS,
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // The built assets, as in production and CI, even while a developer's Vite dev server runs.
        Vite::useHotFile(storage_path('framework/testing/no-vite-dev-server'));
    }

    public function test_tc_44_01_a_page_has_every_header_and_a_csp_whose_nonce_is_on_its_scripts(): void
    {
        $response = $this->get('/login')->assertOk();

        $this->assertHeaders($response);
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]{40})'/", $csp);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $nonce);

        // The inline theme script and Vite's tags carry this response's nonce; styles need it too.
        $this->assertStringContainsString("<script nonce=\"{$nonce[1]}\">", $response->getContent());
        $this->assertStringContainsString("style-src 'self' 'nonce-{$nonce[1]}'", $csp);
        foreach (["default-src 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'", "connect-src 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertSame('require-corp', $response->headers->get('Cross-Origin-Embedder-Policy'));
    }

    public function test_tc_44_02_each_page_gets_a_new_nonce(): void
    {
        $nonce = fn () => $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertNotSame($nonce(), $nonce());
    }

    public function test_tc_44_03_a_signed_in_page_an_inertia_visit_and_a_file_download_have_the_headers(): void
    {
        $user = User::factory()->investor()->verified()->create();

        $this->assertHeaders($this->actingAs($user)->get('/individual')->assertOk());

        // An Inertia visit is JSON: the always-on headers, no CSP (it only applies to documents).
        $version = $this->actingAs($user)->get('/individual')->viewData('page')['version'];
        $visit = $this->actingAs($user)->get('/individual', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame('true', $visit->headers->get('X-Inertia'));
        $this->assertHeaders($visit);
        $this->assertFalse($visit->headers->has('Content-Security-Policy'));

        $download = $this->actingAs(User::factory()->admin()->create())->get('/admin/payments/export')->assertOk();
        $this->assertStringContainsString('text/csv', $download->headers->get('Content-Type'));
        $this->assertHeaders($download);
    }

    public function test_tc_44_04_an_unknown_url_and_a_redirect_have_the_headers_too(): void
    {
        $this->assertHeaders($this->get('/no-such-page')->assertNotFound());
        $this->assertHeaders($this->get('/admin')->assertRedirect('/login'));
    }

    public function test_tc_44_05_hsts_and_upgrade_insecure_requests_only_over_https(): void
    {
        $http = $this->get('/login');
        $this->assertFalse($http->headers->has('Strict-Transport-Security'));
        $this->assertStringNotContainsString('upgrade-insecure-requests', $http->headers->get('Content-Security-Policy'));

        $https = $this->get('https://amanah.example/login');
        $this->assertSame(SecurityHeaders::HSTS, $https->headers->get('Strict-Transport-Security'));
        $this->assertStringContainsString('upgrade-insecure-requests', $https->headers->get('Content-Security-Policy'));
    }

    public function test_tc_44_20_hsts_is_never_sent_for_localhost_or_an_ip_address(): void
    {
        // A browser keeps HSTS per host on every port: from the HTTPS demo on localhost:8443 it
        // would force http://localhost:8000 onto HTTPS, where nothing answers.
        foreach (['https://localhost:8443/login', 'https://127.0.0.1/login', 'https://demo.localhost/login', 'https://192.168.1.20/login'] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertFalse($response->headers->has('Strict-Transport-Security'), "HSTS sent for {$url}");
            // Still HTTPS-only within the page.
            $this->assertStringContainsString('upgrade-insecure-requests', $response->headers->get('Content-Security-Policy'), $url);
        }

        foreach (['localhost', 'LOCALHOST', 'app.localhost', '127.0.0.1', '::1', '[::1]', '10.0.0.5'] as $host) {
            $this->assertTrue(SecurityHeaders::isLocalHost($host), $host);
        }
        foreach (['amanah.example', 'localhost.example', 'mylocalhost'] as $host) {
            $this->assertFalse(SecurityHeaders::isLocalHost($host), $host);
        }
    }

    public function test_tc_44_21_use_built_assets_serves_the_built_app_with_the_csp_while_the_dev_server_runs(): void
    {
        $hot = storage_path('framework/testing/vite-hot');
        @mkdir(dirname($hot), 0777, true);
        file_put_contents($hot, 'http://[::1]:5173');
        Vite::useHotFile($hot);

        try {
            $this->assertTrue(Vite::isRunningHot());
            $this->assertFalse($this->get('/login')->headers->has('Content-Security-Policy'));

            // USE_BUILT_ASSETS=true: the dev server's hot file is ignored.
            AppServiceProvider::useBuiltAssets();
            $this->assertFalse(Vite::isRunningHot());
            $page = $this->get('/login')->assertOk();
            $this->assertTrue($page->headers->has('Content-Security-Policy'));
            $this->assertStringContainsString('/build/assets/', $page->getContent());
            $this->assertStringNotContainsString('5173', $page->getContent());
        } finally {
            unlink($hot);
        }
    }

    public function test_tc_44_06_no_csp_while_the_vite_dev_server_runs(): void
    {
        $hot = storage_path('framework/testing/vite-hot');
        @mkdir(dirname($hot), 0777, true);
        file_put_contents($hot, 'http://[::1]:5173');
        Vite::useHotFile($hot);

        try {
            $response = $this->get('/login')->assertOk();
            $this->assertFalse($response->headers->has('Content-Security-Policy'));
            $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        } finally {
            unlink($hot);
        }
    }

    public function test_tc_44_16_cross_origin_isolation_only_on_a_trustworthy_origin(): void
    {
        // Plain HTTP by a network address (a tester's laptop on the LAN): no COOP or COEP, which
        // browsers ignore there; everything else stays.
        $lan = $this->get('http://192.168.1.20/login');
        $this->assertFalse($lan->headers->has('Cross-Origin-Opener-Policy'));
        $this->assertFalse($lan->headers->has('Cross-Origin-Embedder-Policy'));
        $this->assertTrue($lan->headers->has('Content-Security-Policy'));
        $this->assertSame('DENY', $lan->headers->get('X-Frame-Options'));

        $https = $this->get('https://amanah.example/login');
        $this->assertSame('same-origin', $https->headers->get('Cross-Origin-Opener-Policy'));
        $this->assertSame('require-corp', $https->headers->get('Cross-Origin-Embedder-Policy'));
    }

    public function test_tc_44_17_an_error_page_keeps_its_styles_under_the_csp(): void
    {
        // Laravel's plain error page, which is still used for a status without a page of its own
        // (403, 404, 419, 500 and 503 have one: ErrorPagesTest) and when that page can't be built.
        Route::middleware('web')->get('/_test/too-many', fn () => abort(429));

        $response = $this->get('/_test/too-many')->assertStatus(429);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $response->headers->get('Content-Security-Policy'), $nonce);

        $this->assertSame(2, substr_count($response->getContent(), "<style nonce=\"{$nonce[1]}\">"));
        $this->assertStringNotContainsString('<style>', $response->getContent());
    }

    public function test_tc_44_18_signed_in_pages_are_never_stored_and_their_history_is_encrypted(): void
    {
        $user = User::factory()->investor()->verified()->create();

        $page = $this->actingAs($user)->get('/individual')->assertOk();
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->assertTrue($page->viewData('page')['encryptHistory']);

        // Signing out clears the history on the next page.
        $this->actingAs($user)->post('/logout')->assertRedirect('/');
        $this->assertTrue($this->get('/')->viewData('page')['clearHistory']);
    }

    public function test_tc_44_19_a_guest_page_may_be_cached_and_a_plain_http_lan_page_has_no_history_encryption(): void
    {
        $this->assertStringNotContainsString('no-store', (string) $this->get('/login')->headers->get('Cache-Control'));

        app(ResponseFactory::class)->encryptHistory(false);
        $this->assertFalse($this->get('http://192.168.1.20/login')->viewData('page')['encryptHistory'] ?? false);
    }

    public function test_tc_44_07_the_php_version_is_not_advertised(): void
    {
        $this->assertFalse($this->get('/login')->headers->has('X-Powered-By'));
    }

    private function assertHeaders(TestResponse $response): void
    {
        foreach (self::ALWAYS as $name => $value) {
            $this->assertSame($value, $response->headers->get($name), "{$name} on {$response->getStatusCode()}");
        }
    }
}
