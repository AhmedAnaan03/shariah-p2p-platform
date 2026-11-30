<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\KycReview;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a verified user an administrator approved or rejected their KYC update (PB-62). Stored
 * in the notifications table (PB-39's notification centre) and emailed, like
 * VerificationDecided. Sent after the decision has committed.
 */
class KycUpdateDecided extends Notification
{
    public function __construct(
        public readonly bool $approved,
        public readonly ?string $reason = null,
        public readonly bool $reviewRenewed = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting("Hello {$notifiable->name},")
            ->subject($this->approved ? 'Your updated details have been approved' : 'Your updated details were not approved');

        if ($this->approved) {
            $mail->line('An administrator has checked and approved your updated details. They are now the details on your account.');
            if ($this->reviewRenewed) {
                $mail->line('Your next KYC review is due on '.KycReview::dueDate($notifiable)->format('j F Y').'.');
            }
        } else {
            $mail->line('An administrator could not approve your updated details, so the details you had before stay on your account.')
                ->line("Reason: {$this->reason}");
        }

        return $mail->action('Go to Update KYC', route($notifiable->role->name.'.kyc.show'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'decision' => $this->approved ? 'approved' : 'rejected',
            'reason' => $this->reason,
            'review_renewed' => $this->reviewRenewed,
            'message' => $this->approved ? 'Your updated details have been approved.' : 'Your updated details were not approved.',
        ];
    }
}
