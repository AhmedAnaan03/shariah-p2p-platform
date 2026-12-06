<?php

namespace App\Console\Commands;

use App\Services\RepaymentReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * PB-39: remind borrowers of instalments due within 3 days or late, and Mudarabah businesses that
 * a period's report can be submitted (RepaymentReminders). Each goes out once; scheduled every
 * morning (routes/console.php) and safe to run by hand.
 *
 *   php artisan repayments:remind
 */
#[Signature('repayments:remind')]
#[Description('Send payment reminders: due within 3 days, late, or a Mudarabah report ready to submit')]
class SendPaymentReminders extends Command
{
    public function handle(RepaymentReminders $reminders): int
    {
        $sent = $reminders->run();
        $this->info("Reminders sent: {$sent['due_soon']} due soon, {$sent['late']} late, {$sent['report_open']} Mudarabah reports open.");

        return self::SUCCESS;
    }
}
