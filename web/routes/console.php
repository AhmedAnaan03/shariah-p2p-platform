<?php

use App\Console\Commands\ResetDemo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| PB-20: every minute, settle campaigns whose funding deadline has passed (funded, or every
| pledge refunded). `composer dev` runs the scheduler (schedule:work) alongside the server, so
| this happens automatically locally; in production a cron entry runs `schedule:run` each minute.
| withoutOverlapping() skips a run while the previous one is still going (the settlement itself
| is safe either way: it locks each campaign).
*/
Schedule::command('campaigns:settle-deadlines')->everyMinute()->withoutOverlapping()->skip(fn () => ResetDemo::resetting());

/*
| PB-35: every minute, mark unpaid instalments past their due date as late. A status only: there
| are no late fees or penalty charges for any contract, and a Mudarabah is never late.
*/
Schedule::command('repayments:mark-late')->everyMinute()->withoutOverlapping()->skip(fn () => ResetDemo::resetting());

/*
| PB-62: the periodic KYC review reminders, once a day. Each goes out once per review period
| (14 days before the due date, and when it becomes overdue), so running it again is harmless.
*/
Schedule::command('kyc:remind')->dailyAt('08:00')->timezone('Indian/Maldives')->withoutOverlapping()->skip(fn () => ResetDemo::resetting());
/*
| PB-39: payment reminders, once a day after the late statuses are up to date: an instalment due
| within 3 days or late, or a Mudarabah period whose report can be submitted. Each goes out once
| (repayment_schedules records it), so running it again is harmless.
*/
Schedule::command('repayments:remind')->dailyAt('08:05')->timezone('Indian/Maldives')->withoutOverlapping()->skip(fn () => ResetDemo::resetting());
/*
| PB-69: files uploaded from a form that was never sent are deleted 24 hours after upload.
*/
Schedule::command('uploads:prune')->hourly()->withoutOverlapping()->skip(fn () => ResetDemo::resetting());

/*
| PB-69: every task above skips while demo:reset is rebuilding the database: in real time, the
| half-built demo's past deadlines and due dates would be settled under the story's feet.
*/
