<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/**
 * PB-44: an authorisation check for every page, by request. Every GET route of the app without
 * a parameter (pages, CSV exports, the data download) is opened as a guest, an Individual with
 * both sides on, an SME and an administrator:
 *
 *  - a guest is sent to sign in from everything but the public pages;
 *  - /admin/... opens only for an administrator; /individual/... and /investor/... only for an
 *    Individual; /borrower/... only for an SME or an Individual who borrows; the account pages
 *    for anyone signed in;
 *  - a page that isn't the user's is never shown (403, or a redirect to their own portal), and
 *    nothing fails with a server error.
 *
 * Routes with a parameter (a campaign, a document, a report) are covered by their ownership
 * tests: KycDocumentAccessTest, CampaignAccessTest, the admin review tests and others.
 */
class RouteAuthorisationSweepTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_URIS = ['/', 'register', 'login', 'forgot-password', 'reset-password', 'terms', 'privacy', 'risk-disclosure'];

    public function test_tc_44_15_every_page_opens_only_for_the_accounts_it_belongs_to(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-dev-server'));
        $users = [
            'individual' => User::factory()->investorAndBorrower()->verified()->create(),
            'sme' => User::factory()->sme()->verified()->create(),
            'admin' => User::factory()->admin()->create(),
        ];
        $checked = 0;

        // Guests first, before anyone has signed in during this test.
        foreach ($this->pages() as $uri) {
            $guest = $this->get('/'.ltrim($uri, '/'));
            if (in_array($uri, self::PUBLIC_URIS, true)) {
                $this->assertLessThan(500, $guest->getStatusCode(), "/{$uri} as a guest");
            } else {
                $guest->assertRedirect('/login');
            }
        }

        foreach ($this->pages() as $uri) {
            $url = '/'.ltrim($uri, '/');
            foreach ($users as $who => $user) {
                $status = $this->actingAs($user)->get($url)->getStatusCode();
                $this->assertLessThan(500, $status, "{$url} as {$who}: server error");
                if (! in_array($uri, self::PUBLIC_URIS, true)) {
                    if (self::allowed($uri, $who)) {
                        $this->assertNotContains($status, [403, 404], "{$url} as {$who} should open");
                    } else {
                        $this->assertContains($status, [302, 403], "{$url} as {$who} must not open (got {$status})");
                    }
                }
                $this->app['auth']->forgetGuards();
                $this->flushSession();
            }
            $checked++;
        }

        // 42 pages when written (PB-44); the exports and the data download are among them.
        $this->assertGreaterThanOrEqual(40, $checked);
        foreach (['admin/overview/export', 'admin/payments/export', 'account/data-export'] as $download) {
            $this->assertContains($download, $this->pages());
        }
    }

    /** Who may open a page, by its portal. */
    private static function allowed(string $uri, string $who): bool
    {
        return match (true) {
            str_starts_with($uri, 'admin') => $who === 'admin',
            str_starts_with($uri, 'individual'), str_starts_with($uri, 'investor') => $who === 'individual',
            str_starts_with($uri, 'borrower') => in_array($who, ['individual', 'sme'], true),
            default => true, // the account pages, notifications, settings: anyone signed in
        };
    }

    /**
     * The app's GET routes without a parameter, not counting redirects and local-only tools.
     *
     * @return list<string>
     */
    private function pages(): array
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => in_array('GET', $route->methods(), true)
                && str_starts_with($route->getActionName(), 'App\\Http\\Controllers\\')
                && ! str_contains($route->uri(), '{'))
            ->map(fn (Route $route) => $route->uri())
            ->unique()->values()->all();
    }
}
