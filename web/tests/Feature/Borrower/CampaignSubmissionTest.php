<?php

namespace Tests\Feature\Borrower;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignFinancials;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Support\CreditReports;
use App\Support\FinancingGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-13: a verified borrower creates a financing request with amount, purpose, tenure and
 * contract; it enters 'submitted'. PB-14: the scoring fields are captured as structured data,
 * missing ones block submission with clear messages, and an MMA credit report can be attached.
 *
 * PB-69: the request uses the credit report on the profile (generated within 90 days) and records
 * it, instead of an optional upload.
 */
class CampaignSubmissionTest extends TestCase
{
    use GivesCreditReports, MakesKycFiles, RefreshDatabase;

    private KycDocument $report;

    private User $borrower;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Storage::fake(KycDocumentStore::DISK);

        // The financial profile (PB-58): the first applicant in the shared feature fixture.
        $this->borrower = BorrowerProfile::factory()->create([
            'monthly_income' => 40_000, 'monthly_debt_repayments' => 6_000, 'employment_years' => 7,
            'housing' => 'own_with_home_loan', 'open_credit_lines' => 3, 'late_payments_2y' => 1, 'public_records' => 0,
        ])->user;
        $this->borrower->forceFill(['status' => 'verified', 'kyc_reviewed_at' => now()])->save();
        $this->report = $this->giveCreditReport($this->borrower);
    }

    /**
     * PB-61: the business figures an SME request carried. Since PB-62 they come from the verified
     * business profile, and the form ignores them (RiskDisplayTest checks that).
     */
    public const BUSINESS = [
        'monthly_profit' => '20000',
        'revenue_latest_year' => '900000',
        'revenue_previous_year' => '800000',
        'monthly_business_commitments' => '2000',
    ];

    /**
     * A complete, valid conventional request from an SME. The financial information comes from
     * the borrower's profile since PB-58, not from this form.
     *
     * @return array<string, mixed>
     */
    public static function validInput(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Second delivery van for Malé routes',
            'purpose' => 'growth',
            'description' => 'A second refrigerated van so we can deliver fish to hotels twice a day.',
            'business_background' => 'Family fish wholesaler, trading since 2015.',
            'amount_requested' => '120000',
            'tenure_months' => '36',
            'contract_type' => 'conventional',
            'interest_rate_percent' => '8.5',
        ], $overrides);
    }

    private function submit(array $input, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->borrower)
            ->from('/borrower/campaigns/create')
            ->post('/borrower/campaigns', $input);
    }

    // ---- Who may submit (PB-13: only verified borrowers) ---------------------------------

    public function test_a_verified_borrower_submits_a_request_that_enters_the_submitted_state(): void
    {
        $response = $this->submit(self::validInput());

        $campaign = Campaign::sole();
        $response->assertRedirect("/borrower/campaigns/{$campaign->id}")
            ->assertSessionHas('status', 'Your request has been submitted. An administrator will review it before it is shown to investors.');

        $this->assertSame('submitted', $campaign->status);
        $this->assertTrue($campaign->submitted_at->equalTo(now()));
        $this->assertSame($this->borrower->id, $campaign->borrower_id);
        $this->assertSame('120000.00', $campaign->amount_requested);
        $this->assertSame(36, $campaign->tenure_months);
        $this->assertSame('growth', $campaign->purpose);
        $this->assertSame('8.50', $campaign->interest_rate_percent);
        $this->assertNull($campaign->funding_deadline);
        $this->assertNull($campaign->approved_at);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function blockedStatuses(): array
    {
        return [
            'pending verification' => ['pending_verification'],
            'rejected' => ['rejected'],
        ];
    }

    public function test_a_suspended_borrower_is_signed_out_before_reaching_the_form(): void
    {
        // PB-43: a suspended account is signed out on its next request (EndSuspendedSessions).
        $this->borrower->forceFill(['status' => 'suspended'])->save();

        $this->submit(self::validInput())->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(0, Campaign::count());
        $this->actingAs($this->borrower)->get('/borrower/campaigns/create')->assertRedirect('/login');
    }

    #[DataProvider('blockedStatuses')]
    public function test_a_borrower_who_is_not_verified_cannot_submit(string $status): void
    {
        $this->borrower->forceFill(['status' => $status])->save();

        $this->submit(self::validInput())->assertForbidden();

        $this->assertSame(0, Campaign::count());
    }

    #[DataProvider('blockedStatuses')]
    public function test_a_borrower_who_is_not_verified_sees_why_instead_of_the_form(string $status): void
    {
        $this->borrower->forceFill(['status' => $status])->save();

        $this->actingAs($this->borrower)->get('/borrower/campaigns/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Borrower/Campaigns/Create')
                ->where('canSubmit', false)
                ->where('blocked.state', FinancingGate::NOT_VERIFIED)
                ->where('blocked.action.href', route($this->borrower->portalPrefix().'.onboarding'))
            );
    }

    public function test_accounts_without_borrowing_cannot_open_or_post_to_the_financing_routes(): void
    {
        // ACCOUNTS-1: an Individual who only invests sees "Apply for financing" on the pages and
        // is refused on the form; an administrator is refused everywhere.
        $investor = User::factory()->investor()->verified()->create();
        $this->actingAs($investor)->get('/borrower/campaigns/create')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Individual/SideLocked')->where('side', 'borrow'));
        $this->actingAs($investor)->post('/borrower/campaigns', self::validInput())->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/borrower/campaigns')->assertForbidden();
        $this->actingAs($admin)->get('/borrower/campaigns/create')->assertForbidden();
        $this->actingAs($admin)->post('/borrower/campaigns', self::validInput())->assertForbidden();

        $this->assertSame(0, Campaign::count());
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/borrower/campaigns/create')->assertRedirect('/login');
        $this->post('/borrower/campaigns', self::validInput())->assertRedirect('/login');
    }

    // ---- The form (PB-13) ------------------------------------------------------------------

    public function test_the_form_offers_the_four_purposes_and_shows_the_financial_profile_read_only(): void
    {
        $this->actingAs($this->borrower)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Borrower/Campaigns/Create')
                ->where('canSubmit', true)
                ->where('purposes', [
                    ['value' => 'start_up', 'label' => 'Start-up'],
                    ['value' => 'growth', 'label' => 'Growth'],
                    ['value' => 'education', 'label' => 'Education'],
                    ['value' => 'personal', 'label' => 'Personal'],
                ])
                ->has('tenures', count(Campaign::TENURES))
                ->where('finances.0', ['label' => 'Monthly income', 'value' => 'MVR 40,000.00', 'mono' => true])
                ->where('finances.1.value', 'MVR 480,000.00')
                ->has('creditHistory', 3)
                ->where('financesUrl', route('borrower.kyc.edit', 'finances').'?return_to=%2Fborrower%2Fcampaigns%2Fcreate')
                ->where('limits.minAmount', Campaign::MIN_AMOUNT)
                ->where('limits.maxAmount', Campaign::MAX_AMOUNT)
            );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function purposes(): array
    {
        return ['start-up' => ['start_up'], 'growth' => ['growth'], 'education' => ['education'], 'personal' => ['personal']];
    }

    #[DataProvider('purposes')]
    public function test_each_purpose_can_be_chosen(string $purpose): void
    {
        $this->submit(self::validInput(['purpose' => $purpose]))->assertSessionHasNoErrors();

        $this->assertSame($purpose, Campaign::sole()->purpose);
    }

    // ---- Conventional or Shariah-compliant (PB-13) ----------------------------------------

    public function test_a_murabahah_request_stores_markup_and_asset_and_no_rate(): void
    {
        $this->submit(self::validInput([
            'contract_type' => 'murabahah',
            'interest_rate_percent' => null,
            'markup_amount' => '9000',
            'asset_description' => 'Refrigerated delivery van',
        ]))->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertTrue($campaign->isShariah());
        $this->assertSame('9000.00', $campaign->markup_amount);
        $this->assertSame('Refrigerated delivery van', $campaign->asset_description);
        $this->assertNull($campaign->interest_rate_percent);
        $this->assertNull($campaign->investor_profit_share_percent);
    }

    public function test_a_mudarabah_request_stores_the_profit_share_and_no_rate(): void
    {
        $this->submit(self::validInput([
            'contract_type' => 'mudarabah',
            'interest_rate_percent' => null,
            'investor_profit_share_percent' => '60',
        ]))->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertTrue($campaign->isShariah());
        $this->assertSame('60.00', $campaign->investor_profit_share_percent);
        $this->assertNull($campaign->interest_rate_percent);
        $this->assertNull($campaign->markup_amount);
    }

    /**
     * A Shariah request that also carries an interest rate is refused by validation, before
     * the database CHECK would refuse it.
     *
     * @return array<string, array{0: array<string, string>}>
     */
    public static function shariahWithARate(): array
    {
        return [
            'murabahah with a rate' => [['contract_type' => 'murabahah', 'markup_amount' => '9000', 'asset_description' => 'Delivery van', 'interest_rate_percent' => '5']],
            'mudarabah with a rate' => [['contract_type' => 'mudarabah', 'investor_profit_share_percent' => '60', 'interest_rate_percent' => '5']],
            'mudarabah with a 0% rate' => [['contract_type' => 'mudarabah', 'investor_profit_share_percent' => '60', 'interest_rate_percent' => '0']],
        ];
    }

    #[DataProvider('shariahWithARate')]
    public function test_a_shariah_request_with_any_rate_is_refused(array $overrides): void
    {
        $this->submit(self::validInput($overrides))
            ->assertSessionHasErrors(['interest_rate_percent' => 'Only a conventional request can carry a rate. Remove it for a Murabahah or Mudarabah contract.']);

        $this->assertSame(0, Campaign::count());
    }

    public function test_other_contracts_terms_are_refused_on_a_conventional_request(): void
    {
        $this->submit(self::validInput(['markup_amount' => '9000', 'asset_description' => 'Van', 'investor_profit_share_percent' => '60']))
            ->assertSessionHasErrors([
                'markup_amount' => 'A markup only applies to a Murabahah contract.',
                'asset_description' => 'An asset description only applies to a Murabahah contract.',
                'investor_profit_share_percent' => 'A profit share only applies to a Mudarabah contract.',
            ]);
    }

    // ---- Validation of every input (blank, invalid, valid) ----------------------------------

    /**
     * [field overrides, field, expected message]. Blank and invalid cases for each input.
     *
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidInputs(): array
    {
        return [
            // PB-13: the request
            'title blank' => [['title' => ''], 'title', 'Give your request a title.'],
            'title too short' => [['title' => 'Van'], 'title', 'Make the title at least 5 characters.'],
            'title too long' => [['title' => str_repeat('a', 151)], 'title', 'Keep the title to 150 characters or fewer.'],
            'purpose blank' => [['purpose' => ''], 'purpose', 'Choose what the financing is for.'],
            'purpose not offered' => [['purpose' => 'holiday'], 'purpose', 'Choose what the financing is for from the list.'],
            'description blank' => [['description' => ''], 'description', 'Describe what the money will be used for.'],
            'description too short' => [['description' => 'A van.'], 'description', 'Write at least 30 characters so investors understand the request.'],
            'background too long' => [['business_background' => str_repeat('a', 5001)], 'business_background', 'Keep the background to 5,000 characters or fewer.'],
            'amount blank' => [['amount_requested' => ''], 'amount_requested', 'Enter the amount you need.'],
            'amount not a number' => [['amount_requested' => 'lots'], 'amount_requested', 'Enter the amount as a number, like 120000.'],
            'amount with 3 decimals' => [['amount_requested' => '120000.505'], 'amount_requested', 'Enter the amount with at most 2 decimal places.'],
            'amount below the minimum' => [['amount_requested' => '9999.99'], 'amount_requested', 'The amount must be at least MVR 10,000.'],
            'amount above the maximum' => [['amount_requested' => '2000000.01'], 'amount_requested', 'The amount must be MVR 2,000,000 or less.'],
            'tenure blank' => [['tenure_months' => ''], 'tenure_months', 'Choose how many months you need to repay.'],
            'tenure not offered' => [['tenure_months' => '7'], 'tenure_months', 'Choose a tenure from the list.'],
            'tenure not a number' => [['tenure_months' => 'year'], 'tenure_months', 'Choose a tenure from the list.'],
            'contract blank' => [['contract_type' => ''], 'contract_type', 'Choose a contract type.'],
            'contract not offered' => [['contract_type' => 'ijarah'], 'contract_type', 'Choose a contract type from the list.'],

            // PB-13: contract terms
            'rate blank on conventional' => [['interest_rate_percent' => ''], 'interest_rate_percent', 'Enter the yearly interest rate you are offering.'],
            'rate negative' => [['interest_rate_percent' => '-1'], 'interest_rate_percent', 'The rate can\'t be negative.'],
            'rate above 30%' => [['interest_rate_percent' => '30.01'], 'interest_rate_percent', 'The rate must be 30% or less.'],
            'markup blank on murabahah' => [['contract_type' => 'murabahah', 'interest_rate_percent' => null, 'asset_description' => 'Delivery van'], 'markup_amount', 'Enter the fixed markup added to the asset cost.'],
            'markup above the asset cost' => [['contract_type' => 'murabahah', 'interest_rate_percent' => null, 'asset_description' => 'Delivery van', 'markup_amount' => '120000.01'], 'markup_amount', 'The markup can\'t be more than the asset cost.'],
            'asset blank on murabahah' => [['contract_type' => 'murabahah', 'interest_rate_percent' => null, 'markup_amount' => '9000'], 'asset_description', 'Describe the asset being bought, like "Refrigerated delivery van".'],
            'profit share blank on mudarabah' => [['contract_type' => 'mudarabah', 'interest_rate_percent' => null], 'investor_profit_share_percent', 'Enter the share of the profit that goes to investors.'],
            'profit share 0%' => [['contract_type' => 'mudarabah', 'interest_rate_percent' => null, 'investor_profit_share_percent' => '0'], 'investor_profit_share_percent', 'The investors\' share must be between 1% and 99%, so both sides share the profit.'],
            'profit share 100%' => [['contract_type' => 'mudarabah', 'interest_rate_percent' => null, 'investor_profit_share_percent' => '100'], 'investor_profit_share_percent', 'The investors\' share must be between 1% and 99%, so both sides share the profit.'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_an_invalid_or_missing_field_blocks_submission_with_a_clear_message(array $overrides, string $field, string $message): void
    {
        $this->submit(self::validInput($overrides))
            ->assertRedirect('/borrower/campaigns/create')
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame(0, Campaign::count());
        $this->assertSame(0, CampaignFinancials::count());
    }

    public function test_an_empty_form_reports_every_required_field_at_once(): void
    {
        $this->submit([])->assertSessionHasErrors([
            'title', 'purpose', 'description', 'amount_requested', 'tenure_months', 'contract_type',
        ]);

        $this->assertSame(0, Campaign::count());
    }

    /**
     * Boundary values that must be accepted.
     *
     * @return array<string, array{0: array<string, string>}>
     */
    public static function validBoundaries(): array
    {
        return [
            'minimum amount' => [['amount_requested' => '10000']],
            'maximum amount' => [['amount_requested' => '2000000']],
            'amount with 2 decimals' => [['amount_requested' => '120000.50']],
            'shortest tenure (3 months)' => [['tenure_months' => '3']],
            'longest tenure (60 months)' => [['tenure_months' => '60']],
            '0% rate' => [['interest_rate_percent' => '0']],
            '30% rate' => [['interest_rate_percent' => '30']],
            'no business background' => [['business_background' => '']],
            'profit share 1%' => [['contract_type' => 'mudarabah', 'interest_rate_percent' => null, 'investor_profit_share_percent' => '1']],
            'profit share 99%' => [['contract_type' => 'mudarabah', 'interest_rate_percent' => null, 'investor_profit_share_percent' => '99']],
            'markup equal to the asset cost' => [['contract_type' => 'murabahah', 'interest_rate_percent' => null, 'asset_description' => 'Delivery van', 'markup_amount' => '120000']],
        ];
    }

    #[DataProvider('validBoundaries')]
    public function test_boundary_values_are_accepted(array $overrides): void
    {
        $this->submit(self::validInput($overrides))->assertSessionHasNoErrors();

        $this->assertSame(1, Campaign::count());
    }

    // ---- Structured financial information (PB-14) ------------------------------------------

    public function test_the_request_stores_a_snapshot_of_the_financial_profile(): void
    {
        $this->submit(self::validInput())->assertSessionHasNoErrors();

        $financials = Campaign::sole()->financials;
        $this->assertSame('40000.00', $financials->monthly_income);
        $this->assertSame('6000.00', $financials->monthly_debt_repayments);
        $this->assertSame(7, $financials->employment_years);
        $this->assertSame('own_with_home_loan', $financials->housing);
        $this->assertSame(3, $financials->open_credit_lines);
        $this->assertSame(1, $financials->late_payments_2y);
        $this->assertSame(0, $financials->public_records);
    }

    public function test_financial_fields_sent_with_the_request_are_ignored(): void
    {
        $this->submit(self::validInput(['monthly_income' => '999999', 'annual_income' => '1', 'public_records' => '9']))->assertSessionHasNoErrors();

        $financials = Campaign::sole()->financials;
        $this->assertSame('40000.00', $financials->monthly_income);
        $this->assertSame(0, $financials->public_records);
    }

    public function test_a_later_profile_change_does_not_change_an_earlier_requests_snapshot(): void
    {
        $this->submit(self::validInput())->assertSessionHasNoErrors();

        $this->borrower->borrowerProfile->update(['monthly_income' => 55_000, 'late_payments_2y' => 4]);

        $financials = Campaign::sole()->financials->fresh();
        $this->assertSame('40000.00', $financials->monthly_income);
        $this->assertSame(1, $financials->late_payments_2y);
    }

    public function test_a_verified_borrower_without_a_financial_profile_must_complete_it_first(): void
    {
        $this->borrower->borrowerProfile->update(array_fill_keys(BorrowerProfile::FINANCIAL_FIELDS, null));

        $this->submit(self::validInput())->assertForbidden();
        $this->actingAs($this->borrower)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSubmit', false)
                ->where('blocked.state', FinancingGate::FINANCES_MISSING)
                ->where('blocked.action.href', route($this->borrower->portalPrefix().'.kyc.edit', 'finances'))
            );
        $this->assertSame(0, Campaign::count());
    }

    public function test_submitting_writes_an_audit_entry(): void
    {
        $this->submit(self::validInput());

        // PB-25 adds a second entry, campaign.scoring_started, for the queued score.
        $entry = AuditLog::where('action', 'campaign.submitted')->sole();
        $this->assertSame($this->borrower->id, $entry->actor_id);
        $this->assertSame(Campaign::class, $entry->subject_type);
        $this->assertSame(Campaign::sole()->id, $entry->subject_id);
        $this->assertSame('conventional', $entry->details['contract_type']);
        $this->assertSame($this->report->id, $entry->details['credit_report_id']);
    }

    // ---- The credit report on the profile (PB-69) -------------------------------------------

    public function test_tc_69_r01_a_request_records_the_profile_report_it_was_submitted_with(): void
    {
        $this->submit(self::validInput())->assertSessionHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertSame($this->report->id, $campaign->credit_report_document_id);
        $this->assertSame($this->report->id, $campaign->creditReportDocument()->id);
        // Nothing new is uploaded: the request reuses the profile's report.
        $this->assertSame(1, KycDocument::count());
        $this->assertNull($this->report->fresh()->campaign_id);
    }

    public function test_tc_69_r02_without_a_report_on_the_profile_the_form_says_upload_required(): void
    {
        $this->report->forceFill(['replaced_at' => now()])->save();

        $this->actingAs($this->borrower)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSubmit', false)
                ->where('blocked.state', FinancingGate::CREDIT_REPORT_MISSING)
                ->where('blocked.action.label', 'Upload your credit report')
                ->where('blocked.action.href', route('borrower.kyc.edit', 'documents')));
        $this->submit(self::validInput())->assertForbidden();
        $this->assertSame(0, Campaign::count());
    }

    #[DataProvider('reportAges')]
    public function test_tc_69_r03_a_report_must_be_generated_within_90_days_of_submission(int $daysOld, bool $usable): void
    {
        $this->report->creditReportCheck->forceFill(['generated_on' => now()->subDays($daysOld)->toDateString()])->save();

        $response = $this->submit(self::validInput());

        if ($usable) {
            $response->assertSessionHasNoErrors();
            $this->assertSame(1, Campaign::count());
        } else {
            $response->assertForbidden();
            $this->assertSame(0, Campaign::count());
            $this->actingAs($this->borrower)->get('/borrower/campaigns/create')
                ->assertInertia(fn (Assert $page) => $page
                    ->where('canSubmit', false)
                    ->where('blocked.message', fn (string $reason) => str_starts_with($reason, 'Upload a recent credit report.')));
        }
    }

    /** @return array<string, array{int, bool}> */
    public static function reportAges(): array
    {
        return ['generated today' => [0, true], '89 days before' => [89, true], '90 days before' => [90, true], '91 days before' => [91, false], 'a year before' => [365, false]];
    }

    public function test_tc_69_r04_a_new_report_waiting_for_an_administrator_blocks_with_its_own_message(): void
    {
        $this->report->creditReportCheck->forceFill(['generated_on' => now()->subDays(120)->toDateString()])->save();
        $update = $this->borrower->kycUpdates()->forceCreate(['kind' => 'update', 'submitted_at' => now()]);
        KycDocument::factory()->ofType(KycDocument::TYPE_CREDIT_REPORT)->for($this->borrower)->create(['kyc_update_id' => $update->id]);

        $this->actingAs($this->borrower)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page->where('canSubmit', false)->where('blocked.message', CreditReports::WAITING_MESSAGE));
    }

    public function test_tc_69_r05_the_form_shows_the_report_it_will_use_with_its_generated_date(): void
    {
        $this->actingAs($this->borrower)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('canSubmit', true)
                ->where('creditReport.document.id', $this->report->id)
                ->where('creditReport.generatedOn', now()->toDateString()));
    }

    public function test_tc_69_r06_a_credit_report_sent_with_the_form_is_ignored(): void
    {
        $this->submit(self::validInput(['credit_report' => $this->pdfFile('report.pdf')]))->assertSessionHasNoErrors();

        $this->assertSame(1, KycDocument::count());
        $this->assertSame([], Storage::disk(KycDocumentStore::DISK)->allFiles());
    }

    public function test_a_failure_part_way_saves_nothing_and_leaves_no_file_behind(): void
    {
        // Make the audit write (the last step) fail.
        Event::listen('eloquent.creating: '.AuditLog::class, fn () => throw new RuntimeException('Audit log unavailable'));

        $this->withoutExceptionHandling();
        try {
            $this->submit(self::validInput());
            $this->fail('The submission should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('Audit log unavailable', $e->getMessage());
        }

        $this->assertSame(0, Campaign::count());
        $this->assertSame(0, CampaignFinancials::count());
        // Only the profile's report, untouched.
        $this->assertSame(1, KycDocument::count());
        $this->assertSame([], Storage::disk(KycDocumentStore::DISK)->allFiles());
    }

    // ---- Seeing your own requests ----------------------------------------------------------

    public function test_the_list_shows_only_the_borrowers_own_requests(): void
    {
        $own = Campaign::factory()->submitted()->for($this->borrower, 'borrower')->create(['title' => 'My delivery van']);
        Campaign::factory()->submitted()->create(['title' => 'Someone else\'s request']);

        $this->actingAs($this->borrower)->get('/borrower/campaigns')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Borrower/Campaigns/Index')
                ->has('campaigns', 1)
                ->where('campaigns.0.id', $own->id)
                ->where('campaigns.0.status', 'submitted')
                ->where('canCreate', true)
            );
    }

    public function test_a_borrower_can_open_their_own_request_with_its_financial_information(): void
    {
        $campaign = Campaign::factory()->submitted()->for($this->borrower, 'borrower')->create();

        $this->actingAs($this->borrower)->get("/borrower/campaigns/{$campaign->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Borrower/Campaigns/Show')
                ->where('campaign.id', $campaign->id)
                ->where('campaign.status', 'submitted')
                ->has('finances', 5)
                ->has('creditHistory', 3)
                ->where('creditReport', null)
            );
    }

    public function test_another_borrowers_request_is_not_found(): void
    {
        $campaign = Campaign::factory()->submitted()->create();

        $this->actingAs($this->borrower)->get("/borrower/campaigns/{$campaign->id}")->assertNotFound();
    }

    public function test_the_portal_home_counts_the_borrowers_requests(): void
    {
        $this->actingAs($this->borrower)->get('/borrower')
            ->assertInertia(fn (Assert $page) => $page->where('dashboard.requestCount', 0));

        Campaign::factory()->submitted()->for($this->borrower, 'borrower')->create();

        $this->actingAs($this->borrower)->get('/borrower')
            ->assertInertia(fn (Assert $page) => $page->where('dashboard.requestCount', 1));
    }
}
