<?php

namespace App\Support;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\CampaignFinancials;

/**
 * Turns a campaign into the props its pages need (borrower, admin and marketplace), so every
 * page labels the same field the same way. Only the fields a page shows are sent, never the
 * whole model.
 */
final class CampaignPresenter
{
    public const CONTRACT_LABELS = [
        Campaign::CONTRACT_CONVENTIONAL => 'Conventional',
        Campaign::CONTRACT_MURABAHAH => 'Murabahah',
        Campaign::CONTRACT_MUDARABAH => 'Mudarabah',
    ];

    /**
     * What a list row needs.
     *
     * @return array<string, mixed>
     */
    public static function summary(Campaign $campaign): array
    {
        return [
            'id' => $campaign->id,
            // PB-68: only the admin and the borrower's own pages use the summary; an investor's
            // card never carries the campaign's reference (their pledge's stands in).
            'ref' => $campaign->ref,
            'title' => $campaign->title,
            'purpose' => $campaign->purpose,
            'purpose_label' => Campaign::PURPOSES[$campaign->purpose],
            'amount_requested' => (float) $campaign->amount_requested,
            'tenure_months' => $campaign->tenure_months,
            'contract_type' => $campaign->contract_type,
            'contract_label' => self::CONTRACT_LABELS[$campaign->contract_type],
            'is_shariah' => $campaign->isShariah(),
            'status' => $campaign->status,
            // What the status badge shows (PB-34: "returning" for a paid-out Mudarabah).
            'badge_status' => self::badgeStatus($campaign),
            'status_reason' => $campaign->status_reason,
            'submitted_at' => $campaign->submitted_at?->toIso8601String(),
            'approved_at' => $campaign->approved_at?->toIso8601String(),
            'funding_deadline' => $campaign->funding_deadline?->toIso8601String(),
            // The deadline's date in the Maldives ("18 Dec 2026"), so every viewer sees the same
            // date whatever their browser's time zone. The ISO time above is for counting days.
            'funding_deadline_label' => $campaign->fundingDeadlineLabel(),
        ];
    }

    /**
     * Everything about the request itself, for a detail page.
     *
     * @return array<string, mixed>
     */
    public static function details(Campaign $campaign): array
    {
        return [
            ...self::summary($campaign),
            'description' => $campaign->description,
            'business_background' => $campaign->business_background,
            'terms' => $campaign->termsForDisplay(),
        ];
    }

    /**
     * What a marketplace card needs (PB-16; component-api.d.ts, CampaignCard). The query must
     * have loaded borrower.borrowerProfile and currentRiskScore, and used withFunding().
     * An individual borrower's name is never sent: the card shows "Individual borrower".
     *
     * @return array<string, mixed>
     */
    public static function card(Campaign $campaign): array
    {
        $profile = $campaign->borrower->borrowerProfile;

        return [
            'id' => $campaign->id,
            'title' => $campaign->title,
            'business_name' => $profile?->business_name,
            'sector_label' => self::sectorLabel($profile),
            'purpose_label' => Campaign::PURPOSES[$campaign->purpose],
            'contract_type' => $campaign->contract_type,
            'is_shariah' => $campaign->isShariah(),
            'amount_requested' => (float) $campaign->amount_requested,
            'raised' => (float) ($campaign->raised_amount ?? 0),
            'investors' => (int) ($campaign->investors_count ?? 0),
            'tenure_months' => $campaign->tenure_months,
            // The figure and its unit, shown on two lines: "8.0%" / "in total".
            'rate' => $campaign->rateParts()[0],
            'rate_unit' => $campaign->rateParts()[1],
            // null until the campaign is scored (PB-25); the card then says "Not yet scored".
            'grade' => $campaign->currentRiskScore?->grade,
            'funding_deadline' => $campaign->funding_deadline?->toIso8601String(),
            'funding_deadline_label' => $campaign->fundingDeadlineLabel(),
            'url' => route('investor.campaigns.show', $campaign, false),
        ];
    }

