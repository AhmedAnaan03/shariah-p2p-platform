<?php

namespace App\Support;

use App\Models\KycUpdate;
use App\Models\User;
use App\Policies\CampaignPolicy;

/**
 * Whether an Individual or SME may submit a financing request now, and if not, the one step that
 * is missing: a sentence naming it and a button that goes straight to it.
 *
 * Found in UAT (fix/financing-gate): the request list said "Your account must be verified" and
 * linked to Overview for every refusal, so a verified borrower blocked by something else (an
 * overdue KYC review, an old credit report) was told to verify and sent round in a loop. Now the
 * policy (CampaignPolicy::create), the request list, the new-request page and the "Apply for
 * financing" screen all take their words and link from here. "Verify" is only ever said to an
 * account whose identity isn't verified, and no button goes to Overview.
 *
 * The states, in the order they are checked (the first that applies is the one shown):
 */
final class FinancingGate
{
    /** Identity: account setup not finished, or sent back by an administrator. */
    public const NOT_VERIFIED = 'not_verified';

    /** Identity: account setup sent, waiting for an administrator. */
    public const VERIFICATION_PENDING = 'verification_pending';

    /** An Individual who hasn't applied for financing (borrowing is off). */
    public const BORROWING_OFF = 'borrowing_off';

    /** An Individual whose financing application is with an administrator. */
    public const APPLICATION_PENDING = 'application_pending';

    /** An Individual whose last financing application wasn't approved. */
    public const APPLICATION_REJECTED = 'application_rejected';

    /** An Individual with another change to their details waiting, who can't apply until it is decided. */
    public const KYC_CHANGE_PENDING = 'kyc_change_pending';

    /** PB-69: a date of birth under 18. Nothing the user can do: an administrator contacts them. */
    public const AGE_RESTRICTED = 'age_restricted';

    /** PB-69: an account from before date of birth was asked. */
    public const DATE_OF_BIRTH_MISSING = 'date_of_birth_missing';

    /** PB-58: a borrower from before the financial profile existed. */
    public const FINANCES_MISSING = 'finances_missing';

    /** PB-62: the periodic KYC review is overdue. */
    public const KYC_REVIEW_OVERDUE = 'kyc_review_overdue';

    /** PB-62 / PB-67: an SME without its business figures. */
    public const BUSINESS_FIGURES_MISSING = 'business_figures_missing';

    /** PB-69: no MMA credit report on the profile. */
    public const CREDIT_REPORT_MISSING = 'credit_report_missing';

    /** PB-69: a new credit report is waiting for an administrator. */
    public const CREDIT_REPORT_WAITING = 'credit_report_waiting';

    /** PB-69: the credit report was generated more than 90 days ago. */
    public const CREDIT_REPORT_STALE = 'credit_report_stale';

    /** The states while borrowing is off, which the "Apply for financing" screen shows (SideStart). */
    public const BEFORE_BORROWING = [self::NOT_VERIFIED, self::VERIFICATION_PENDING, self::BORROWING_OFF, self::APPLICATION_PENDING, self::APPLICATION_REJECTED, self::KYC_CHANGE_PENDING];

