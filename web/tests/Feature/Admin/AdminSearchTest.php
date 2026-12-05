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
 * people by name, email or business name. Administrators only.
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
        return $this->actingAs($as ?? $this->admin)->get('/admin/search?q='.urlencode($q));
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
            [User::where('id', $applicant->id)->value('ref'), "/admin/verifications/{$applicant->id}"],
            [$campaign->ref, "/admin/campaigns/{$campaign->id}"],
            [Pledge::first()->ref, "/admin/campaigns/{$campaign->id}"],
            [RepaymentSchedule::first()->ref, "/admin/campaigns/{$campaign->id}"],
            [$report->ref, "/admin/reports/{$report->id}"],
            [$update->ref, "/admin/kyc-updates/{$update->id}"],
            [VerificationDecision::sole()->ref, "/admin/verifications/{$applicant->id}"],
            [$note->ref, "/admin/campaigns/{$campaign->id}#reviewer-notes"],
        ];
        foreach ($pages as [$ref, $url]) {
            $this->search($ref)->assertRedirect($url);
        }

        // A transfer and an audit entry have no page of their own yet: shown on the search page.
        $transfer = WalletTransaction::where('type', WalletTransaction::TOP_UP)->orderByDesc('id')->value('transfer_ref');
        $this->search($transfer)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Search')
            ->has('results', 1)->where('results.0.ref', $transfer)->where('results.0.type', 'Wallet transaction')
            ->where('results.0.title', 'Top-up of MVR 2,000.00')->where('results.0.url', null));
        $entry = AuditLog::where('action', 'user.verified')->sole();
        $this->search($entry->ref)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('results.0.ref', $entry->ref)->where('results.0.title', 'user.verified')
            ->where('results.0.detail', fn ($detail) => str_contains($detail, $entry->subject_ref)));
    }

    public function test_tc_68_s02_a_reference_is_found_however_it_is_typed(): void
    {
        $campaign = Campaign::factory()->submitted()->create();
        $sloppy = strtolower(str_replace('-', ' ', $campaign->ref));

        $this->search("  {$sloppy} ")->assertRedirect("/admin/campaigns/{$campaign->id}");
    }

    public function test_tc_68_s03_an_unknown_reference_says_nothing_matches(): void
    {
        $this->search('CMP-ZZZZZZ')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Search')
            ->where('query', 'CMP-ZZZZZZ')->has('results', 0));
    }

    public function test_tc_68_s04_a_name_or_email_opens_the_only_match_or_lists_them(): void
    {
        $aishath = User::factory()->individual()->create(['name' => 'Aishath Nuha', 'email' => 'nuha@example.com']);
        User::factory()->individual()->create(['name' => 'Aishath Rasheed', 'email' => 'rasheed@example.com']);

        $this->search('nuha@example.com')->assertRedirect("/admin/verifications/{$aishath->id}");
        $this->search('aishath')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('results', 2)->where('results.0.type', 'User')->where('results.0.ref', fn ($ref) => str_starts_with($ref, 'USR-')));
        $this->search('nobody-like-this')->assertOk()->assertInertia(fn (Assert $page) => $page->has('results', 0));
        $this->search('')->assertOk()->assertInertia(fn (Assert $page) => $page->where('query', '')->has('results', 0));
    }

    public function test_tc_68_s05_only_administrators_can_search(): void
    {
        $campaign = Campaign::factory()->submitted()->create();

        $this->get('/admin/search?q='.$campaign->ref)->assertRedirect('/login');
        foreach (['individual', 'sme', 'investor', 'borrower'] as $state) {
            $this->search($campaign->ref, User::factory()->{$state}()->verified()->create())->assertForbidden();
        }
    }
}
