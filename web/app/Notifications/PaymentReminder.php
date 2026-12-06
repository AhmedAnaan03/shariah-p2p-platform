<?php

namespace App\Notifications;

use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Notifications\Concerns\CarriesReferences;
use App\Notifications\Concerns\RespectsEmailPreferences;
use App\Support\Money;
use App\Support\NotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * PB-39: a borrower's payment reminders, sent by `repayments:remind` (RepaymentReminders), stored
 * for the notifications bell and emailed (the "Payments and schedules" switch in Settings).
 *
 *  - DUE_SOON: a conventional or Murabahah instalment is due within 3 days;
 *  - LATE: it was due and hasn't been paid. Late is a status, never a charge: no fee is added;
 *  - REPORT_OPEN: a Mudarabah period has reached its planned date, so its business report can be
 *    submitted. A Mudarabah's planned capital return is not a debt, so this one never says due,
 *    late, owed or instalment (SchedulePresenter).
 *
 * Shariah wording: never "interest" or "guaranteed", for any contract.
 */
class PaymentReminder extends Notification
{
    use CarriesReferences;
    use RespectsEmailPreferences;

    public const DUE_SOON = 'due_soon';

    public const LATE = 'late';

    public const REPORT_OPEN = 'report_open';

    public function __construct(public readonly RepaymentSchedule $schedule, public readonly string $kind) {}

    protected function emailCategory(): string
    {
        return NotificationPreferences::PAYMENTS;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject())->greeting("Hello {$notifiable->name},");
        foreach ($this->lines() as $line) {
            $mail->line($line);
        }
        $mail->line(FundingOutcome::SIMULATED)->action($this->kind === self::REPORT_OPEN ? 'Submit the report' : 'View your request', route('borrower.campaigns.show', $this->campaign()));

        return $this->withReference($mail, $notifiable);
    }

    public function subject(): string
    {
        $date = $this->date();

        return match ($this->kind) {
            self::DUE_SOON => "A payment is due on {$date}",
            self::LATE => 'A payment is late',
            self::REPORT_OPEN => "Your business report for period {$this->schedule->instalment_no} can be submitted",
        };
    }

    /**
     * The message lines, in order (also what the tests read).
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $title = $this->campaign()->title;
        $n = $this->schedule->instalment_no;
        $amount = Money::format(Money::fromDatabase($this->schedule->capital_due) + Money::fromDatabase($this->schedule->return_due));
        $date = $this->date();

        return match ($this->kind) {
            self::DUE_SOON => [
                "Instalment {$n} of \"{$title}\", {$amount}, is due on {$date}.",
                'You can pay it from your wallet on the request’s page. Make sure your wallet holds enough by then.',
            ],
            self::LATE => [
                "Instalment {$n} of \"{$title}\", {$amount}, was due on {$date} and hasn’t been paid yet.",
                'No fee or extra charge is added. Please pay it from your wallet as soon as you can.',
            ],
            self::REPORT_OPEN => [
                "Period {$n} of \"{$title}\" reached its planned date on {$date}, so you can now submit its business report: the period’s revenue, costs and the capital you return.",
                'An administrator reviews the report, and the investors’ share follows from the business’s actual results.',
            ],
        };
    }

    /** PB-68: the borrower's request and the instalment or period. */
    protected function references(User $notifiable): array
    {
        return [$this->campaign()->ref, $this->schedule->ref];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'refs' => $notifiable instanceof User ? $this->references($notifiable) : [],
            'campaign_id' => $this->schedule->campaign_id,
            'repayment_schedule_id' => $this->schedule->id,
            'kind' => $this->kind,
            'due_date' => $this->schedule->due_date->toDateString(),
            'message' => $this->subject().'.',
        ];
    }

    private function campaign(): Campaign
    {
        return $this->schedule->campaign;
    }

    private function date(): string
    {
        return $this->schedule->due_date->format('j M Y');
    }
}
