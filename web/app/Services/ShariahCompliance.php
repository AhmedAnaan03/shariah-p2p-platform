<?php

namespace App\Services;

use App\Exceptions\ShariahViolation;
use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Support\Money;

/**
 * The Shariah compliance engine (PB-30): the checks a Murabahah or Mudarabah must pass at each of
 * the three moments money is committed, and the log of every refusal.
 *
 *   creation   no rate on a Shariah contract; the contract switched on; the SME's sector not
 *              prohibited (the PB-32 rules in force, ShariahRuleVersion::refusalFor)
 *   pledge     the SME's current sector not prohibited. A sector prohibited after the campaign
 *              went live stops new pledges; the campaign and the pledges already made are left
 *              exactly as they are (PB-32's rule, decisions.md 5 Dec 2026)
 *   repayment  a Mudarabah has no fixed instalments (returns come only from reported profit);
 *              a Murabahah's schedule still adds up to the agreed sale price and markup, and each
 *              payment is exactly the scheduled capital and markup, with nothing added for paying
 *              late
 *
 * Conventional campaigns are outside the engine: every check passes for them. Neither is the
 * investor's or borrower's own Shariah mode a rule (PB-31, PB-65): hiding conventional campaigns
 * from a Shariah mode investor is their view, not a contract breaking the rules, so it isn't
 * logged here.
 *
 * Each check throws ShariahViolation inside the caller's transaction, so nothing is written. The
 * caller logs it with log() once the transaction has rolled back; logging inside would roll the
 * audit entry back with everything else.
 */
class ShariahCompliance
{
    public const STAGE_CREATION = 'creation';

    public const STAGE_PLEDGE = 'pledge';

    public const STAGE_REPAYMENT = 'repayment';

    public const RATE_ON_SHARIAH_CONTRACT = 'rate_on_shariah_contract';

    public const CONTRACT_NOT_ALLOWED = 'contract_not_allowed';

    public const PROHIBITED_SECTOR = 'prohibited_sector';

    public const MUDARABAH_FIXED_PAYMENT = 'mudarabah_fixed_payment';

    public const MARKUP_CHANGED = 'markup_changed';

    public const PAYMENT_NOT_AS_SCHEDULED = 'payment_not_as_scheduled';

    /** Plain-language names for the audit log viewer (PB-41). */
    public const REASON_LABELS = [
        self::RATE_ON_SHARIAH_CONTRACT => 'Rate sent with a Murabahah or Mudarabah',
        self::CONTRACT_NOT_ALLOWED => 'Contract switched off in the Shariah rules',
        self::PROHIBITED_SECTOR => 'Business in a prohibited sector',
        self::MUDARABAH_FIXED_PAYMENT => 'Fixed payment on a Mudarabah',
        self::MARKUP_CHANGED => 'Schedule no longer matches the agreed markup',
        self::PAYMENT_NOT_AS_SCHEDULED => 'Payment differs from the scheduled amount',
    ];

    /** The message for a rate sent with a Shariah contract (the form request uses it too). */
    public const RATE_MESSAGE = 'Only a conventional request can carry a rate. Remove it for a Murabahah or Mudarabah contract.';

    /**
     * Creation: every way a new $contractType request from $borrower breaks $rules, in the order
     * the form shows them; empty when it complies. $rateSent: whether the request carries a rate.
     *
     * @return list<ShariahViolation>
     */
    public static function creationViolations(User $borrower, ?string $contractType, bool $rateSent, ShariahRuleVersion $rules): array
    {
        if (! Campaign::isShariahContract($contractType)) {
            return [];
        }

        $profile = $borrower->borrowerProfile;
        $details = ['contract_type' => $contractType, 'shariah_rule_version' => $rules->version, 'sector' => $profile?->isSme() ? $profile->sector : null];
        $violations = [];

        if ($rateSent) {
            $violations[] = new ShariahViolation(self::STAGE_CREATION, self::RATE_ON_SHARIAH_CONTRACT, self::RATE_MESSAGE, details: $details);
        }

        if (($refusal = $rules->refusalFor($contractType, $profile)) !== null) {
            $reason = $rules->allowsContract($contractType) ? self::PROHIBITED_SECTOR : self::CONTRACT_NOT_ALLOWED;
            $violations[] = new ShariahViolation(self::STAGE_CREATION, $reason, $refusal, details: $details);
        }

        return $violations;
    }

    /**
     * Creation, as one refusal of the contract itself (switched off, or a prohibited sector):
     * what the form shows under the contract choice. A rate is the rate field's own error.
     */
    public static function contractRefusal(User $borrower, ?string $contractType, ShariahRuleVersion $rules): ?ShariahViolation
    {
        return self::creationViolations($borrower, $contractType, false, $rules)[0] ?? null;
    }

    /**
     * Pledge: refuse a new pledge to a Murabahah or Mudarabah whose business is now in a
     * prohibited sector. Uses the business's current verified sector, as the rules page's
     * "affected requests" list does (ShariahRules::affectedRequests). Contracts switched off
     * after approval don't stop pledges: switching one off stops new requests only (PB-32).
     *
     * @throws ShariahViolation
     */
    public static function assertPledgeAllowed(Campaign $campaign, ?ShariahRuleVersion $rules = null): void
    {
        if (($message = self::pledgeRefusal($campaign, $rules)) === null) {
            return;
        }

        $rules ??= ShariahRuleVersion::current();
        throw new ShariahViolation(self::STAGE_PLEDGE, self::PROHIBITED_SECTOR, $message, $campaign, [
            'contract_type' => $campaign->contract_type,
            'shariah_rule_version' => $rules->version,
            'sector' => self::sector($campaign),
        ]);
    }

