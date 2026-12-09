<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\RiskNote;
use App\Models\User;
use App\Models\VerificationDecision;
use App\Models\WalletTransaction;
use App\Services\BusinessReportService;
use App\Services\VerificationService;
use App\Services\WalletLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-68: the administrator's global search finds every kind of record by its reference, and
 * people by name, email or business name. PB-71: the search page is everyone's at /search now
 * (each user in their own scope); /admin/search still answers administrators, and campaigns,
 * business reports, audit entries and pages are found by text too.
 */
class AdminSearchTest extends TestCase
{
    use CreatesOnboardedUsers, MakesWallets, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('kyc');
        $this->admin = User::factory()->admin()->create(['name' => 'Aminath Admin']);
    }

    private function search(string $q, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->get('/search?q='.urlencode($q));
    }

    public function test_tc_68_s01_every_kind_of_record_is_found_by_its_reference(): void
    {
        Carbon::setTestNow('2026-11-26 10:00:00');
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000]);
        app(WalletLedger::class)->topUp($campaign->borrower, 2_000_00);
        Carbon::setTestNow('2026-12-26 10:00:00');
        $report = app(BusinessReportService::class)->submit($campaign->borrower, $campaign, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
        $note = new RiskNote;
        $note->body = 'Checked the statements.';
        $note->campaign()->associate($campaign);
        $note->author()->associate($this->admin);
        $note->save();
        $update = KycUpdate::factory()->create();
        $applicant = $this->onboardedInvestor();
        app(VerificationService::class)->approve($applicant, $this->admin);

        $pages = [
            // PB-43: a person opens their account page.
            [User::where('id', $applicant->id)->value('ref'), "/admin/users/{$applicant->id}"],
            [$campaign->ref, "/admin/campaigns/{$campaign->id}"],
            [Pledge::first()->ref, "/admin/campaigns/{$campaign->id}"],
            [RepaymentSchedule::first()->ref, "/admin/campaigns/{$campaign->id}"],
            [$report->ref, "/admin/reports/{$report->id}"],
            [$update->ref, "/admin/kyc-updates/{$update->id}"],
            [VerificationDecision::sole()->ref, "/admin/users/{$applicant->id}"],
            [$note->ref, "/admin/campaigns/{$campaign->id}#reviewer-notes"],
        ];
        foreach ($pages as [$ref, $url]) {
            $this->search($ref)->assertRedirect($url);
        }

        // A transfer has no page of its own: shown on the search page.
        $transfer = WalletTransaction::where('type', WalletTransaction::TOP_UP)->orderByDesc('id')->value('transfer_ref');
        $this->search($transfer)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Search')
            ->where('total', 1)->where('exact.ref', $transfer)->where('exact.type', 'Wallet transaction')
            ->where('exact.title', 'Top-up of MVR 2,000.00')->where('exact.amount', '2000.00')->where('exact.url', null));
        // PB-41: an audit entry opens in the audit log viewer.
        $entry = AuditLog::where('action', 'user.verified')->sole();
        $this->search($entry->ref)->assertRedirect("/admin/audit-log/{$entry->id}");
    }

    public function test_tc_68_s02_a_reference_is_found_however_it_is_typed(): void
    {
        $campaign = Campaign::factory()->submitted()->create();
        $sloppy = strtolower(str_replace('-', ' ', $campaign->ref));

        $this->search("  {$sloppy} ")->assertRedirect("/admin/campaigns/{$campaign->id}");
    }

    public function test_tc_68_s03_an_unknown_reference_says_nothing_matches(): void
    {
        $this->search('CMP-ZZZZZZ')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Search')
            ->where('query', 'CMP-ZZZZZZ')->where('total', 0)->where('exact', null));
    }

    public function test_tc_68_s04_a_name_or_email_opens_the_only_match_or_lists_them(): void
    {
        $aishath = User::factory()->individual()->create(['name' => 'Aishath Nuha', 'email' => 'nuha@example.com']);
        User::factory()->individual()->create(['name' => 'Aishath Rasheed', 'email' => 'rasheed@example.com']);

        $this->search('nuha@example.com')->assertRedirect("/admin/users/{$aishath->id}");
        $this->search('aishath')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('total', 2)->where('groups.0.label', 'Records')->has('groups.0.results', 2)
            ->where('groups.0.results.0.type', 'User')->where('groups.0.results.0.ref', fn ($ref) => str_starts_with($ref, 'USR-')));
        $this->search('nobody-like-this')->assertOk()->assertInertia(fn (Assert $page) => $page->where('total', 0));
        // An empty search page lists the portal's main pages, never past searches.
        $this->search('')->assertOk()->assertInertia(fn (Assert $page) => $page->where('query', '')->where('groups.0.key', 'pages'));
    }

    public function test_tc_68_s05_only_administrators_can_search(): void
    {
        $campaign = Campaign::factory()->submitted()->create();

        $this->get('/admin/search?q='.$campaign->ref)->assertRedirect('/login');
        foreach (['individual', 'sme', 'investor', 'borrower'] as $state) {
            $user = User::factory()->{$state}()->verified()->create();
            $this->actingAs($user)->get('/admin/search?q='.$campaign->ref)->assertForbidden();
            // PB-71: the shared search page answers them in their own scope, where it isn't theirs.
            $this->search($campaign->ref, $user)->assertOk()->assertInertia(fn (Assert $page) => $page->where('total', 0));
        }
        // PB-71: an administrator's old link still works, and opens the record.
        $this->actingAs($this->admin)->get('/admin/search?q='.$campaign->ref)->assertRedirect('/search?q='.$campaign->ref);
    }

    public function test_tc_71_a01_campaigns_reports_and_audit_entries_are_found_by_text(): void
    {
        Carbon::setTestNow('2026-11-26 10:00:00');
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000], ['title' => 'Lagoon ferry upgrade']);
        app(WalletLedger::class)->topUp($campaign->borrower, 2_000_00);
        Carbon::setTestNow('2026-12-26 10:00:00');
        $report = app(BusinessReportService::class)->submit($campaign->borrower, $campaign, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
        $applicant = $this->onboardedInvestor();
        app(VerificationService::class)->approve($applicant, $this->admin);

        $this->search('Lagoon ferry')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('groups.0.results.0.ref', $campaign->ref)->where('groups.0.results.0.status', 'returning')->where('groups.0.results.0.amount', '10000.00')
            ->where('groups.0.results.1.ref', $report->ref)->where('groups.0.results.1.status_label', 'Awaiting review'));
        // The audit log's own words for an action.
        $entry = AuditLog::where('action', 'user.verified')->sole();
        $this->actingAs($this->admin)->postJson('/search/suggestions', ['q' => 'Account verified'])
            ->assertJsonPath('groups.0.results.0.ref', $entry->ref);
        Carbon::setTestNow();
    }

    public function test_tc_71_a02_the_admin_s_pages_are_found_by_name(): void
    {
        $this->actingAs($this->admin)->postJson('/search/suggestions', ['q' => 'shariah'])
            ->assertJsonPath('groups.0.key', 'pages')->assertJsonPath('groups.0.results.0.url', '/admin/shariah-rules');
        $this->search('audit log')->assertRedirect('/admin/audit-log');
    }
}
