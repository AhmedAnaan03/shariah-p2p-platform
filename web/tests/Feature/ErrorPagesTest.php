<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\ErrorPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The error pages in the design system (App\Support\ErrorPages, pages/ErrorPage.jsx): found
 * while capturing the report screenshots, the 403 and 404 pages were Laravel's bare ones.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Routes that fail on purpose, inside the web middleware as every page is. (The
        // /dev/errors routes exist only on a developer's machine.)
        Route::middleware('web')->group(function () {
            Route::get('/_test/fails/{status}', fn (int $status) => abort($status));
            Route::get('/_test/crashes', fn () => throw new RuntimeException('Something broke.'));
        });
        config(['app.debug' => false]);
    }

    public function test_tc_err_01_an_unknown_address_shows_the_404_page_in_the_public_layout_to_a_guest(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ErrorPage', false)
                ->where('status', 404)
                ->where('title', 'Page not found')
                ->where('auth.user', null)
                ->where('link', ['href' => route('home'), 'label' => 'Go to the home page']));
    }

    public function test_tc_err_02_a_signed_in_user_sees_the_404_page_in_their_portal_with_a_link_to_its_overview(): void
    {
        $user = User::factory()->individual()->create();

        $this->actingAs($user)->get('/individual/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ErrorPage', false)
                ->where('auth.user.id', $user->id)
                ->where('link', ['href' => route('individual.portal'), 'label' => 'Go to your overview']));
    }

    public function test_tc_err_03_another_portals_page_shows_the_403_page(): void
    {
        $user = User::factory()->individual()->create();

        $this->actingAs($user)->get('/admin')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ErrorPage', false)
                ->where('status', 403)
                ->where('title', 'You can’t open this page')
                ->where('auth.user.id', $user->id));
    }

    /** @return array<string, array{int, string}> */
    public static function statuses(): array
    {
        return [
            '403' => [403, 'You can’t open this page'],
            '404' => [404, 'Page not found'],
            '419' => [419, 'This page has expired'],
            '500' => [500, 'Something went wrong'],
            '503' => [503, 'Back soon'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_tc_err_04_each_error_keeps_its_status_and_has_a_title_a_message_and_a_link(int $status, string $title): void
    {
        $this->get("/_test/fails/{$status}")
            ->assertStatus($status)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ErrorPage', false)
                ->where('status', $status)
                ->where('title', $title)
                ->where('message', ErrorPages::PAGES[$status][1])
                ->has('link.href')
                ->has('link.label'));
    }

    public function test_tc_err_05_an_inertia_visit_gets_the_error_page_as_a_page_with_its_status(): void
    {
        $version = app(HandleInertiaRequests::class)->version(request());

        $this->get('/no-such-page', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version, 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertNotFound()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'ErrorPage');
    }

    public function test_tc_err_06_an_expired_form_links_back_to_the_page_it_was_sent_from_on_this_site_only(): void
    {
        $this->get('/_test/fails/419', ['Referer' => url('/individual/wallet')])
            ->assertStatus(419)
            ->assertInertia(fn (Assert $page) => $page->where('link', ['href' => url('/individual/wallet'), 'label' => 'Go back to the page']));

        $this->get('/_test/fails/419', ['Referer' => 'https://elsewhere.example/form'])
            ->assertInertia(fn (Assert $page) => $page->where('link.href', route('home')));
    }

    public function test_tc_err_07_an_unexpected_exception_shows_the_500_page_without_its_details(): void
    {
        $this->get('/_test/crashes')
            ->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page->component('ErrorPage', false)->where('status', 500))
            ->assertDontSee('Something broke.');
    }

    public function test_tc_err_08_on_a_developers_machine_an_unexpected_exception_keeps_its_stack_trace(): void
    {
        config(['app.debug' => true]);

        $response = $this->get('/_test/crashes')->assertStatus(500)->assertSee('Something broke.');

        // Not an Inertia page: Laravel's debug page, with the exception's details.
        $this->assertNull($response->original instanceof View ? $response->original->getData()['page'] ?? null : null);
    }

    public function test_tc_err_09_a_json_request_keeps_its_json_error(): void
    {
        $this->getJson('/no-such-page')
            ->assertNotFound()
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPath('component');
    }

    public function test_tc_err_10_a_status_without_a_page_is_left_to_laravel(): void
    {
        $this->get('/_test/fails/429')
            ->assertStatus(429)
            ->assertDontSee('Go to the home page');
    }

    public function test_tc_err_11_no_error_wording_says_interest_or_guaranteed(): void
    {
        foreach (ErrorPages::PAGES as [$title, $message]) {
            $this->assertDoesNotMatchRegularExpression('/interest|guarantee/i', $title.' '.$message);
        }
    }
}
