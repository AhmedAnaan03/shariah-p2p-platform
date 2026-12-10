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
use App\Models\StagedUpload;
use App\Models\User;
use App\Models\VerificationDecision;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\BusinessReportService;
use App\Services\KycDocumentStore;
use App\Services\WalletLedger;
use App\Support\ActivityHistory;
use App\Support\Age;
use App\Support\DocumentSlots;
use App\Support\KycReview;
use App\Support\LedgerReconciler;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use App\Support\Reference;
use App\Support\RiskFeatures;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\Environment;
use Database\Seeders\Demo\Testers;
use Database\Seeders\DemoData;
use Database\Seeders\WatchDeadlinesSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
 * state, the risk grades, health checks and KYC states are spread, the testers are ready, and the
 * data is exactly the same as last time (the fingerprint).
 */
class DemoSeedTest extends TestCase
{
    use RefreshDatabase;
    use SeedsDemo;

    private const FINGERPRINT = __DIR__.'/../../fixtures/demo_fingerprint.json';

    /** PB-70: what each seeded request sends the risk model. risk-service/tests/test_demo_grades.py scores these with the real models. */
    private const REQUESTS = __DIR__.'/../../../../risk-service/tests/fixtures/demo_requests.json';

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

        $this->assertAccountsAreValid();

        // Every contract in every state it can be in (no drafts: the app has none).
        $states = Campaign::selectRaw('contract_type, status, count(*) as n')->groupBy('contract_type', 'status')->get()
            ->mapWithKeys(fn ($row) => ["{$row->contract_type} {$row->status}" => $row->n]);
        foreach (['submitted', 'rejected', 'live', 'repaying', 'completed'] as $status) {
            foreach (['conventional', 'murabahah', 'mudarabah'] as $contract) {
                $this->assertGreaterThan(0, $states["{$contract} {$status}"] ?? 0, "{$contract} {$status}");
            }
        }
        $this->assertGreaterThan(0, $states['mudarabah suspended'] ?? 0);
        $this->assertSame(2, Campaign::where('status', Campaign::STATUS_FAILED)->count());
        $this->assertSame(0, Pledge::whereHas('campaign', fn ($q) => $q->where('status', Campaign::STATUS_FAILED))->where('status', '!=', 'refunded')->count());

        // Live: two close within 3 days; nothing is past its deadline.
        $live = Campaign::where('status', Campaign::STATUS_LIVE)->withFunding()->get();
        $this->assertSame(0, $live->filter(fn (Campaign $c) => $c->funding_deadline->isPast())->count());
        $this->assertSame(2, $live->filter(fn (Campaign $c) => $c->funding_deadline->lessThan(now(Campaign::LOCAL_TIMEZONE)->addDays(3)->endOfDay()))->count());

        // Repaying on time, one overdue, some paid off early.
        $this->assertSame(1, Campaign::whereHas('repaymentSchedules', fn ($q) => $q->where('status', 'late'))->count());
        $this->assertSame(0, RepaymentSchedule::where('status', 'due')->whereDate('due_date', '<', Campaign::today())
            ->whereHas('campaign', fn ($q) => $q->where('contract_type', '!=', 'mudarabah')->where('status', 'repaying'))->count());
        $this->assertGreaterThan(0, Repayment::where('kind', Repayment::KIND_EARLY_PAYOFF)->count());

        // Mudarabah: approved reports, one waiting, and a genuine loss restored by a later profit.
        $this->assertSame(1, BusinessReport::where('status', BusinessReport::STATUS_SUBMITTED)->count());
        $this->assertGreaterThan(0, BusinessReport::where('loss_borne', '>', 0)->count());
        $this->assertGreaterThan(0, BusinessReport::where('loss_restored', '>', 0)->count());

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

        // PB-32: three rule versions, each used by some request, and the prohibited-sector SME
        // has conventional financing.
        $this->assertSame(3, ShariahRuleVersion::count());
        $this->assertSame([1, 2, 3], ShariahRuleVersion::whereIn('id', Campaign::select('shariah_rule_version_id'))->orderBy('version')->pluck('version')->all());
        // Version 1 is dated when the platform opened, before the first request (it was dated
        // the day of the reset, found while capturing the report screenshots).
        $first = Campaign::whereNotNull('submitted_at')->orderBy('submitted_at')->value('submitted_at');
        $this->assertTrue(ShariahRuleVersion::where('version', 1)->value('created_at')->lt($first));
        $this->assertTrue(ShariahRuleVersion::where('version', 1)->value('created_at')->lt(ShariahRuleVersion::where('version', 2)->value('created_at')));
        $this->assertTrue(Campaign::whereHas('borrower.borrowerProfile', fn ($q) => $q->where('business_name', 'Resort Cellar Supplies'))->where('contract_type', 'conventional')->where('status', 'live')->exists());

