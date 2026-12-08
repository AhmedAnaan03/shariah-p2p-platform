<?php

namespace Tests\Feature\Risk;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\InvestorProfile;
use App\Models\KycDocument;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Support\BusinessHealthInput;
use App\Support\Money;
use App\Support\RiskPresenter;
use App\Support\RiskWording;
use Database\Factories\RiskScoreFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesKycFiles;
use Tests\Feature\Borrower\CampaignSubmissionTest;
use Tests\TestCase;

/**
 * PB-26: the grade and its explanation for each role, worded for each contract. PB-61: the
 * business health check next to it, and the business figures on an SME request.
 */
class RiskDisplayTest extends TestCase
{
    use GivesCreditReports, MakesKycFiles, RefreshDatabase;

    private User $investor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);

        $this->investor = User::factory()->investor()->verified()->create();
        InvestorProfile::factory()->for($this->investor)->create(['risk_acknowledged_at' => now()]);
    }

    /**
     * An SME's request with a score, business figures, its two KYC documents and bank statements.
     */
    private function smeCampaign(string $contract = 'conventional', string $status = 'submitted', string $purpose = 'growth'): Campaign
    {
        $campaign = Campaign::factory()->{$contract}()->{$status === 'live' ? 'live' : 'submitted'}()->create(['purpose' => $purpose, 'amount_requested' => 120_000, 'tenure_months' => 36]);
        BorrowerProfile::factory()->for($campaign->borrower)->create(['sector' => 'tourism', 'years_operating' => 7]);
        CampaignBusinessDetails::factory()->for($campaign)->create(['sector' => 'tourism', 'years_trading' => 7]);
        foreach (['business_registration', 'financial_statement'] as $type) {
            KycDocument::factory()->ofType($type)->for($campaign->borrower)->create();
        }
        KycDocument::factory()->ofType(KycDocument::TYPE_BANK_STATEMENT)->for($campaign->borrower)->create(['campaign_id' => $campaign->id]);
        RiskScore::factory()->for($campaign)->create([
            'out_of_range' => [['feature' => 'home_ownership', 'value' => 'OTHER', 'reason' => 'Few training loans in this category (0.0%), so the model knows little about it.']],
        ]);

        return $campaign->fresh();
    }

    private function individualCampaign(string $purpose = 'personal'): Campaign
    {
        $campaign = Campaign::factory()->murabahah()->live()->create(['purpose' => $purpose]);
        BorrowerProfile::factory()->individual()->for($campaign->borrower)->create();
        RiskScore::factory()->for($campaign)->create();

        return $campaign->fresh();
    }

    private static function encoded(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    // ---- Borrower -------------------------------------------------------------------------------

    public function test_the_borrower_sees_their_grade_and_factors_as_sentences(): void
    {
        $campaign = $this->smeCampaign();

        $this->actingAs($campaign->borrower)->get("/borrower/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Borrower/Campaigns/Show')
                ->where('risk.state', 'ready')
                ->where('risk.label', 'Owner risk (model)')
                ->where('risk.grade', 'C')
                ->where('risk.meaning', 'Moderate risk')
                ->where('risk.factors.0.label', 'Purpose of financing')
                ->where('risk.factors.0.effect', 45)
                ->where('risk.factors.0.direction', 'raises')
                ->where('risk.factors.0.phrase', 'What the financing is for: business, education or personal use.')
                ->where('risk.factors.3.effect', -7)
                ->missing('risk.probability')
                ->missing('risk.advisory'));
    }

    public function test_housing_is_never_shown_to_the_borrower_as_counting_against_them(): void
    {
        $campaign = $this->smeCampaign();

        $this->actingAs($campaign->borrower)->get("/borrower/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('risk.factors', fn ($factors) => collect($factors)->pluck('label')->doesntContain('Housing'))
                ->where('risk.considered', [[
                    'label' => 'Housing',
                    'phrase' => 'Whether the borrower rents, owns, owns with a home loan, or lives in family housing.',
                ]]));
    }

    public function test_repayment_burden_keeps_the_neutral_phrase_for_the_borrower(): void
    {
        $campaign = $this->smeCampaign();
        $campaign->latestRiskScore->update(['top_factors' => [
            ['feature' => 'repayment_burden', 'label' => 'Repayment against monthly income', 'direction' => 'lowers', 'phrase' => 'The monthly repayment takes a small share of the borrower\'s monthly income.', 'share' => 0.3, 'size' => 0.1, 'strength' => 'moderate', 'value' => 0.08],
        ]]);

        $risk = RiskPresenter::forBorrower($campaign->fresh()->load('latestRiskScore'))['risk'];

        $this->assertSame([], $risk['factors']);
        $this->assertSame('The monthly repayment compared with the borrower\'s monthly income.', $risk['considered'][0]['phrase']);
    }

    public function test_a_business_request_carries_the_caveat_before_and_after_review(): void
    {
        $submitted = $this->smeCampaign();
        $live = $this->smeCampaign(status: 'live');

        $this->assertSame(RiskPresenter::BUSINESS_CAVEAT_BEFORE_REVIEW, RiskPresenter::forBorrower($submitted)['risk']['caveat']);
        $this->assertSame(RiskPresenter::BUSINESS_CAVEAT_BEFORE_REVIEW, RiskPresenter::forAdmin($submitted)['risk']['caveat']);
        $this->assertSame(RiskPresenter::BUSINESS_CAVEAT, RiskPresenter::forBorrower($live)['risk']['caveat']);
        $this->assertSame(RiskPresenter::BUSINESS_CAVEAT, RiskPresenter::forInvestor($live)['risk']['caveat']);
        $this->assertSame('Indicative only — the model is less reliable for business financing; this application also passed platform review', RiskPresenter::BUSINESS_CAVEAT);
    }

    public function test_a_personal_request_from_an_individual_has_no_caveat_and_no_health_check(): void
    {
        $risk = RiskPresenter::forInvestor($this->individualCampaign());

        $this->assertNull($risk['risk']['caveat']);
        $this->assertNull($risk['health']);
        $this->assertSame('Risk grade (model)', $risk['risk']['label']);
    }

    public function test_the_borrower_sees_their_own_health_check_and_business_figures(): void
    {
        $campaign = $this->smeCampaign();

        $this->actingAs($campaign->borrower)->get("/borrower/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('health.label', 'Business health (rules)')
                ->where('health.summary', '5 of 6 checks passed')
                ->has('health.checks', 6)
                ->where('health.checks.5.result', 'warning') // tourism: higher band
                ->has('health.checks.0.value')
                ->where('business.0.value', 'MVR 20,000.00')
                ->has('bankStatement'));
    }

    // ---- Admin ------------------------------------------------------------------------------------

    public function test_the_admin_sees_everything_and_that_the_grade_is_advisory(): void
    {
        $campaign = $this->smeCampaign();
        $campaign->latestRiskScore->update(['flagged' => true]);

        $this->actingAs(User::factory()->admin()->create())->get("/admin/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Campaigns/Show')
                ->where('risk.probability', 15.2)
                ->where('risk.grade', 'C')
                ->where('risk.model', '1.0.0')
                ->where('risk.flagged', true)
                ->where('risk.threshold', 'Above the model’s review threshold — look closer')
                ->where('risk.advisory', RiskPresenter::ADVISORY)
                ->has('risk.factors', 5)
                ->where('risk.factors.1.label', 'Housing')
                ->where('risk.outOfRange.0.label', 'Housing')
                ->where('risk.outOfRange.0.value', 'Family home')
                ->where('scored', true)
                ->where('rescoreUrl', null)
                ->where('health.summary', '5 of 6 checks passed')
                // PB-67 adds the employees and franchise rows from the snapshot.
                ->has('business', 9));
    }

    public function test_below_the_threshold_reads_as_below_never_as_safe(): void
    {
        $campaign = $this->smeCampaign();

        $this->assertSame('Below the model’s review threshold', RiskPresenter::forAdmin($campaign)['risk']['threshold']);
    }

    public function test_the_admin_sees_a_failed_score_with_its_reason_and_score_again(): void
    {
        $campaign = Campaign::factory()->submitted()->create();
        RiskScore::factory()->failed()->for($campaign)->create();

        $this->actingAs(User::factory()->admin()->create())->get("/admin/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('risk.state', 'failed')
                ->where('risk.error', 'Connection refused')
                ->where('scored', false)
                ->where('rescoreUrl', route('admin.campaigns.rescore', $campaign)));
    }

    public function test_the_admin_sees_each_factors_answer_next_to_it(): void
    {
        // TC-26-12b: the plan's "every factor with its value", shown inline (not in a tooltip).
        $factors = RiskPresenter::forAdmin($this->smeCampaign())['risk']['factors'];

        $this->assertSame(['Business', 'Own with a home loan', '1', '1', '15.0% of income'], array_column($factors, 'value'));
    }

    #[DataProvider('answers')]
    public function test_each_answer_is_written_plainly(string $feature, mixed $value, string $expected): void
    {
        $campaign = Campaign::factory()->submitted()->create();
        RiskScore::factory()->for($campaign)->create(['top_factors' => [
            ['feature' => $feature, 'label' => 'x', 'direction' => 'raises', 'phrase' => 'x', 'size' => 0.1, 'share' => 1.0, 'strength' => 'weak', 'value' => $value],
        ]]);

        $this->assertSame($expected, RiskPresenter::forAdmin($campaign->fresh())['risk']['factors'][0]['value']);
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function answers(): array
    {
        return [
            'tenure' => ['term_months', 36, '36 months'],
            'purpose' => ['purpose_group', 'education', 'Education'],
            'loan to income' => ['loan_to_income', 0.25, '0.25 × yearly income'],
            'repayment burden' => ['repayment_burden', 0.0833333333, '8.3% of monthly income'],
            'dti' => ['dti', 15, '15.0% of income'],
            'one year in the job' => ['emp_length_years', 1, '1 year'],
            'years in the job' => ['emp_length_years', 7, '7 years'],
            'ten or more years' => ['emp_length_years', 10, '10 or more years'],
            'family home' => ['home_ownership', 'OTHER', 'Family home'],
            'open facilities' => ['open_acc', 3, '3'],
            'late payments' => ['delinq_2yrs', 0, '0'],
            'judgments' => ['pub_rec', 2, '2'],
        ];
    }

    public function test_only_the_admin_gets_the_answers(): void
    {
        $campaign = $this->smeCampaign(status: 'live');

        foreach ([RiskPresenter::forBorrower($campaign), RiskPresenter::forInvestor($campaign)] as $props) {
            foreach ($props['risk']['factors'] as $factor) {
                $this->assertArrayNotHasKey('value', $factor);
            }
        }
    }

    // ---- Checking back while the score is pending (polling) ----------------------------------------

    public function test_a_pending_score_is_queued_so_the_page_checks_back(): void
    {
        // TC-26-P09: only a score that is actually on its way starts the polling.
        $campaign = Campaign::factory()->submitted()->create();
        $this->assertFalse(RiskPresenter::forAdmin($campaign->fresh())['risk']['queued'], 'no score at all');

        $score = RiskScore::factory()->pending()->for($campaign)->create();
        $this->assertTrue(RiskPresenter::forAdmin($campaign->fresh())['risk']['queued'], 'pending');
        $this->assertTrue(RiskPresenter::forBorrower($campaign->fresh())['risk']['queued'], 'pending, borrower');

        $score->forceFill(['status' => RiskScore::STATUS_FAILED])->save();
        $this->assertFalse(RiskPresenter::forAdmin($campaign->fresh())['risk']['queued'], 'failed');
    }

    public function test_the_borrowers_poll_reloads_only_the_risk_props_and_sees_the_grade_arrive(): void
    {
        // TC-26-P10: the partial reload the page sends every 3 s.
        $campaign = $this->smeCampaign();
        $campaign->latestRiskScore->forceFill(['status' => RiskScore::STATUS_PENDING, 'grade' => null, 'probability_of_default' => null, 'top_factors' => null])->save();

        $this->actingAs($campaign->borrower)->get("/borrower/campaigns/{$campaign->id}")
            ->assertInertia(function (Assert $page) use ($campaign) {
                $page->where('risk.state', 'pending')->where('risk.queued', true);

                $campaign->latestRiskScore->forceFill(['status' => RiskScore::STATUS_SCORED, 'grade' => 'C', 'probability_of_default' => 0.152, 'top_factors' => RiskScoreFactory::factors(), 'scored_at' => now()])->save();

                $page->reloadOnly(['risk', 'health'], fn (Assert $reload) => $reload
                    ->where('risk.state', 'ready')
                    ->where('risk.grade', 'C')
                    ->where('risk.queued', false)
                    ->missing('campaign')
                    ->missing('finances')
                    ->missing('business'));
            });
    }

    public function test_the_admins_poll_also_reloads_whether_approval_is_now_possible(): void
    {
        $campaign = $this->smeCampaign();
        $campaign->latestRiskScore->forceFill(['status' => RiskScore::STATUS_PENDING, 'grade' => null, 'probability_of_default' => null, 'top_factors' => null])->save();

        $this->actingAs(User::factory()->admin()->create())->get("/admin/campaigns/{$campaign->id}")
            ->assertInertia(function (Assert $page) use ($campaign) {
                $page->where('scored', false);

                $campaign->latestRiskScore->forceFill(['status' => RiskScore::STATUS_SCORED, 'grade' => 'C', 'probability_of_default' => 0.152, 'top_factors' => RiskScoreFactory::factors(), 'scored_at' => now()])->save();

                $page->reloadOnly(['risk', 'health', 'scored', 'rescoreUrl'], fn (Assert $reload) => $reload
                    ->where('risk.grade', 'C')
                    ->where('scored', true)
                    ->missing('borrower')
                    ->missing('decisions'));
            });
    }

    // ---- Investor ---------------------------------------------------------------------------------

    public function test_the_investor_sees_the_grade_and_general_factor_groups_only(): void
    {
        $campaign = $this->smeCampaign(status: 'live');

        $this->actingAs($this->investor)->get("/investor/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('risk.grade', 'C')
                ->where('risk.factors', [
                    ['label' => 'The request: amount, period and purpose', 'effect' => 45, 'direction' => 'raises'],
                    ['label' => 'Credit history', 'effect' => 22, 'direction' => 'raises'],
                    ['label' => 'Stability', 'effect' => 17, 'direction' => 'raises'],
                    ['label' => 'Financial capacity', 'effect' => -7, 'direction' => 'lowers'],
                ])
                ->where('risk.shares', false)
                ->missing('risk.probability')
                ->missing('risk.outOfRange')
                ->missing('risk.advisory')
                ->missing('creditHistory'));
    }

    public function test_no_personal_credit_detail_reaches_the_investor(): void
    {
        $campaign = $this->smeCampaign(status: 'live');

        $props = RiskPresenter::forInvestor($campaign);
        $json = self::encoded($props);

        foreach (['Judgments', 'judgment', 'Late payments', 'Housing', 'MORTGAGE', 'written-off', 'probability'] as $detail) {
            $this->assertStringNotContainsString($detail, $json, $detail);
        }
        foreach ($props['risk']['factors'] as $factor) {
            $this->assertSame(['label', 'effect', 'direction'], array_keys($factor));
        }
    }

    public function test_the_investor_sees_the_health_check_sentences_but_not_the_figures(): void
    {
        $campaign = $this->smeCampaign(status: 'live');

        $this->actingAs($this->investor)->get("/investor/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('health.summary', '5 of 6 checks passed')
                ->has('health.checks.0.sentence')
                ->missing('health.checks.0.value')
                ->missing('business')
                ->missing('bankStatement'));

        $this->assertStringNotContainsString('MVR', self::encoded(RiskPresenter::forInvestor($campaign)['health']));
    }

    // ---- Wording by contract ----------------------------------------------------------------------

    public function test_a_mudarabah_frames_the_grade_as_owner_risk_with_no_debt_words(): void
    {
        $campaign = $this->smeCampaign('mudarabah', 'live');

        foreach (['forBorrower', 'forAdmin', 'forInvestor'] as $audience) {
            $props = RiskPresenter::$audience($campaign);
            $this->assertSame('Owner risk (model)', $props['risk']['label'], $audience);
            $this->assertSame('Moderate owner risk', $props['risk']['meaning'], $audience);

            $text = collect([$props['risk']['description'], $props['risk']['meaning'], $props['risk']['caveat'], $props['risk']['probabilityLabel'] ?? '', $props['risk']['threshold'] ?? ''])
                ->merge(collect($props['risk']['factors'])->flatMap(fn ($f) => [$f['label'], $f['phrase'] ?? '']))
                ->merge(collect($props['risk']['considered'])->flatMap(fn ($f) => [$f['label'], $f['phrase']]))
                ->merge(collect($props['risk']['outOfRange'] ?? [])->pluck('label'))
                ->merge(collect($props['health']['checks'])->flatMap(fn ($c) => [$c['label'], $c['sentence']]));
            foreach ($text as $string) {
                $this->assertSame([], RiskWording::bannedWordsIn($string, RiskWording::MUDARABAH_BANNED), "{$audience}: {$string}");
            }
        }

        $admin = RiskPresenter::forAdmin($campaign)['risk'];
        $this->assertContains('Payment history', collect($admin['factors'])->pluck('label'));
        $this->assertSame('Capacity cover', RiskPresenter::forAdmin($campaign)['health']['checks'][0]['label']);
    }

    public function test_shariah_requests_never_say_interest_or_guaranteed(): void
    {
        foreach (['murabahah', 'mudarabah'] as $contract) {
            $campaign = $this->smeCampaign($contract, 'live');
            foreach (['forBorrower', 'forAdmin', 'forInvestor'] as $audience) {
                $json = mb_strtolower(self::encoded(RiskPresenter::$audience($campaign)));
                $this->assertStringNotContainsString('interest', $json, "{$contract} {$audience}");
                $this->assertStringNotContainsString('guarantee', $json, "{$contract} {$audience}");
            }
        }
    }

    // ---- The monthly payment the cover check uses ---------------------------------------------

    public function test_each_contract_covers_its_own_first_payment(): void
    {
        $conventional = Campaign::factory()->conventional()->create(['amount_requested' => 120_000, 'tenure_months' => 12, 'interest_rate_percent' => 0]);
        $murabahah = Campaign::factory()->murabahah()->create(['amount_requested' => 48_000, 'markup_amount' => 6_000, 'tenure_months' => 12]);
        $mudarabah = Campaign::factory()->mudarabah()->create(['amount_requested' => 36_000, 'tenure_months' => 12]);

        $this->assertSame(10_000_00, BusinessHealthInput::firstPaymentCents($conventional));
        $this->assertSame(4_500_00, BusinessHealthInput::firstPaymentCents($murabahah));
        $this->assertSame(3_000_00, BusinessHealthInput::firstPaymentCents($mudarabah));
    }

    public function test_an_sme_request_made_before_pb_61_has_no_health_check(): void
    {
        $campaign = Campaign::factory()->submitted()->create();

        $this->assertNull(RiskPresenter::forAdmin($campaign)['health']);
    }

    // ---- Submitting an SME request (PB-61; from the profile since PB-62) ----------------------

    private function smeBorrower(): User
    {
        $user = BorrowerProfile::factory()->create([
            'sector' => 'fisheries', 'years_operating' => 4,
            'monthly_profit' => -2500.50, 'revenue_latest_year' => 900_000, 'revenue_previous_year' => 800_000, 'monthly_business_commitments' => 2_000,
        ])->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        self::giveCreditReport($user);

        return $user;
    }

    public function test_an_sme_request_stores_its_figures_with_years_and_sector_from_the_profile(): void
    {
        // TC-62-S01: the verified business profile's figures, not anything sent with the form.
        $borrower = $this->smeBorrower();

        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput(CampaignSubmissionTest::BUSINESS))
            ->assertSessionHasNoErrors();

        $details = Campaign::sole()->businessDetails;
        $this->assertSame('-2500.50', $details->monthly_profit);
        $this->assertSame('900000.00', $details->revenue_latest_year);
        $this->assertSame('800000.00', $details->revenue_previous_year);
        $this->assertSame('2000.00', $details->monthly_business_commitments);
        $this->assertSame(4, $details->years_trading);
        $this->assertSame('fisheries', $details->sector);
    }

    public function test_the_health_check_is_saved_with_what_it_used(): void
    {
        // TC-62-S02: the result, the platform commitments and the new payment are saved, so the
        // assessment never changes afterwards.
        $borrower = $this->smeBorrower();
        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput())->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $details = $campaign->businessDetails;
        $this->assertSame('0.00', $details->platform_monthly_commitments);
        $this->assertSame(Money::fromCents(BusinessHealthInput::firstPaymentCents($campaign)), $details->monthly_payment);
        $this->assertNotNull($details->assessed_at);
        $this->assertSame(6, $details->result['total']);
        $this->assertSame($details->result, BusinessHealthInput::resultFor($campaign));
    }

    public function test_a_later_profile_change_does_not_change_what_was_assessed(): void
    {
        // TC-62-S03: neither the figures nor the result move with the profile afterwards.
        $borrower = $this->smeBorrower();
        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput())->assertSessionHasNoErrors();
        $campaign = Campaign::sole();
        $campaign->forceFill(['status' => Campaign::STATUS_LIVE])->save();
        $before = BusinessHealthInput::resultFor($campaign->fresh());

        $borrower->borrowerProfile->update(['sector' => 'health', 'years_operating' => 9, 'monthly_profit' => 90_000]);
        Config::set('business_health.repayment_cover.pass', 9.0);

        $details = $campaign->fresh()->businessDetails;
        $this->assertSame('fisheries', $details->sector);
        $this->assertSame(4, $details->years_trading);
        $this->assertSame('-2500.50', $details->monthly_profit);
        $this->assertSame($before, BusinessHealthInput::resultFor($campaign->fresh()));
    }

    public function test_the_profile_bank_statements_count_for_the_documents_check(): void
    {
        // TC-62-S04: an approved statement from this quarter counts; it is recorded on the request.
        $borrower = $this->smeBorrower();
        foreach (['business_registration', 'financial_statement', KycDocument::TYPE_BANK_STATEMENT] as $type) {
            KycDocument::factory()->ofType($type)->for($borrower)->create(['status' => 'approved']);
        }

        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput())->assertSessionHasNoErrors();

        $details = Campaign::sole()->businessDetails;
        $this->assertSame($borrower->kycDocuments()->where('document_type', KycDocument::TYPE_BANK_STATEMENT)->value('id'), $details->bank_statement_id);
        $this->assertSame('pass', collect($details->result['checks'])->firstWhere('key', 'documents')['result']);
    }

    #[DataProvider('unusableStatements')]
    public function test_old_or_unapproved_bank_statements_do_not_count(int $ageDays, string $status): void
    {
        // TC-62-S05: older than a quarter, or not approved (waiting with an update), is missing.
        $borrower = $this->smeBorrower();
        KycDocument::factory()->ofType(KycDocument::TYPE_BANK_STATEMENT)->for($borrower)->create(['status' => $status, 'created_at' => now()->subDays($ageDays)]);

        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput())->assertSessionHasNoErrors();

        $details = Campaign::sole()->businessDetails;
        $this->assertNull($details->bank_statement_id);
        $this->assertSame('flag', collect($details->result['checks'])->firstWhere('key', 'documents')['result']);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function unusableStatements(): array
    {
        return [
            'TC-62-S05a 91 days old' => [91, 'approved'],
            'TC-62-S05b this quarter, still pending' => [5, 'pending'],
        ];
    }

    public function test_the_platform_commitments_are_part_of_the_commitments_checked(): void
    {
        // TC-62-S06: a repaying Murabahah's next payment is added to the declared outside ones.
        $borrower = $this->smeBorrower();
        $repaying = Campaign::factory()->murabahah()->live()->for($borrower, 'borrower')->create();
        $repaying->forceFill(['status' => Campaign::STATUS_REPAYING])->save();
        $repaying->repaymentSchedules()->create(['instalment_no' => 1, 'due_date' => now()->addMonth(), 'capital_due' => 3_000, 'return_due' => 500]);

        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput())->assertSessionHasNoErrors();

        $details = Campaign::where('status', Campaign::STATUS_SUBMITTED)->sole()->businessDetails;
        $this->assertSame('3500.00', $details->platform_monthly_commitments);
        $this->assertSame(2_000 + 3_500.0, BusinessHealthInput::for(Campaign::where('status', Campaign::STATUS_SUBMITTED)->sole())['monthly_commitments']);
    }

    public function test_an_individual_request_has_no_business_figures_even_if_some_are_sent(): void
    {
        // TC-62-S07: the form has no business fields; anything sent is ignored.
        $user = BorrowerProfile::factory()->individual()->create()->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        self::giveCreditReport($user);

        $this->actingAs($user)->post('/borrower/campaigns', CampaignSubmissionTest::validInput(['purpose' => 'personal', ...CampaignSubmissionTest::BUSINESS]))
            ->assertSessionHasNoErrors();

        $this->assertNull(Campaign::sole()->businessDetails);
    }

    // ---- Role access -----------------------------------------------------------------------------

    public function test_only_an_admin_opens_the_admin_review_with_the_probability(): void
    {
        $campaign = $this->smeCampaign();

        $this->actingAs($this->investor)->get("/admin/campaigns/{$campaign->id}")->assertForbidden();
        $this->actingAs($campaign->borrower)->get("/admin/campaigns/{$campaign->id}")->assertForbidden();
    }

    public function test_another_borrower_cannot_see_a_borrowers_risk(): void
    {
        $campaign = $this->smeCampaign();

        $this->actingAs($this->smeBorrower())->get("/borrower/campaigns/{$campaign->id}")->assertNotFound();
    }

    public function test_an_investor_cannot_see_a_request_still_under_review(): void
    {
        $campaign = $this->smeCampaign();

        $this->actingAs($this->investor)->get("/investor/campaigns/{$campaign->id}")->assertNotFound();
    }

    public function test_marketplace_cards_show_the_grade(): void
    {
        Http::preventStrayRequests();
        $campaign = $this->smeCampaign(status: 'live');
        $campaign->latestRiskScore->update(['grade' => 'B']);

        $this->actingAs($this->investor)->get('/investor/campaigns')
            ->assertInertia(fn (Assert $page) => $page->where('campaigns.data.0.grade', 'B'));
    }
}
