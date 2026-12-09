<?php

namespace Tests\Feature\Search;

use App\Models\AuditLog;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\VerificationDecision;
use App\Models\WalletTransaction;
use App\Services\BusinessReportService;
use App\Services\VerificationService;
use App\Services\WalletLedger;
use App\Support\Reference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-71: what the global search lets each user find. The rule under test: a record is found only
 * if the page it links to would show it to this user, in the palette (POST /search/suggestions)
 * and on the search page (GET /search) alike.
 *
 * The cast: user A, an investor with a pledge on campaign X. Borrower B, an individual named
 * "Hawwa Secretname", owns campaign Y (paid out, a Mudarabah with schedule rows and a business
 * report, funded by two other investors) and request Z (waiting for review), and has a KYC update.
 * Campaign X belongs to someone else and is paid out too.
 */
class SearchScopeTest extends TestCase
{
    use CreatesOnboardedUsers, MakesWallets, RefreshDatabase;

    private User $a;

    private User $b;

    private Campaign $x;

    private Campaign $y;

    private Campaign $z;

    private BusinessReport $reportY;

    private BusinessReport $reportX;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('kyc');
        Carbon::setTestNow('2026-11-26 10:00:00');

        $this->b = User::factory()->borrower()->verified()->create(['name' => 'Hawwa Secretname']);
        [$this->y] = $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000], ['borrower_id' => $this->b->id, 'title' => 'Reef boat repairs']);
        [$this->x, [$this->a]] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000], ['title' => 'Guesthouse kitchen']);
        $this->z = Campaign::factory()->submitted()->create(['borrower_id' => $this->b->id, 'title' => 'Second bakery oven']);
        KycUpdate::factory()->create(['user_id' => $this->b->id]);

        Carbon::setTestNow('2026-12-26 10:00:00');
        foreach ([$this->y, $this->x] as $campaign) {
            app(WalletLedger::class)->topUp($campaign->borrower, 2_000_00);
        }
        $this->reportY = app(BusinessReportService::class)->submit($this->b, $this->y, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
        $this->reportX = app(BusinessReportService::class)->submit($this->x->borrower, $this->x, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function suggest(User $as, string $q): TestResponse
    {
        return $this->actingAs($as)->postJson('/search/suggestions', ['q' => $q])->assertOk();
    }

    /** Every result's reference in a suggestions answer. */
    private function refs(TestResponse $response): array
    {
        return collect($response->json('groups'))->flatMap(fn ($group) => array_column($group['results'], 'ref'))->filter()->values()->all();
    }

    private function assertFindsNothing(User $as, string $q): void
    {
        $palette = $this->suggest($as, $q);
        $this->assertSame([], $this->refs($palette), "{$q} must find nothing in the palette.");
        $this->assertNull($palette->json('exact'), "{$q} must not be an exact match.");

        $this->actingAs($as)->get('/search?q='.urlencode($q))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Search')->where('total', 0));
    }

    public function test_tc_71_s01_user_a_finds_nothing_by_b_s_exact_references(): void
    {
        $applicant = $this->onboardedInvestor();
        app(VerificationService::class)->approve($applicant, User::factory()->admin()->create());
        $othersPledge = Pledge::where('campaign_id', $this->y->id)->first();

        $refs = [
            'PLG' => $othersPledge->ref,
            // B's pay-out and another investor's pledge, both transfers in other wallets.
            'TXN (pay-out)' => WalletTransaction::where('type', WalletTransaction::DISBURSEMENT)->whereIn('wallet_account_id', fn ($q) => $q->select('id')->from('wallet_accounts')->where('user_id', $this->b->id))->value('transfer_ref'),
            'TXN (pledge)' => WalletTransaction::where('pledge_id', $othersPledge->id)->value('transfer_ref'),
            'CMP (waiting)' => $this->z->ref,
            'CMP (paid out)' => $this->y->ref,
            'KYC' => KycUpdate::where('user_id', $this->b->id)->value('ref'),
            'VER' => VerificationDecision::sole()->ref,
            'INS' => RepaymentSchedule::where('campaign_id', $this->y->id)->value('ref'),
            'RPT' => $this->reportY->ref,
            'USR' => $this->b->ref,
        ];

        $admin = User::factory()->admin()->create();
        foreach ($refs as $kind => $ref) {
            $this->assertTrue(Reference::isValid($ref), "{$kind} must be a real reference.");
            // The control: the record exists and the administrator finds it.
            $this->suggest($admin, $ref)->assertJsonPath('exact.ref', $ref);
            $this->assertFindsNothing($this->a, $ref);
        }
    }

    public function test_tc_71_s02_a_pledge_on_x_never_reaches_y_or_x_s_borrower_side_records(): void
    {
        // A's own pledge on X is found, and opens X's page.
        $own = Pledge::where('investor_id', $this->a->id)->sole();
        $this->suggest($this->a, $own->ref)
            ->assertJsonPath('exact.ref', $own->ref)
            ->assertJsonPath('exact.url', "/investor/campaigns/{$this->x->id}");

        // Y's schedule rows and report: never (A didn't pledge to Y).
        foreach (RepaymentSchedule::where('campaign_id', $this->y->id)->pluck('ref') as $ref) {
            $this->assertFindsNothing($this->a, $ref);
        }
        $this->assertFindsNothing($this->a, $this->reportY->ref);

        // X's schedule rows and report carry references only on the borrower's own pages (PB-68:
        // an investor's view of the schedule has none), so they aren't found through the pledge.
        $this->assertFindsNothing($this->a, RepaymentSchedule::where('campaign_id', $this->x->id)->value('ref'));
        $this->assertFindsNothing($this->a, $this->reportX->ref);

        // Nor anything of B's by text.
        foreach (['Reef boat', 'Second bakery', 'Hawwa', 'Secretname'] as $text) {
            $this->assertFindsNothing($this->a, $text);
        }
    }

    public function test_tc_71_s03_the_borrower_finds_their_own_records_by_reference(): void
    {
        $row = RepaymentSchedule::where('campaign_id', $this->y->id)->orderBy('instalment_no')->first();

        $this->suggest($this->b, $this->y->ref)->assertJsonPath('exact.url', "/borrower/campaigns/{$this->y->id}");
        $this->suggest($this->b, $this->z->ref)->assertJsonPath('exact.type', 'Financing request');
        $this->suggest($this->b, $row->ref)
            ->assertJsonPath('exact.title', 'Planned capital return 1 of Reef boat repairs')
            ->assertJsonPath('exact.url', "/borrower/campaigns/{$this->y->id}#schedule");
        $this->suggest($this->b, $this->reportY->ref)->assertJsonPath('exact.status', 'submitted');
        // B's verification hasn't been decided here, but a KYC update is theirs once verified.
        $this->suggest($this->b, KycUpdate::where('user_id', $this->b->id)->value('ref'))->assertJsonPath('exact.url', '/individual/kyc');
        // A's pledge is A's.
        $this->assertFindsNothing($this->b, Pledge::where('investor_id', $this->a->id)->value('ref'));
    }

    public function test_tc_71_s04_individual_borrower_names_are_never_returned_to_non_admins(): void
    {
        $hidden = User::factory()->borrower()->verified()->create(['name' => 'Mariyam Hiddenname']);
        $this->liveCampaign(20_000)->forceFill(['borrower_id' => $hidden->id, 'title' => 'Fishing nets for the season'])->save();

        // By name: nothing anywhere.
        $this->assertFindsNothing($this->a, 'Mariyam');
        $this->assertFindsNothing($this->a, 'Hiddenname');

        // By title: the marketplace result, shown as "Individual borrower" and never named.
        $palette = $this->suggest($this->a, 'Fishing nets');
        $palette->assertJsonPath('groups.0.key', 'marketplace')
            ->assertJsonPath('groups.0.results.0.detail', 'Individual borrower · Conventional')
            ->assertJsonPath('groups.0.results.0.ref', null);
        $this->assertStringNotContainsString('Mariyam', $palette->getContent());
        $this->assertStringNotContainsString('Hiddenname', $palette->getContent());

        // The search page: its only match opens the campaign; with another match both are listed,
        // still without the name.
        $this->actingAs($this->a)->get('/search?q=Fishing+nets')->assertRedirect('/investor/campaigns/'.Campaign::where('title', 'Fishing nets for the season')->value('id'));
        $this->liveCampaign(20_000)->forceFill(['title' => 'Fishing boat engine'])->save();
        $page = $this->actingAs($this->a)->get('/search?q=Fishing')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Search')->where('total', 2));
        $this->assertStringNotContainsString('Hiddenname', $page->getContent());
    }

    public function test_tc_71_s05_the_marketplace_follows_its_own_rules(): void
    {
        $shariah = User::factory()->investor()->verified()->shariahMode()->create();
        $this->liveCampaign(20_000, contract: 'conventional')->forceFill(['title' => 'Harbour crane conventional'])->save();
        $this->liveCampaign(20_000, contract: 'murabahah')->forceFill(['title' => 'Harbour crane murabahah'])->save();
        $own = $this->liveCampaign(20_000)->forceFill(['title' => 'Harbour crane of my own'])->save();
        $mixed = User::factory()->investorAndBorrower()->verified()->create();
        Campaign::where('title', 'Harbour crane of my own')->update(['borrower_id' => $mixed->id]);

        $titles = fn (User $as) => collect($this->suggest($as, 'Harbour crane')->json('groups'))->firstWhere('key', 'marketplace')['results'] ?? [];

        // Shariah mode: only the Murabahah.
        $this->assertSame(['Harbour crane murabahah'], array_column($titles($shariah), 'title'));
        // Their own campaign is never in their marketplace (it is in their records instead).
        $this->assertNotContains('Harbour crane of my own', array_column($titles($mixed), 'title'));
        $this->assertCount(2, $titles($mixed));
    }

    public function test_tc_71_s06_smes_never_get_investing_results(): void
    {
        $sme = User::factory()->sme()->verified()->create();
        $this->liveCampaign(20_000)->forceFill(['title' => 'Island cold store'])->save();

        $palette = $this->suggest($sme, 'Island cold store');
        $this->assertNotContains('marketplace', array_column($palette->json('groups'), 'key'));
        foreach (['marketplace', 'investments', 'start investing'] as $page) {
            $this->assertSame([], $this->suggest($sme, $page)->json('groups'), "An SME has no {$page} page.");
        }
        $this->assertFindsNothing($sme, Pledge::where('investor_id', $this->a->id)->value('ref'));
    }

    public function test_tc_71_s07_an_unverified_user_sees_only_what_their_status_allows(): void
    {
        $new = $this->onboardedInvestor(['name' => 'New Person']);
        $pages = fn (string $q) => array_column(collect($this->suggest($new, $q)->json('groups'))->firstWhere('key', 'pages')['results'] ?? [], 'title');

        $this->assertSame(['Account setup'], $pages('setup'));
        $this->assertSame([], $pages('update kyc'));
        $this->assertSame(['Start investing'], $pages('invest'));
        $this->liveCampaign(20_000)->forceFill(['title' => 'Lagoon solar panels'])->save();
        $this->assertSame([], $this->suggest($new, 'Lagoon solar')->json('groups'));

        // Their own documents are theirs to find, by type or file name, opening the setup step.
        $this->suggest($new, 'national ID')->assertJsonPath('groups.0.results.0.type', 'Document')
            ->assertJsonPath('groups.0.results.0.url', '/individual/onboarding/documents');
    }

    public function test_tc_71_s08_a_suspended_user_is_signed_out_rather_than_answered(): void
    {
        $this->a->forceFill(['status' => 'suspended', 'status_before_suspension' => 'verified'])->save();

        $this->actingAs($this->a)->postJson('/search/suggestions', ['q' => Pledge::where('investor_id', $this->a->id)->value('ref')])
            ->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_tc_71_s09_a_non_admin_never_reaches_admin_results(): void
    {
        $admin = User::factory()->admin()->create();
        $audit = AuditLog::query()->value('ref');

        foreach ([$this->a, $this->b, User::factory()->sme()->verified()->create()] as $user) {
            $this->actingAs($user)->get('/admin/search?q='.$this->b->ref)->assertForbidden();
            // Asking for the admin's scope in the request changes nothing: the server decides.
            $this->actingAs($user)->postJson('/search/suggestions', ['q' => $this->b->email, 'scope' => 'admin', 'portal' => 'admin'])
                ->assertOk()->assertJsonPath('total', 0);
            foreach (array_filter([$this->b->ref, $admin->ref, $audit]) as $ref) {
                $this->assertFindsNothing($user, $ref);
            }
            $this->assertSame([], array_column(collect($this->suggest($user, 'audit')->json('groups'))->firstWhere('key', 'pages')['results'] ?? [], 'url'));
        }
        $this->post('/logout');
        $this->postJson('/search/suggestions', ['q' => $this->b->ref])->assertUnauthorized();
    }

    public function test_tc_71_s10_a_user_s_wallet_transactions_and_notifications_are_their_own(): void
    {
        $leg = WalletTransaction::where('pledge_id', Pledge::where('investor_id', $this->a->id)->value('id'))->where('direction', WalletTransaction::DEBIT)->sole();

        $this->suggest($this->a, $leg->transfer_ref)
            ->assertJsonPath('exact.type', 'Wallet transaction')
            ->assertJsonPath('exact.amount', '-10000.00')
            ->assertJsonPath('exact.url', '/individual/wallet?search='.$leg->transfer_ref);

        // B's notifications are B's: A never finds them by their words or their references.
        $this->b->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'data' => ['message' => 'Reef boat repairs was paid out to your wallet.', 'refs' => [$this->y->ref]],
        ]);
        $this->suggest($this->b, 'paid out to your wallet')->assertJsonPath('groups.0.results.0.type', 'Notification');
        $message = 'paid out to your wallet';
        $this->assertFindsNothing($this->a, $message);
    }
}
