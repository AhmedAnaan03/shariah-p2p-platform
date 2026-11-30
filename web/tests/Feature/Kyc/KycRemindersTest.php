<?php

namespace Tests\Feature\Kyc;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\InvestorPayout;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\User;
use App\Notifications\KycReviewReminder;
use App\Services\DemoClock;
use App\Services\KycReminders;
use App\Services\WalletLedger;
use App\Support\KycReview;
use App\Support\PlatformActivity;
use App\Support\RiskWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-62: the review reminders (14 days before the due date, and when it becomes overdue, each
 * once per period), the demo tool that moves a review date, and the platform figures shown on
 * Update KYC.
 */
class KycRemindersTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 05:00:00');
        Notification::fake();
    }

    private function borrower(int $reviewedDaysAgo): User
    {
        return User::factory()->borrower()->verified()->kycReviewedDaysAgo($reviewedDaysAgo)->create();
    }

    // ---- Reminders ----------------------------------------------------------------------------------

    public function test_a_due_soon_reminder_goes_out_once_14_days_before(): void
    {
        // TC-62-M01
        $early = $this->borrower(75);
        $dueSoon = $this->borrower(76);

        $this->artisan('kyc:remind')->expectsOutput('Sent 1 due-soon and 0 overdue reminders.')->assertSuccessful();
        $this->artisan('kyc:remind')->expectsOutput('Sent 0 due-soon and 0 overdue reminders.');

        Notification::assertSentToTimes($dueSoon, KycReviewReminder::class, 1);
        Notification::assertNotSentTo($early, KycReviewReminder::class);
        $this->assertNotNull($dueSoon->fresh()->kyc_due_soon_notified_at);
    }

    public function test_an_overdue_reminder_goes_out_once_when_it_becomes_overdue(): void
    {
        // TC-62-M02: a user who already had the due-soon one gets the overdue one too.
        $user = $this->borrower(80);
        app(KycReminders::class)->run();
        Carbon::setTestNow(now()->addDays(11));

        app(KycReminders::class)->run();
        app(KycReminders::class)->run();

        Notification::assertSentTo($user, KycReviewReminder::class, fn (KycReviewReminder $n) => $n->kind === KycReviewReminder::DUE_SOON);
        Notification::assertSentToTimes($user, KycReviewReminder::class, 2);
        Notification::assertSentTo($user, KycReviewReminder::class, fn (KycReviewReminder $n) => $n->kind === KycReviewReminder::OVERDUE);
    }

    public function test_renewing_the_review_clears_the_reminders_for_the_next_period(): void
    {
        // TC-62-M03
        $user = $this->borrower(95);
        app(KycReminders::class)->run();
        $this->assertNotNull($user->fresh()->kyc_overdue_notified_at);

        $user = $user->fresh();
        $user->renewKycReview();
        $user->save();

        $this->assertNull($user->fresh()->kyc_overdue_notified_at);
        $this->assertNull($user->fresh()->kyc_due_soon_notified_at);
    }

    public function test_no_reminder_while_an_update_is_with_an_administrator(): void
    {
        // TC-62-M04
        $user = $this->borrower(100);
        KycUpdate::factory()->for($user)->create();

        app(KycReminders::class)->run();

        Notification::assertNotSentTo($user, KycReviewReminder::class);
    }

    public function test_the_reminders_never_use_banned_words(): void
    {
        // TC-62-M05: no interest or guaranteed for anyone; no owed, instalment or late either,
        // because a Mudarabah owner gets the same reminder.
        $user = $this->borrower(100);
        foreach ([KycReviewReminder::DUE_SOON, KycReviewReminder::OVERDUE] as $kind) {
            $mail = (new KycReviewReminder($kind))->toMail($user);
            $text = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines, $mail->actionText]);
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $kind);
        }
        foreach ([KycReview::OVERDUE_MESSAGE_REQUEST, KycReview::OVERDUE_MESSAGE_PLEDGE] as $text) {
            $this->assertSame([], RiskWording::bannedWordsIn($text, RiskWording::MUDARABAH_BANNED), $text);
        }
    }

    // ---- The demo tool ------------------------------------------------------------------------------

    public function test_the_demo_tool_makes_a_review_due_soon_or_overdue_and_sends_the_reminder(): void
    {
        // TC-62-M06
        $user = $this->borrower(0);
        $admin = User::factory()->admin()->create();

        $result = app(DemoClock::class)->moveKycReview($user, KycReview::DUE_SOON, $admin);
        $this->assertSame([KycReview::DUE_SOON, 7], [$result['state'], KycReview::daysLeft($user->fresh())]);
        Notification::assertSentTo($user, KycReviewReminder::class, fn (KycReviewReminder $n) => $n->kind === KycReviewReminder::DUE_SOON);

        $result = app(DemoClock::class)->moveKycReview($user->fresh(), KycReview::OVERDUE, $admin);
        $this->assertSame([KycReview::OVERDUE, -7], [$result['state'], KycReview::daysLeft($user->fresh())]);
        Notification::assertSentTo($user, KycReviewReminder::class, fn (KycReviewReminder $n) => $n->kind === KycReviewReminder::OVERDUE);
        $this->assertSame(2, AuditLog::where('action', 'demo.kyc_review_moved')->where('actor_id', $admin->id)->count());
    }

    public function test_the_demo_tool_follows_the_investor_period(): void
    {
        // TC-62-M07
        $investor = User::factory()->investor()->verified()->create();

        app(DemoClock::class)->moveKycReview($investor, KycReview::OVERDUE);

        $this->assertTrue($investor->fresh()->kyc_reviewed_at->isSameDay(now()->subDays(372)));
    }

    public function test_the_demo_tool_refuses_an_account_with_no_review(): void
    {
        // TC-62-M08
        $this->expectException(InvalidArgumentException::class);
        app(DemoClock::class)->moveKycReview(User::factory()->borrower()->create(), KycReview::OVERDUE);
    }

    // ---- Platform figures ---------------------------------------------------------------------------

    public function test_a_borrowers_platform_figures_come_from_their_schedules(): void
    {
        // TC-62-M09: a paid-out MVR 10,000 Murabahah with MVR 1,000 markup over 3 months.
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        $borrower = $campaign->borrower;

        $this->assertSame(3_666_66, PlatformActivity::monthlyCommitmentsCents($borrower));
        $this->assertSame(11_000_00, PlatformActivity::outstandingCents($borrower));
        $this->assertSame(10_000_00, PlatformActivity::totalFinancedCents($borrower));
        $this->assertSame(['paymentsDue' => 0, 'paidOnTime' => 0], array_intersect_key(PlatformActivity::forBorrower($borrower), array_flip(['paymentsDue', 'paidOnTime'])));
    }

    public function test_a_borrower_with_nothing_financed_has_zero_figures(): void
    {
        // TC-62-M10
        $borrower = $this->borrower(0);
        Campaign::factory()->submitted()->for($borrower, 'borrower')->create();

        $this->assertSame(['0.00', '0.00', '0.00'], [
            PlatformActivity::forBorrower($borrower)['monthlyCommitments'],
            PlatformActivity::forBorrower($borrower)['outstanding'],
            PlatformActivity::forBorrower($borrower)['totalFinanced'],
        ]);
    }

    public function test_an_investors_platform_figures_come_from_pledges_and_payouts(): void
    {
        // TC-62-M11
        [, [$investor]] = $this->paidOutCampaign('murabahah', 10_000, 3, [10_000], ['markup_amount' => 1_000]);
        $held = $this->liveCampaign(5_000);
        app(WalletLedger::class)->topUp($investor, 2_000_00);
        $this->heldPledge($investor, $held, 2_000_00);

        $figures = PlatformActivity::forInvestor($investor);

        $this->assertSame(['12000.00', '2000.00', '10000.00', '0.00'], [$figures['totalInvested'], $figures['heldInEscrow'], $figures['capitalOut'], $figures['returnsReceived']]);
        $this->assertSame(2, Pledge::where('investor_id', $investor->id)->count());
        $this->assertSame(0, InvestorPayout::count());
    }

    /**
     * The note itself, for every contract set and mode, is OutstandingWordingTest's (PB-37/38).
     * These check that Update KYC picks the borrower's contracts being paid back and their mode.
     *
     * @return array<string, array{list<string>, bool, string}>
     */
    public static function outstandingNotes(): array
    {
        return [
            'TC-62-M12 nothing being paid back' => [[], false, 'Nothing is being paid back on this platform yet.'],
            'TC-62-M13 Murabahah' => [['murabahah'], true, 'Includes the agreed markup still to pay, so it is higher than the amount financed.'],
            // PB-37/38: in Shariah mode a conventional contract keeps the neutral wording...
            'TC-62-M14 conventional, Shariah mode' => [['conventional'], true, 'Includes the agreed profit still to pay, so it is higher than the amount financed.'],
            // ...and in conventional mode it says the interest is included.
            'TC-3738-W18 conventional, conventional mode' => [['conventional'], false, 'Includes the interest still to pay, so it is higher than the amount financed.'],
            'TC-62-M15 Mudarabah' => [['mudarabah'], true, 'For a Mudarabah, only the planned capital return: the profit share depends on what the business earns.'],
            'TC-62-M16 Murabahah and conventional' => [['murabahah', 'conventional'], true, 'Includes the agreed markup or profit still to pay, so it is higher than the amount financed.'],
            'TC-62-M17 Murabahah and Mudarabah' => [['murabahah', 'mudarabah'], true, 'Includes the agreed markup still to pay, so it is higher than the amount financed. For a Mudarabah, only the planned capital return: the profit share depends on what the business earns.'],
        ];
    }

    /**
     * @param  list<string>  $contracts
     */
    #[DataProvider('outstandingNotes')]
    public function test_the_amount_outstanding_says_why_it_is_more_than_was_financed(array $contracts, bool $shariahMode, string $note): void
    {
        $borrower = $this->borrower(0);
        foreach ($contracts as $contract) {
            $campaign = Campaign::factory()->{$contract}()->live()->for($borrower, 'borrower')->create();
            $campaign->forceFill(['status' => Campaign::STATUS_REPAYING])->save();
        }
        // A request still under review doesn't count towards the note, but as the latest request
        // it decides the borrower's mode (PlatformMode).
        Campaign::factory()->{$shariahMode ? 'murabahah' : 'conventional'}()->submitted()->for($borrower, 'borrower')->create();

        $this->assertSame($note, PlatformActivity::outstandingNote($borrower));
        if ($shariahMode) {
            $this->assertSame([], RiskWording::bannedWordsIn($note, RiskWording::SHARIAH_BANNED), 'No interest or guaranteed in Shariah mode.');
        }
    }
}
