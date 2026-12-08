<?php

namespace Tests\Feature\Demo;

use App\Console\Commands\AdvanceDemoSchedule;
use App\Console\Commands\ResetDemo;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\InvestorPayout;
use App\Models\KycUpdate;
use App\Models\LegalAcceptance;
use App\Models\Pledge;
use App\Models\Repayment;
use App\Models\RepaymentSchedule;
use App\Models\RiskScore;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\WalletLedger;
use App\Support\ActivityHistory;
use App\Support\Age;
use App\Support\KycReview;
use App\Support\LedgerReconciler;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use App\Support\Reference;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\Environment;
use Database\Seeders\Demo\Testers;
use Database\Seeders\WatchDeadlinesSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\SeedsDemo;
use Tests\TestCase;

/**
 * PB-46: the demo platform for UAT, the screenshots and the video. One seed is checked for
 * everything (seeding takes several seconds): the ledger reconciles, every contract is in every
 * state, the risk grades, health checks and KYC states are spread, the testers are clean, and the
 * data is exactly the same as last time (the fingerprint).
 */
class DemoSeedTest extends TestCase
{
    use RefreshDatabase;
    use SeedsDemo;

    private const FINGERPRINT = __DIR__.'/../../fixtures/demo_fingerprint.json';

    /**
     * The day the fingerprint was recorded. The demo counts back from "today" in days for some
     * events and in months for others, and month lengths differ, so on some days two events swap
     * order and draw each other's references. Pinning the day keeps the fingerprint a check of
     * the data, not of the calendar (PB-69: it changed on 8 Dec 2026 with no code change).
     */
    private const FINGERPRINT_DAY = '2026-12-07 07:00:00';

