<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\DemoCommand;
use App\Models\User;
use App\Services\DemoClock;
use App\Support\AccountType;
use App\Support\KycReview;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * DEMO TOOL, local environment only (PB-62): move a verified user's KYC review so it is due soon
 * (in 7 days) or overdue (7 days ago), and send the reminder that now applies, so the review can
 * be shown without waiting 90 days. The clock stays; the stored review date moves.
 *
 *   php artisan demo:kyc-review                                 list the verified users
 *   php artisan demo:kyc-review investor@amanah.test            due soon
 *   php artisan demo:kyc-review USR-4TN6WB --overdue              overdue
 */
#[Signature('demo:kyc-review {user? : The user\'s id, reference or email; leave out to list them} {--overdue : Overdue instead of due soon}')]
#[Description('DEMO TOOL (local only): make a verified user\'s KYC review due soon or overdue')]
class MoveDemoKycReview extends Command
{
    use DemoCommand;

    public function handle(DemoClock $clock): int
    {
        if (! $this->local()) {
            return self::FAILURE;
        }

        if ($this->argument('user') === null) {
            $this->table(['Id', 'Ref', 'Name', 'Email', 'Account', 'Review due', 'State'], User::customers()->where('status', 'verified')->orderBy('name')->get()
                ->map(fn (User $user) => [$user->id, $user->ref, $user->name, $user->email, AccountType::label($user->account_type), KycReview::dueDate($user)->toDateString(), KycReview::state($user) ?? 'current']));

            return self::SUCCESS;
        }

        $user = $this->findUser($this->argument('user'));
        if ($user === null) {
            $this->error('No user has that id, reference or email.');

            return self::FAILURE;
        }

        try {
            $moved = $clock->moveKycReview($user, $this->option('overdue') ? KycReview::OVERDUE : KycReview::DUE_SOON);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->warn('DEMO TOOL: KYC review date changed for demonstration.');
        $this->info("{$user->name}: the KYC review is now ".($this->option('overdue') ? 'overdue' : 'due soon')." (due {$moved['due_date']}). The reminder that applies was sent.");

        return self::SUCCESS;
    }
}
