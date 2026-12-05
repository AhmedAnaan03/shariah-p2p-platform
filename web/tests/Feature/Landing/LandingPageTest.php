<?php

namespace Tests\Feature\Landing;

use App\Models\InvestorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-64: the public landing page at `/`, for guests and signed-in users, the mode it paints first,
 * a guest's theme cookies and the SEO meta in the server's HTML.
 */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc_64_f01_a_guest_sees_the_landing_page_in_conventional_mode(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing')
                ->where('mode', 'conventional')
                ->where('dashboardUrl', null)
            );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function roles(): array
    {
        return [
            'SME' => ['sme', '/borrower'],
            'Individual' => ['investor', '/individual'],
            'admin' => ['admin', '/admin'],
        ];
    }

    #[DataProvider('roles')]
    public function test_tc_64_f02_a_signed_in_user_also_sees_it_with_go_to_dashboard_for_their_own_portal(string $role, string $portal): void
    {
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing')
                ->where('dashboardUrl', url($portal))
            );
    }

    public function test_tc_64_f03_the_mode_chosen_this_visit_is_painted_on_first_load(): void
    {
        $response = $this->withUnencryptedCookie('landing_mode', 'shariah')->get('/');

        $response->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));
        // On <html> in the server's HTML, so there is no flash of the other palette.
        $this->assertMatchesRegularExpression('/<html[^>]*data-mode="shariah"/', $response->getContent());
    }

    public function test_tc_64_f04_an_unknown_mode_in_the_cookie_is_ignored(): void
    {
        foreach (['', 'islamic', '<script>'] as $value) {
            $this->withUnencryptedCookie('landing_mode', $value)->get('/')
                ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
        }
    }

    public function test_tc_64_f05_with_no_choice_a_signed_in_user_starts_in_their_own_mode(): void
    {
        $profile = InvestorProfile::factory()->for(User::factory()->investor()->shariahMode())->create();

        $this->actingAs($profile->user)->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'shariah'));

        // Their choice on the landing page wins for the visit.
        $this->actingAs($profile->user)->withUnencryptedCookie('landing_mode', 'conventional')->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'conventional'));
    }

    public function test_tc_64_f06_the_seo_meta_is_in_the_servers_html(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('<title inertia>Financing that grows Maldivian business - Amanah P2P</title>', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="P2P financing and SME crowdinvesting for the Maldives[^"]*">/', $html);
        $this->assertStringContainsString('<meta property="og:type" content="website">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="Financing that grows Maldivian business - Amanah P2P">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="'.url('/').'">', $html);
        $this->assertStringContainsString('<meta property="og:description"', $html);
    }

    public function test_tc_64_f07_other_pages_keep_their_plain_title_and_no_landing_meta(): void
    {
        $html = $this->get('/login')->getContent();

        $this->assertStringContainsString('<title inertia>Amanah P2P</title>', $html);
        $this->assertStringNotContainsString('og:title', $html);
    }

    public function test_tc_64_f08_a_guests_theme_choice_comes_back_from_its_cookies(): void
    {
        $response = $this->withUnencryptedCookie('theme_choice', 'dark')
            ->withUnencryptedCookie('theme_system_at_choice', 'light')
            ->get('/');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('theme.choice', 'dark')
            ->where('theme.systemAtChoice', 'light')
        );
        $this->assertMatchesRegularExpression('/<html[^>]*data-theme="dark"[^>]*data-theme-choice="dark"/', $response->getContent());
    }

    public function test_tc_64_f09_invalid_or_missing_theme_cookies_follow_the_device(): void
    {
        $this->withUnencryptedCookie('theme_choice', 'purple')->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('theme.choice', null)->where('theme.systemAtChoice', null));

        $this->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('theme.choice', null));
    }

    public function test_tc_64_f10_a_signed_in_users_theme_comes_from_their_account_not_the_cookies(): void
    {
        $user = User::factory()->borrower()->create(['theme' => 'light', 'theme_system_at_choice' => 'dark']);

        $this->actingAs($user)->withUnencryptedCookie('theme_choice', 'dark')->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('theme.choice', 'light'));
    }

    public function test_tc_64_f12_the_grade_bars_come_from_the_committed_holdout_report(): void
    {
        $csv = array_map('str_getcsv', file(base_path('../risk-service/reports/grade-bands-holdout.csv'), FILE_IGNORE_NEW_LINES));
        $rows = array_slice($csv, 1);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('gradeBands.loans', 155480)
            ->where('gradeBands.loans', array_sum(array_map(fn ($row) => (int) $row[2], $rows)))
            ->where('gradeBands.grades.0', ['grade' => 'A', 'rate' => 8.7, 'loans' => 33376])
            ->where('gradeBands.grades.1.rate', 11.9)
            ->where('gradeBands.grades.2.rate', fn ($rate) => (float) $rate === 15.0)
            ->where('gradeBands.grades.3.rate', 19.4)
            ->where('gradeBands.grades.4', ['grade' => 'E', 'rate' => 28.6, 'loans' => 14942])
            ->where('gradeBands.grades.2.rate', fn ($rate) => (float) $rate === round((float) $rows[2][5] * 100, 1))
        );
    }

    public function test_tc_64_f13_the_sample_factor_bars_use_the_models_measured_importance(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('factorWeights', 4)
            ->where('factorWeights', fn ($weights) => collect($weights)->keys()->sort()->values()->all() === ['delinq_2yrs', 'dti', 'loan_to_income', 'term_months']
                && collect($weights)->every(fn ($share) => $share > 0 && $share < 1))
        );
    }

    public function test_tc_64_f11_an_unknown_url_is_still_not_found(): void
    {
        $this->get('/does-not-exist')->assertNotFound();
    }
}