    /**
     * Everything the investor's campaign page discloses (PB-17): the request, the borrower as
     * investors may see them (business name and sector for an SME, never an individual's name),
     * the projected return and funding. Never the income figures, address, ID or documents.
     *
     * @return array<string, mixed>
     */
    public static function forInvestor(Campaign $campaign): array
    {
        $profile = $campaign->borrower->borrowerProfile;

        return [
            ...self::card($campaign),
            'description' => $campaign->description,
            'business_background' => $campaign->business_background,
            'terms' => $campaign->termsForDisplay(),
            'projected_return' => $campaign->projectedReturn(),
            'contract_label' => self::CONTRACT_LABELS[$campaign->contract_type],
            'borrower' => [
                'borrowing_as' => $profile ? BorrowerProfile::TYPES[$profile->borrower_type] : null,
                'business_name' => $profile?->business_name,
                'sector_label' => $profile?->isSme() ? self::sectorLabel($profile) : null,
                'years_operating' => $profile?->isSme() ? $profile->years_operating : null,
            ],
        ];
    }

    /**
     * Where a campaign that is no longer open for pledges stands, for the investor's campaign
     * page (it replaces the pledge form). null while the campaign is open.
     *
     * @return array{status: string, tone: string, title: string, body: string}|null
     */
    public static function standing(Campaign $campaign): ?array
    {
        if ($campaign->isListed()) {
            return null;
        }

        [$tone, $title, $body] = match ($campaign->status) {
            // Past its deadline, waiting for the scheduled job (PB-20) to settle it.
            Campaign::STATUS_LIVE => ['info', 'Funding has closed', 'The deadline has passed and the result is being settled. If the target was reached the campaign is funded; if not, every pledge is refunded to the investors’ wallets.'],
            Campaign::STATUS_FUNDED => ['success', 'Fully funded', 'The target was reached. The money is being paid out to the borrower, and the schedule will appear here.'],
            Campaign::STATUS_FAILED => ['warning', 'Not funded', 'The target wasn’t reached by the deadline, so every pledge was refunded to the investors’ wallets.'],
            // PB-34: a Mudarabah's schedule is planned capital returns, not a debt.
            Campaign::STATUS_REPAYING => $campaign->isMudarabah()
                ? ['info', 'Funded and returning capital', 'The capital was paid out to the business, which plans to return it monthly. '.SchedulePresenter::MUDARABAH_CAPITAL_NOTE]
                : ['info', 'Funded and repaying', 'The money was paid out to the borrower, who is repaying it in monthly instalments.'],
            // PB-36, PB-29: a Mudarabah's capital is settled, never "repaid".
            Campaign::STATUS_COMPLETED => $campaign->isMudarabah()
                ? ['success', 'Capital settled', 'The capital is settled: returned to the investors, or reduced by a genuine business loss.']
                : ['success', 'Fully repaid', 'The borrower has repaid this campaign in full.'],
            'defaulted' => ['danger', 'Defaulted', 'The borrower has stopped repaying this campaign.'],
            Campaign::STATUS_SUSPENDED => ['warning', 'Suspended', 'The platform has paused this campaign, so it is closed to new pledges.'],
            default => ['info', 'Not open for pledges', 'This campaign is not open for pledges.'],
        };

        return [
            'status' => self::badgeStatus($campaign),
            'tone' => $tone,
            'title' => $title,
            'body' => $body,
        ];
    }

    /**
     * The status a campaign's StatusBadge shows: a live campaign past its deadline is "closed",
     * and a paid-out Mudarabah is "returning" (returning capital), never "repaying", because its
     * schedule is not a debt (PB-34).
     */
    public static function badgeStatus(Campaign $campaign): string
    {
        return match (true) {
            $campaign->status === Campaign::STATUS_LIVE && ! $campaign->isListed() => 'closed',
            $campaign->status === Campaign::STATUS_REPAYING && $campaign->isMudarabah() => 'returning',
            $campaign->status === Campaign::STATUS_COMPLETED && $campaign->isMudarabah() => 'capital-settled',
            default => $campaign->status,
        };
    }

    /**
     * The SME's sector, or "Individual borrower".
     */
    public static function sectorLabel(?BorrowerProfile $profile): string
    {
        if ($profile === null || ! $profile->isSme()) {
            return 'Individual borrower';
        }

        return BorrowerProfile::SECTORS[$profile->sector] ?? 'Other';
    }

