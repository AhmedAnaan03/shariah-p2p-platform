<?php

namespace Tests\Feature\Borrower;

use App\Models\BorrowerProfile;
use App\Models\User;
use App\Support\InvestorDisclosure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-17: before investors see a borrower's credit history answers and repayment history on the
 * campaign page, the borrower is told so, on the onboarding finance step, Update KYC's finances
 * (PB-62) and the financing request form; an individual is also told their name is never shown.
 */
class InvestorDisclosureNoticeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        return [
            // ACCOUNTS-1: {portal} is /individual for an Individual, /borrower for an SME.
            'Update KYC finances' => ['/{portal}/kyc/finances'],
            'financing request form' => ['/borrower/campaigns/create'],
        ];
    }

    private static function borrower(bool $sme): User
    {
        $user = User::factory()->borrower()->verified()->create();
        ($sme ? BorrowerProfile::factory() : BorrowerProfile::factory()->individual())->for($user)->create();

        return $user->fresh();
    }

    private static function url(string $url, User $user): string
    {
        return str_replace('{portal}', $user->portalPrefix(), $url);
    }

    #[DataProvider('pages')]
    public function test_an_individual_borrower_is_told_what_investors_see_and_that_their_name_is_never_shown(string $url): void
    {
        $user = self::borrower(false);
        $this->actingAs($user)->get(self::url($url, $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('investorDisclosure.title', InvestorDisclosure::TITLE)
                ->where('investorDisclosure.body.0', fn (string $text) => str_contains($text, 'credit history answers') && str_contains($text, 'repayment history'))
                ->where('investorDisclosure.body.1', fn (string $text) => str_contains($text, 'never see your name')));
    }

    #[DataProvider('pages')]
    public function test_an_sme_borrower_is_told_their_business_name_is_shown(string $url): void
    {
        $user = self::borrower(true);
        $this->actingAs($user)->get(self::url($url, $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('investorDisclosure.body.0', fn (string $text) => str_contains($text, 'credit history answers') && str_contains($text, 'repayment history'))
                ->where('investorDisclosure.body.1', fn (string $text) => str_contains($text, 'business name')));
    }

    public function test_the_sme_finance_step_and_apply_for_financing_tell_the_borrower_before_they_give_their_finances(): void
    {
        $sme = User::factory()->sme()->create();
        BorrowerProfile::factory()->for($sme)->create();
        $this->actingAs($sme)->get('/borrower/onboarding/finances')
            ->assertInertia(fn (Assert $page) => $page->where('investorDisclosure.title', InvestorDisclosure::TITLE));

        // ACCOUNTS-1: an Individual gives their finances with Apply for financing.
        $individual = User::factory()->individual()->verified()->create();
        BorrowerProfile::factory()->individual()->withoutFinances()->for($individual)->create();
        $this->actingAs($individual)->get('/individual/apply-for-financing')
            ->assertInertia(fn (Assert $page) => $page
                ->where('investorDisclosure.title', InvestorDisclosure::TITLE)
                ->where('investorDisclosure.body.1', fn (string $text) => str_contains($text, 'never see your name')));
    }

    public function test_every_page_renders_the_notice_component(): void
    {
        // The pages put the prop on screen through DisclosureNotice.
        foreach (['Onboarding/Finances.jsx', 'Kyc/Edit.jsx', 'Borrower/Campaigns/Create.jsx', 'Individual/ApplyForFinancing.jsx'] as $page) {
            $source = file_get_contents(resource_path("js/pages/{$page}"));
            $this->assertStringContainsString('<DisclosureNotice notice={investorDisclosure} />', $source, $page);
        }
    }
}
