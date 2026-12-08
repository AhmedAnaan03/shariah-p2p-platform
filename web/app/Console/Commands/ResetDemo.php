<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Models\KycDocument;
use App\Models\RiskScore;
use App\Models\StagedUpload;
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
use Symfony\Component\Console\Helper\TableSeparator;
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
 *  2. Deletes this database's uploaded files (only the ones its rows point to).
 *  3. migrate:fresh --seed: every table rebuilt and DatabaseSeeder's demo told through the real
 *     services, every request scored by the real model.
 *  4. With --watch-deadlines, WatchDeadlinesSeeder.
 *  5. risk:rescore --sync, a safety net for any request left unscored (normally "nothing to do").
 *  6. wallet:reconcile, which must pass.
 *  7. Prints how many requests got each grade, for each model and stage, and the logins.
 *
 * Run it on the morning of each UAT session, so overdue and due-soon states are right for the day.
 */
#[Signature('demo:reset {--force : Don\'t ask before wiping the database} {--watch-deadlines : Add two campaigns that close in 5 and 10 minutes, for a live demo}')]
#[Description('DEMO TOOL (local only): wipe the database and rebuild the demo data, then rescore and reconcile')]
class ResetDemo extends Command
{
    public const RESETTING = 'demo:resetting';

    private const STAGES = [
        'Awaiting review' => [Campaign::STATUS_SUBMITTED],
        'Live' => [Campaign::STATUS_LIVE],
        'Completed' => [Campaign::STATUS_COMPLETED],
        'Repaying' => [Campaign::STATUS_REPAYING],
        'Rejected, unfunded or suspended' => [Campaign::STATUS_REJECTED, Campaign::STATUS_FAILED, Campaign::STATUS_SUSPENDED],
    ];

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
        $this->deleteUploadedFiles();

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

    private function deleteUploadedFiles(): void
    {
        $paths = self::uploadedFiles();
        Storage::disk(KycDocumentStore::DISK)->delete($paths);
        $this->info('Deleted '.count($paths).' uploaded files from the old data.');
    }

    /**
     * The files the current database's documents point to and (PB-70) the ones chosen in a form
     * that was never sent. Files belonging to another database on the same disk (the screenshot
     * database) are left alone.
     *
     * @return list<string>
     */
    public static function uploadedFiles(): array
    {
        $paths = [];
        try {
            foreach ([KycDocument::class, StagedUpload::class] as $model) {
                if (Schema::hasTable((new $model)->getTable())) {
                    $paths = [...$paths, ...$model::pluck('storage_path')->all()];
                }
            }
        } catch (Throwable) {
            // No database yet.
        }

        return $paths;
    }

    /** PB-70: how many requests got each grade, for each risk model and stage. */
    private function grades(): void
    {
        $campaigns = Campaign::with('currentRiskScore')->get()->filter(fn (Campaign $campaign) => $campaign->currentRiskScore?->grade !== null);

        foreach ([RiskScore::FAMILY_INDIVIDUAL => 'Individuals (personal model)', RiskScore::FAMILY_SME => 'SMEs (business-loan model)'] as $family => $label) {
            $scored = $campaigns->where('currentRiskScore.model_family', $family);
            $row = fn (string $name, $group) => [$name, ...array_map(fn (string $grade) => $group->where('currentRiskScore.grade', $grade)->count(), RiskScore::GRADES), $group->count()];
            $rows = [];
            foreach (self::STAGES as $stage => $statuses) {
                $rows[] = $row($stage, $scored->whereIn('status', $statuses));
            }

            $this->line('');
            $this->info($label);
            $this->table(['Requests', ...RiskScore::GRADES, 'Total'], [...$rows, new TableSeparator, $row('All', $scored)]);
            $missing = array_diff(RiskScore::GRADES, $scored->pluck('currentRiskScore.grade')->all());
            if ($missing !== []) {
                $this->warn('No request has grade '.implode(', ', $missing).'. Check the risk service is running model v1.0.0.');
            }
        }
    }

    private function logins(): void
    {
        $this->line('');
        $this->info('UAT logins (password '.Testers::PASSWORD.'), see docs/uat/UAT-LOGINS.md:');
        $this->table(['Email', 'Account'], [
            ...array_map(fn (string $key) => [Testers::email($key), 'Individual, invests only, MVR 50,000 in the wallet'], array_keys(Testers::INVESTORS)),
            ...array_map(fn (string $key) => [Testers::email($key), 'Individual, invests and borrows'], array_keys(Testers::BORROWERS)),
            ...array_map(fn (string $key, array $person) => [Testers::email($key), 'SME ('.$person['business'][0].')'], array_keys(Testers::SMES), Testers::SMES),
            ...array_map(fn (string $key, array $person) => [Testers::email($key), "Individual, registered only (ID number {$person['national_id']})"], array_keys(Testers::NEW), Testers::NEW),
            [Testers::RETURNING, 'Individual, asked to accept the updated Privacy Policy and Risk Disclosure'],
            [Testers::ADMIN, 'Administrator'],
        ]);
        $this->info('Demo characters (password '.DatabaseSeeder::DEMO_PASSWORD.'): admin@, investor@, shariah-investor@, borrower@, sme@ and prohibited-sector-borrower@example.com. See the README.');
    }
}
