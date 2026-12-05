<?php

namespace App\Notifications\Concerns;

use App\Models\Campaign;
use App\Models\Pledge;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * PB-68: a notification names the reference of the record it is about, and only the recipient's
 * own: a borrower gets their request's (or report's) reference, an investor their own pledges'
 * references, never the campaign's. The email ends with a "Reference:" line and the in-app
 * notification stores the same list under `refs`.
 */
trait CarriesReferences
{
    /**
     * The recipient's own references for this notification's subject.
     *
     * @return list<string>
     */
    abstract protected function references(User $notifiable): array;

    /** The email with its closing "Reference: …" line, when it has one. */
    protected function withReference(MailMessage $mail, User $notifiable): MailMessage
    {
        $refs = $this->references($notifiable);
        if ($refs === []) {
            return $mail;
        }

        return $mail->line((count($refs) === 1 ? 'Reference: ' : 'References: ').implode(', ', $refs));
    }

    /**
     * An investor's own pledges in a campaign, oldest first.
     *
     * @return list<string>
     */
    protected static function pledgeRefs(Campaign $campaign, User $investor): array
    {
        return Pledge::where('campaign_id', $campaign->id)->where('investor_id', $investor->id)->orderBy('id')->pluck('ref')->all();
    }
}