    public function test_the_demo_is_built_through_the_services_and_reconciles(): void
    {
        $this->travelTo(Carbon::parse(self::FINGERPRINT_DAY, 'UTC'));
        $this->seedDemo();

        // PB-69: every seeded person (not the administrators) is an adult, with a date of birth.
        $people = User::where('account_type', '!=', 'admin')->get();
        $this->assertNotEmpty($people);
        foreach ($people as $person) {
            $this->assertNotNull($person->date_of_birth, $person->email);
            $this->assertTrue(Age::isAdult($person->date_of_birth), $person->email);
            $this->assertFalse($person->isAgeRestricted(), $person->email);
        }

        // Every money movement went through the services: the ledger reconciles.
        $this->assertSame([], LedgerReconciler::problems());

        // Every contract in every state it can be in (no drafts: the app has none).
        $states = Campaign::selectRaw('contract_type, status, count(*) as n')->groupBy('contract_type', 'status')->get()
            ->mapWithKeys(fn ($row) => ["{$row->contract_type} {$row->status}" => $row->n]);
        foreach (['submitted', 'rejected', 'live', 'repaying', 'completed'] as $status) {
            foreach (['conventional', 'murabahah', 'mudarabah'] as $contract) {
                if (! ($status === 'submitted' && $contract === 'conventional')) {
                    $this->assertGreaterThan(0, $states["{$contract} {$status}"] ?? 0, "{$contract} {$status}");
                }
            }
        }
        $this->assertGreaterThan(0, $states['mudarabah suspended'] ?? 0);
        $this->assertSame(2, Campaign::where('status', Campaign::STATUS_FAILED)->count());
        $this->assertSame(0, Pledge::whereHas('campaign', fn ($q) => $q->where('status', Campaign::STATUS_FAILED))->where('status', '!=', 'refunded')->count());

        // Live: two close within 3 days; nothing is past its deadline; one has MVR 3,000 left.
        $live = Campaign::where('status', Campaign::STATUS_LIVE)->withFunding()->get();
        $this->assertSame(0, $live->filter(fn (Campaign $c) => $c->funding_deadline->isPast())->count());
        $this->assertSame(2, $live->filter(fn (Campaign $c) => $c->funding_deadline->lessThan(now(Campaign::LOCAL_TIMEZONE)->addDays(3)->endOfDay()))->count());
        $this->assertSame(3_000.0, (float) $live->firstWhere('title', 'Bakery deck oven and mixer')->amount_requested - (float) $live->firstWhere('title', 'Bakery deck oven and mixer')->raised_amount);

        // Repaying on time and overdue, paid off early.
        $this->assertSame(2, Campaign::whereHas('repaymentSchedules', fn ($q) => $q->where('status', 'late'))->count());
        $this->assertSame(0, RepaymentSchedule::where('status', 'due')->whereDate('due_date', '<', Campaign::today())
            ->whereHas('campaign', fn ($q) => $q->where('contract_type', '!=', 'mudarabah')->where('status', 'repaying'))->count());
        $this->assertGreaterThan(0, Repayment::where('kind', Repayment::KIND_EARLY_PAYOFF)->count());

        // Mudarabah: approved reports, one waiting, a genuine loss restored by a later profit, and
        // a planned date passed with no report.
        $this->assertSame(1, BusinessReport::where('status', BusinessReport::STATUS_SUBMITTED)->count());
        $this->assertGreaterThan(0, BusinessReport::where('loss_borne', '>', 0)->count());
        $this->assertGreaterThan(0, BusinessReport::where('loss_restored', '>', 0)->count());
        $kiosk = Campaign::where('title', 'Juice kiosk at the ferry terminal')->sole();
        $this->assertSame(0, $kiosk->businessReports()->count());
        $this->assertTrue($kiosk->repaymentSchedules()->orderBy('instalment_no')->first()->due_date->toDateString() < Campaign::today());

        // Every request was scored, by the (faked) risk service, and every grade appears.
        $this->assertSame(0, Campaign::whereDoesntHave('currentRiskScore')->count());
        $this->assertSame(RiskScore::GRADES, RiskScore::distinct()->orderBy('grade')->pluck('grade')->all());

        // PB-67: every SME request is on the business-loan model, every individual's on LendingClub.
        $families = Campaign::with(['currentRiskScore', 'borrower'])->get()->groupBy(fn (Campaign $c) => $c->borrower->isSme() ? 'sme' : 'individual')
            ->map(fn ($campaigns) => $campaigns->pluck('currentRiskScore.model_family')->unique()->values()->all());
        $this->assertSame(['sme'], $families['sme']);
        $this->assertSame(['individual'], $families['individual']);
        $this->assertGreaterThan(0, RiskScore::whereJsonContains('indicative', ['code' => RiskScore::SECTOR_NOT_ASSESSED])->count());
        $this->assertGreaterThan(0, RiskScore::whereJsonContains('indicative', ['code' => RiskScore::BELOW_TRAINING_RANGE])->count());

        // Health checks from strong (6 of 6) to weak (2 of 6).
        $passed = Campaign::with('businessDetails')->get()->map(fn (Campaign $c) => $c->businessDetails?->result['passed'])->filter(fn ($n) => $n !== null);
        $this->assertSame(6, $passed->max());
        $this->assertSame(2, $passed->min());

        // PB-32: three rule versions, each used by some request, and both prohibited-sector SMEs
        // have conventional financing.
        $this->assertSame(3, ShariahRuleVersion::count());
        $this->assertSame([1, 2, 3], ShariahRuleVersion::whereIn('id', Campaign::select('shariah_rule_version_id'))->orderBy('version')->pluck('version')->all());
        foreach (['Resort Cellar Supplies', 'Atoll Cover Brokers'] as $business) {
            $this->assertTrue(Campaign::whereHas('borrower.borrowerProfile', fn ($q) => $q->where('business_name', $business))->where('contract_type', 'conventional')->whereIn('status', ['live', 'repaying'])->exists(), $business);
        }

        // KYC: current, due soon, overdue, under review (with the update in the queue).
        $state = fn (string $email) => KycReview::state(User::where('email', $email)->sole());
        $this->assertSame(KycReview::OVERDUE, $state('borrower@example.com'));
        $this->assertSame(KycReview::DUE_SOON, $state('sme@example.com'));
        $this->assertSame(KycReview::CURRENT, $state('investor@example.com'));
        $this->assertSame(KycReview::UNDER_REVIEW, $state('shariah-investor@example.com'));
        $this->assertSame(KycReview::OVERDUE, $state('imran.mohamed@example.com'));
        $this->assertSame(KycReview::DUE_SOON, $state('lamya.waheed@example.com'));
        $this->assertSame(1, KycUpdate::where('status', KycUpdate::STATUS_PENDING)->count());
        $this->assertTrue(User::where('email', 'pending-borrower@example.com')->sole()->isPending());

        // The presenter's investor: diversified, with payouts, money in escrow and a refund.
        $investor = User::where('email', 'investor@example.com')->sole();
        $grades = Pledge::where('investor_id', $investor->id)->with('campaign.currentRiskScore')->get()->pluck('campaign.currentRiskScore.grade')->unique()->sort()->values()->all();
        // At least four grades, with the real models and with the sample rule CI uses.
        $this->assertGreaterThanOrEqual(4, count($grades));
        $this->assertGreaterThan(0, Pledge::where('investor_id', $investor->id)->where('status', 'held')->count());
        $this->assertGreaterThan(0, Pledge::where('investor_id', $investor->id)->where('status', 'refunded')->count());
        $this->assertGreaterThan(0, InvestorPayout::where('investor_id', $investor->id)->count());

        // ACCOUNTS-2: Ahmed Shiyam, the presenter's borrower, invests too: one wallet holds his
        // pledge, the distributions it paid and his own financing's payments, and his history
        // adds up to his balance.
        $shiyam = User::where('email', 'borrower@example.com')->sole();
        $this->assertTrue($shiyam->isIndividual() && $shiyam->canInvest() && $shiyam->canBorrow());
        $this->assertSame('settled', Pledge::where('investor_id', $shiyam->id)->whereHas('campaign', fn ($q) => $q->where('title', 'Bread slicer and display fridge'))->sole()->status);
        $types = WalletTransaction::whereHas('walletAccount', fn ($q) => $q->where('user_id', $shiyam->id))->distinct()->pluck('type')->all();
        foreach ([WalletTransaction::PLEDGE, WalletTransaction::RETURN_PAYOUT, WalletTransaction::DISBURSEMENT, WalletTransaction::MUDARABAH_PAYMENT] as $type) {
            $this->assertContains($type, $types, "Shiyam's wallet has a {$type}.");
        }
        $this->assertSame(app(WalletLedger::class)->balanceFor($shiyam), ActivityHistory::for($shiyam)->whereNotNull('cents')->sum('cents'));

        $this->assertTestersAreClean();
        $this->assertLegalAcceptances();
        $this->assertDemoAccountsSignIn();

        // The same data as every other run (dates aside). If the seed changes on purpose, run
        // this test with UPDATE_DEMO_FINGERPRINT=1 and commit the new fixture.
        $fingerprint = $this->fingerprint();
        if (getenv('UPDATE_DEMO_FINGERPRINT')) {
            file_put_contents(self::FINGERPRINT, json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }
        $this->assertSame(json_decode(file_get_contents(self::FINGERPRINT), true), $fingerprint);

        // --watch-deadlines: two more campaigns, closing in 5 and 10 minutes, still reconciling.
        $this->seed(WatchDeadlinesSeeder::class);
        $closing = Campaign::where('status', Campaign::STATUS_LIVE)->where('funding_deadline', '<=', now()->addMinutes(10))->withFunding()->orderBy('funding_deadline')->get();
        $this->assertSame(['Ironing press for the laundry', 'Solar water heaters for the guest house'], $closing->pluck('title')->all());
        $this->assertSame(4_000.0, (float) $closing[1]->amount_requested - (float) $closing[1]->raised_amount);
        $this->assertSame([], LedgerReconciler::problems());
    }

    public function test_the_demo_refuses_to_seed_without_the_risk_service(): void
    {
        Storage::fake('kyc');
        $this->fakeRiskService(up: false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(Environment::RISK_SERVICE_DOWN);

        $this->seed(DatabaseSeeder::class);
    }

    public function test_demo_reset_only_runs_in_the_local_environment(): void
    {
        $admin = User::factory()->admin()->create();

        $this->artisan('demo:reset --force')->expectsOutput(AdvanceDemoSchedule::ONLY_LOCAL)->assertFailed();

        $this->assertModelExists($admin);
    }

    public function test_demo_reset_checks_the_risk_service_before_wiping_anything(): void
    {
        $admin = User::factory()->admin()->create();
        $this->app['env'] = 'local';
        $this->fakeRiskService(up: false);

        $this->artisan('demo:reset --force')->expectsOutput(Environment::RISK_SERVICE_DOWN)->assertFailed();

        $this->assertModelExists($admin);
    }

    public function test_tc_69_m05_demo_reset_stops_when_the_risk_service_is_too_old_to_read_credit_reports(): void
    {
        $admin = User::factory()->admin()->create();
        $this->app['env'] = 'local';
        $this->fakeRiskService(readsCreditReports: false);

        $this->artisan('demo:reset --force')->expectsOutput(Environment::RISK_SERVICE_OLD)->assertFailed();

        $this->assertModelExists($admin);
    }

    public function test_tc_69_m06_the_scheduled_tasks_wait_while_demo_reset_rebuilds_the_database(): void
    {
        $events = collect(app(Schedule::class)->events());
        // PB-69: settle deadlines, mark late, KYC and payment reminders, and the unsent-upload clean-up.
        $this->assertCount(5, $events);
        $this->assertTrue($events->every(fn (Event $event) => $event->filtersPass($this->app)));

        Cache::store('file')->put(ResetDemo::RESETTING, true, 60);
        try {
            $this->assertTrue($events->every(fn (Event $event) => ! $event->filtersPass($this->app)));
        } finally {
            Cache::store('file')->forget(ResetDemo::RESETTING);
        }
    }

    public function test_demo_reset_asks_before_wiping(): void
    {
        $admin = User::factory()->admin()->create();
        $this->app['env'] = 'local';

        $this->artisan('demo:reset')->expectsConfirmation('This wipes every table in the "'.config('database.connections.mysql.database').'" database and rebuilds the demo. Continue?', 'no')
            ->expectsOutput('Nothing was changed.')->assertSuccessful();

        $this->assertModelExists($admin);
    }

    private function assertTestersAreClean(): void
    {
        $ledger = app(WalletLedger::class);
        // ACCOUNTS-2: Individuals with the sides they test switched on, and SMEs.
        foreach ([...Testers::BOTH, ...Testers::INVESTORS] as [$email]) {
            $tester = User::where('email', $email)->sole();
            $this->assertSame(Testers::TOP_UP_CENTS, $ledger->balanceFor($tester), $email);
            $this->assertSame(0, Pledge::where('investor_id', $tester->id)->count(), $email);
            $this->assertTrue($tester->isIndividual() && $tester->canInvest(), $email);
            $this->assertTrue($tester->can('pledge'), $email);
            $this->assertFalse((bool) $tester->shariah_mode, $email);
        }
        foreach ([...Testers::BOTH, ...Testers::BORROWERS, ...Testers::SMES] as [$email]) {
            $tester = User::where('email', $email)->sole();
            $this->assertTrue($tester->canBorrow(), $email);
            $this->assertSame(0, Campaign::where('borrower_id', $tester->id)->count(), $email);
            $this->assertTrue($tester->can('create', Campaign::class), $email);
            $this->assertSame(KycReview::CURRENT, KycReview::state($tester), $email);
        }
        foreach ([...Testers::INVESTORS, ...Testers::BORROWERS] as [$email]) {
            $tester = User::where('email', $email)->sole();
            $this->assertNotSame($tester->canInvest(), $tester->canBorrow(), "{$email} has one side on.");
        }
        foreach (Testers::NEW as [$email]) {
            $tester = User::where('email', $email)->sole();
            $this->assertTrue($tester->isIndividual() && $tester->status === 'verified', $email);
            $this->assertFalse($tester->canInvest() || $tester->canBorrow(), "{$email} starts with neither side on.");
            $this->assertSame(KycReview::CURRENT, KycReview::state($tester), $email);
        }
        foreach (Testers::SMES as [$email]) {
            $tester = User::where('email', $email)->sole();
            $this->assertTrue($tester->isSme() && ! $tester->canInvest(), "{$email} borrows only.");
            // Allowed sectors: both Shariah contracts are open to them.
            $this->assertSame([], ShariahRuleVersion::current()->unavailableContractsFor($tester->borrowerProfile), $email);
        }
    }

    /**
     * PB-67: every account has accepted the documents in force (1.1), except the returning
     * tester, who is asked to accept the new Privacy Policy and Risk Disclosure.
     */
    private function assertLegalAcceptances(): void
    {
        $returning = User::where('email', Testers::RETURNING[0])->sole();
        foreach (User::where('id', '!=', $returning->id)->get() as $user) {
            $this->assertSame([], LegalAcceptances::outdated($user), $user->email);
            $this->assertTrue(LegalAcceptance::where(['user_id' => $user->id, 'document' => LegalDocuments::PRIVACY, 'version' => LegalDocuments::version(LegalDocuments::PRIVACY)])->exists(), $user->email);
        }
        $this->assertSame([LegalDocuments::PRIVACY, LegalDocuments::RISK], LegalAcceptances::outdated($returning));
        $this->assertTrue($returning->canInvest());
        $this->post('/login', ['email' => $returning->email, 'password' => Testers::PASSWORD])->assertRedirect('/individual');
        $this->get('/individual')->assertRedirect('/legal/accept');
        $this->post('/logout');
    }

    private function assertDemoAccountsSignIn(): void
    {
        $logins = [
            ['admin@example.com', DatabaseSeeder::DEMO_PASSWORD, '/admin'],
            ['investor@example.com', DatabaseSeeder::DEMO_PASSWORD, '/individual'],
            // ACCOUNTS-2: Ahmed Shiyam is a two-sided Individual.
            ['borrower@example.com', DatabaseSeeder::DEMO_PASSWORD, '/individual'],
            ['sme@example.com', DatabaseSeeder::DEMO_PASSWORD, '/borrower'],
            [Testers::BOTH[0][0], Testers::PASSWORD, '/individual'],
            [Testers::INVESTORS[0][0], Testers::PASSWORD, '/individual'],
            [Testers::NEW[0][0], Testers::PASSWORD, '/individual'],
            [Testers::BORROWERS[0][0], Testers::PASSWORD, '/individual'],
            [Testers::SMES[0][0], Testers::PASSWORD, '/borrower'],
            [Testers::ADMIN[0], Testers::PASSWORD, '/admin'],
        ];
        foreach ($logins as [$email, $password, $portal]) {
            $this->post('/login', ['email' => $email, 'password' => $password])->assertRedirect($portal);
            $this->post('/logout');
        }
    }

    /**
     * What the demo is, without its dates or random ids: every campaign with its state, grade,
     * health check and money raised, and every named account's wallet.
     *
     * @return array<string, mixed>
     */
    private function fingerprint(): array
    {
        $ledger = app(WalletLedger::class);

        return [
            'campaigns' => Campaign::with(['currentRiskScore', 'businessDetails', 'borrower'])->withFunding()->orderBy('id')->get()
                ->map(fn (Campaign $c) => implode(' | ', [
                    $c->ref, $c->title, $c->borrower->email, $c->contract_type, $c->status, $c->currentRiskScore?->grade,
                    $c->businessDetails ? $c->businessDetails->result['passed'].'/6' : '-', (string) ($c->raised_amount ?? 0),
                    $c->repaymentSchedules()->where('status', 'paid')->count().' paid',
                ]))->all(),
            'wallets' => WalletAccount::whereNotNull('user_id')->with('user')->orderBy('user_id')->get()
                ->mapWithKeys(fn (WalletAccount $account) => [$account->user->email => $ledger->balance($account)])->all(),
            // PB-68: the seeded reference sequence gives every record the same reference each run.
            'user_refs' => User::orderBy('id')->pluck('ref', 'email')->all(),
            'reference_digests' => collect(Reference::TYPES)->mapWithKeys(fn (array $type, string $prefix) => [
                $prefix => sha1(DB::table($type[0])->orderBy('id')->pluck($type[1])->implode(',')),
            ])->all(),
            'rows' => [
                'users' => User::count(),
                'pledges' => Pledge::count(),
                'repayments' => Repayment::count(),
                'reports' => BusinessReport::count(),
                'risk_scores' => RiskScore::count(),
            ],
        ];
    }
}
