<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\InvestorPayout;
use App\Models\Pledge;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * An investor's position in each campaign they pledged to (PB-37), worked out from their
 * pledges and payouts every time, never stored. The investor dashboard, the Investments page
 * and Update KYC's "From your activity" figures (PlatformActivity::forInvestor) all add up these
 * rows, so they can never disagree.
 *
 * Per campaign, in cents:
 *   invested     pledges held in escrow or paid out (refunded ones don't count)
 *   held         still in escrow, waiting for the campaign to close
 *   settled      paid out to the borrower or business
 *   capitalBack  capital returned, including Mudarabah losses later restored from profit
 *   losses       a Mudarabah's genuine losses allocated to this investor
 *   returns      interest, markup or profit share received
 *   capitalOut   settled − capitalBack − losses: capital still with the borrower or business
 *
 * Only campaign-level details go with each row (title, contract, grade, status): never anything
 * about the borrower as a person.
 */
final class PortfolioPositions
{
    /**
     * The campaigns the investor has ever pledged to, refunded ones included, for a list page
     * to filter and search before for() works out the figures.
     *
     * @return Builder<Campaign>
     */
    public static function campaigns(User $investor): Builder
    {
        return Campaign::query()->whereIn('id', Pledge::select('campaign_id')->where('investor_id', $investor->id));
    }

    /**
     * One position per campaign, newest pledge first.
     *
     * @param  Builder<Campaign>|null  $campaigns  a filtered campaigns() query; all of them when null
     * @return list<array<string, mixed>>
     */
    public static function for(User $investor, ?Builder $campaigns = null): array
    {
        $list = ($campaigns ?? self::campaigns($investor))->with('currentRiskScore')->get()->keyBy('id');
        if ($list->isEmpty()) {
            return [];
        }

        $pledges = Pledge::where('investor_id', $investor->id)->whereIn('campaign_id', $list->keys())
            ->selectRaw('campaign_id, status, SUM(amount) as total, MAX(id) as latest')
            ->groupBy('campaign_id', 'status')->get();
        $payouts = InvestorPayout::where('investor_id', $investor->id)->whereIn('campaign_id', $list->keys())
            ->selectRaw('campaign_id, SUM(capital_amount) as capital, SUM(loss_restored_amount) as restored, SUM(return_amount) as ret, SUM(loss_amount) as loss')
            ->groupBy('campaign_id')->get()->keyBy('campaign_id');

        // PB-68: the investor's own pledge references for each campaign, newest first.
        $pledgeRefs = Pledge::where('investor_id', $investor->id)->whereIn('campaign_id', $list->keys())
            ->orderByDesc('id')->get(['campaign_id', 'ref'])->groupBy('campaign_id');
        $latestPledge = [];
        $byStatus = [];
        foreach ($pledges as $row) {
            $byStatus[$row->campaign_id][$row->status] = Money::fromDatabase($row->total);
            $latestPledge[$row->campaign_id] = max($latestPledge[$row->campaign_id] ?? 0, (int) $row->latest);
        }
        arsort($latestPledge);

        $positions = [];
        foreach (array_keys($latestPledge) as $id) {
            $campaign = $list[$id];
            $held = $byStatus[$id]['held'] ?? 0;
            $settled = $byStatus[$id]['settled'] ?? 0;
            $payout = $payouts[$id] ?? null;
            $capitalBack = Money::fromDatabase($payout?->capital) + Money::fromDatabase($payout?->restored);
            $losses = Money::fromDatabase($payout?->loss);

            $positions[] = [
                'campaign' => $campaign,
                'pledgeRefs' => ($pledgeRefs[$id] ?? collect())->pluck('ref')->all(),
                'investedCents' => $held + $settled,
                'heldCents' => $held,
                'settledCents' => $settled,
                'capitalBackCents' => $capitalBack,
                'lossesCents' => $losses,
                'returnsCents' => Money::fromDatabase($payout?->ret),
                // LedgerReconciler checks a capital account never goes below zero; max() only
                // keeps a display figure sane if it ever did.
                'capitalOutCents' => max(0, $settled - $capitalBack - $losses),
            ];
        }

        return $positions;
    }

    /**
     * The positions added up, in cents.
     *
     * @param  list<array<string, mixed>>  $positions
     * @return array{investedCents: int, heldCents: int, capitalBackCents: int, lossesCents: int, returnsCents: int, capitalOutCents: int}
     */
    public static function totals(array $positions): array
    {
        $sum = fn (string $key) => array_sum(array_column($positions, $key));

        return [
            'investedCents' => $sum('investedCents'),
            'heldCents' => $sum('heldCents'),
            'capitalBackCents' => $sum('capitalBackCents'),
            'lossesCents' => $sum('lossesCents'),
            'returnsCents' => $sum('returnsCents'),
            'capitalOutCents' => $sum('capitalOutCents'),
        ];
    }

    /**
     * Money still at work in a position: held in escrow plus capital still out.
     *
     * @param  array<string, mixed>  $position
     */
    public static function atWorkCents(array $position): int
    {
        return $position['heldCents'] + $position['capitalOutCents'];
    }

    /**
     * A position as a list row shows it: the campaign's own details and the figures as money
     * strings ("12500.00").
     *
     * @param  array<string, mixed>  $position
     * @return array<string, mixed>
     */
    public static function toRow(array $position): array
    {
        /** @var Campaign $campaign */
        $campaign = $position['campaign'];

        return [
            'id' => $campaign->id,
            // PB-68: the investor's own pledges' references (never the campaign's).
            'pledgeRefs' => $position['pledgeRefs'] ?? [],
            'title' => $campaign->title,
            'contract_type' => $campaign->contract_type,
            'contract_label' => CampaignPresenter::CONTRACT_LABELS[$campaign->contract_type],
            'grade' => $campaign->currentRiskScore?->grade,
            'badge_status' => CampaignPresenter::badgeStatus($campaign),
            'invested' => Money::fromCents($position['investedCents']),
            'held' => Money::fromCents($position['heldCents']),
            'capitalBack' => Money::fromCents($position['capitalBackCents']),
            'returns' => Money::fromCents($position['returnsCents']),
            'losses' => Money::fromCents($position['lossesCents']),
            'url' => route('investor.campaigns.show', $campaign, false),
        ];
    }
}
