<?php

namespace Tests\Feature\Kyc;

use App\Models\BorrowerProfile;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\InvestorPayout;
use App\Models\KycUpdate;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Policies\CampaignPolicy;
use App\Services\BusinessReportService;
use App\Services\KycDocumentStore;
use App\Services\RepaymentService;
use App\Services\SettlementService;
use App\Services\WalletLedger;
use App\Support\KycReview;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesKycFiles;
use Tests\Concerns\MakesWallets;
use Tests\Feature\Borrower\CampaignSubmissionTest;
use Tests\TestCase;

/**
 * PB-62: an overdue KYC review blocks new exposure only: a new financing request or a new
 * investment. Nothing the account already has is ever blocked, and each of those is proven
 * here with the review overdue: repayments, paying off early, wallet top-ups and withdrawals,
 * profit and capital distributions, funding settlement, Mudarabah business reports, and the
 * pages about existing financing.
 *
 * Also the PB-58 regression: a verified user who sends a KYC update stays verified, and so can
 * still repay, top up, withdraw and receive distributions (PB-58 sent the account back to
 * pending, which the move-money gate then refused).
 */
class OverdueReviewTest extends TestCase
{
    use GivesCreditReports, MakesKycFiles, MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00');
        Notification::fake();
        Storage::fake(KycDocumentStore::DISK);
    }

    private static function makeOverdue(User $user): User
    {
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()->subDays($user->canBorrow() ? 100 : 400)])->save();
        $user = $user->fresh();
        self::assertSame(KycReview::OVERDUE, KycReview::state($user));

        return $user;
    }

    private static function withPendingUpdate(User $user): User
    {
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()->subDays(30)])->save();
        KycUpdate::factory()->for($user)->changing(['monthly_income' => ['old' => '40000.00', 'new' => '45000.00']])->create();

        return $user->fresh();
    }

    /**
     * A paid-out MVR 10,000 Murabahah (MVR 1,000 markup, 3 months) whose borrower has money for
     * the instalments.
     *
     * @return array{0: Campaign, 1: list<User>}
     */
    private function repayingMurabahah(): array
    {
        [$campaign, $investors] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        BorrowerProfile::factory()->individual()->for($campaign->borrower)->create();
        app(WalletLedger::class)->topUp($campaign->borrower, 1_000_00);

        return [$campaign, $investors];
    }

    private function firstRow(Campaign $campaign): RepaymentSchedule
    {
        return RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->firstOrFail();
    }

    // ---- What an overdue review blocks --------------------------------------------------------------

    public function test_an_overdue_borrower_cannot_submit_a_new_request_and_is_sent_to_update_kyc(): void
    {
        // TC-62-O01
        $borrower = BorrowerProfile::factory()->individual()->create()->user;
        $borrower = self::makeOverdue($borrower);

        $this->actingAs($borrower)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSubmit', false)
                ->where('blocked.message', KycReview::OVERDUE_MESSAGE_REQUEST)
                ->where('blocked.action', ['label' => 'Go to Update KYC', 'href' => route('individual.kyc.show')]));

        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput(['purpose' => 'personal']))->assertForbidden();
        $this->assertSame(0, Campaign::count());
    }

    public function test_an_overdue_investor_cannot_make_a_new_investment_and_is_sent_to_update_kyc(): void
    {
        // TC-62-O02
        $investor = self::makeOverdue($this->investor(topUpCents: 5_000_00));
        $campaign = $this->liveCampaign();

        $this->actingAs($investor)->get("/investor/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('pledge.allowed', false)
                ->where('pledge.reason', KycReview::OVERDUE_MESSAGE_PLEDGE)
                ->where('pledge.actionUrl', route('individual.kyc.show')));

        $this->actingAs($investor)->post("/investor/campaigns/{$campaign->id}/pledges", ['amount' => '1000'])->assertForbidden();
        $this->assertSame(0, $campaign->pledges()->count());
        $this->assertSame(5_000_00, $this->balance($investor), 'Nothing left the wallet.');
    }

    public function test_an_sme_without_business_figures_is_sent_to_update_kyc(): void
    {
        // TC-62-O03: a business can't submit without verified business figures.
        $sme = BorrowerProfile::factory()->withoutBusinessFigures()->create()->user;
        $sme->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();

        $this->actingAs($sme)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSubmit', false)
                ->where('blocked.message', CampaignPolicy::NO_BUSINESS_FIGURES)
                ->where('blocked.action.href', route('borrower.kyc.edit', 'business')));
        $this->actingAs($sme)->post('/borrower/campaigns', CampaignSubmissionTest::validInput())->assertForbidden();
    }

    public function test_due_soon_and_under_review_block_nothing(): void
    {
        // TC-62-O04
        $dueSoon = BorrowerProfile::factory()->individual()->create()->user;
        $dueSoon->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()->subDays(85)])->save();
        $underReview = self::withPendingUpdate(BorrowerProfile::factory()->individual()->create(['monthly_income' => 40_000])->user);
        $underReview->forceFill(['kyc_reviewed_at' => now()->subDays(120)])->save();

        foreach ([$dueSoon, $underReview->fresh()] as $borrower) {
            self::giveCreditReport($borrower);
            $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput(['purpose' => 'personal']))->assertSessionHasNoErrors();
        }
        $this->assertSame(2, Campaign::count());
    }

    // ---- What an overdue review never blocks --------------------------------------------------------

    public function test_an_overdue_borrower_can_still_pay_the_next_instalment(): void
    {
        // TC-62-O05
        [$campaign, [$alice]] = $this->repayingMurabahah();
        $borrower = self::makeOverdue($campaign->borrower);

        $this->actingAs($borrower)->post("/borrower/campaigns/{$campaign->id}/repayments", ['schedule_id' => $this->firstRow($campaign)->id])
            ->assertSessionHasNoErrors();

        $this->assertSame('paid', $this->firstRow($campaign)->status);
        $this->assertSame(2_200_00, $this->balance($alice), 'The investor got their share.');
        $this->assertLedgerReconciles();
    }

    public function test_an_overdue_borrower_can_still_pay_off_early(): void
    {
        // TC-62-O06
        [$campaign] = $this->repayingMurabahah();
        $borrower = self::makeOverdue($campaign->borrower);
        $total = RepaymentService::quote($campaign)['total'];

        $this->actingAs($borrower)->post("/borrower/campaigns/{$campaign->id}/payoff", ['amount' => Money::fromCents($total)])
            ->assertSessionHasNoErrors();

        $this->assertSame(Campaign::STATUS_COMPLETED, $campaign->fresh()->status);
        $this->assertLedgerReconciles();
    }

    public function test_overdue_users_can_still_top_up_and_withdraw(): void
    {
        // TC-62-O07: borrowers and investors.
        $borrower = self::makeOverdue(BorrowerProfile::factory()->individual()->create()->user);
        $investor = self::makeOverdue($this->investor());

        foreach (['borrower' => $borrower, 'investor' => $investor] as $role => $user) {
            $this->actingAs($user)->post('/individual/wallet/top-up', ['amount' => '500'])->assertSessionHasNoErrors();
            $this->actingAs($user)->post('/individual/wallet/withdraw', ['amount' => '200'])->assertSessionHasNoErrors();
            $this->assertSame(300_00, $this->balance($user), $role);
        }
        $this->assertLedgerReconciles();
    }

    public function test_an_overdue_investor_still_receives_repayment_distributions(): void
    {
        // TC-62-O08: profit (markup) and capital shares of a repayment.
        [$campaign, [$alice, $bob]] = $this->repayingMurabahah();
        self::makeOverdue($alice);
        self::makeOverdue($bob);

        app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $this->firstRow($campaign)->id);

        $this->assertSame([2_200_00, 1_466_66], [$this->balance($alice), $this->balance($bob)]);
        $this->assertSame(2, InvestorPayout::count());
    }

    public function test_an_overdue_mudarabah_owner_can_still_report_and_overdue_investors_get_their_share(): void
    {
        // TC-62-O09: a Mudarabah business report is about existing financing; its approval pays
        // investors their profit share and capital.
        [$campaign, [$investor]] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        BorrowerProfile::factory()->individual()->for($campaign->borrower)->create();
        $owner = self::makeOverdue($campaign->borrower);
        self::makeOverdue($investor);
        app(WalletLedger::class)->topUp($owner, 5_000_00);
        $this->firstRow($campaign)->forceFill(['due_date' => now()->toDateString()])->save();

        $this->actingAs($owner)->post("/borrower/campaigns/{$campaign->id}/reports", ['revenue' => '1200', 'costs' => '800', 'capital_returned' => '3333.33', 'document' => $this->staged($this->pdfFile('SAMPLE-accounts.pdf'), 'business_report')])
            ->assertSessionHasNoErrors();
        $report = BusinessReport::sole();
        app(BusinessReportService::class)->approve(User::factory()->admin()->create(), $report);

        $this->assertGreaterThan(0, $this->balance($investor), 'The overdue investor was paid.');
        $this->assertLedgerReconciles();
    }

    public function test_funding_settles_at_the_deadline_whatever_the_investors_review(): void
    {
        // TC-62-O10: pledges made before the review fell overdue are settled (or refunded) as usual.
        $campaign = $this->liveCampaign(10_000, now()->addDay());
        $investor = $this->investor(topUpCents: 4_000_00);
        $this->heldPledge($investor, $campaign, 4_000_00);
        self::makeOverdue($investor);

        Carbon::setTestNow(now()->addDays(2));
        app(SettlementService::class)->settle($campaign->id);

        $this->assertSame(Campaign::STATUS_FAILED, $campaign->fresh()->status);
        $this->assertSame(4_000_00, $this->balance($investor), 'Refunded in full.');
    }

    public function test_overdue_users_can_still_open_their_existing_financing(): void
    {
        // TC-62-O11: the request page, the wallet, a pledged campaign.
        [$campaign, [$alice]] = $this->repayingMurabahah();
        $borrower = self::makeOverdue($campaign->borrower);
        $investor = self::makeOverdue($alice);

        $this->actingAs($borrower)->get("/borrower/campaigns/{$campaign->id}")->assertOk();
        $this->actingAs($borrower)->get('/individual/wallet')->assertOk();
        $this->actingAs($investor)->get("/investor/campaigns/{$campaign->id}")->assertOk();
        $this->actingAs($investor)->get('/individual/wallet')->assertOk();
    }

    public function test_the_banner_shows_on_portal_pages_while_overdue(): void
    {
        // TC-62-O12: the shared prop the banner reads.
        $borrower = self::makeOverdue(BorrowerProfile::factory()->individual()->create()->user);

        $this->actingAs($borrower)->get('/individual')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.kyc.state', KycReview::OVERDUE)
                ->where('auth.user.kyc.url', route('individual.kyc.show')));
    }

    // ---- PB-58 regression ---------------------------------------------------------------------------

    public function test_pb58_regression_a_borrower_who_sends_a_kyc_update_stays_verified_and_can_still_pay(): void
    {
        // TC-62-G01: defect found in PB-58 and fixed here.
        [$campaign] = $this->repayingMurabahah();
        $campaign->borrower->borrowerProfile->update(['monthly_income' => 40_000]);
        $borrower = self::withPendingUpdate($campaign->borrower);
        $this->actingAs($borrower)->put('/borrower/kyc/finances', [
            'monthly_income' => '52000', 'monthly_debt_repayments' => (string) $borrower->borrowerProfile->monthly_debt_repayments,
            'employment_years' => (string) $borrower->borrowerProfile->employment_years, 'housing' => $borrower->borrowerProfile->housing,
            'open_credit_lines' => '0', 'late_payments_2y' => '0', 'public_records' => '0',
        ])->assertSessionHasNoErrors();

        $borrower->refresh();
        $this->assertSame('verified', $borrower->status, 'PB-58 set this to pending_verification.');
        $this->assertNotNull($borrower->pendingKycUpdate);

        $this->actingAs($borrower)->post("/borrower/campaigns/{$campaign->id}/repayments", ['schedule_id' => $this->firstRow($campaign)->id])
            ->assertSessionHasNoErrors();
        $this->actingAs($borrower)->post('/borrower/wallet/top-up', ['amount' => '500'])->assertSessionHasNoErrors();
        $this->actingAs($borrower)->post('/borrower/wallet/withdraw', ['amount' => '100'])->assertSessionHasNoErrors();

        $this->assertSame('paid', $this->firstRow($campaign)->status);
        $this->assertLedgerReconciles();
    }

    public function test_pb58_regression_an_investor_with_a_pending_update_still_receives_distributions(): void
    {
        // TC-62-G02
        [$campaign, [$alice]] = $this->repayingMurabahah();
        $alice = self::withPendingUpdate($alice);

        app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $this->firstRow($campaign)->id);

        $this->assertSame('verified', $alice->fresh()->status);
        $this->assertSame(2_200_00, $this->balance($alice));
    }
}
