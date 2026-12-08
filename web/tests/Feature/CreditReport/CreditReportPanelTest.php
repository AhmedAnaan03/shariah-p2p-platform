<?php

namespace Tests\Feature\CreditReport;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\CreditReportChecks;
use App\Services\KycDocumentStore;
use App\Support\CreditReportPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-69: the Credit report panel on the three review pages, with the status, the disclaimer,
 * the checks, the summary and the 24-month strip, and the note field's trigger.
 */
class CreditReportPanelTest extends TestCase
{
    use GivesCreditReports, MakesKycFiles, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 06:00:00');
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    /** An SME waiting for verification, with an overdue report read by the (faked) service. */
    private function smeWithReport(string $variant = 'overdue'): User
    {
        Http::fake(['risk-service.test/credit-report/parse' => Http::response(CreditReportChecksTest::fixture($variant))]);
        $user = User::factory()->sme()->submitted()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->for($user)->create(['national_id_no' => 'A990001', 'monthly_debt_repayments' => 3000]);
        app(KycDocumentStore::class)->storeInSlot($user, UploadedFile::fake()->createWithContent('SAMPLE-credit-report.pdf', '%PDF-1.7 sample'), KycDocument::TYPE_CREDIT_REPORT);

        return $user->fresh();
    }

    public function test_tc_69_e01_account_verification_shows_the_panel(): void
    {
        $user = $this->smeWithReport();

        $this->actingAs($this->admin)->get("/admin/verifications/{$user->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('creditReport.status', 'review')
                ->where('creditReport.label', 'Manual review needed')
                ->where('creditReport.tone', 'warning')
                ->where('creditReport.disclaimer', 'These checks compare the report with the application. They can’t confirm the report was issued by MMA.')
                ->where('creditReport.needsNote', true)
                ->has('creditReport.checks', 8)
                ->where('creditReport.summary.openFacilities', 2)
                ->where('creditReport.summary.totalInstalments', 'MVR 3,000.00')
                ->where('creditReport.summary.generatedOn', '30-Nov-2026')
                ->has('creditReport.summary.months', 24)
                ->where('creditReport.summary.months.23', ['label' => 'Nov 2026', 'value' => 'OK'])
                ->where('creditReport.summary.months.21', ['label' => 'Sep 2026', 'value' => 45])
                ->where('creditReport.recheckUrl', route('admin.credit-report-checks.recheck', CreditReportCheck::sole()))
                ->missing('creditReport.national_id'));
    }

    public function test_tc_69_e02_a_check_that_could_not_run_says_so(): void
    {
        $user = $this->smeWithReport();
        app(CreditReportChecks::class)->giveUp(CreditReportCheck::sole());

        $this->actingAs($this->admin)->get("/admin/verifications/{$user->id}")
            ->assertInertia(fn (Assert $page) => $page->where('creditReport.label', CreditReportPresenter::UNAVAILABLE_LABEL)->where('creditReport.needsNote', true));
    }

    public function test_tc_69_e03_a_financing_application_shows_the_report_sent_with_it(): void
    {
        Http::fake(['risk-service.test/credit-report/parse' => Http::response(CreditReportChecksTest::fixture('clean'))]);
        $user = User::factory()->investor()->verified()->create(['name' => 'Aisha Mohamed Ibrahim', 'date_of_birth' => '1990-03-12']);
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create(['national_id_no' => 'A990001']);
        $this->actingAs($user)->post('/individual/apply-for-financing', [
            'monthly_income' => '32000', 'monthly_debt_repayments' => '3000', 'employment_years' => '6', 'housing' => 'rent', 'open_credit_lines' => '2',
            'late_payments_2y' => '0', 'public_records' => '0', 'salary_slip' => $this->staged($this->pdfFile('slips.pdf'), 'salary_slip'), 'credit_report' => $this->staged($this->pdfFile('SAMPLE-credit-report.pdf'), 'credit_report'),
        ]);

        $this->actingAs($this->admin)->get('/admin/kyc-updates/'.KycUpdate::sole()->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('creditReport.label', 'No manual review needed')
                ->where('creditReport.needsNote', false)
                ->where('checksDateOfBirth', false));
    }

    public function test_tc_69_e04_a_request_shows_the_report_it_was_submitted_with_and_an_older_one_says_it_was_not_checked(): void
    {
        $campaign = Campaign::factory()->submitted()->create();
        RiskScore::factory()->for($campaign)->create();
        $campaign->usedCreditReport()->associate(self::giveCreditReport($campaign->borrower))->save();

        $this->actingAs($this->admin)->get("/admin/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page->where('creditReportPanel.label', 'No manual review needed'));

        $older = Campaign::factory()->submitted()->create();
        app(KycDocumentStore::class)->store($older->borrower, $this->pdfFile('mma.pdf'), KycDocument::TYPE_CREDIT_REPORT, $older);
        $this->actingAs($this->admin)->get("/admin/campaigns/{$older->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('creditReportPanel.label', CreditReportPresenter::NOT_CHECKED_LABEL)
                ->where('creditReportPanel.recheckUrl', null)
                ->where('creditReportPanel.needsNote', false));
    }

    public function test_tc_69_e05_the_strip_takes_the_worst_month_across_facilities_oldest_first(): void
    {
        $ok = array_fill(0, 24, 'OK');
        $months = CreditReportPresenter::months(CarbonImmutable::parse('2026-11-30'), [
            ['days_past_due' => ['OK', 30, ...array_fill(0, 22, 'OK')]],
            ['days_past_due' => ['OK', 60, ...array_fill(0, 21, 'OK'), null]],
            ['days_past_due' => $ok],
        ]);

        $this->assertSame(['label' => 'Dec 2024', 'value' => 'OK'], $months[0]);
        $this->assertSame(['label' => 'Oct 2026', 'value' => 60], $months[22]);
        $this->assertSame(['label' => 'Nov 2026', 'value' => 'OK'], $months[23]);
        $this->assertSame(null, CreditReportPresenter::months(CarbonImmutable::parse('2026-11-30'), [['days_past_due' => array_fill(0, 24, null)]])[0]['value']);
    }
}
