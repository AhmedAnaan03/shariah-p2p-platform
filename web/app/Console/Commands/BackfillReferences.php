<?php

namespace App\Console\Commands;

use App\Support\ReferenceBackfill;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Give any row without a reference number its one (PB-68). The migration that added the columns
 * already ran this; it is here for data imported or inserted by hand afterwards. Safe to run
 * any number of times: rows that already have a reference are left alone.
 *
 *   php artisan refs:backfill
 */
#[Signature('refs:backfill')]
#[Description('Give every row without a reference number (PB-68) its one; safe to run again')]
class BackfillReferences extends Command
{
    public function handle(): int
    {
        $filled = ReferenceBackfill::run();
        $this->table(['Reference', 'Rows filled'], collect($filled)->map(fn (int $n, string $type) => [$type, $n])->values()->all());
        $this->info(array_sum($filled) === 0 ? 'Every row already has a reference.' : 'Done.');

        return self::SUCCESS;
    }
}
