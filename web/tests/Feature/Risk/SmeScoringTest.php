<?php

namespace Tests\Feature\Risk;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Services\RiskScorer;
use App\Support\BusinessHealthInput;
use App\Support\RiskFeatures;
use Database\Factories\RiskScoreFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\GivesCreditReports;
use Tests\Feature\Borrower\CampaignSubmissionTest;
use Tests\TestCase;

/**
 * PB-67: routing by account type. An SME's request is scored by the business-loan model
 * (POST /score/sme) on five business features; an individual's stays on the LendingClub model
 * (POST /score), sending exactly what it sent before PB-67. Each score records its family.
 */
class SmeScoringTest extends TestCase
{
    use GivesCreditReports, RefreshDatabase;

    private const LC_FIXTURE = __DIR__.'/../../../../risk-service/tests/fixtures/feature_parity.json';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
    }

    /**
     * What POST /score/sme answers (risk-service app/score.py).
     *
     * @return array<string, mixed>
     */
    public static function smeFlaskScore(array $overrides = []): array
    {
        return array_merge([
            'probability_of_default' => 0.2073,
            'grade' => 'D',
            'flagged' => true,
            'model_version' => '1.0.0',
            'model_family' => 'sme',
            'top_factors' => RiskScoreFactory::smeFactors(),
            'out_of_range' => [],
            'indicative' => [],
        ], $overrides);
    }

    private function fakeBoth(array $sme = []): void
    {
        Http::fake([
            'risk-service.test/score' => Http::response(AutoScoringTest::flaskScore()),
            'risk-service.test/score/sme' => Http::response(self::smeFlaskScore($sme)),
        ]);
    }

    private function sme(array $profile = []): User
    {
        $user = BorrowerProfile::factory()->create([
            'sector' => 'retail', 'years_operating' => 6, 'employees' => 5, 'is_franchise' => false, ...$profile,
        ])->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        self::giveCreditReport($user);

        return $user;
    }

    private function individual(array $finances = []): User
    {
        $user = BorrowerProfile::factory()->individual()->state($finances)->create()->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now(), 'borrowing_enabled_at' => now()])->save();
        self::giveCreditReport($user);

        return $user;
    }

    private function submit(User $borrower, array $input = []): Campaign
    {
        $this->actingAs($borrower)->post('/borrower/campaigns', CampaignSubmissionTest::validInput($input))->assertSessionHasNoErrors();

        return Campaign::latest('id')->firstOrFail();
    }

    // ---- Routing --------------------------------------------------------------------------------

    public function test_tc_67_r01_an_sme_request_goes_to_the_business_loan_model(): void
    {
        $this->fakeBoth(['indicative' => [['code' => 'below_training_range', 'min_amount_mvr' => 123360]]]);

        $campaign = $this->submit($this->sme(['employees' => 12, 'is_franchise' => true, 'years_operating' => 2]), ['amount_requested' => '100000']);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://risk-service.test/score/sme'
            && $request->header('X-Risk-Service-Key') === ['testing-key']
            && array_keys($request['features']) === RiskFeatures::SME_NAMES
            && $request['features']['sector'] === 'retail'
            && $request['features']['new_business'] === 1
            && abs($request['features']['amount_usd'] - 100_000 / 15.42) < 1e-9
            && $request['features']['employees'] === 12
            && $request['features']['franchise'] === 1);
        Http::assertNotSent(fn (Request $request) => $request->url() === 'http://risk-service.test/score');

        $score = $campaign->latestRiskScore;
        $this->assertSame(RiskScore::FAMILY_SME, $score->model_family);
        $this->assertSame(RiskScore::STATUS_SCORED, $score->status);
        $this->assertSame([['code' => 'below_training_range', 'min_amount_mvr' => 123360]], $score->indicative);
    }

    public function test_tc_67_r02_an_individual_request_is_sent_exactly_as_before(): void
    {
        $this->fakeBoth();
        $applicant = json_decode(file_get_contents(self::LC_FIXTURE), true, flags: JSON_THROW_ON_ERROR)['applicants'][0];
        $application = $applicant['application'];

        $campaign = $this->submit($this->individual(array_intersect_key($application, array_flip(BorrowerProfile::FINANCIAL_FIELDS))), [
            'amount_requested' => $application['amount_requested'],
            'tenure_months' => (string) $application['tenure_months'],
            'purpose' => $application['purpose'],
        ]);

        // The same URL, the same ten features in the same order, and nothing else in the body.
        Http::assertSent(function (Request $request) use ($applicant) {
            if ($request->url() !== 'http://risk-service.test/score' || array_keys($request->data()) !== ['features']) {
                return false;
            }
            $sent = $request['features'];
            if (array_keys($sent) !== RiskFeatures::NAMES) {
                return false;
            }
            foreach ($applicant['expected_features'] as $name => $value) {
                if (is_string($value) ? $sent[$name] !== $value : abs($sent[$name] - $value) > 1e-9) {
                    return false;
                }
            }

            return true;
        });
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/score/sme'));

        $score = $campaign->latestRiskScore;
        $this->assertSame(RiskScore::FAMILY_INDIVIDUAL, $score->model_family);
        $this->assertNull($score->indicative);
        $this->assertSame('E', $score->grade);
    }

    public function test_tc_67_r03_an_answer_from_the_wrong_model_is_not_stored_as_an_sme_score(): void
    {
        Http::fake(['risk-service.test/score/sme' => Http::response(AutoScoringTest::flaskScore())]);

        $campaign = $this->submit($this->sme());

        $score = $campaign->latestRiskScore;
        $this->assertSame(RiskScore::STATUS_PENDING, $score->status);
        $this->assertSame('The risk service answered, but not with a score.', $score->error_message);
    }

    public function test_tc_67_r04_an_sme_request_submitted_before_pb_67_stays_on_its_model(): void
    {
        // Its snapshot has no employees or franchise answer, so it can't be put to the
        // business-loan model; if rescored, it is scored as it was.
        $sme = $this->sme();
        $campaign = Campaign::factory()->for($sme, 'borrower')->submitted()->create();
        $campaign->financials()->updateOrCreate([], $sme->borrowerProfile->financialProfile());
        CampaignBusinessDetails::factory()->for($campaign)->create(['employees' => null, 'is_franchise' => null]);

        $this->assertSame(RiskScore::FAMILY_INDIVIDUAL, RiskFeatures::familyFor($campaign->fresh()));
        $this->assertSame(RiskFeatures::NAMES, array_keys(RiskFeatures::for($campaign->fresh())));
    }

    // ---- The rescore rule (risk:rescore --refresh) ------------------------------------------------

    /**
     * An SME request scored by the LendingClub model before PB-67, now with a complete snapshot.
     */
    private function oldSmeRequest(string $status, bool $answers = true): Campaign
    {
        $sme = $this->sme();
        $campaign = Campaign::factory()->for($sme, 'borrower')->create(['status' => $status]);
        $campaign->financials()->updateOrCreate([], $sme->borrowerProfile->financialProfile());
        $campaign->setRelation('borrower', $sme);
        $campaign->businessDetails()->create([
            ...BusinessHealthInput::snapshot($campaign, $sme->borrowerProfile),
            ...($answers ? [] : ['employees' => null, 'is_franchise' => null]),
        ]);
        // Scored by the LendingClub model on the request's own figures, as before PB-67.
        RiskScore::factory()->for($campaign)->create(['input_features' => RiskFeatures::forIndividual($campaign->fresh())]);

        return $campaign->fresh();
    }

    public function test_tc_67_r06_refresh_rescores_sme_requests_awaiting_review_and_no_others(): void
    {
        $this->fakeBoth();
        $waiting = $this->oldSmeRequest(Campaign::STATUS_SUBMITTED);
        $live = $this->oldSmeRequest(Campaign::STATUS_LIVE);
        $repaying = $this->oldSmeRequest(Campaign::STATUS_REPAYING);
        $noAnswers = $this->oldSmeRequest(Campaign::STATUS_SUBMITTED, answers: false);
        $before = RiskScore::pluck('id', 'campaign_id');

        $this->artisan('risk:rescore', ['--refresh' => true, '--sync' => true])
            ->expectsOutputToContain('Rescored (individual → sme)')
            ->expectsOutputToContain('Kept: submitted before PB-67')
            ->assertSuccessful();

        $this->assertSame(RiskScore::FAMILY_SME, $waiting->fresh()->latestRiskScore->model_family);
        $this->assertSame(RiskScore::STATUS_SCORED, $waiting->fresh()->latestRiskScore->status);
        foreach ([$live, $repaying, $noAnswers] as $kept) {
            $this->assertSame($before[$kept->id], $kept->fresh()->latestRiskScore->id, "Campaign {$kept->status} keeps its score.");
            $this->assertSame(RiskScore::FAMILY_INDIVIDUAL, $kept->fresh()->latestRiskScore->model_family);
        }
    }

    public function test_tc_67_r07_a_second_refresh_changes_nothing(): void
    {
        $this->fakeBoth();
        $this->oldSmeRequest(Campaign::STATUS_SUBMITTED);
        $this->artisan('risk:rescore', ['--refresh' => true, '--sync' => true])->assertSuccessful();
        $scores = RiskScore::count();

        $this->artisan('risk:rescore', ['--refresh' => true, '--sync' => true])->expectsOutputToContain('Unchanged')->assertSuccessful();

        $this->assertSame($scores, RiskScore::count());
    }

    public function test_tc_67_r08_an_approved_request_is_never_rescored_whatever_changes(): void
    {
        $this->fakeBoth();
        $live = $this->oldSmeRequest(Campaign::STATUS_LIVE);

        $this->assertNull(app(RiskScorer::class)->refreshIfChanged($live));
        $live->businessDetails->update(['employees' => 99]);

        $this->assertSame(1, $live->riskScores()->count());
    }

    public function test_tc_67_r09_a_business_snapshot_change_before_review_rescores(): void
    {
        $this->fakeBoth();
        $campaign = $this->submit($this->sme());
        $first = $campaign->latestRiskScore->id;

        $campaign->businessDetails->update(['employees' => 30]);

        $latest = $campaign->fresh()->latestRiskScore;
        $this->assertNotSame($first, $latest->id);
        $this->assertSame(30, $latest->input_features['employees']);
    }
}
