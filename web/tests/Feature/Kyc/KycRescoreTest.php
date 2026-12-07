<?php

namespace Tests\Feature\Kyc;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\KycUpdateService;
use App\Services\RiskScorer;
use App\Support\BusinessHealthInput;
use App\Support\RiskFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\GivesCreditReports;
use Tests\Feature\Borrower\CampaignSubmissionTest;
use Tests\Feature\Risk\AutoScoringTest;
use Tests\Feature\Risk\SmeScoringTest;
use Tests\TestCase;

/**
 * PB-62: scoring and the business health check only ever use verified details. An approved KYC
 * update refreshes the requests still awaiting review (which rescores them through the PB-25
 * observer); requests already approved, listed, funded or paying keep their score and health
 * check exactly as they were decided on.
 */
class KycRescoreTest extends TestCase
{
    use GivesCreditReports, RefreshDatabase;

    private User $sme;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 05:00:00');
        Notification::fake();
        Http::fake([
            'risk-service.test/score' => Http::response(AutoScoringTest::flaskScore()),
            // PB-67: an SME request is scored by the business-loan model.
            'risk-service.test/score/sme' => Http::response(SmeScoringTest::smeFlaskScore()),
        ]);
        $this->admin = User::factory()->admin()->create();

        $this->sme = BorrowerProfile::factory()->create([
            'monthly_income' => 40_000, 'monthly_debt_repayments' => 6_000, 'employment_years' => 7, 'housing' => 'own_with_home_loan',
            'open_credit_lines' => 3, 'late_payments_2y' => 1, 'public_records' => 0,
            'monthly_profit' => 20_000, 'revenue_latest_year' => 900_000, 'revenue_previous_year' => 800_000, 'monthly_business_commitments' => 2_000,
        ])->user;
        $this->sme->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()->subDays(30)])->save();
        self::giveCreditReport($this->sme);
    }

    private function submit(string $title): Campaign
    {
        $this->actingAs($this->sme)->post('/borrower/campaigns', CampaignSubmissionTest::validInput(['title' => $title]))->assertSessionHasNoErrors();

        return Campaign::where('title', $title)->sole();
    }

    private function approveUpdate(array $finances = [], array $business = []): void
    {
        $kyc = app(KycUpdateService::class);
        if ($finances !== []) {
            $kyc->propose($this->sme, 'finances', $finances);
        }
        if ($business !== []) {
            $kyc->propose($this->sme, 'business', $business);
        }
        $kyc->approve($this->sme->fresh()->pendingKycUpdate, $this->admin);
    }

    public function test_a_pending_change_is_never_used_for_a_new_request(): void
    {
        // TC-62-P01
        app(KycUpdateService::class)->propose($this->sme, 'finances', ['monthly_income' => '90000']);
        app(KycUpdateService::class)->propose($this->sme, 'business', ['monthly_profit' => '99000']);

        $campaign = $this->submit('Second cold room for the jetty');

        $this->assertSame('40000.00', $campaign->financials->monthly_income);
        $this->assertSame('20000.00', $campaign->businessDetails->monthly_profit);
        $this->assertTrue(RiskScorer::sameFeatures(RiskFeatures::for($campaign), $campaign->latestRiskScore->input_features));
    }

    public function test_an_approved_update_rescores_a_request_still_awaiting_review(): void
    {
        // TC-62-P02
        $campaign = $this->submit('Second cold room for the jetty');
        $before = $campaign->latestRiskScore;
        $this->assertSame(RiskScore::STATUS_SCORED, $before->status);

        // PB-67: an SME request is scored on its business, so the change that rescores it is
        // one the business-loan model reads (here the number of employees).
        $this->approveUpdate(finances: ['monthly_income' => '80000'], business: [...$this->sme->borrowerProfile->businessFigures(), 'monthly_profit' => '45000', 'employees' => 40]);

        $campaign->refresh();
        $this->assertSame('80000.00', $campaign->financials->monthly_income);
        $this->assertSame('45000.00', $campaign->businessDetails->monthly_profit);
        $this->assertSame(40, $campaign->businessDetails->employees);
        $this->assertNotSame($before->id, $campaign->latestRiskScore->id, 'A new score for the new figures.');
        $this->assertSame(RiskScore::FAMILY_SME, $campaign->latestRiskScore->model_family);
        $this->assertTrue(RiskScorer::sameFeatures(RiskFeatures::for($campaign), $campaign->latestRiskScore->input_features));
        // MySQL's JSON column returns keys in its own order, so compare keys and values.
        $this->assertEquals(BusinessHealthInput::snapshot($campaign, $this->sme->fresh()->borrowerProfile)['result'], $campaign->businessDetails->result);
    }

    public function test_tc_67_r05_the_owners_finances_alone_do_not_rescore_an_sme_request(): void
    {
        // PB-67: the business-loan model doesn't read the owner's income; the snapshot still
        // updates (the health check and the admin's view use it).
        $campaign = $this->submit('Second cold room for the jetty');
        $scores = RiskScore::count();

        $this->approveUpdate(finances: ['monthly_income' => '80000']);

        $this->assertSame('80000.00', $campaign->fresh()->financials->monthly_income);
        $this->assertSame($scores, RiskScore::count());
    }

    public function test_an_update_that_changes_nothing_the_model_uses_does_not_rescore(): void
    {
        // TC-62-P03: the observer compares features, so an address change leaves the score.
        $campaign = $this->submit('Second cold room for the jetty');
        $scores = RiskScore::count();

        app(KycUpdateService::class)->propose($this->sme, 'address', ['address_house' => 'H. New Moon']);
        app(KycUpdateService::class)->approve($this->sme->fresh()->pendingKycUpdate, $this->admin);

        $this->assertSame($scores, RiskScore::count());
        $this->assertSame(RiskScore::STATUS_SCORED, $campaign->fresh()->latestRiskScore->status);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function decidedStatuses(): array
    {
        return [
            'TC-62-P04 approved and listed' => [Campaign::STATUS_LIVE],
            'TC-62-P05 funded' => [Campaign::STATUS_FUNDED],
            'TC-62-P06 paying' => [Campaign::STATUS_REPAYING],
            'TC-62-P07 rejected' => [Campaign::STATUS_REJECTED],
        ];
    }

    #[DataProvider('decidedStatuses')]
    public function test_a_request_already_decided_keeps_its_score_and_health_check(string $status): void
    {
        $campaign = $this->submit('Second cold room for the jetty');
        $campaign->forceFill(['status' => $status])->save();
        $financials = $campaign->financials->only(['monthly_income', 'monthly_debt_repayments', 'platform_monthly_commitments']);
        $details = CampaignBusinessDetails::where('campaign_id', $campaign->id)->sole()->only(['monthly_profit', 'result', 'assessed_at']);
        $scores = RiskScore::where('campaign_id', $campaign->id)->pluck('id')->all();

        $this->approveUpdate(finances: ['monthly_income' => '80000'], business: ['monthly_profit' => '45000']);

        $campaign->refresh();
        $this->assertSame($financials, $campaign->financials->only(['monthly_income', 'monthly_debt_repayments', 'platform_monthly_commitments']));
        $this->assertEquals($details, $campaign->businessDetails->only(['monthly_profit', 'result', 'assessed_at']));
        $this->assertSame($scores, RiskScore::where('campaign_id', $campaign->id)->pluck('id')->all());
    }
}
