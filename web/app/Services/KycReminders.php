<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use App\Notifications\KycReviewReminder;
use App\Support\KycReview;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sends the periodic KYC review reminders (PB-62): once when a review becomes due soon (14 days
 * or fewer before the due date) and once when it becomes overdue. users.kyc_due_soon_notified_at
 * and kyc_overdue_notified_at record what went out, and renewing the review clears them, so the
 * next period gets its own reminders. An account with an update waiting for review gets none:
 * it is under review, not overdue.
 *
 * Run every day by `kyc:remind` (routes/console.php); the demo tool calls remind() straight
 * after moving a review date, so the reminder appears at once.
 */
class KycReminders
{
    /**
     * @return array{due_soon: int, overdue: int}
     */
    public function run(): array
    {
        $sent = ['due_soon' => 0, 'overdue' => 0];

        User::query()
            ->where('status', 'verified')
            ->whereHas('role', fn (Builder $roles) => $roles->whereIn('name', [Role::BORROWER, Role::INVESTOR]))
            ->with(['role', 'pendingKycUpdate'])
            ->chunkById(200, function ($users) use (&$sent) {
                foreach ($users as $user) {
                    if ($kind = $this->remind($user)) {
                        $sent[$kind]++;
                    }
                }
            });

        return $sent;
    }

    /**
     * Send this user the reminder their review is due, if they haven't had it this period.
     * Returns which one was sent, or null.
     */
    public function remind(User $user): ?string
    {
        $state = KycReview::state($user);

        if ($state === KycReview::OVERDUE && $user->kyc_overdue_notified_at === null) {
            $user->forceFill(['kyc_overdue_notified_at' => now()])->save();
            $user->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));

            return KycReviewReminder::OVERDUE;
        }

        if ($state === KycReview::DUE_SOON && $user->kyc_due_soon_notified_at === null) {
            $user->forceFill(['kyc_due_soon_notified_at' => now()])->save();
            $user->notify(new KycReviewReminder(KycReviewReminder::DUE_SOON));

            return KycReviewReminder::DUE_SOON;
        }

        return null;
    }
}
