<?php

namespace App\Notifications;

use App\Models\KycUpdate;
use App\Models\User;
use App\Notifications\Concerns\CarriesReferences;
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
    use CarriesReferences;

    public function __construct(
        public readonly bool $approved,
        public readonly ?string $reason = null,
        public readonly bool $reviewRenewed = false,
        // ACCOUNTS-1: a financing application is worded as one, and its approval switches
        // borrowing on.
        public readonly string $kind = KycUpdate::KIND_UPDATE,
        // PB-68: the update's reference.
        public readonly ?string $ref = null,
    ) {}

    private function financing(): bool
    {
        return $this->kind === KycUpdate::KIND_FINANCING;
    }

    private function message(): string
    {
        return match (true) {
            $this->financing() && $this->approved => 'Your financing application has been approved. You can now submit financing requests.',
            $this->financing() => 'Your financing application was not approved.',
            $this->approved => 'Your updated details have been approved.',
            default => 'Your updated details were not approved.',
        };
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return $this->withReference($this->buildMail($notifiable), $notifiable);
    }

    private function buildMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting("Hello {$notifiable->name},")
            ->subject(rtrim(strtok($this->message(), '.'), '.'));

        if ($this->financing()) {
            if ($this->approved) {
                $mail->line('An administrator has checked your finances and salary slips, and borrowing is now switched on for your account.')
                    ->line('Your next KYC review is due on '.KycReview::dueDate($notifiable)->format('j F Y').'.');

                return $mail->action('Go to your financing requests', route('borrower.campaigns.index'));
            }

            return $mail->line('An administrator could not approve your financing application, so borrowing stays off. You can apply again.')
                ->line("Reason: {$this->reason}")
                ->action('Apply for financing', route('individual.apply-for-financing'));
        }

        if ($this->approved) {
            $mail->line('An administrator has checked and approved your updated details. They are now the details on your account.');
            if ($this->reviewRenewed) {
                $mail->line('Your next KYC review is due on '.KycReview::dueDate($notifiable)->format('j F Y').'.');
            }
        } else {
            $mail->line('An administrator could not approve your updated details, so the details you had before stay on your account.')
                ->line("Reason: {$this->reason}");
        }

        return $mail->action('Go to Update KYC', route($notifiable->portalPrefix().'.kyc.show'));
    }

    /** PB-68: the user's own update. */
    protected function references(User $notifiable): array
    {
        return $this->ref === null ? [] : [$this->ref];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'refs' => $this->references($notifiable),
            'decision' => $this->approved ? 'approved' : 'rejected',
            'reason' => $this->reason,
            'review_renewed' => $this->reviewRenewed,
            'kind' => $this->kind,
            'message' => $this->message(),
        ];
    }
}
