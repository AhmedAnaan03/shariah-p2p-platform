<?php

namespace App\Console\Commands;

use App\Models\StagedUpload;
use App\Services\KycDocumentStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * PB-69 (hand-test fix): delete the files uploaded from a form that was never sent (an
 * abandoned form), 24 hours after they were uploaded: the row and its encrypted file. Scheduled
 * every hour (routes/console.php); safe to run by hand or twice at once. Never logs a file's
 * name, only how many went.
 *
 *   php artisan uploads:prune
 */
#[Signature('uploads:prune')]
#[Description('Delete files uploaded from forms that were never sent, after 24 hours')]
class PruneStagedUploads extends Command
{
    public function handle(KycDocumentStore $store): int
    {
        $deleted = 0;
        StagedUpload::where('created_at', '<', now()->subHours(StagedUpload::KEEP_HOURS))
            ->orderBy('created_at')
            ->each(function (StagedUpload $upload) use ($store, &$deleted) {
                $store->discardStaged($upload);
                $deleted++;
            });

        $this->info("Unsent uploads deleted: {$deleted}.");

        return self::SUCCESS;
    }
}
