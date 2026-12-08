<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\RiskScore;
use App\Services\KycDocumentStore;
use App\Services\RiskServiceClient;
use App\Support\DestructiveCommandGuard;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\Environment;
use Database\Seeders\Demo\Testers;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * DEMO TOOL, local environment only (PB-46): rebuild the demo platform from nothing, for a UAT
 * session, the report screenshots or the video.
 *
 *   php artisan demo:reset                     asks first
 *   php artisan demo:reset --force             doesn't ask
 *   php artisan demo:reset --watch-deadlines   also two campaigns closing in 5 and 10 minutes
 *
 *  1. Checks the risk service answers /health, before anything is wiped.
 *  2. Deletes this database's uploaded document files (only the ones its rows point to).
 *  3. migrate:fresh --seed: every table rebuilt and DatabaseSeeder's demo told through the real
 *     services, every request scored by the real model.
 *  4. With --watch-deadlines, WatchDeadlinesSeeder.
 *  5. risk:rescore --sync, a safety net for any request left unscored (normally "nothing to do").
 *  6. wallet:reconcile, which must pass.
 *  7. Prints how many requests got each grade, and the logins.
 *
 * Run it on the morning of each UAT session, so overdue and due-soon states are right for the day.
 */
#[Signature('demo:reset {--force : Don\'t ask before wiping the database} {--watch-deadlines : Add two campaigns that close in 5 and 10 minutes, for a live demo}')]
#[Description('DEMO TOOL (local only): wipe the database and rebuild the demo data, then rescore and reconcile')]
class ResetDemo extends Command
{
    public const RESETTING = 'demo:resetting';

    public function handle(RiskServiceClient $risk): int
    {
        if (! app()->environment('local')) {
            $this->error(AdvanceDemoSchedule::ONLY_LOCAL);

            return self::FAILURE;
        }

        $database = config('database.connections.'.config('database.default').'.database');
        if (! $this->option('force') && ! $this->confirm("This wipes every table in the \"{$database}\" database and rebuilds the demo. Continue?")) {
            $this->info('Nothing was changed.');

            return self::SUCCESS;
        }

        // PB-65: confirmed (or --force), so the destructive command guard may let migrate:fresh
        // and db:seed run on this database.
        DestructiveCommandGuard::allow();

        $health = $risk->health();
        if ($health === null) {
            $this->error(Environment::RISK_SERVICE_DOWN);

            return self::FAILURE;
        }
        if (! $health['credit_report']) {
            $this->error(Environment::RISK_SERVICE_OLD);

            return self::FAILURE;
        }
        $this->info("Risk service is up (model {$health['model_version']}).");

        // PB-69: `composer run dev`'s scheduler settles deadlines and marks instalments late every
        // minute, in real time. On the half-built demo, whose dates are in the past, it would close
        // campaigns the story is still pledging to. The scheduled tasks skip while this is set.
        // (The file cache: migrate:fresh drops the database cache's table.)
        Cache::store('file')->put(self::RESETTING, true, now()->addHour());
        try {
            return $this->rebuild();
        } finally {
            Cache::store('file')->forget(self::RESETTING);
        }
    }

    /** True while demo:reset is rebuilding the database: the scheduled tasks wait. */
    public static function resetting(): bool
    {
        return Cache::store('file')->has(self::RESETTING);
    }

    private function rebuild(): int
    {
        $this->deleteDocumentFiles();

        $steps = [
            ['migrate:fresh', ['--seed' => true, '--force' => true]],
            ...($this->option('watch-deadlines') ? [['db:seed', ['--class' => 'WatchDeadlinesSeeder', '--force' => true]]] : []),
            ['risk:rescore', ['--sync' => true]],
        ];
        foreach ($steps as [$command, $arguments]) {
            $this->line('');
            $this->info("php artisan {$command}");
            if ($this->call($command, $arguments) !== self::SUCCESS) {
                $this->error("{$command} failed, so the demo is not ready.");

                return self::FAILURE;
            }
        }

        $this->line('');
        $this->info('php artisan wallet:reconcile');
        if ($this->call('wallet:reconcile') !== self::SUCCESS) {
            $this->error('The ledger does not reconcile, so the demo is not ready.');

            return self::FAILURE;
        }

        $this->grades();
        $this->logins();

        return self::SUCCESS;
    }

    /**
     * The files the current database's documents point to. Files belonging to another database
     * on the same disk (the screenshot database) are left alone.
     */
    private function deleteDocumentFiles(): void
    {
        try {
            if (! Schema::hasTable('kyc_documents')) {
                return;
            }
            $paths = KycDocument::pluck('storage_path')->all();
        } catch (Throwable) {
            return; // no database yet
        }

        Storage::disk(KycDocumentStore::DISK)->delete($paths);
        $this->info('Deleted '.count($paths).' uploaded document files from the old data.');
    }

    private function grades(): void
    {
        $counts = array_fill_keys(RiskScore::GRADES, 0);
        foreach (Campaign::with('currentRiskScore')->get() as $campaign) {
            if ($grade = $campaign->currentRiskScore?->grade) {
                $counts[$grade]++;
            }
        }

        $this->line('');
        $this->table(['Grade', 'Requests'], array_map(null, array_keys($counts), array_values($counts)));
        $missing = array_keys(array_filter($counts, fn (int $n) => $n === 0));
        if ($missing !== []) {
            $this->warn('No request has grade '.implode(', ', $missing).'. Check the risk service is running model v1.0.0.');
        }
    }

    private function logins(): void
    {
        $this->line('');
        $this->info('UAT tester logins (password '.Testers::PASSWORD.'), see docs/uat/UAT-GUIDE.md:');
        $this->table(['Email', 'Account'], [
            ...array_map(fn (array $t) => [$t[0], 'Individual, invests and borrows, MVR 50,000 in the wallet'], Testers::BOTH),
            ...array_map(fn (array $t) => [$t[0], 'Individual, invests only, MVR 50,000 in the wallet'], Testers::INVESTORS),
            ...array_map(fn (array $t) => [$t[0], 'Individual, borrows only'], Testers::BORROWERS),
            ...array_map(fn (array $t) => [$t[0], 'Individual, verified, neither side on yet'], Testers::NEW),
            ...array_map(fn (array $t) => [$t[0], 'SME, borrows only ('.$t[4][0].')'], Testers::SMES),
            [Testers::RETURNING[0], 'Individual, invests only, MVR 50,000; asked to accept the updated Privacy Policy and Risk Disclosure'],
            [Testers::ADMIN[0], 'Administrator'],
        ]);
        $this->info('Demo characters (password '.DatabaseSeeder::DEMO_PASSWORD.'): admin@, investor@, shariah-investor@, borrower@, sme@, prohibited-sector-borrower@, pending-borrower@ and new-investor@example.com. See the README.');
    }
}
