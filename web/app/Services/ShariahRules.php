<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves the Shariah rules an administrator configures (PB-32). Each save is a new version, never
 * an edit, and writes an audit entry with what changed and why, in one transaction.
 *
 * Saving only affects requests made from then on: StoreCampaignRequest and
 * CampaignSubmissionService read ShariahRuleVersion::current() for every new request. Requests
 * already submitted or live are never changed here; affectedRequests() lists the ones in a newly
 * prohibited sector so the administrator can review them by hand.
 */
class ShariahRules
{
    /** Requests that can still be acted on: waiting for review, or open to investors. */
    public const OPEN_STATUSES = [Campaign::STATUS_SUBMITTED, Campaign::STATUS_LIVE];

    /**
     * Save the next version. The arrays are already validated (ShariahRulesRequest) and are
     * stored in the order of BorrowerProfile::SECTORS and Campaign::SHARIAH_CONTRACTS, so two
     * versions with the same rules always store the same JSON.
     *
     * @param  list<string>  $prohibitedSectors
     * @param  list<string>  $allowedContracts
     */
    public function update(User $admin, array $prohibitedSectors, array $allowedContracts, string $reason): ShariahRuleVersion
    {
        return DB::transaction(function () use ($admin, $prohibitedSectors, $allowedContracts, $reason) {
            // Locks the version in force, so two administrators saving at once get versions N+1
            // and N+2 in turn, and a request being submitted finishes on the rules it read first.
            $previous = ShariahRuleVersion::current('update');

            $version = new ShariahRuleVersion;
            $version->version = $previous->version + 1;
            $version->prohibited_sectors = self::ordered($prohibitedSectors, array_keys(BorrowerProfile::SECTORS));
            $version->allowed_contracts = self::ordered($allowedContracts, Campaign::SHARIAH_CONTRACTS);
            $version->reason = $reason;
            $version->author()->associate($admin);
            $version->save();

            AuditLog::record('shariah_rules.updated', $version, [
                'version' => $version->version,
                'previous_version' => $previous->version,
                'reason' => $reason,
                'prohibited_sectors' => ['before' => $previous->prohibited_sectors, 'after' => $version->prohibited_sectors],
                'allowed_contracts' => ['before' => $previous->allowed_contracts, 'after' => $version->allowed_contracts],
                ...self::changes($previous, $version),
            ], $admin);

            return $version;
        });
    }

    /**
     * What changed from $before to $after, as lists of keys. Used by the audit entry, the
     * history table and the confirmation notice.
     *
     * @return array{newly_prohibited: list<string>, newly_allowed_sectors: list<string>, contracts_switched_on: list<string>, contracts_switched_off: list<string>}
     */
    public static function changes(ShariahRuleVersion $before, ShariahRuleVersion $after): array
    {
        return [
            'newly_prohibited' => array_values(array_diff($after->prohibited_sectors, $before->prohibited_sectors)),
            'newly_allowed_sectors' => array_values(array_diff($before->prohibited_sectors, $after->prohibited_sectors)),
            'contracts_switched_on' => array_values(array_diff($after->allowed_contracts, $before->allowed_contracts)),
            'contracts_switched_off' => array_values(array_diff($before->allowed_contracts, $after->allowed_contracts)),
        ];
    }

    /**
     * Murabahah and Mudarabah requests, waiting for review or live, from SMEs whose business is
     * now in one of $sectors. The business's current sector is used (its verified profile),
     * because the rules screen the business as it is now. Nothing here changes them.
     *
     * @param  list<string>  $sectors
     * @return Collection<int, Campaign>
     */
    public static function affectedRequests(array $sectors): Collection
    {
        if ($sectors === []) {
            return new Collection;
        }

        return Campaign::query()
            ->whereIn('contract_type', Campaign::SHARIAH_CONTRACTS)
            ->whereIn('status', self::OPEN_STATUSES)
            ->whereHas('borrower.borrowerProfile', fn (Builder $q) => $q->where('borrower_type', 'sme')->whereIn('sector', $sectors))
            ->with('borrower.borrowerProfile')
            // Waiting for review first (they need a decision anyway), then live.
            ->orderByRaw("FIELD(status, 'submitted', 'live')")
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<string>  $values
     * @param  list<string>  $order
     * @return list<string>
     */
    private static function ordered(array $values, array $order): array
    {
        return array_values(array_intersect($order, $values));
    }
}
