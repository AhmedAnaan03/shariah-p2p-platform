<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PB-65: a user's acceptance of one legal document version (App\Support\Legal\LegalAcceptances).
 * Append-only: rows are never changed, so there is no updated_at.
 */
#[Fillable(['user_id', 'document', 'version', 'accepted_at', 'ip_address', 'source'])]
class LegalAcceptance extends Model
{
    public const UPDATED_AT = null;

    public const SOURCE_REGISTRATION = 'registration';

    public const SOURCE_START_INVESTING = 'start_investing';

    public const SOURCE_BACKFILL = 'backfill';

    /** Accepted a newer version on the "We've updated our documents" screen. */
    public const SOURCE_UPDATE = 'update';

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
