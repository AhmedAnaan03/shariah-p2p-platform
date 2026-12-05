<?php

namespace App\Models;

use App\Exceptions\ContractRuleViolation;
use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One administrator's decision on an account's verification (PB-11), with its reference
 * (VER-..., PB-68). Before PB-68 the audit entry was the only record; the backfill rebuilt a row
 * for each. Append-only, like the audit log: a new review is a new decision.
 */
class VerificationDecision extends Model
{
    use HasReference;

    /** PB-68: e.g. VER-7K2Q9D. */
    public const REFERENCE_PREFIX = 'VER';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ContractRuleViolation('A verification decision can’t be changed. A new review is a new decision.'));
        static::deleting(fn () => throw new ContractRuleViolation('A verification decision can’t be deleted.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function auditLog(): BelongsTo
    {
        return $this->belongsTo(AuditLog::class);
    }
}