        // KYC: current, due soon, overdue, under review (with the update in the queue).
        $state = fn (string $email) => KycReview::state(User::where('email', $email)->sole());
        $this->assertSame(KycReview::OVERDUE, $state('borrower@example.com'));
        $this->assertSame(KycReview::DUE_SOON, $state('sme@example.com'));
        $this->assertSame(KycReview::CURRENT, $state('investor@example.com'));
        $this->assertSame(KycReview::UNDER_REVIEW, $state('shariah-investor@example.com'));
        $this->assertSame(KycReview::OVERDUE, $state('imran.mohamed@example.com'));
        $this->assertSame(KycReview::DUE_SOON, $state('lamya.waheed@example.com'));
        $this->assertSame(1, KycUpdate::where('status', KycUpdate::STATUS_PENDING)->count());
        $this->assertTrue(User::where('email', 'fathimath.shaheema@example.com')->sole()->isPending());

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
        $this->assertSame('settled', Pledge::where('investor_id', $shiyam->id)->sole()->status);
        $types = WalletTransaction::whereHas('walletAccount', fn ($q) => $q->where('user_id', $shiyam->id))->distinct()->pluck('type')->all();
        foreach ([WalletTransaction::PLEDGE, WalletTransaction::RETURN_PAYOUT, WalletTransaction::DISBURSEMENT, WalletTransaction::REPAYMENT] as $type) {
            $this->assertContains($type, $types, "Shiyam's wallet has a {$type}.");
        }
        $this->assertSame(app(WalletLedger::class)->balanceFor($shiyam), ActivityHistory::for($shiyam)->whereNotNull('cents')->sum('cents'));

        $this->assertTestersAreReady();
        $this->assertLegalAcceptances();
        $this->assertDemoAccountsSignIn();

