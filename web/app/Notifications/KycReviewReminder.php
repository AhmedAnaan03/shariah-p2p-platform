<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\RespectsEmailPreferences;
use App\Support\KycReview;
use App\Support\NotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The periodic KYC review reminders (PB-62): once 14 days before the due date, and once when it
 * becomes overdue. Sent by `kyc:remind` (KycReminders), stored and emailed. The wording never
 * says interest, guaranteed, owed, instalment or late, so it suits every contract.
 */
class KycReviewReminder extends Notification
{
    use RespectsEmailPreferences;

    public const DUE_SOON = 'due_soon';

    public const OVERDUE = 'overdue';

    public function __construct(public readonly string $kind) {}

    /** PB-65: the Settings switch that controls this email; in-app is always sent. */
    protected function emailCategory(): string
    {
        return NotificationPreferences::KYC;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $due = KycReview::dueDate($notifiable)->format('j F Y');
        $mail = (new MailMessage)->greeting("Hello {$notifiable->name},");

        if ($this->kind === self::DUE_SOON) {
            $mail->subject('Your KYC review is due soon')
                ->line("Please check your details by {$due}. If nothing has changed, you can confirm them in one click.");
        } else {
            $mail->subject('Your KYC review is overdue')
                ->line("Your KYC review was due on {$due}. Until you update or confirm your details, you can't start new financing requests or new investments.")
                ->line('Everything you already have on the platform carries on as usual: payments, top-ups, withdrawals and existing financing.');
        }

        return $mail->action('Go to Update KYC', route($notifiable->portalPrefix().'.kyc.show'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'due_date' => KycReview::dueDate($notifiable)->toDateString(),
            'message' => $this->kind === self::DUE_SOON ? 'Your KYC review is due soon.' : 'Your KYC review is overdue.',
        ];
    }
}
