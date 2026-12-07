<?php

namespace Tests\Feature;

use App\Http\Requests\Campaign\StoreCampaignRequest;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\User;
use App\Services\CreditReportChecker;
use App\Services\KycDocumentStore;
use App\Services\PledgeService;
use App\Services\WalletLedger;
use App\Support\Age;
use App\Support\CreditReportPresenter;
use App\Support\CreditReports;
use App\Support\OutstandingWording;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesWallets;
use Tests\Concerns\ShariahWording;
use Tests\Feature\Borrower\CampaignSubmissionTest;
use Tests\Feature\Risk\AutoScoringTest;
use Tests\TestCase;

/**
 * PB-65, the wording rule now that the mode is the user's own setting (PlatformMode):
 *
 *   - Shariah mode's generic pages (dashboard, wallet, cash flow, KYC, history, marketplace,
 *     investments, requests, the request form, Settings) never say "interest" or "guaranteed",
 *     even for a user who has conventional contracts, and nothing is exempt on them;
 *   - the exemption is only for a page scoped to one contract: a conventional loan's own page
 *     keeps its own terms ("Interest rate") and carries its contract type, in Shariah mode too;
 *   - a figure that adds contracts together and includes a conventional one uses the neutral
 *     sentence (OutstandingWording::NEUTRAL), never "profit" or "markup" for the interest;
 *   - the request form offers only Murabahah and Mudarabah in Shariah mode, and the server refuses
 *     a conventional request there.
 */
class ShariahModeWordingTest extends TestCase
{
    use GivesCreditReports, MakesWallets, RefreshDatabase;

    private const GENERIC_PAGES = ['/individual', '/individual/wallet', '/individual/cash-flow', '/individual/cash-flow?month=2027-01', '/individual/kyc',
        '/individual/history', '/individual/settings', '/investor/campaigns', '/investor/investments', '/borrower/campaigns', '/borrower/campaigns/create',
        // PB-69: the documents page, where the credit report slot is.
        '/individual/kyc/documents'];

    private User $user;

    private Campaign $loan;

    private Campaign $investment;

    /**
     * An Individual who invests and borrows, with Shariah mode turned on after they took a
     * conventional loan (being paid back) and funded a conventional campaign (paid out).
     */
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 10:00:00');
        [$this->loan] = $this->paidOutCampaign('conventional', 10_000, 3, [10_000]);
        $this->user = $this->loan->borrower;
        $this->user->forceFill(['investing_enabled_at' => now(), 'status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        InvestorProfile::factory()->for($this->user)->create(['risk_acknowledged_at' => now()]);
        app(WalletLedger::class)->topUp($this->user, 1_000_000);
        $this->investment = Campaign::factory()->conventional()->live(now()->addDays(10))->create(['amount_requested' => 5_000, 'tenure_months' => 3]);
        app(PledgeService::class)->pledge($this->user, $this->investment, 500_000);

        $this->user->forceFill(['shariah_mode' => true])->save();
        $this->user->refresh();
    }

    public function test_tc_65_w01_shariah_modes_generic_pages_never_say_interest_or_guaranteed_even_with_conventional_contracts(): void
    {
        foreach (self::GENERIC_PAGES as $url) {
            $page = $this->actingAs($this->user)->get($url)->assertOk()->viewData('page');
            $this->assertSame('shariah', $page['props']['mode'], $url);

            $json = json_encode($page['props'], JSON_UNESCAPED_UNICODE);
            $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, $json, "{$url} says interest or guaranteed in Shariah mode.");
        }
    }