        // The same data as every other run (dates aside). If the seed changes on purpose, run
        // this test with UPDATE_DEMO_FINGERPRINT=1 and commit the new fixture.
        $fingerprint = $this->fingerprint();
        if (getenv('UPDATE_DEMO_FINGERPRINT')) {
            file_put_contents(self::FINGERPRINT, json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }
        $this->assertSame(json_decode(file_get_contents(self::FINGERPRINT), true), $fingerprint);

        // PB-70: exactly what each request sends the risk model, so its grade can be checked with
        // the real models in Python (CI's PHP has no risk service).
        $requests = $this->requests();
        if (getenv('UPDATE_DEMO_FINGERPRINT')) {
            file_put_contents(self::REQUESTS, json_encode($requests, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }
        $this->assertEquals(json_decode(file_get_contents(self::REQUESTS), true), $requests);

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

    public function test_tc_70_01_demo_reset_deletes_unsent_uploads_as_well_as_documents(): void
    {
        Storage::fake(KycDocumentStore::DISK);
        $user = User::factory()->individual()->create();
        $store = app(KycDocumentStore::class);
        $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, DemoData::pdf($name));
        $document = $store->store($user, $pdf('id.pdf'), 'national_id');
        $unsent = $store->stage($user, $pdf('address.pdf'), 'proof_of_address');

        $this->assertSame(1, StagedUpload::count());
        $this->assertEqualsCanonicalizing([$document->storage_path, $unsent->storage_path], ResetDemo::uploadedFiles());
    }

    public function test_demo_reset_asks_before_wiping(): void
    {
        $admin = User::factory()->admin()->create();
        $this->app['env'] = 'local';

        $this->artisan('demo:reset')->expectsConfirmation('This wipes every table in the "'.config('database.connections.mysql.database').'" database and rebuilds the demo. Continue?', 'no')
            ->expectsOutput('Nothing was changed.')->assertSuccessful();

        $this->assertModelExists($admin);
    }

    /**
     * PB-70: every account is what today's rules would have made it: verified by an administrator,
     * every required document approved, a credit report that existed when each request used it,
     * and an SME that only borrows, with its employees and franchise answered.
     */
    private function assertAccountsAreValid(): void
    {
        foreach (User::where('account_type', '!=', 'admin')->where('status', 'verified')->with('borrowerProfile')->get() as $user) {
            $this->assertTrue(VerificationDecision::where('user_id', $user->id)->where('decision', 'approved')->whereNotNull('admin_id')->exists(), $user->email);

            $approved = $user->kycDocuments()->whereNull('replaced_at')->where('status', 'approved')->whereNotNull('reviewed_by')->pluck('document_type')->all();
            $this->assertSame([], array_values(array_diff(DocumentSlots::typesFor($user), $approved)), $user->email);

            if ($user->isSme()) {
                $this->assertFalse($user->canInvest(), $user->email);
                $this->assertNotNull($user->borrowerProfile->employees, $user->email);
                $this->assertNotNull($user->borrowerProfile->is_franchise, $user->email);
            } elseif ($user->canBorrow()) {
                $this->assertTrue($user->kycUpdates()->where('kind', KycUpdate::KIND_FINANCING)->where('status', KycUpdate::STATUS_APPROVED)->exists(), $user->email);
            }
        }

        foreach (Campaign::with('usedCreditReport')->get() as $campaign) {
            $this->assertTrue($campaign->usedCreditReport->created_at->lessThan($campaign->submitted_at), $campaign->title);
            $this->assertLessThanOrEqual(90, $campaign->usedCreditReport->created_at->diffInDays($campaign->submitted_at), $campaign->title);
        }

        // Two administrators besides the presenter's, and the decisions are shared between them.
        $this->assertSame(['admin@amanah.test', 'admin@example.com', 'kyc.admin@example.com', 'shariah.admin@example.com'], User::where('account_type', 'admin')->orderBy('email')->pluck('email')->all());
    }

    /**
     * PB-70: each tester N's accounts are ready for their tasks, and nothing they do touches
     * another tester's.
     */
    private function assertTestersAreReady(): void
    {
        $ledger = app(WalletLedger::class);
        $tester = fn (string $key) => User::where('email', Testers::email($key))->sole();
        $statuses = fn (User $user) => $user->campaigns()->orderBy('id')->pluck('status')->all();

        foreach (array_keys(Testers::INVESTORS) as $key) {
            $user = $tester($key);
            $this->assertTrue($user->canInvest() && ! $user->canBorrow() && $user->can('pledge'), $key);
            $this->assertSame(Testers::INVESTOR_MVR * 100, $ledger->balanceFor($user), $key);
            $this->assertSame(0, $user->pledges()->count(), $key);
            $this->assertFalse((bool) $user->shariah_mode, $key);
        }

        foreach (array_keys(Testers::BORROWERS) as $key) {
            $user = $tester($key);
            $this->assertTrue($user->isIndividual() && $user->canInvest() && $user->can('pledge'), $key);
            $this->assertTrue($user->can('create', Campaign::class), $key);
            $this->assertSame(['completed', 'repaying', 'live'], $statuses($user), $key);
            // Enough for the next payment and a pledge.
            $this->assertGreaterThan(40_000_00, $ledger->balanceFor($user), $key);
            $this->assertSame(KycReview::CURRENT, KycReview::state($user), $key);
        }

        foreach (array_keys(Testers::SMES) as $key) {
            $user = $tester($key);
            $this->assertTrue($user->isSme() && $user->can('create', Campaign::class), $key);
            $this->assertSame(['completed', 'repaying', 'live'], $statuses($user), $key);
            $this->assertSame(KycReview::CURRENT, KycReview::state($user), $key);
            // Both Shariah contracts are open to them.
            $this->assertSame([], ShariahRuleVersion::current()->unavailableContractsFor($user->borrowerProfile), $key);
            $this->assertFalse((bool) $user->shariah_mode, $key);

            // The Mudarabah's third report can be sent now, and there is money to pay it.
            $mudarabah = $user->campaigns()->where('status', 'repaying')->sole();
            $next = BusinessReportService::nextPeriod($mudarabah, $user);
            $this->assertNull($next['refusal'], $key);
            $this->assertSame(3, $next['schedule']->instalment_no, $key);
            $this->assertGreaterThan(40_000_00, $ledger->balanceFor($user), $key);

            // The investor tester with the same number can fund what is left.
            $live = $user->campaigns()->where('status', 'live')->withFunding()->sole();
            $this->assertSame((float) Testers::LEFT_TO_FUND_MVR, (float) $live->amount_requested - (float) $live->raised_amount, $key);
        }

        foreach (array_keys(Testers::NEW) as $key) {
            $user = $tester($key);
            $this->assertTrue($user->isIndividual() && $user->isPending() && $user->verification_submitted_at === null, $key);
            $this->assertNull($user->borrowerProfile, $key);
            $this->assertSame(0, $user->kycDocuments()->count(), $key);
        }

        // No tester has money in another tester's campaign, or decides anything yet.
        $testers = User::where('email', 'like', '%@amanah.test')->pluck('id');
        $this->assertSame(0, Pledge::whereIn('investor_id', $testers)->whereHas('campaign', fn ($q) => $q->whereIn('borrower_id', $testers))->count());
    }

    /**
     * PB-67: every account has accepted the documents in force, except the returning
     * tester, who is asked to accept the new Privacy Policy and Risk Disclosure.
     */
    private function assertLegalAcceptances(): void
    {
        $returning = User::where('email', Testers::RETURNING)->sole();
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
            [Testers::email('investor1'), Testers::PASSWORD, '/individual'],
            [Testers::email('borrower1'), Testers::PASSWORD, '/individual'],
            [Testers::email('new1'), Testers::PASSWORD, '/individual'],
            [Testers::email('sme1'), Testers::PASSWORD, '/borrower'],
            [Testers::ADMIN, Testers::PASSWORD, '/admin'],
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

    /**
     * PB-70: every request with its model, stage and the features sent to the model.
     *
     * @return list<array<string, mixed>>
     */
    private function requests(): array
    {
        return Campaign::with(['currentRiskScore', 'borrower'])->orderBy('borrower_id')->orderBy('title')->get()
            ->map(function (Campaign $campaign) {
                $score = $campaign->currentRiskScore;
                $features = [];
                foreach (RiskFeatures::namesFor($score->model_family) as $name) {
                    $features[$name] = $score->input_features[$name];
                }

                return ['title' => $campaign->title, 'borrower' => $campaign->borrower->email, 'family' => $score->model_family, 'status' => $campaign->status, 'features' => $features];
            })
            ->sortBy([['family', 'asc'], ['status', 'asc'], ['title', 'asc']])->values()->all();
    }
}
