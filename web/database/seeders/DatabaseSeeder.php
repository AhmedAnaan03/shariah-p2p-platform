<?php

namespace Database\Seeders;

use App\Services\RepaymentService;
use App\Support\Legal\LegalAcceptances;
use App\Support\Reference;
use Database\Seeders\Demo\Cast;
use Database\Seeders\Demo\Environment;
use Database\Seeders\Demo\Story;
use Database\Seeders\Demo\Testers;
use Database\Seeders\Demo\Timeline;
use Illuminate\Database\Seeder;

/**
 * The demo platform (PB-46), for UAT, the report screenshots and the video. Run it with
 * `php artisan demo:reset` (which also rescores as a safety net and reconciles the ledger), or
 * `php artisan migrate:fresh --seed`. The risk service must be running: every request is
 * scored by the real model, so the seed stops if Flask doesn't answer /health.
 *
 * Built in three steps:
 *  1. Cast and Testers: the people, queued on a Timeline: registering, being verified, switching
 *     on investing or borrowing, and their periodic KYC reviews.
 *  2. Story: everything else that has happened: submissions, scores, decisions, pledges, payouts,
 *     refunds, repayments, Mudarabah reports, Shariah rule changes and a KYC update. The Timeline
 *     then plays it all in date order through the real services.
 *  3. Overdue instalments marked late, as the every-minute job would, and legal acceptances.
 *
 * Dates are counted back from Campaign::today(), so the data stays current whenever it is
 * seeded, and nothing is random, so every run tells the same story.
 *
 * UAT logins are in Testers (docs/uat/UAT-LOGINS.md). Demo logins (password DEMO_PASSWORD); the
 * full list with what each shows is in the README:
 *
 *   admin@example.com                       administrator (Aminath Nashwa)
 *   investor@example.com                    investor across many campaigns and every grade
 *   shariah-investor@example.com            Shariah-only investor, KYC update waiting for review
 *   borrower@example.com                    Individual who invests and borrows, KYC overdue
 *   sme@example.com                         SME (guest house), KYC due soon
 *   prohibited-sector-borrower@example.com  SME in a sector the Shariah rules prohibit
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Password for every demo account. It meets Password::defaults() so it can also be typed
     * into the change-password form as the "current password".
     */
    public const DEMO_PASSWORD = 'Demo#2026';

    public function run(): void
    {
        // PB-68: a whole demo starts its seeded reference sequence afresh, so every run writes the
        // same references (a seeder this one leads to, like WatchDeadlinesSeeder, carries on).
        Reference::seed(null);
        Environment::prepare();

        $timeline = new Timeline;
        $cast = new Cast($timeline, self::DEMO_PASSWORD);
        $cast->create();

        Testers::join($cast);
        (new Story($timeline, $cast))->tell();
        $timeline->run();
        Story::borrowerModes();

        RepaymentService::refreshLateStatus();

        // PB-65: every account has a record of the legal documents in force (backfilled, as the
        // migration does for accounts that existed before consent was recorded). PB-67: except
        // the returning tester, who has accepted only the earlier versions of two of them.
        LegalAcceptances::backfill();
        Testers::acceptedEarlierVersions();
    }
}