    /**
     * The step that is missing before $user can submit a financing request, or null when
     * nothing is. `action` is null only where there is nothing the user can do (age restricted).
     *
     * @return array{state: string, message: string, action: ?array{label: string, href: string}}|null
     */
    public static function check(User $user): ?array
    {
        $kyc = $user->portalPrefix().'.kyc';

        if ($user->status !== 'verified') {
            if ($user->status === 'pending_verification' && $user->verification_submitted_at !== null) {
                return self::block(self::VERIFICATION_PENDING,
                    'Your identity is being checked. An administrator reviews your account setup, usually within two working days, and then you can request financing.',
                    'See your account setup', route($user->portalPrefix().'.onboarding'));
            }

            return self::block(self::NOT_VERIFIED,
                $user->status === 'rejected'
                    ? 'Your account isn’t verified yet: an administrator asked you to change something in your account setup. Fix it and send it again.'
                    : 'Your account isn’t verified yet. Finish your account setup and send it, so an administrator can check your identity.',
                'Finish account setup', route($user->portalPrefix().'.onboarding'));
        }

        if (! $user->canBorrow()) {
            return self::beforeBorrowing($user);
        }

        if ($user->isAgeRestricted()) {
            return ['state' => self::AGE_RESTRICTED, 'message' => CampaignPolicy::AGE_RESTRICTED, 'action' => null];
        }
        if ($user->needsDateOfBirth()) {
            return self::block(self::DATE_OF_BIRTH_MISSING,
                'Your date of birth is missing. Add it before you submit a financing request: we now ask every account for it.',
                'Add your date of birth', route('account.date-of-birth'));
        }

        if (! $user->borrowerProfile?->hasFinancialProfile()) {
            return self::block(self::FINANCES_MISSING,
                'Your financial profile is missing. Add your income and commitments in Update KYC before you submit a financing request. An administrator checks them first.',
                'Add your finances', route($kyc.'.edit', KycFields::FINANCES));
        }

        if (KycReview::blocksNewExposure($user)) {
            return self::block(self::KYC_REVIEW_OVERDUE, KycReview::OVERDUE_MESSAGE_REQUEST, 'Go to Update KYC', route($kyc.'.show'));
        }

        if (! $user->borrowerProfile->hasBusinessFigures()) {
            return self::block(self::BUSINESS_FIGURES_MISSING, CampaignPolicy::NO_BUSINESS_FIGURES,
                'Add your business figures', route($kyc.'.edit', KycFields::BUSINESS));
        }

        $report = CreditReports::forRequest($user);

        return match ($report['state']) {
            CreditReports::MISSING => self::block(self::CREDIT_REPORT_MISSING,
                'Your MMA credit report is missing. Upload it before you submit a financing request: every borrower now gives one, and your requests reuse it.',
                'Upload your credit report', route($kyc.'.edit', 'documents')),
            CreditReports::WAITING => self::block(self::CREDIT_REPORT_WAITING, CreditReports::WAITING_MESSAGE,
                'See your credit report', route($kyc.'.show')),
            CreditReports::STALE => self::block(self::CREDIT_REPORT_STALE, CreditReports::staleMessage($report['generated_on']),
                'Upload a newer credit report', route($kyc.'.edit', 'documents')),
            default => null,
        };
    }

    /**
     * A verified Individual with borrowing off: why, and the step that switches it on. These are
     * also what the "Apply for financing" screen says (SideStart).
     *
     * @return array{state: string, message: string, action: ?array{label: string, href: string}}
     */
    private static function beforeBorrowing(User $user): array
    {
        if (($pending = $user->pendingKycUpdate) !== null) {
            return $pending->kind === KycUpdate::KIND_FINANCING
                ? self::block(self::APPLICATION_PENDING,
                    'Your financing application is with an administrator. Borrowing switches on when they approve it, usually within two working days.',
                    'See your application', route('individual.kyc.show'))
                : self::block(self::KYC_CHANGE_PENDING,
                    'You have changes to your details waiting for an administrator. You can apply for financing once they are decided.',
                    'See your changes', route('individual.kyc.show'));
        }

        $last = $user->kycUpdates()->where('kind', KycUpdate::KIND_FINANCING)->first();
        if ($last?->status === KycUpdate::STATUS_REJECTED) {
            return self::block(self::APPLICATION_REJECTED,
                'Your last financing application wasn’t approved, so borrowing isn’t switched on yet.'
                    .($last->reason ? ' The administrator’s reason: “'.rtrim($last->reason, '.').'.”' : '')
                    .' Fix that and apply again.',
                'Apply again', route('individual.apply-for-financing'));
        }

        return self::block(self::BORROWING_OFF,
            'Borrowing isn’t switched on yet. Apply for financing: tell us about your income and commitments and upload your salary slips. An administrator checks them, usually within two working days, and then you can submit financing requests.',
            'Apply for financing', route('individual.apply-for-financing'));
    }

    /** @return array{state: string, message: string, action: array{label: string, href: string}} */
    private static function block(string $state, string $message, string $label, string $href): array
    {
        return ['state' => $state, 'message' => $message, 'action' => ['label' => $label, 'href' => $href]];
    }
}
