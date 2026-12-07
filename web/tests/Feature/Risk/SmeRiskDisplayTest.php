<?php

namespace Tests\Feature\Risk;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\InvestorProfile;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Support\RiskPresenter;
use App\Support\RiskWording;
use App\Support\SmeRiskWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-67: an SME grade from the business-loan model, for each role. "Business risk (model)",
 * factors worded by SmeRiskWording, a pooled sector shown as not assessed, and an "Indicative
 * only" notice per reason, replacing the blanket business caveat. An individual's grade, and an
 * SME request still on a LendingClub score from before PB-67, read as before.
 */
class SmeRiskDisplayTest extends TestCase
{
    use RefreshDatabase;

    private const SMALL_AMOUNT = 'The amount requested is below MVR 123,360, the smallest financing the model learned from, so this grade is an estimate from larger loans.';

    private const SECTOR_NOT_ASSESSED = 'The sector was not assessed: the training data had too few comparable loans, so the grade is worked out as for a business like this one in an average sector.';

    private User $investor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);
        $this->investor = User::factory()->investor()->verified()->create();
        InvestorProfile::factory()->for($this->investor)->create(['risk_acknowledged_at' => now()]);
    }

    /**
     * An SME request scored by the business-loan model. `kind`: retail (common sector, inside
     * the range), pooled (fisheries), pooled_small (fisheries, MVR 100,000).
     */
    private function campaign(string $kind = 'retail', string $status = 'submitted', string $contract = 'conventional'): Campaign
    {
        $campaign = Campaign::factory()->{$contract}()->{$status === 'live' ? 'live' : 'submitted'}()->create([
            'purpose' => 'growth', 'amount_requested' => $kind === 'pooled_small' ? 100_000 : 500_000, 'tenure_months' => 36,
        ]);
        $sector = $kind === 'retail' ? 'retail' : 'fisheries';
        BorrowerProfile::factory()->for($campaign->borrower)->create(['sector' => $sector, 'years_operating' => 6, 'employees' => 5, 'is_franchise' => false]);
        CampaignBusinessDetails::factory()->for($campaign)->create(['sector' => $sector, 'years_trading' => 6, 'employees' => 5, 'is_franchise' => false]);
        $factory = RiskScore::factory()->for($campaign);
        ($kind === 'retail' ? $factory->sme() : $factory->pooledSector(smallAmount: $kind === 'pooled_small'))->create(
            $kind === 'pooled_small' ? ['out_of_range' => [
                ['feature' => 'sector', 'value' => 'fisheries', 'reason' => 'A rare sector: pooled with the others that each had under 1% of training loans (agriculture, fisheries, gambling_adult_entertainment, unknown or missing), so the model knows little about it.'],
                ['feature' => 'amount_usd', 'value' => 6485.0843, 'reason' => 'Below the training range (0.5th percentile 8000).'],
            ]] : [],
        );

        return $campaign->fresh();
    }

    private function admin(Campaign $campaign)
    {
        return $this->actingAs(User::factory()->admin()->create())->get("/admin/campaigns/{$campaign->id}");
    }

    // ---- Label and wording ------------------------------------------------------------------------

    public function test_tc_67_d01_the_admin_sees_business_risk_with_worded_factors(): void
    {
        $this->admin($this->campaign())->assertInertia(fn (Assert $page) => $page
            ->where('risk.label', 'Business risk (model)')
            ->where('risk.family', 'sme')
            ->where('risk.grade', 'D')
            ->where('risk.meaning', 'High risk')
            ->where('risk.description', SmeRiskWording::DESCRIPTION)
            ->where('risk.caveat', null)
            ->where('risk.notices', [])
            ->where('risk.factors.3', [
                'label' => 'Amount requested',
                'phrase' => 'The amount requested raises the estimated risk.',
                'effect' => 8,
                'direction' => 'raises',
                'value' => 'USD 32,425 (MVR 500,000)',
            ])
            ->where('risk.factors.4.phrase', 'The business is not part of a franchise, and this lowers the estimated risk.')
            ->where('ratios.0', ['label' => 'Sector', 'value' => 'Retail and trade', 'mono' => false])
            ->where('ratiosDescription', 'Worked out from the business details the request was submitted with.')
            ->where('tenureOutsideTrainingRange', false)
            ->where('health.description', fn (string $text) => str_contains($text, 'checked separately from the model’s grade')));
    }

    public function test_tc_67_d02_the_borrower_sees_business_risk_and_the_same_sentences(): void
    {
        $campaign = $this->campaign();

        $this->actingAs($campaign->borrower)->get("/borrower/campaigns/{$campaign->id}")->assertInertia(fn (Assert $page) => $page
            ->where('risk.label', 'Business risk (model)')
            ->where('risk.factors.0.phrase', 'The business’s sector raises the estimated risk: businesses in it ran into difficulty more often in the training data.')
            ->where('risk.factors.1.phrase', 'The number of employees raises the estimated risk.')
            ->where('risk.considered', [])
            ->missing('risk.probability'));
    }

    // ---- not_assessed -------------------------------------------------------------------------------

    public function test_tc_67_d03_a_pooled_sector_is_not_assessed_for_the_admin_with_a_neutral_row(): void
    {
        $this->admin($this->campaign('pooled'))->assertInertia(fn (Assert $page) => $page
            ->where('risk.factors.3', [
                'label' => 'Business sector',
                'phrase' => 'Sector not assessed: too few comparable loans in the training data.',
                'effect' => 0,
                'direction' => 'not_assessed',
                'value' => 'Fisheries',
            ])
            ->where('risk.notices', [['code' => 'sector_not_assessed', 'title' => 'Indicative only', 'text' => self::SECTOR_NOT_ASSESSED]]));
    }

    public function test_tc_67_d04_the_borrower_sees_the_sector_was_not_assessed(): void
    {
        $campaign = $this->campaign('pooled');

        $this->actingAs($campaign->borrower)->get("/borrower/campaigns/{$campaign->id}")->assertInertia(fn (Assert $page) => $page
            ->where('risk.factors.3.direction', 'not_assessed')
            ->where('risk.factors.3.phrase', SmeRiskWording::NOT_ASSESSED_PHRASE)
            ->where('risk.notices.0.code', 'sector_not_assessed'));
    }

    public function test_tc_67_d05_the_investor_sees_general_groups_and_a_neutral_sector_row(): void
    {
        $campaign = $this->campaign('pooled', status: 'live');

        $this->actingAs($this->investor)->get("/investor/campaigns/{$campaign->id}")->assertInertia(fn (Assert $page) => $page
            ->where('risk.label', 'Business risk (model)')
            ->where('risk.factors', [
                ['label' => 'The request: amount', 'effect' => -69.1, 'direction' => 'lowers'],
                ['label' => 'The business: age, size and franchise', 'effect' => -0.8, 'direction' => 'lowers'],
                ['label' => 'The business’s sector', 'effect' => 0, 'direction' => 'not_assessed', 'phrase' => SmeRiskWording::NOT_ASSESSED_PHRASE],
            ])
            ->where('risk.caveat', null)
            ->where('risk.notices.0.code', 'sector_not_assessed')
            ->where('risk.shares', false)
            ->missing('risk.probability')
            ->missing('risk.outOfRange'));
    }

    public function test_tc_67_d06_no_answer_reaches_the_investor(): void
    {
        $props = RiskPresenter::forInvestor($this->campaign('pooled_small', status: 'live'));
        $json = json_encode($props, JSON_UNESCAPED_UNICODE);

        // The general description names what the model reads; no answer of this business appears.
        foreach (['USD', '6485', '100,000', 'Fisheries', '5 employees', 'not part of a franchise', 'is new', 'established'] as $detail) {
            $this->assertStringNotContainsString($detail, $json);
        }
    }

    // ---- Indicative-only notices ---------------------------------------------------------------------

    public function test_tc_67_d07_a_small_amount_and_a_pooled_sector_each_get_their_notice(): void
    {
        $this->admin($this->campaign('pooled_small'))->assertInertia(fn (Assert $page) => $page
            ->where('risk.notices', [
                ['code' => 'below_training_range', 'title' => 'Indicative only', 'text' => self::SMALL_AMOUNT],
                ['code' => 'sector_not_assessed', 'title' => 'Indicative only', 'text' => self::SECTOR_NOT_ASSESSED],
            ])
            ->where('risk.caveat', null)
            ->where('risk.outOfRange.0', ['label' => 'Business sector', 'value' => 'Fisheries', 'reason' => 'A sector with too few comparable loans in the training data; scored as an average sector.'])
            ->where('risk.outOfRange.1.label', 'Amount requested')
            ->where('risk.outOfRange.1.value', 'USD 6,485 (MVR 100,000)'));
    }

    public function test_tc_67_d08_investors_see_the_small_amount_notice_too(): void
    {
        $campaign = $this->campaign('pooled_small', status: 'live');

        $this->actingAs($this->investor)->get("/investor/campaigns/{$campaign->id}")->assertInertia(fn (Assert $page) => $page
            ->where('risk.notices.0.text', self::SMALL_AMOUNT));
    }

    public function test_tc_67_d09_a_common_sector_inside_the_range_has_no_notice_and_no_caveat(): void
    {
        $campaign = $this->campaign(status: 'live');

        $this->assertSame([], RiskPresenter::forInvestor($campaign)['risk']['notices']);
        $this->assertNull(RiskPresenter::forInvestor($campaign)['risk']['caveat']);
    }

    // ---- What stays as it was ------------------------------------------------------------------------

    public function test_tc_67_d10_an_sme_request_on_a_lendingclub_score_from_before_pb_67_reads_as_before(): void
    {
        $campaign = Campaign::factory()->conventional()->submitted()->create(['purpose' => 'growth']);
        BorrowerProfile::factory()->for($campaign->borrower)->create();
        CampaignBusinessDetails::factory()->for($campaign)->create(['employees' => null, 'is_franchise' => null]);
        RiskScore::factory()->for($campaign)->create();

        $risk = RiskPresenter::forAdmin($campaign->fresh())['risk'];
        $this->assertSame('Owner risk (model)', $risk['label']);
        $this->assertSame(RiskPresenter::BUSINESS_CAVEAT_BEFORE_REVIEW, $risk['caveat']);
        $this->assertSame([], $risk['notices']);
    }

    public function test_tc_67_d11_an_individuals_business_purpose_request_keeps_the_caveat(): void
    {
        $campaign = Campaign::factory()->murabahah()->live()->create(['purpose' => 'growth']);
        BorrowerProfile::factory()->individual()->for($campaign->borrower)->create();
        RiskScore::factory()->for($campaign)->create();

        $risk = RiskPresenter::forInvestor($campaign->fresh())['risk'];
        $this->assertSame('Risk grade (model)', $risk['label']);
        $this->assertSame(RiskPresenter::BUSINESS_CAVEAT, $risk['caveat']);
        $this->assertSame('individual', $risk['family']);
    }

    public function test_tc_67_d12_an_sme_request_waiting_for_its_first_score_is_already_business_risk(): void
    {
        $campaign = Campaign::factory()->conventional()->submitted()->create();
        BorrowerProfile::factory()->for($campaign->borrower)->create();
        CampaignBusinessDetails::factory()->for($campaign)->create();
        RiskScore::factory()->for($campaign)->pending()->create(['model_family' => 'sme']);

        $risk = RiskPresenter::forBorrower($campaign->fresh())['risk'];
        $this->assertSame('Business risk (model)', $risk['label']);
        $this->assertSame('pending', $risk['state']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function contracts(): array
    {
        return ['TC-67-D13 Murabahah' => ['murabahah'], 'TC-67-D14 Mudarabah' => ['mudarabah']];
    }

    #[DataProvider('contracts')]
    public function test_nothing_on_a_shariah_request_says_interest_guaranteed_or_repay(string $contract): void
    {
        $campaign = $this->campaign('pooled_small', status: 'live', contract: $contract);

        foreach ([RiskPresenter::forAdmin($campaign), RiskPresenter::forBorrower($campaign), RiskPresenter::forInvestor($campaign)] as $props) {
            $risk = $props['risk'];
            $text = implode(' ', [$risk['label'], $risk['description'], $risk['meaning'] ?? '', ...array_column($risk['factors'], 'phrase'), ...array_column($risk['notices'], 'text')]);
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::SHARIAH_BANNED), $text);
            if ($contract === 'mudarabah') {
                $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
            }
        }
    }
}