    /**
     * The borrower's finances as label / value / mono rows (PB-14): a request's snapshot, or
     * since PB-58 the borrower's financial profile itself (the same field names). Annual income
     * is shown too, as the risk model uses it (monthly × 12).
     *
     * @return list<array{label: string, value: string, mono: bool}>
     */
    public static function finances(CampaignFinancials|BorrowerProfile $financials): array
    {
        return [
            ['label' => 'Monthly income', 'value' => self::money($financials->monthly_income), 'mono' => true],
            ['label' => 'Annual income (monthly × 12)', 'value' => self::money(CampaignFinancials::annualIncome($financials->monthly_income)), 'mono' => true],
            // PB-62: what the borrower declares is what they repay outside this platform; the
            // platform's own commitments are worked out (PlatformActivity) and added for the model.
            ['label' => 'Monthly repayments outside this platform', 'value' => self::money($financials->monthly_debt_repayments), 'mono' => true],
            ...($financials instanceof CampaignFinancials && (float) $financials->platform_monthly_commitments > 0
                ? [['label' => 'Monthly commitments on this platform', 'value' => self::money($financials->platform_monthly_commitments), 'mono' => true]]
                : []),
            ['label' => 'Time in current job or business', 'value' => CampaignFinancials::employmentLabel($financials->employment_years), 'mono' => false],
            ['label' => 'Housing', 'value' => CampaignFinancials::HOUSING[$financials->housing], 'mono' => false],
        ];
    }

    /**
     * The three self-declared credit history answers (PB-14), worded as the questions the
     * borrower answered, so an administrator can compare them with the MMA credit report.
     *
     * @return list<array{label: string, value: string, mono: bool}>
     */
    public static function creditHistory(CampaignFinancials|BorrowerProfile $financials): array
    {
        return [
            ['label' => 'Open loans, financing facilities and credit cards', 'value' => (string) $financials->open_credit_lines, 'mono' => true],
            ['label' => 'Repayments 30 or more days late in the past 2 years', 'value' => (string) $financials->late_payments_2y, 'mono' => true],
            ['label' => 'Court judgments, bankruptcies or debts written off', 'value' => (string) $financials->public_records, 'mono' => true],
        ];
    }

    /**
     * An SME request's business figures (PB-61), for the administrator and the borrower who
     * made it. Investors never get this: they see the health check's sentences, which quote
     * ratios rather than amounts.
     *
     * @return list<array{label: string, value: string, mono: bool}>|null
     */
    public static function businessDetails(Campaign $campaign): ?array
    {
        $details = $campaign->businessDetails;
        if ($details === null) {
            return null;
        }

        $band = config('business_health.sector_bands')[$details->sector] ?? 'medium';
        $years = (int) $details->years_trading;

        return [
            ['label' => 'Average monthly profit', 'value' => self::money($details->monthly_profit), 'mono' => true],
            ['label' => 'Revenue, last full year', 'value' => self::money($details->revenue_latest_year), 'mono' => true],
            ['label' => 'Revenue, the year before', 'value' => self::money($details->revenue_previous_year), 'mono' => true],
            ['label' => 'Monthly business financing outside this platform', 'value' => self::money($details->monthly_business_commitments), 'mono' => true],
            // PB-62: worked out from the schedules when the request was made, not declared.
            ...($details->platform_monthly_commitments !== null
                ? [['label' => 'Monthly commitments on this platform', 'value' => self::money($details->platform_monthly_commitments), 'mono' => true]]
                : []),
            ['label' => $campaign->isMudarabah() ? 'Planned monthly capital return' : 'New monthly payment', 'value' => self::money($details->monthly_payment ?? BusinessHealthInput::firstPaymentCents($campaign) / 100), 'mono' => true],
            ['label' => 'Years trading (from the profile)', 'value' => $years === 1 ? '1 year' : "{$years} years", 'mono' => false],
            ['label' => 'Sector (from the profile)', 'value' => (BorrowerProfile::SECTORS[$details->sector] ?? $details->sector)." · {$band} exposure band", 'mono' => false],
            // PB-67: snapshotted for the business-loan model; requests from before PB-67 have none.
            ...($details->employees !== null ? [['label' => 'Employees (from the profile)', 'value' => KycFields::employeesLabel($details->employees), 'mono' => true]] : []),
            ...($details->is_franchise !== null ? [['label' => 'Part of a franchise (from the profile)', 'value' => $details->is_franchise ? 'Yes' : 'No', 'mono' => false]] : []),
        ];
    }

    private static function money(mixed $value): string
    {
        return 'MVR '.number_format((float) $value, 2);
    }
}
