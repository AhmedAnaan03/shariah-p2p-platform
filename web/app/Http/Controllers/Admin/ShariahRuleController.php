<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShariahRulesRequest;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\ShariahRuleVersion;
use App\Services\ShariahRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administrator's Shariah rules page (PB-32): which sectors can't use a Murabahah or
 * Mudarabah contract and which of the two new requests may use, saved as a new version with a
 * reason, plus the history of every version. Inside the admin portal group, so only
 * administrators reach it.
 *
 * After a save that newly prohibits a sector, the page lists the Shariah requests already in
 * that sector (waiting for review or live) with links to review them. They are not changed.
 *
 * The history is a short table on a settings page, so it has no ListFilters bar (an exception
 * recorded in docs/decisions.md).
 */
class ShariahRuleController extends Controller
{
    /** Flashed after a save: the new version and the sectors it newly prohibits. */
    public const SAVED_FLASH = 'shariahRulesSaved';

    public function index(Request $request): Response
    {
        $versions = ShariahRuleVersion::with('author')->orderBy('version')->get();
        $current = $versions->last();
        $saved = $request->session()->get(self::SAVED_FLASH);

        return Inertia::render('Admin/ShariahRules', [
            'current' => [
                'version' => $current->version,
                'saved_at' => $current->created_at->toIso8601String(),
                'saved_by' => $current->author?->name,
                'prohibited_sectors' => $current->prohibited_sectors,
                'allowed_contracts' => $current->allowed_contracts,
            ],
            'sectors' => collect(BorrowerProfile::SECTORS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'contracts' => Campaign::SHARIAH_CONTRACTS,
            'history' => $versions->map(fn (ShariahRuleVersion $version, int $i) => [
                'version' => $version->version,
                'saved_at' => $version->created_at->toIso8601String(),
                'saved_by' => $version->author?->name,
                'changes' => $i === 0 ? ['Initial rules'] : self::changeSummary(ShariahRules::changes($versions[$i - 1], $version)),
                'reason' => $version->reason,
            ])->reverse()->values(),
            'saved' => $saved ? [
                'version' => $saved['version'],
                'newly_prohibited' => array_map(fn (string $sector) => BorrowerProfile::SECTORS[$sector] ?? $sector, $saved['newly_prohibited']),
                'affected' => ShariahRules::affectedRequests($saved['newly_prohibited'])->map(fn (Campaign $campaign) => [
                    'id' => $campaign->id,
                    'title' => $campaign->title,
                    'business_name' => $campaign->borrower->borrowerProfile->business_name,
                    'sector_label' => BorrowerProfile::SECTORS[$campaign->borrower->borrowerProfile->sector] ?? $campaign->borrower->borrowerProfile->sector,
                    'contract_type' => $campaign->contract_type,
                    'status' => $campaign->status,
                    'url' => route('admin.campaigns.show', $campaign, false),
                ])->values(),
            ] : null,
            'updateUrl' => route('admin.shariah-rules.update'),
        ]);
    }

    public function update(ShariahRulesRequest $request, ShariahRules $rules): RedirectResponse
    {
        $previous = ShariahRuleVersion::current();
        $version = $rules->update(
            $request->user(),
            $request->validated('prohibited_sectors'),
            $request->validated('allowed_contracts'),
            $request->validated('reason'),
        );

        return to_route('admin.shariah-rules.index')
            ->with('status', "Version {$version->version} of the Shariah rules is in force. New requests are checked against it from now on.")
            ->with(self::SAVED_FLASH, [
                'version' => $version->version,
                'newly_prohibited' => ShariahRules::changes($previous, $version)['newly_prohibited'],
            ]);
    }

    /**
     * One line per kind of change, for the history table: "Prohibited: Tourism and hospitality".
     *
     * @param  array<string, list<string>>  $changes  ShariahRules::changes()
     * @return list<string>
     */
    private static function changeSummary(array $changes): array
    {
        $sectors = fn (array $keys) => implode(', ', array_map(fn (string $key) => BorrowerProfile::SECTORS[$key] ?? $key, $keys));
        $contracts = fn (array $keys) => implode(', ', array_map(ShariahRuleVersion::contractName(...), $keys));

        return array_values(array_filter([
            $changes['newly_prohibited'] ? 'Prohibited: '.$sectors($changes['newly_prohibited']) : null,
            $changes['newly_allowed_sectors'] ? 'Allowed again: '.$sectors($changes['newly_allowed_sectors']) : null,
            $changes['contracts_switched_off'] ? 'Switched off: '.$contracts($changes['contracts_switched_off']) : null,
            $changes['contracts_switched_on'] ? 'Switched on: '.$contracts($changes['contracts_switched_on']) : null,
        ]));
    }
}
