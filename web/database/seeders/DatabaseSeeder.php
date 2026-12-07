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
 * Built in four steps:
 *  1. Cast: the people, verified, with documents, dated back to when each joined.
 *  2. Story: everything that has happened, queued on a Timeline and played in date order through
 *     the real services: submissions, scores, decisions, pledges, payouts, refunds, repayments,
 *     Mudarabah reports, Shariah rule changes and a KYC update.
 *  3. Testers: clean UAT accounts (Testers::PASSWORD), with nothing on them but a top-up.
 *  4. Overdue instalments marked late, as the every-minute job would.
 *
 * Dates are counted back from Campaign::today(), so the data stays current whenever it is
 * seeded, and nothing is random, so every run tells the same story.
 *
 * Demo logins (password DEMO_PASSWORD); the full list with what each shows is in the README:
 *
 *   admin@example.com                       administrator (Aminath Nashwa)
 *   investor@example.com                    investor across 15 campaigns and every grade
 *   shariah-investor@example.com            Shariah-only investor, KYC update waiting for review
 *   borrower@example.com                    individual with two Mudarabah, KYC overdue
 *   sme@example.com                         SME (guest house), KYC due soon
 *   prohibited-sector-borrower@example.com  SME in a sector the Shariah rules prohibit
 *   pending-borrower@example.com            waiting in the verification queue
 *   new-investor@example.com                registered only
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

        (new Story($timeline, $cast))->tell();
        $timeline->run();
        Story::borrowerModes();

        Testers::create($cast);

        RepaymentService::refreshLateStatus();

        // PB-65: every account has a record of the legal documents in force (backfilled, as the
        // migration does for accounts that existed before consent was recorded).
        LegalAcceptances::backfill();

        // PB-67: the one account that has accepted only the earlier versions of the Privacy
        // Policy and Risk Disclosure, created after the backfill so it keeps them.
        Testers::createReturning($cast);
    }
}
