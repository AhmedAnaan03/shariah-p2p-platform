<?php

namespace App\Notifications\Concerns;

use App\Models\User;

/**
 * PB-65: a notification whose email the user can switch off in Settings. The in-app (database)
 * notification is always sent; the email only when the user wants this category
 * (App\Support\NotificationPreferences). Each notification says which category it is in
 * emailCategory(), which may depend on who receives it (a borrower or an investor).
 */
trait RespectsEmailPreferences
{
    abstract protected function emailCategory(): string;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $email = ! $notifiable instanceof User || $notifiable->wantsEmail($this->emailCategory());

        return $email ? ['database', 'mail'] : ['database'];
    }
}
