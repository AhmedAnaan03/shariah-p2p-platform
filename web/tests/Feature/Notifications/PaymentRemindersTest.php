<?php

namespace Tests\Feature\Notifications;

use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Notifications\PaymentReminder;
use App\Services\BusinessReportService;
use App\Services\RepaymentReminders;
use App\Services\RepaymentService;
use App\Services\WalletLedger;
use App\Support\NotificationFeed;
use App\Support\NotificationPreferences;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-39: payment reminders (`repayments:remind`). Each campaign below is paid out on 26 Nov 2026,
 * so its rows are dated 26 Dec 2026, 26 Jan 2027 and 26 Feb 2027 (Maldives dates).
 *
 *  - Conventional and Murabahah: one reminder 3 days or fewer before an unpaid instalment's date,
 *    and one once it is late; an instalment first seen already late gets only the late one.
 *  - Mudarabah: one "the report can be submitted" once a period reaches its planned date, never
 *    while a report for it is waiting, and never worded late or due.
 */
class PaymentRemindersTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 10:00:00'); // 15:00 in Malé
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function row(Campaign $campaign, int $no): RepaymentSchedule
    {
        return RepaymentSchedule::where('campaign_id', $campaign->id)->where('instalment_no', $no)->firstOrFail();
    }

    /** Malé morning, the day given. */
    private function on(string $date): void
    {
        Carbon::setTestNow("{$date} 03:05:00"); // 08:05 in Malé
        RepaymentService::refreshLateStatus();
    }

    /** @return array<string, int> */
    private function remind(): array
    {
        return app(RepaymentReminders::class)->run();
    }

    public function test_tc_39_01_an_instalment_due_within_3_days_gets_one_reminder_and_not_before(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        Notification::fake();

        $this->on('2026-12-22'); // 4 days before
        $this->assertSame(['due_soon' => 0, 'late' => 0, 'report_open' => 0], $this->remind());

        $this->on('2026-12-23'); // 3 days before
        $this->assertSame(['due_soon' => 1, 'late' => 0, 'report_open' => 0], $this->remind());
        $this->on('2026-12-24');
        $this->assertSame(['due_soon' => 0, 'late' => 0, 'report_open' => 0], $this->remind(), 'Sent once.');

        Notification::assertSentToTimes($campaign->borrower, PaymentReminder::class, 1);
        Notification::assertSentTo($campaign->borrower, PaymentReminder::class, function (PaymentReminder $n) use ($campaign) {
            return $n->kind === PaymentReminder::DUE_SOON
                && $n->subject() === 'A payment is due on 26 Dec 2026'
                && $n->lines()[0] === "Instalment 1 of \"{$campaign->title}\", MVR 3,666.66, is due on 26 Dec 2026.";
        });
        $this->assertNotNull($this->row($campaign, 1)->due_soon_reminded_at);
        $this->assertNull($this->row($campaign, 2)->due_soon_reminded_at);
    }

    public function test_tc_39_02_a_late_instalment_gets_one_late_reminder_with_no_fee(): void
    {
        [$campaign] = $this->paidOutCampaign('conventional', 10_000, 3, [6_000, 4_000], ['interest_rate_percent' => 12]);
        Notification::fake();

        $this->on('2026-12-26'); // the due date: due, not late
        $this->assertSame(1, $this->remind()['due_soon']);
        $this->on('2026-12-27'); // the day after
        $this->assertSame(['due_soon' => 0, 'late' => 1, 'report_open' => 0], $this->remind());
        $this->on('2026-12-30');
        $this->assertSame(0, $this->remind()['late'], 'Sent once.');

        Notification::assertSentTo($campaign->borrower, PaymentReminder::class, fn (PaymentReminder $n) => $n->kind === PaymentReminder::LATE
            && $n->subject() === 'A payment is late'
            && $n->lines()[1] === 'No fee or extra charge is added. Please pay it from your wallet as soon as you can.');
        $this->assertSame('late', $this->row($campaign, 1)->status);
        $this->assertNotNull($this->row($campaign, 1)->due_reminded_at);
    }

    public function test_tc_39_03_an_instalment_first_seen_already_late_gets_only_the_late_reminder(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        Notification::fake();

        $this->on('2027-01-05');
        $this->assertSame(['due_soon' => 0, 'late' => 1, 'report_open' => 0], $this->remind());
        Notification::assertSentToTimes($campaign->borrower, PaymentReminder::class, 1);
        $this->assertNull($this->row($campaign, 1)->due_soon_reminded_at);
    }

    public function test_tc_39_04_a_paid_instalment_gets_no_reminder(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        app(WalletLedger::class)->topUp($campaign->borrower, 1_000_00);
        app(RepaymentService::class)->payNext($campaign->borrower, $campaign, $this->row($campaign, 1)->id);
        Notification::fake();

        $this->on('2026-12-27');
        $this->assertSame(['due_soon' => 0, 'late' => 0, 'report_open' => 0], $this->remind());
        Notification::assertNothingSent();
    }

    public function test_tc_39_05_a_mudarabah_period_says_the_report_can_be_submitted_never_late_or_due(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000]);
        Notification::fake();

        $this->on('2026-12-23'); // 3 days before: no "due soon" for a planned capital return
        $this->assertSame(['due_soon' => 0, 'late' => 0, 'report_open' => 0], $this->remind());
        $this->on('2026-12-26'); // the planned date
        $this->assertSame(['due_soon' => 0, 'late' => 0, 'report_open' => 1], $this->remind());
        $this->on('2027-01-10');
        $this->assertSame(['due_soon' => 0, 'late' => 0, 'report_open' => 0], $this->remind(), 'Sent once, and never late.');
        $this->assertSame('due', $this->row($campaign, 1)->status);

        Notification::assertSentTo($campaign->borrower, PaymentReminder::class, function (PaymentReminder $n) {
            $words = strtolower($n->subject().' '.implode(' ', $n->lines()));

            return $n->kind === PaymentReminder::REPORT_OPEN
                && $n->subject() === 'Your business report for period 1 can be submitted'
                && ! preg_match('/\b(late|overdue|due|owed|owe|instalment|interest|guaranteed)\b/', $words);
        });
    }

    public function test_tc_39_06_no_mudarabah_reminder_while_its_report_is_waiting_for_review(): void
    {
        [$campaign] = $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000]);
        $this->on('2026-12-26');
        app(BusinessReportService::class)->submit($campaign->borrower, $campaign, ['revenue' => 500_000, 'costs' => 300_000, 'capital_returned' => 333_333]);
        Notification::fake();

        $this->assertSame(['due_soon' => 0, 'late' => 0, 'report_open' => 0], $this->remind());
        Notification::assertNothingSent();
    }

    public function test_tc_39_07_the_reminder_is_in_the_bell_and_opens_the_request_and_respects_the_email_switch(): void
    {
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        $borrower = $campaign->borrower;
        $borrower->forceFill(['notification_preferences' => [NotificationPreferences::PAYMENTS => false]])->save();
        $borrower->notifications()->delete();

        $this->on('2026-12-23');
        $this->remind();

        $notification = $borrower->notifications()->sole();
        $this->assertSame(PaymentReminder::class, $notification->type);
        $this->assertSame([$campaign->ref, $this->row($campaign, 1)->ref], $notification->data['refs']);
        $this->assertSame('A payment is due on 26 Dec 2026.', NotificationFeed::for($borrower)['items'][0]['message']);
        $this->assertSame(route('borrower.campaigns.show', $campaign, false), NotificationFeed::urlFor($notification, $borrower));
        $this->assertSame(['database'], (new PaymentReminder($this->row($campaign, 1), PaymentReminder::DUE_SOON))->via($borrower));
        $borrower->forceFill(['notification_preferences' => null])->save();
        $this->assertSame(['database', 'mail'], (new PaymentReminder($this->row($campaign, 1), PaymentReminder::DUE_SOON))->via($borrower->fresh()));
    }

    public function test_tc_39_08_the_command_reports_what_it_sent_and_runs_every_morning(): void
    {
        $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000], ['markup_amount' => 1_000]);
        $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000]);
        Notification::fake();
        $this->on('2026-12-27');

        $this->artisan('repayments:remind')->expectsOutput('Reminders sent: 0 due soon, 1 late, 1 Mudarabah reports open.')->assertSuccessful();
        $this->artisan('repayments:remind')->expectsOutput('Reminders sent: 0 due soon, 0 late, 0 Mudarabah reports open.')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'repayments:remind'));
        $this->assertNotNull($event);
        $this->assertSame('5 8 * * *', $event->expression);
        $this->assertSame('Indian/Maldives', $event->timezone);
    }

    public function test_tc_39_09_no_reminder_wording_says_interest_or_guaranteed(): void
    {
        foreach (['conventional' => ['interest_rate_percent' => 12], 'murabahah' => ['markup_amount' => 1_000], 'mudarabah' => []] as $contract => $attributes) {
            [$campaign] = $this->paidOutCampaign($contract, 10_000, 3, [6_000, 4_000], $attributes);
            foreach ([PaymentReminder::DUE_SOON, PaymentReminder::LATE, PaymentReminder::REPORT_OPEN] as $kind) {
                $n = new PaymentReminder($this->row($campaign, 1), $kind);
                $this->assertDoesNotMatchRegularExpression('/interest|guarantee/i', $n->subject().' '.implode(' ', $n->lines()), "{$contract} {$kind}");
            }
        }
    }
}
