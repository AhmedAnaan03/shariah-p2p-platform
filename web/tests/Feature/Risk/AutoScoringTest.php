<?php

namespace Tests\Feature\Risk;

use App\Jobs\ScoreCampaign;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Services\RiskScorer;
use App\Support\RiskFeatures;
use Database\Factories\RiskScoreFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\GivesCreditReports;
use Tests\Feature\Borrower\CampaignSubmissionTest;
use Tests\TestCase;

/**
 * PB-25: every submitted request is scored automatically, in a queued job, and the result is
 * stored with the model version. Flask is faked with Http::fake because CI doesn't run it; the
 * real round trip was run by hand (docs/report-notes/PB-24-26.md).
 */
class AutoScoringTest extends TestCase
{
    use GivesCreditReports, RefreshDatabase;

    private const FIXTURE = __DIR__.'/../../../../risk-service/tests/fixtures/feature_parity.json';

    private const SCORE_URL = 'risk-service.test/score';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
    }

    /**
     * What POST /score answers for a scored application (PB-24).
     *
     * @return array<string, mixed>
     */
    public static function flaskScore(array $overrides = []): array
    {
        return array_merge([
            'probability_of_default' => 0.2411,
            'grade' => 'E',
            'flagged' => true,
            'model_version' => '1.0.0',
            'top_factors' => RiskScoreFactory::factors(),
            'out_of_range' => [['feature' => 'term_months', 'value' => 12, 'reason' => 'The model was only trained on 36 and 60.']],
        ], $overrides);
    }

    private function fakeFlask(array $body = [], int $status = 200): void
    {
        Http::fake([self::SCORE_URL => Http::response($status === 200 ? self::flaskScore($body) : $body, $status)]);
    }

    /**
     * PB-67: an Individual with borrowing on by default, because these tests are about the
     * scoring pipeline on the LendingClub model (POST /score). An SME request goes to the
     * business-loan model; SmeScoringTest covers that route.
     */
    private function borrower(array $finances = [], string $type = 'individual'): User
    {
        $factory = $type === 'sme' ? BorrowerProfile::factory() : BorrowerProfile::factory()->individual();
        $user = $factory->state(['borrower_type' => $type] + $finances + [
            'monthly_income' => 40_000, 'monthly_debt_repayments' => 6_000, 'employment_years' => 7,
            'housing' => 'own_with_home_loan', 'open_credit_lines' => 3, 'late_payments_2y' => 1, 'public_records' => 0,
        ])->create()->user;
        $user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now(), 'borrowing_enabled_at' => now()])->save();
        self::giveCreditReport($user);

        return $user;
    }

    private function submit(?User $borrower = null, array $input = [])
    {
        return $this->actingAs($borrower ?? $this->borrower())
            ->post('/borrower/campaigns', CampaignSubmissionTest::validInput($input));
    }

    // ---- Scored on submission --------------------------------------------------------------

    public function test_a_submitted_request_is_scored_and_the_result_stored_with_the_model_version(): void
    {
        $this->fakeFlask();

        $this->submit()->assertSessionHasNoErrors()->assertRedirect();

        $score = RiskScore::sole();
        $this->assertSame(RiskScore::STATUS_SCORED, $score->status);
        $this->assertSame('E', $score->grade);
        $this->assertSame('0.2411', $score->probability_of_default);
        $this->assertTrue($score->flagged);
        $this->assertSame('1.0.0', $score->model_version);
        $this->assertSame('purpose_group', $score->top_factors[0]['feature']);
        $this->assertSame('term_months', $score->out_of_range[0]['feature']);
        $this->assertSame(1, $score->attempts);
        $this->assertNotNull($score->scored_at);
        $this->assertSame($score->id, Campaign::sole()->currentRiskScore->id);
    }

    public function test_the_shared_secret_is_sent_in_the_header(): void
    {
        $this->fakeFlask();
        $this->submit();

        Http::assertSent(fn (Request $request) => $request->url() === 'http://risk-service.test/score'
            && $request->method() === 'POST'
            && $request->header('X-Risk-Service-Key') === ['testing-key']);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function parityApplicants(): array
    {
        $fixture = json_decode(file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
        $cases = [];
        foreach ($fixture['applicants'] as $applicant) {
            $cases[$applicant['name']] = [$applicant['application'], $applicant['expected_features']];
        }

        return $cases;
    }

    /**
     * TC-25-02: the features that actually go over the wire are the shared fixture's, so the web
     * app and the model agree on what each applicant is.
     */
    #[DataProvider('parityApplicants')]
    public function test_the_features_sent_to_flask_are_the_parity_fixtures(array $application, array $expected): void
    {
        $this->fakeFlask();
        $borrower = $this->borrower(array_intersect_key($application, array_flip(BorrowerProfile::FINANCIAL_FIELDS)));

        $this->submit($borrower, [
            'amount_requested' => $application['amount_requested'],
            'tenure_months' => (string) $application['tenure_months'],
            'purpose' => $application['purpose'],
        ])->assertSessionHasNoErrors();

        Http::assertSent(function (Request $request) use ($expected) {
            $sent = $request['features'];
            // Sent in the model's order, whatever order MySQL stored them in.
            if (array_keys($sent) !== array_keys($expected)) {
                return false;
            }
            foreach ($expected as $name => $value) {
                $same = is_string($value) ? $sent[$name] === $value : abs($sent[$name] - $value) <= 1e-9;
                if (! $same) {
                    return false;
                }
            }

            return true;
        });
    }

    // ---- Flask down: the submission still succeeds -----------------------------------------

    public function test_with_flask_down_the_request_is_still_submitted_and_the_score_is_pending(): void
    {
        Http::fake([self::SCORE_URL => Http::failedConnection()]);

        $this->submit()->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(Campaign::STATUS_SUBMITTED, Campaign::sole()->status);
        $score = RiskScore::sole();
        $this->assertSame(RiskScore::STATUS_PENDING, $score->status);
        $this->assertSame(1, $score->attempts);
        $this->assertStringStartsWith('The risk service could not be reached', $score->error_message);
        $this->assertNull($score->grade);
    }

    public function test_a_pending_score_is_released_back_to_the_queue_with_a_backoff(): void
    {
        Http::fake([self::SCORE_URL => Http::failedConnection()]);
        $score = RiskScore::factory()->pending()->create();

        $job = (new ScoreCampaign($score))->withFakeQueueInteractions();
        $job->handle(app(RiskScorer::class));

        $job->assertReleased(30);
        $this->assertSame(1, $score->fresh()->attempts);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function backoffs(): array
    {
        return ['after try 1' => [1, 30], 'after try 2' => [2, 120], 'after try 3' => [3, 600], 'after try 4' => [4, 1800]];
    }

    #[DataProvider('backoffs')]
    public function test_the_backoff_grows_with_each_try(int $attempts, int $seconds): void
    {
        $this->assertSame($seconds, RiskScorer::backoffFor($attempts));
    }

    public function test_after_the_last_try_the_score_is_failed_and_not_released(): void
    {
        Http::fake([self::SCORE_URL => Http::response(['error' => 'Service Unavailable'], 503)]);
        $score = RiskScore::factory()->pending()->create(['attempts' => RiskScorer::MAX_ATTEMPTS - 1]);

        $job = (new ScoreCampaign($score))->withFakeQueueInteractions();
        $job->handle(app(RiskScorer::class));

        $job->assertNotReleased();
        $this->assertSame(RiskScore::STATUS_FAILED, $score->fresh()->status);
        $this->assertSame(RiskScorer::MAX_ATTEMPTS, $score->fresh()->attempts);
    }

    public function test_a_retry_that_succeeds_stores_the_score(): void
    {
        $this->fakeFlask(['grade' => 'B', 'probability_of_default' => 0.11, 'flagged' => false]);
        $score = RiskScore::factory()->pending()->create(['attempts' => 2, 'error_message' => 'Connection refused']);

        (new ScoreCampaign($score))->withFakeQueueInteractions()->handle(app(RiskScorer::class));

        $score->refresh();
        $this->assertSame(RiskScore::STATUS_SCORED, $score->status);
        $this->assertSame('B', $score->grade);
        $this->assertSame(3, $score->attempts);
        $this->assertNull($score->error_message);
    }

    public function test_features_flask_refuses_fail_at_once_without_retrying(): void
    {
        $this->fakeFlask(['error' => 'Unprocessable Entity', 'errors' => ['dti' => ['Must be between 0 and 1000.']]], 422);
        $score = RiskScore::factory()->pending()->create();

        $job = (new ScoreCampaign($score))->withFakeQueueInteractions();
        $job->handle(app(RiskScorer::class));

        $job->assertNotReleased();
        $this->assertSame(RiskScore::STATUS_FAILED, $score->fresh()->status);
        $this->assertSame('The risk service refused the features (dti).', $score->fresh()->error_message);
    }

    /**
     * @return array<string, array{mixed, int}>
     */
    public static function badAnswers(): array
    {
        return [
            'wrong key (401)' => [['error' => 'Unauthorized'], 401],
            'server error (500)' => [['error' => 'Internal Server Error'], 500],
            'a 200 that is not a score' => [['hello' => 'world'], 200],
            'a grade that does not exist' => [['probability_of_default' => 0.2, 'grade' => 'F', 'flagged' => false, 'model_version' => '1.0.0', 'top_factors' => []], 200],
            'a probability above 1' => [['probability_of_default' => 1.2, 'grade' => 'E', 'flagged' => true, 'model_version' => '1.0.0', 'top_factors' => []], 200],
        ];
    }

    #[DataProvider('badAnswers')]
    public function test_an_answer_that_is_not_a_score_leaves_it_pending_for_a_retry(array $body, int $status): void
    {
        Http::fake([self::SCORE_URL => Http::response($body, $status)]);
        $score = RiskScore::factory()->pending()->create();

        $result = app(RiskScorer::class)->attempt($score);

        $this->assertSame(RiskScore::STATUS_PENDING, $result->status);
        $this->assertNull($result->grade);
        $this->assertNotNull($result->error_message);
    }

    public function test_without_a_configured_key_nothing_is_sent(): void
    {
        config(['services.risk.key' => null]);
        $this->fakeFlask();
        $score = RiskScore::factory()->pending()->create();

        $result = app(RiskScorer::class)->attempt($score);

        Http::assertNothingSent();
        $this->assertSame(RiskScore::STATUS_PENDING, $result->status);
        $this->assertStringContainsString('RISK_SERVICE_KEY', $result->error_message);
    }

    public function test_a_job_that_crashes_marks_its_score_failed(): void
    {
        $score = RiskScore::factory()->pending()->create();

        (new ScoreCampaign($score))->failed(new \RuntimeException('boom'));

        $this->assertSame(RiskScore::STATUS_FAILED, $score->fresh()->status);
        $this->assertSame('Scoring job failed: boom', $score->fresh()->error_message);
    }

    public function test_a_score_already_finished_is_not_sent_again(): void
    {
        $this->fakeFlask();
        $score = RiskScore::factory()->create();

        app(RiskScorer::class)->attempt($score);

        Http::assertNothingSent();
    }

    // ---- risk:rescore ---------------------------------------------------------------------------

    public function test_rescore_sync_scores_unscored_pending_and_failed_requests_and_leaves_scored_ones(): void
    {
        $this->fakeFlask(['grade' => 'C']);
        $never = Campaign::factory()->live()->create(['title' => 'Seeded before scoring']);
        $pending = RiskScore::factory()->pending()->create()->campaign;
        $failed = RiskScore::factory()->failed()->create()->campaign;
        $scored = RiskScore::factory()->grade('A')->create()->campaign;

        $this->artisan('risk:rescore', ['--sync' => true])->assertSuccessful();

        foreach ([$never, $pending, $failed] as $campaign) {
            $this->assertSame('C', $campaign->latestRiskScore()->first()->grade, $campaign->title);
        }
        $this->assertSame('A', $scored->latestRiskScore()->first()->grade);
        $this->assertSame(1, $scored->riskScores()->count());
        Http::assertSentCount(3);
    }

    public function test_rescore_without_sync_queues_the_jobs(): void
    {
        Queue::fake();
        Campaign::factory()->submitted()->create();
        RiskScore::factory()->failed()->create();

        $this->artisan('risk:rescore')->assertSuccessful();

        Queue::assertPushed(ScoreCampaign::class, 2);
    }

    public function test_rescore_one_campaign_scores_it_again_even_if_scored(): void
    {
        $this->fakeFlask(['grade' => 'D']);
        $campaign = RiskScore::factory()->grade('A')->create()->campaign;

        $this->artisan('risk:rescore', ['--campaign' => $campaign->id, '--sync' => true])->assertSuccessful();

        $this->assertSame(2, $campaign->riskScores()->count());
        $this->assertSame('D', $campaign->latestRiskScore()->first()->grade);
    }

    public function test_rescore_says_when_there_is_nothing_to_do(): void
    {
        RiskScore::factory()->create();

        $this->artisan('risk:rescore')->expectsOutputToContain('Nothing to do')->assertSuccessful();
    }

    public function test_rescore_sync_with_flask_down_keeps_them_pending(): void
    {
        Http::fake([self::SCORE_URL => Http::failedConnection()]);
        $campaign = Campaign::factory()->submitted()->create();

        $this->artisan('risk:rescore', ['--sync' => true])->assertSuccessful();

        $this->assertSame(RiskScore::STATUS_PENDING, $campaign->latestRiskScore()->first()->status);
    }

    // ---- Edited before review: rescored ---------------------------------------------------------

    public function test_a_change_to_the_scored_figures_before_review_starts_a_new_score(): void
    {
        $this->fakeFlask(['grade' => 'B']);
        $campaign = RiskScore::factory()->grade('D')->create()->campaign;

        $campaign->financials->update(['monthly_debt_repayments' => 0]);

        $this->assertSame(2, $campaign->riskScores()->count());
        $latest = $campaign->latestRiskScore()->first();
        $this->assertSame('B', $latest->grade);
        $this->assertSame(0.0, (float) $latest->input_features['dti']);
    }

    public function test_a_change_to_the_amount_before_review_starts_a_new_score(): void
    {
        $this->fakeFlask();
        $campaign = RiskScore::factory()->create()->campaign;

        $campaign->update(['amount_requested' => 90_000]);

        $this->assertSame(2, $campaign->riskScores()->count());
    }

    public function test_a_change_that_does_not_touch_the_features_does_not_rescore(): void
    {
        $this->fakeFlask();
        $campaign = RiskScore::factory()->create()->campaign;
        // The factory's score is for different figures; make it match this campaign's.
        $campaign->riskScores()->update(['input_features' => json_encode(RiskFeatures::for($campaign))]);

        $campaign->update(['title' => 'A clearer title', 'description' => 'A longer description of what the money is for.']);

        $this->assertSame(1, $campaign->riskScores()->count());
        Http::assertNothingSent();
    }

    public function test_unchanged_features_after_the_json_round_trip_do_not_rescore(): void
    {
        // MySQL's JSON column gives input_features back in another key order; that alone must
        // not count as a change, or every save would start a new score.
        $this->fakeFlask();
        $campaign = Campaign::factory()->submitted()->create();
        app(RiskScorer::class)->start($campaign);
        $this->assertNotSame(RiskFeatures::NAMES, array_keys($campaign->latestRiskScore()->first()->input_features));

        $this->assertNull(app(RiskScorer::class)->refreshIfChanged($campaign->fresh()));
        $this->assertSame(1, $campaign->riskScores()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function featureComparisons(): array
    {
        // Compared with ['term_months' => 36, 'purpose_group' => 'business', 'dti' => 15.0].
        return [
            'same, other key order' => [['dti' => 15, 'term_months' => 36, 'purpose_group' => 'business'], true],
            'a number changed' => [['term_months' => 36, 'purpose_group' => 'business', 'dti' => 15.5], false],
            'a category changed' => [['term_months' => 36, 'purpose_group' => 'personal', 'dti' => 15.0], false],
            'a feature missing' => [['term_months' => 36, 'purpose_group' => 'business'], false],
        ];
    }

    #[DataProvider('featureComparisons')]
    public function test_features_are_compared_by_name_and_value(array $stored, bool $same): void
    {
        $this->assertSame($same, RiskScorer::sameFeatures($stored, ['term_months' => 36, 'purpose_group' => 'business', 'dti' => 15.0]));
    }

    public function test_after_a_decision_a_change_is_not_rescored(): void
    {
        $this->fakeFlask();
        $score = RiskScore::factory()->create();
        $campaign = $score->campaign;
        $campaign->forceFill(['status' => Campaign::STATUS_LIVE])->save();

        $campaign->financials->update(['monthly_debt_repayments' => 0]);

        $this->assertSame(1, $campaign->riskScores()->count());
    }

    public function test_a_newer_score_closes_an_older_pending_one(): void
    {
        Http::fake([self::SCORE_URL => Http::failedConnection()]);
        $old = RiskScore::factory()->pending()->create();

        app(RiskScorer::class)->start($old->campaign, 'request changed');

        $this->assertSame(RiskScore::STATUS_FAILED, $old->fresh()->status);
        $this->assertStringStartsWith('Replaced by a newer score', $old->fresh()->error_message);
        $this->assertSame(RiskScore::STATUS_PENDING, $old->campaign->latestRiskScore()->first()->status);
    }

    // ---- Approval waits for a score; the grade never decides ---------------------------------

    private function approve(Campaign $campaign)
    {
        return $this->actingAs(User::factory()->admin()->create())
            ->from("/admin/campaigns/{$campaign->id}")
            ->post("/admin/campaigns/{$campaign->id}/decision", ['decision' => 'approve']);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function unscoredStates(): array
    {
        return ['never scored' => [null], 'pending' => ['pending'], 'failed' => ['failed']];
    }

    #[DataProvider('unscoredStates')]
    public function test_a_request_without_a_finished_score_cannot_be_approved(?string $state): void
    {
        $campaign = $state === null
            ? Campaign::factory()->submitted()->create()
            : RiskScore::factory()->{$state}()->create()->campaign;

        $this->approve($campaign)->assertSessionHasErrors(['decision' => 'This request can’t be approved until its risk score is in. If scoring failed, choose “Score again”.']);

        $this->assertSame(Campaign::STATUS_SUBMITTED, $campaign->fresh()->status);
    }

    public function test_an_older_grade_does_not_count_while_a_newer_score_is_pending(): void
    {
        $campaign = RiskScore::factory()->grade('A')->create()->campaign;
        RiskScore::factory()->pending()->for($campaign)->create();

        $this->approve($campaign)->assertSessionHasErrors('decision');
    }

    public function test_a_grade_e_request_can_still_be_approved(): void
    {
        // The grade is advisory: it never rejects a request on its own.
        $campaign = RiskScore::factory()->grade('E', 0.43, flagged: true)->create()->campaign;

        $this->approve($campaign)->assertSessionHasNoErrors();

        $this->assertSame(Campaign::STATUS_LIVE, $campaign->fresh()->status);
    }

    public function test_a_grade_e_score_alone_never_changes_a_request(): void
    {
        $this->fakeFlask(['grade' => 'E', 'probability_of_default' => 0.5, 'flagged' => true]);

        $this->submit()->assertSessionHasNoErrors();

        $this->assertSame(Campaign::STATUS_SUBMITTED, Campaign::sole()->status);
    }

    public function test_an_unscored_request_can_still_be_rejected(): void
    {
        $campaign = Campaign::factory()->submitted()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->post("/admin/campaigns/{$campaign->id}/decision", ['decision' => 'reject', 'reason' => 'The purpose is not described clearly enough.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(Campaign::STATUS_REJECTED, $campaign->fresh()->status);
    }

    // ---- Score again ---------------------------------------------------------------------------

    public function test_an_admin_can_score_a_failed_request_again(): void
    {
        $this->fakeFlask(['grade' => 'C']);
        $campaign = RiskScore::factory()->failed()->create()->campaign;

        $this->actingAs(User::factory()->admin()->create())
            ->from("/admin/campaigns/{$campaign->id}")
            ->post("/admin/campaigns/{$campaign->id}/rescore")
            ->assertRedirect("/admin/campaigns/{$campaign->id}")
            ->assertSessionHas('status');

        $this->assertSame('C', $campaign->latestRiskScore()->first()->grade);
    }

    public function test_score_again_is_admin_only(): void
    {
        $campaign = RiskScore::factory()->failed()->create()->campaign;

        foreach ([User::factory()->borrower()->verified()->create(), User::factory()->investor()->verified()->create(), $campaign->borrower] as $user) {
            $this->actingAs($user)->post("/admin/campaigns/{$campaign->id}/rescore")->assertForbidden();
        }
        $this->assertSame(1, $campaign->riskScores()->count());
    }

    public function test_score_again_leaves_a_scored_request_alone(): void
    {
        $this->fakeFlask();
        $campaign = RiskScore::factory()->create()->campaign;

        $this->actingAs(User::factory()->admin()->create())->post("/admin/campaigns/{$campaign->id}/rescore")->assertRedirect();

        $this->assertSame(1, $campaign->riskScores()->count());
        Http::assertNothingSent();
    }

    public function test_score_again_is_refused_once_the_request_has_been_decided(): void
    {
        $campaign = RiskScore::factory()->create()->campaign;
        $campaign->forceFill(['status' => Campaign::STATUS_LIVE])->save();

        $this->actingAs(User::factory()->admin()->create())->post("/admin/campaigns/{$campaign->id}/rescore")->assertStatus(409);
    }
}
