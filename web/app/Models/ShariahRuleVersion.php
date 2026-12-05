<?php

namespace App\Models;

use App\Exceptions\ContractRuleViolation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of the Shariah rules (PB-32): which sectors can't use a Shariah contract and which
 * Shariah contracts new requests may use. The rules in force are the highest version
 * (current()). Rows are never changed or deleted: ShariahRules::update() inserts the next
 * version, so a request's shariah_rule_version_id always points at the rules it was checked
 * against.
 *
 * The rules are rule-based screening at sector level, not a formal Shariah certification.
 *
 * Nothing is mass-assignable: only ShariahRules::update() and the PB-32 migration write rows.
 */
class ShariahRuleVersion extends Model
{
    // Append-only table: it has created_at but no updated_at column.
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'prohibited_sectors' => 'array',
            'allowed_contracts' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Versions are history: an existing row can't be changed or deleted through Eloquent.
     */
    protected static function booted(): void
    {
        static::updating(fn () => throw new ContractRuleViolation('A Shariah rules version can’t be changed. Save new rules instead.'));
        static::deleting(fn () => throw new ContractRuleViolation('A Shariah rules version can’t be deleted.'));
    }

    /**
     * The rules in force now. Read from the database on every call (no cache), so a change an
     * administrator saves applies to the very next request (PB-32 acceptance criterion).
     *
     * $lock: inside a transaction, 'shared' stops the rules changing until it commits (a request
     * being submitted); 'update' also stops other administrators saving at the same time.
     */
    public static function current(?string $lock = null): self
    {
        return static::query()
            ->orderByDesc('version')
            ->when($lock === 'shared', fn (Builder $q) => $q->sharedLock())
            ->when($lock === 'update', fn (Builder $q) => $q->lockForUpdate())
            ->firstOrFail();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Conventional requests are never limited by the Shariah rules.
     */
    public function allowsContract(string $contractType): bool
    {
        return ! Campaign::isShariahContract($contractType)
            || in_array($contractType, $this->allowed_contracts, true);
    }

    public function prohibitsSector(?string $sector): bool
    {
        return $sector !== null && in_array($sector, $this->prohibited_sectors, true);
    }

    /**
     * The version from which $sector has been prohibited without a break up to the rules in
     * force, or null when the current rules allow it (or there is no sector). For the admin's
     * campaign review: "Prohibited since rules v3".
     */
    public static function sectorProhibitedSince(?string $sector): ?int
    {
        if ($sector === null) {
            return null;
        }

        $since = null;
        foreach (static::query()->orderByDesc('version')->get(['version', 'prohibited_sectors']) as $rules) {
            if (! $rules->prohibitsSector($sector)) {
                break;
            }
            $since = $rules->version;
        }

        return $since;
    }

    /**
     * Why these rules refuse a new request with $contractType from this borrower, or null when
     * they allow it. Only Murabahah and Mudarabah requests can be refused: a contract switched
     * off, or an SME in a prohibited sector. An individual has no sector.
     */
    public function refusalFor(string $contractType, ?BorrowerProfile $profile): ?string
    {
        if (! Campaign::isShariahContract($contractType)) {
            return null;
        }

        if (! $this->allowsContract($contractType)) {
            return self::contractName($contractType).' requests are not being accepted at the moment. Choose another contract type.';
        }

        if ($profile?->isSme() && $this->prohibitsSector($profile->sector)) {
            return 'Under the platform’s Shariah rules, businesses in '.self::sectorName($profile->sector)
                .' can’t use a Murabahah or Mudarabah contract. Choose a conventional contract instead.';
        }

        return null;
    }

    /**
     * For the borrower's form: each Shariah contract these rules refuse for this borrower, with
     * the reason, so the picker can disable it. The server still checks on submit.
     *
     * @return array<string, string>
     */
    public function unavailableContractsFor(?BorrowerProfile $profile): array
    {
        $refused = [];
        foreach (Campaign::SHARIAH_CONTRACTS as $contract) {
            if (($reason = $this->refusalFor($contract, $profile)) !== null) {
                $refused[$contract] = $reason;
            }
        }

        return $refused;
    }

    public static function contractName(string $contractType): string
    {
        return ucfirst($contractType);
    }

    /** "alcohol and tobacco": a sector's label in lower case, for use inside a sentence. */
    public static function sectorName(string $sector): string
    {
        return mb_strtolower(BorrowerProfile::SECTORS[$sector] ?? $sector);
    }
}
