<?php

namespace Tests\Feature\Shariah;

use App\Exceptions\RepaymentRefused;
use App\Exceptions\ShariahViolation;
use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\Pledge;
use App\Models\Repayment;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\CampaignSubmissionService;
use App\Services\RepaymentService;
use App\Services\ShariahCompliance;
use App\Services\ShariahRules;
use App\Services\WalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesWallets;
use Tests\Feature\Borrower\CampaignSubmissionTest;
use Tests\TestCase;

/**
 * PB-30: the Shariah compliance engine. A Murabahah or Mudarabah is checked when it is created,
 * when an investor pledges and when the borrower pays; every refusal is written to the audit log
 * as `shariah.violation` with the stage and reason, and nothing else is written.
 */
class ComplianceEngineTest extends TestCase
{
    use GivesCreditReports, MakesWallets, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 10:00:00');
        Notification::fake();
        Storage::fake('kyc');
        $this->admin = User::factory()->admin()->create();
    }

    /** A verified borrower: an SME in $sector, or an individual when $sector is null. */
    private static function borrower(?string $sector = 'retail'): User
    {
        $profile = $sector === null
            ? BorrowerProfile::factory()->individual()->create()
            : BorrowerProfile::factory()->create(['sector' => $sector]);
        $profile->user->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        self::giveCreditReport($profile->user);

        return $profile->user;
    }

    private function rules(array $sectors, array $contracts = ['murabahah', 'mudarabah']): void
    {
        app(ShariahRules::class)->update($this->admin, $sectors, $contracts, 'Rules changed for the test.');
    }

    private function submit(User $borrower, array $terms)
    {
        return $this->actingAs($borrower)->from('/borrower/campaigns/create')->post('/borrower/campaigns', [
            ...CampaignSubmissionTest::validInput(),
            'interest_rate_percent' => null,
            ...$terms,
        ]);
    }

    private const MURABAHAH = ['contract_type' => 'murabahah', 'markup_amount' => '9000', 'asset_description' => 'Refrigerated delivery van'];

    private function pledge(User $investor, Campaign $campaign, int $mvr)
    {
        return $this->actingAs($investor)->from("/investor/campaigns/{$campaign->id}")
            ->post("/investor/campaigns/{$campaign->id}/pledges", ['amount' => $mvr]);
    }

    /** @return list<AuditLog> */
    private static function violations(): array
    {
        return AuditLog::where('action', 'shariah.violation')->orderBy('id')->get()->all();
    }

    private function assertOneViolation(string $stage, string $reason, User $actor, ?Campaign $campaign = null): AuditLog
    {
        $violations = self::violations();
        $this->assertCount(1, $violations, 'Exactly one violation logged.');
        [$entry] = $violations;
        $this->assertSame([$stage, $reason, $actor->id], [$entry->details['stage'], $entry->details['reason'], $entry->actor_id]);
        if ($campaign !== null) {
            $this->assertSame([Campaign::class, $campaign->id, $campaign->id], [$entry->subject_type, $entry->subject_id, $entry->details['campaign_id']]);
        } else {
            // At creation nothing was saved, so the borrower is the subject.
            $this->assertSame([User::class, $actor->id, null], [$entry->subject_type, $entry->subject_id, $entry->details['campaign_id']]);
        }
        $this->assertNotEmpty($entry->details['message']);

        return $entry;
    }

    // ---- Creation ---------------------------------------------------------------------------------

    public function test_tc_30_c01_a_rate_sent_with_a_murabahah_is_refused_and_logged(): void
    {
        $borrower = self::borrower();

        $this->submit($borrower, [...self::MURABAHAH, 'interest_rate_percent' => '8.5'])
            ->assertSessionHasErrors(['interest_rate_percent' => ShariahCompliance::RATE_MESSAGE]);

        $this->assertSame(0, Campaign::count());
        $entry = $this->assertOneViolation('creation', 'rate_on_shariah_contract', $borrower);
        $this->assertSame(['murabahah', 1, 'retail'], [$entry->details['contract_type'], $entry->details['shariah_rule_version'], $entry->details['sector']]);
    }

    public function test_tc_30_c02_a_contract_switched_off_is_refused_and_logged(): void
    {
        $this->rules([], ['murabahah']);
        $borrower = self::borrower();

        $this->submit($borrower, ['contract_type' => 'mudarabah', 'investor_profit_share_percent' => '60'])->assertSessionHasErrors('contract_type');

        $entry = $this->assertOneViolation('creation', 'contract_not_allowed', $borrower);
        $this->assertSame(2, $entry->details['shariah_rule_version']);
    }

    public function test_tc_30_c03_a_business_in_a_prohibited_sector_is_refused_and_logged(): void
    {
        $borrower = self::borrower('alcohol_tobacco');

        $this->submit($borrower, self::MURABAHAH)->assertSessionHasErrors('contract_type');

        $entry = $this->assertOneViolation('creation', 'prohibited_sector', $borrower);
        $this->assertSame('alcohol_tobacco', $entry->details['sector']);
    }

    public function test_tc_30_c04_a_request_breaking_two_rules_logs_both(): void
    {
        $borrower = self::borrower('gambling_adult_entertainment');

        $this->submit($borrower, [...self::MURABAHAH, 'interest_rate_percent' => '5'])->assertSessionHasErrors(['interest_rate_percent', 'contract_type']);

        $this->assertSame(['rate_on_shariah_contract', 'prohibited_sector'], array_map(fn (AuditLog $e) => $e->details['reason'], self::violations()));
    }

    public function test_tc_30_c05_compliant_requests_log_nothing(): void
    {
        $this->submit(self::borrower(), self::MURABAHAH)->assertSessionHasNoErrors();
        // A conventional request carries its rate, and a business in any sector may make one.
        $this->submit(self::borrower('alcohol_tobacco'), ['contract_type' => 'conventional', 'interest_rate_percent' => '8.5'])->assertSessionHasNoErrors();
        // An individual has no sector.
        $this->submit(self::borrower(null), self::MURABAHAH)->assertSessionHasNoErrors();

        $this->assertSame(3, Campaign::count());
        $this->assertSame([], self::violations());
    }

    public function test_tc_30_c06_shariah_mode_refusing_a_conventional_request_is_a_preference_and_not_logged(): void
    {
        $borrower = self::borrower();
        $borrower->forceFill(['shariah_mode' => true])->save();

        $this->submit($borrower, ['contract_type' => 'conventional', 'interest_rate_percent' => '8.5'])->assertSessionHasErrors('contract_type');

        $this->assertSame([], self::violations());
    }

    public function test_tc_30_c07_rules_saved_after_validation_are_refused_inside_the_submission_and_logged(): void
    {
        $borrower = self::borrower('tourism');
        $this->rules(['tourism']);

        try {
            app(CampaignSubmissionService::class)->submit($borrower, [
                ...CampaignSubmissionTest::validInput(['interest_rate_percent' => null]),
                ...self::MURABAHAH,
            ]);
            $this->fail('Refused inside the transaction.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('contract_type', $e->errors());
        }

        $this->assertSame(0, Campaign::count(), 'Nothing saved.');
        $this->assertOneViolation('creation', 'prohibited_sector', $borrower);
    }

    // ---- Pledge ---------------------------------------------------------------------------------

    public function test_tc_30_p01_a_sector_prohibited_after_approval_stops_new_pledges_and_leaves_the_rest_alone(): void
    {
        $campaign = Campaign::factory()->murabahah()->live(now()->addDays(10))->for(self::borrower('tourism'), 'borrower')->create(['amount_requested' => 10_000]);
        $earlier = $this->investor(topUpCents: 2_000_00);
        $this->pledge($earlier, $campaign, 2_000)->assertSessionHasNoErrors();

        $this->rules(['tourism']);
        $investor = $this->investor(topUpCents: 3_000_00);
        $this->pledge($investor, $campaign, 1_000)
            ->assertSessionHasErrors(['amount' => ShariahCompliance::pledgeRefusal($campaign->fresh())]);

        $this->assertSame(3_000_00, $this->balance($investor), 'Nothing taken from the wallet.');
        $this->assertSame(1, Pledge::count());
        $this->assertSame(['held', $earlier->id], [Pledge::sole()->status, Pledge::sole()->investor_id], 'The earlier pledge is unchanged.');
        $this->assertSame(Campaign::STATUS_LIVE, $campaign->fresh()->status, 'The campaign is unchanged.');
        $entry = $this->assertOneViolation('pledge', 'prohibited_sector', $investor, $campaign);
        $this->assertSame(['tourism', 2], [$entry->details['sector'], $entry->details['shariah_rule_version']]);
        $this->assertLedgerReconciles();
    }

    public function test_tc_30_p02_the_campaign_page_says_why_instead_of_the_form_and_viewing_logs_nothing(): void
    {
        $campaign = Campaign::factory()->mudarabah()->live()->for(self::borrower('tourism'), 'borrower')->create();
        $this->rules(['tourism']);

        $this->actingAs($this->investor())->get("/investor/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page->where('pledge.allowed', false)
                ->where('pledge.reason', fn (string $reason) => str_contains($reason, 'tourism and hospitality') && str_contains($reason, 'Pledges already made are unchanged')));

        $this->assertSame([], self::violations());
    }

    public function test_tc_30_p03_the_admin_review_warns_about_a_live_campaign_taking_no_new_pledges(): void
    {
        $campaign = Campaign::factory()->murabahah()->live()->for(self::borrower('tourism'), 'borrower')->create();
        $other = Campaign::factory()->murabahah()->live()->for(self::borrower('retail'), 'borrower')->create();
        $this->rules(['tourism']);

        $this->actingAs($this->admin)->get("/admin/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page->where('pledgeBlocked', ShariahCompliance::pledgeRefusal($campaign)));
        $this->actingAs($this->admin)->get("/admin/campaigns/{$other->id}")
            ->assertInertia(fn (Assert $page) => $page->where('pledgeBlocked', null));
    }

    public function test_tc_30_p04_conventional_campaigns_individuals_and_switched_off_contracts_still_take_pledges(): void
    {
        $conventional = $this->liveCampaign(contract: 'conventional');
        $conventional->borrower->borrowerProfile()->save(BorrowerProfile::factory()->make(['sector' => 'tourism']));
        $individual = Campaign::factory()->murabahah()->live()->for(self::borrower(null), 'borrower')->create();
        $switchedOff = Campaign::factory()->mudarabah()->live()->for(self::borrower('retail'), 'borrower')->create();
        // Tourism prohibited and Mudarabah switched off, both after approval.
        $this->rules(['tourism'], ['murabahah']);

        foreach ([$conventional, $individual, $switchedOff] as $campaign) {
            $this->pledge($this->investor(topUpCents: 1_000_00), $campaign, 1_000)->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Pledge::count());
        $this->assertSame([], self::violations());
    }

    // ---- Repayment --------------------------------------------------------------------------------

    public function test_tc_30_r01_a_fixed_payment_on_a_mudarabah_is_refused_and_logged(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000]);
        $row = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();

        try {
            app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $row->id);
            $this->fail('Refused.');
        } catch (RepaymentRefused $e) {
            $this->assertSame('A Mudarabah has no instalments: capital is returned through business reports.', $e->getMessage());
            $this->assertInstanceOf(ShariahViolation::class, $e->getPrevious());
        }

        $this->assertSame(0, Repayment::count());
        $this->assertOneViolation('repayment', 'mudarabah_fixed_payment', $campaign->borrower, $campaign);
    }

    public function test_tc_30_r02_a_murabahah_whose_schedule_no_longer_matches_the_agreed_markup_is_refused_and_logged(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        app(WalletLedger::class)->topUp($campaign->borrower, 5_000_00);
        $before = $this->balance($campaign->borrower);
        // Someone adds MVR 50 of markup to the last row: the schedule now charges more than agreed.
        $last = RepaymentSchedule::where('campaign_id', $campaign->id)->orderByDesc('instalment_no')->first();
        $last->forceFill(['return_due' => bcadd((string) $last->return_due, '50.00', 2)])->save();
        $first = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();

        $this->actingAs($campaign->borrower)->post("/borrower/campaigns/{$campaign->id}/repayments", ['schedule_id' => $first->id])
            ->assertSessionHas('notice', 'This payment can’t be taken: the schedule no longer matches the agreed sale price. The platform has been told.');

        $this->assertSame($before, $this->balance($campaign->borrower), 'Nothing charged.');
        $this->assertSame(0, Repayment::count());
        $entry = $this->assertOneViolation('repayment', 'markup_changed', $campaign->borrower, $campaign);
        $this->assertSame(['1000.00', '1050.00'], [$entry->details['agreed_markup'], $entry->details['scheduled_markup']]);
        $this->assertLedgerReconciles();
    }

    public function test_tc_30_r03_a_murabahah_payment_must_be_exactly_the_scheduled_capital_and_markup(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        $row = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();
        $capital = (int) round($row->capital_due * 100);
        $markup = (int) round($row->return_due * 100);

        // As scheduled: passes.
        ShariahCompliance::assertPaymentAsScheduled($campaign, $row, $capital, $markup);

        // [capital, markup] charged: a late charge added, markup taken off, capital changed.
        foreach ([[$capital, $markup + 500], [$capital, $markup - 1], [$capital + 1, $markup]] as [$c, $m]) {
            try {
                ShariahCompliance::assertPaymentAsScheduled($campaign, $row, $c, $m);
                $this->fail("Refused: {$c} + {$m}");
            } catch (ShariahViolation $e) {
                $this->assertSame(['repayment', 'payment_not_as_scheduled'], [$e->stage, $e->reason]);
            }
        }
    }

    public function test_tc_30_r04_a_late_murabahah_instalment_is_paid_as_scheduled_and_logs_nothing(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        app(WalletLedger::class)->topUp($campaign->borrower, 5_000_00);
        $row = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();
        Carbon::setTestNow($row->due_date->copy()->addDays(20));
        RepaymentService::refreshLateStatus();
        $this->assertSame('late', $row->fresh()->status);

        $repayment = app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $row->id);

        $this->assertSame([(string) $row->capital_due, (string) $row->return_due], [(string) $repayment->capital_amount, (string) $repayment->return_amount]);
        $this->assertSame([], self::violations());
    }

    public function test_tc_30_r05_conventional_repayments_are_outside_the_engine(): void
    {
        [$campaign] = $this->paidOutCampaign('conventional', 10_000, 3, [10_000]);
        app(WalletLedger::class)->topUp($campaign->borrower, 5_000_00);
        $row = RepaymentSchedule::where('campaign_id', $campaign->id)->orderBy('instalment_no')->first();

        app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $row->id);
        // Not a Murabahah, so any amount passes the per-row check.
        ShariahCompliance::assertPaymentAsScheduled($campaign, $row, 1, 1);

        $this->assertSame(1, Repayment::count());
        $this->assertSame([], self::violations());
    }
}