    /**
     * PB-69: every sentence the credit report and age checks can show, to borrowers or to
     * administrators, and the new pages and components. The credit report itself has a
     * "Guaranteed Loans" figure: it is kept as "backed_for_others" and never shown.
     */
    public function test_tc_69_w01_the_credit_report_and_age_wording_never_says_interest_or_guaranteed(): void
    {
        $sentences = [
            ...array_values((new \ReflectionClass(CreditReports::class))->getConstants()),
            ...array_values((new \ReflectionClass(Age::class))->getConstants()),
            ...array_values((new \ReflectionClass(CreditReportPresenter::class))->getConstants()),
            ...CreditReportChecker::LABELS, ...CreditReportChecker::UNREADABLE,
            CreditReports::staleMessage(CarbonImmutable::parse('2026-01-01')),
        ];
        foreach ($sentences as $sentence) {
            if (is_string($sentence)) {
                $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, $sentence);
            }
        }
        foreach (['components/CreditReportPanel.jsx', 'components/DaysPastDueStrip.jsx', 'components/CreditReportBadge.jsx', 'components/DocumentSlot.jsx', 'pages/Account/DateOfBirth.jsx', 'pages/Auth/Register.jsx'] as $file) {
            $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, file_get_contents(resource_path("js/{$file}")), $file);
        }
        $this->assertDoesNotMatchRegularExpression('/guarantee/i', json_encode(File::json(base_path('tests/fixtures/credit-reports/clean.json'))));
    }

    public function test_tc_65_w02_the_cash_flow_rows_carry_their_contract_type_for_the_badge(): void
    {
        $items = $this->actingAs($this->user)->get('/individual/cash-flow?month=2027-01')->viewData('page')['props']['calendar']['items'];

        $this->assertNotEmpty($items);
        foreach ($items as $item) {
            $this->assertSame('conventional', $item['contract_type'], $item['title']);
        }
    }

    public function test_tc_65_w03_a_conventional_loans_own_page_keeps_its_terms_in_shariah_mode(): void
    {
        $this->actingAs($this->user)->get("/borrower/campaigns/{$this->loan->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'shariah')
                ->where('campaign.contract_type', 'conventional')
                ->where('campaign.terms.0.label', 'Interest rate')
                ->where('schedule.labels.return', 'Interest'));

        // The investor's side: the conventional campaign they funded, also with its own terms.
        $this->actingAs($this->user)->get("/investor/campaigns/{$this->investment->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'shariah')
                ->where('campaign.contract_type', 'conventional')
                ->where('campaign.terms.0.label', 'Interest rate'));
    }

    public function test_tc_65_w04_the_amount_outstanding_uses_the_neutral_sentence(): void
    {
        $this->actingAs($this->user)->get('/individual')
            ->assertInertia(fn (Assert $page) => $page->where('dashboard.borrowing.outstandingNote', OutstandingWording::NEUTRAL));
        $this->actingAs($this->user)->get('/individual/kyc')
            ->assertInertia(fn (Assert $page) => $page->where('activity.borrowing.outstandingNote', OutstandingWording::NEUTRAL));

        $this->assertSame('Includes the return agreed for investors that is still to pay, so it is higher than the amount financed. Each contract’s page shows its own terms.', OutstandingWording::NEUTRAL);
    }

    public function test_tc_65_w05_turning_shariah_mode_off_brings_back_the_plain_conventional_wording(): void
    {
        $this->actingAs($this->user)->patch('/account/shariah-mode', ['shariah_mode' => false]);

        $this->actingAs($this->user->fresh())->get('/individual')
            ->assertInertia(fn (Assert $page) => $page
                ->where('mode', 'conventional')
                ->where('dashboard.borrowing.outstandingNote', 'Includes the interest still to pay, so it is higher than the amount financed.'));
    }

    /**
     * @return array<string, array{0: bool, 1: ?string}>
     */
    public static function requestForm(): array
    {
        return [
            'TC-65-W06 conventional mode: every contract, no note' => [false, null],
            'TC-65-W07 Shariah mode: Murabahah and Mudarabah only, with the note' => [true, StoreCampaignRequest::CONVENTIONAL_NEEDS_TOGGLE],
        ];
    }

    #[DataProvider('requestForm')]
    public function test_the_request_form_offers_the_contracts_of_the_mode(bool $shariah, ?string $note): void
    {
        $sme = User::factory()->sme()->verified()->shariahMode($shariah)->create();

        $this->actingAs($sme)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page->where('mode', $shariah ? 'shariah' : 'conventional')->where('conventionalNote', $note));
    }

    public function test_tc_65_w08_the_server_refuses_a_conventional_request_in_shariah_mode_and_accepts_it_with_the_toggle_off(): void
    {
        Storage::fake(KycDocumentStore::DISK);
        Http::fake(['risk-service.test/*' => Http::response(AutoScoringTest::flaskScore())]);
        $borrower = BorrowerProfile::factory()->create([
            'monthly_income' => 40_000, 'monthly_debt_repayments' => 6_000, 'employment_years' => 7,
            'housing' => 'own_with_home_loan', 'open_credit_lines' => 3, 'late_payments_2y' => 1, 'public_records' => 0,
        ])->user;
        $borrower->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now(), 'shariah_mode' => true])->save();
        self::giveCreditReport($borrower);

        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput())
            ->assertSessionHasErrors(['contract_type' => StoreCampaignRequest::CONVENTIONAL_NEEDS_TOGGLE]);
        $this->assertSame(0, Campaign::where('borrower_id', $borrower->id)->count());

        $this->actingAs($borrower)->patch('/account/shariah-mode', ['shariah_mode' => false]);
        $this->actingAs($borrower->fresh())->post('/borrower/campaigns', CampaignSubmissionTest::validInput())->assertSessionHasNoErrors();
        $this->assertSame(1, Campaign::where('borrower_id', $borrower->id)->count());
        $this->assertFalse($borrower->fresh()->shariah_mode, 'Submitting never switches the mode.');
    }
}