    /**
     * The pledge refusal as a message, or null: for the campaign page, which shows it in place
     * of the pledge form without logging anything (nobody has tried to pledge yet).
     */
    public static function pledgeRefusal(Campaign $campaign, ?ShariahRuleVersion $rules = null): ?string
    {
        if (! $campaign->isShariah()) {
            return null;
        }

        $sector = self::sector($campaign);
        $rules ??= ShariahRuleVersion::current();
        if (! $rules->prohibitsSector($sector)) {
            return null;
        }

        return 'Under the platform’s Shariah rules, businesses in '.ShariahRuleVersion::sectorName($sector)
            .' can no longer raise money through a Murabahah or Mudarabah, so this campaign isn’t taking new pledges. Pledges already made are unchanged.';
    }

    /**
     * Repayment, first: a Mudarabah has no fixed payments. Its investors' returns come only from
     * the profit the business reports (PB-29), so taking a fixed instalment would be a
     * predetermined return.
     *
     * @throws ShariahViolation
     */
    public static function assertNoFixedPayments(Campaign $campaign): void
    {
        if ($campaign->isMudarabah()) {
            throw new ShariahViolation(self::STAGE_REPAYMENT, self::MUDARABAH_FIXED_PAYMENT,
                'A Mudarabah has no instalments: capital is returned through business reports.', $campaign,
                ['contract_type' => $campaign->contract_type]);
        }
    }

    /**
     * Repayment, once the campaign is being paid back: a Murabahah's schedule still adds up to
     * the agreed asset cost and markup, so the sale price disclosed is the one being paid.
     *
     * @throws ShariahViolation
     */
    public static function assertScheduleAsAgreed(Campaign $campaign): void
    {
        if ($campaign->contract_type !== Campaign::CONTRACT_MURABAHAH) {
            return;
        }

        $rows = RepaymentSchedule::where('campaign_id', $campaign->id)->get(['capital_due', 'return_due']);
        $scheduledMarkup = $rows->sum(fn (RepaymentSchedule $row) => Money::fromDatabase($row->return_due));
        $scheduledCost = $rows->sum(fn (RepaymentSchedule $row) => Money::fromDatabase($row->capital_due));
        $agreedMarkup = Money::fromDatabase($campaign->markup_amount);
        $agreedCost = Money::fromDatabase($campaign->amount_requested);

        if ($scheduledMarkup !== $agreedMarkup || $scheduledCost !== $agreedCost) {
            throw new ShariahViolation(self::STAGE_REPAYMENT, self::MARKUP_CHANGED,
                'This payment can’t be taken: the schedule no longer matches the agreed sale price. The platform has been told.', $campaign, [
                    'contract_type' => $campaign->contract_type,
                    'agreed_markup' => Money::fromCents($agreedMarkup),
                    'scheduled_markup' => Money::fromCents($scheduledMarkup),
                    'agreed_cost' => Money::fromCents($agreedCost),
                    'scheduled_cost' => Money::fromCents($scheduledCost),
                ]);
        }
    }

    /**
     * Repayment, for each row about to be charged: a Murabahah payment is exactly the row's
     * scheduled capital and markup, whenever it is paid. Paying late adds nothing, and nothing is
     * taken off the markup either (a voluntary rebate, ibra', is future work).
     *
     * @throws ShariahViolation
     */
    public static function assertPaymentAsScheduled(Campaign $campaign, RepaymentSchedule $row, int $capitalCents, int $markupCents): void
    {
        if ($campaign->contract_type !== Campaign::CONTRACT_MURABAHAH) {
            return;
        }

        $scheduledCapital = Money::fromDatabase($row->capital_due);
        $scheduledMarkup = Money::fromDatabase($row->return_due);
        if ($capitalCents === $scheduledCapital && $markupCents === $scheduledMarkup) {
            return;
        }

        throw new ShariahViolation(self::STAGE_REPAYMENT, self::PAYMENT_NOT_AS_SCHEDULED,
            'This payment can’t be taken: it differs from the scheduled amount. The platform has been told.', $campaign, [
                'contract_type' => $campaign->contract_type,
                'instalment' => $row->instalment_no,
                'scheduled' => ['capital' => Money::fromCents($scheduledCapital), 'markup' => Money::fromCents($scheduledMarkup)],
                'charged' => ['capital' => Money::fromCents($capitalCents), 'markup' => Money::fromCents($markupCents)],
            ]);
    }

    /**
     * Record a refusal: who tried, at which stage, why, and on which campaign (none at creation,
     * where the request was never saved, so the borrower is the subject).
     */
    public static function log(ShariahViolation $violation, User $actor): AuditLog
    {
        return AuditLog::record('shariah.violation', $violation->campaign ?? $actor, [
            'stage' => $violation->stage,
            'reason' => $violation->reason,
            'message' => $violation->getMessage(),
            'campaign_id' => $violation->campaign?->id,
            ...$violation->details,
        ], $actor);
    }

    /** The business's sector now, from its verified profile; null for an individual. */
    private static function sector(Campaign $campaign): ?string
    {
        $profile = BorrowerProfile::where('user_id', $campaign->borrower_id)->first(['borrower_type', 'sector']);

        return $profile?->isSme() ? $profile->sector : null;
    }
}
