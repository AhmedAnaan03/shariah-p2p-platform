<?php

namespace Tests\Feature\CreditReport;

use App\Models\Campaign;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Services\KycDocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\Concerns\GivesCreditReports;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-69: the credit report status in the three review queues, sortable (reports needing manual
 * review first) and filterable, with the filter in the URL like every list (PB-54).
 */
class CreditReportQueueTest extends TestCase
{
    use CreatesOnboardedUsers, GivesCreditReports, MakesKycFiles, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 06:00:00');
        Storage::fake(KycDocumentStore::DISK);
        $this->admin = User::factory()->admin()->create();
    }

    /** @return list<string> a page prop's rows, by name */
    private function names(string $url, string $prop, string $key = 'name'): array
    {
        $names = [];
        $this->actingAs($this->admin)->get($url)->assertInertia(function (Assert $page) use ($prop, $key, &$names) {
            $names = array_column($page->toArray()['props'][$prop]['data'], $key);
        });

        return $names;
    }

    public function test_tc_69_q01_the_verification_queue_shows_sorts_and_filters_by_credit_report(): void
    {
        foreach (['Clear SME' => CreditReportCheck::STATUS_CLEAR, 'Flagged SME' => CreditReportCheck::STATUS_REVIEW, 'Checking SME' => CreditReportCheck::STATUS_CHECKING] as $name => $status) {
            self::giveCreditReport($this->onboardedBorrower(['name' => $name], sme: true), status: $status);
        }

        $this->actingAs($this->admin)->get('/admin/verifications')->assertInertia(fn (Assert $page) => $page
            ->where('applicants.data', fn ($rows) => collect($rows)->firstWhere('name', 'Flagged SME')['credit_report']['label'] === 'Manual review needed')
            ->where('filterOptions.credit_report.0', ['value' => 'review', 'label' => 'Manual review needed']));

        $this->assertSame(['Flagged SME', 'Checking SME', 'Clear SME'], $this->names('/admin/verifications?sort=credit_report&dir=asc', 'applicants'));
        $this->assertSame(['Clear SME', 'Checking SME', 'Flagged SME'], $this->names('/admin/verifications?sort=credit_report&dir=desc', 'applicants'));
        $this->assertSame(['Flagged SME'], $this->names('/admin/verifications?credit_report=review', 'applicants'));
        // An unknown value is ignored, like every filter.
        $this->assertCount(3, $this->names('/admin/verifications?credit_report=approved', 'applicants'));
    }

    public function test_tc_69_q02_the_kyc_update_queue_shows_the_report_sent_with_an_update(): void
    {
        $withReport = KycUpdate::factory()->create(['kind' => KycUpdate::KIND_FINANCING]);
        $document = KycDocument::factory()->for($withReport->user)->ofType(KycDocument::TYPE_CREDIT_REPORT)->create();
        $document->forceFill(['kyc_update_id' => $withReport->id])->save();
        (new CreditReportCheck)->forceFill(['kyc_document_id' => $document->id, 'user_id' => $withReport->user_id, 'status' => CreditReportCheck::STATUS_REVIEW, 'attempts' => 1])->save();
        $without = KycUpdate::factory()->create();

        $this->assertSame([$withReport->ref, $without->ref], $this->names('/admin/kyc-updates?sort=credit_report&dir=asc', 'updates', 'ref'));
        $this->assertSame([$withReport->ref], $this->names('/admin/kyc-updates?credit_report=review', 'updates', 'ref'));
        $this->assertSame([$without->ref], $this->names('/admin/kyc-updates?credit_report=none', 'updates', 'ref'));
        $this->actingAs($this->admin)->get('/admin/kyc-updates')->assertInertia(fn (Assert $page) => $page
            ->where('updates.data', fn ($rows) => collect($rows)->firstWhere('ref', $without->ref)['credit_report'] === null));
    }

    public function test_tc_69_q03_the_request_queue_shows_the_report_each_request_used(): void
    {
        $requests = [];
        foreach (['Clear request' => CreditReportCheck::STATUS_CLEAR, 'Flagged request' => CreditReportCheck::STATUS_REVIEW] as $title => $status) {
            $campaign = Campaign::factory()->submitted()->create(['title' => $title]);
            $campaign->usedCreditReport()->associate(self::giveCreditReport($campaign->borrower, status: $status))->save();
            $requests[] = $campaign;
        }
        Campaign::factory()->submitted()->create(['title' => 'Older request']);

        $this->assertSame(['Flagged request', 'Clear request', 'Older request'], $this->names('/admin/campaigns?sort=credit_report&dir=asc', 'campaigns', 'title'));
        $this->assertSame(['Clear request'], $this->names('/admin/campaigns?credit_report=clear', 'campaigns', 'title'));
        $this->assertSame(['Older request'], $this->names('/admin/campaigns?credit_report=none', 'campaigns', 'title'));
        $this->actingAs($this->admin)->get('/admin/campaigns')->assertInertia(fn (Assert $page) => $page
            ->where('campaigns.data', fn ($rows) => collect($rows)->firstWhere('title', 'Older request')['credit_report']['label'] === 'No report'));
    }
}
