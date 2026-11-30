<?php

namespace App\Console\Commands;

use App\Services\KycReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * PB-62: send the periodic KYC review reminders that are due (KycReminders). Scheduled daily;
 * safe to run any number of times, because each reminder goes out once per review period.
 */
#[Signature('kyc:remind')]
#[Description('Send the KYC review reminders: 14 days before the due date, and when it becomes overdue')]
class SendKycReminders extends Command
{
    public function handle(KycReminders $reminders): int
    {
        $sent = $reminders->run();
        $this->info("Sent {$sent['due_soon']} due-soon and {$sent['overdue']} overdue reminders.");

        return self::SUCCESS;
    }
}
