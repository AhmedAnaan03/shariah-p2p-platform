<?php

namespace App\Models;

use App\Exceptions\ContractRuleViolation;
use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An administrator's note on a campaign's risk assessment (PB-27): who wrote it, when, and
 * against which score. Append-only: an existing note can't be changed or deleted through
 * Eloquent, so a correction is a new note. Written only by RiskNoteController, which also logs it.
 *
 * Nothing is mass-assignable: the controller sets each column itself.
 */
class RiskNote extends Model
{
    use HasReference;

    /** PB-68: e.g. NTE-7K2Q9D. */
    public const REFERENCE_PREFIX = 'NTE';

    // Append-only table: it has created_at but no updated_at column.
    public const UPDATED_AT = null;

    /** Long enough for a short paragraph, short enough to stay a note. */
    public const MIN_LENGTH = 3;

    public const MAX_LENGTH = 2000;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ContractRuleViolation('A risk note can’t be changed. Add another note instead.'));
        static::deleting(fn () => throw new ContractRuleViolation('A risk note can’t be deleted.'));
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function riskScore(): BelongsTo
    {
        return $this->belongsTo(RiskScore::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
