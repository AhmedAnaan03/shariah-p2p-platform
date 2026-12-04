<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Where a verified account stands in its periodic KYC review (PB-62).
 *
 * The review is due config('kyc.review_days') days after the details were last verified or
 * confirmed (users.kyc_reviewed_at). ACCOUNTS-1: the stricter period of the sides switched on,
 * so 90 days once borrowing is on (every SME, and an Individual whose financing application was
 * approved), otherwise 365. Dates are Maldives dates, like the repayment schedules.
 *
 *   current       more than 14 days to go
 *   due_soon      14 days or fewer, up to and including the due date
 *   overdue       the due date has passed
 *   under_review  an update is waiting for an administrator: not overdue, whatever the date,
 *                 so a slow review never blocks the user. If it is rejected, the old date
 *                 applies again at once, with no new grace period.
 *
 * Only `overdue` blocks anything, and only new exposure: a new financing request or a new
 * pledge. Everything the account already has carries on (KycReview::blocksNewExposure).
 *
 * The demo moves kyc_reviewed_at to show the later states (DemoClock::moveKycReview), the same
 * way PB-34 moves schedule dates, rather than faking the clock.
 */
final class KycReview
{
    public const CURRENT = 'current';

    public const DUE_SOON = 'due_soon';

    public const OVERDUE = 'overdue';

    public const UNDER_REVIEW = 'under_review';

    public const OVERDUE_MESSAGE_REQUEST = 'Your KYC review is overdue, so you can’t submit a new financing request. Update or confirm your details in Update KYC first. Your existing financing carries on as usual.';

    public const OVERDUE_MESSAGE_PLEDGE = 'Your KYC review is overdue, so you can’t make a new investment. Update or confirm your details in Update KYC first. Your existing investments carry on as usual.';

    /**
     * Whether the periodic review applies: a verified Individual or SME.
     */
    public static function applies(User $user): bool
    {
        return $user->status === 'verified' && ! $user->isAdmin();
    }

    /**
     * The stricter of the switched-on sides' periods: borrowing's (90 days) once it is on, since
     * the finances feed credit decisions; otherwise investing's (365 days).
     */
    public static function periodDays(User $user): int
    {
        return (int) config('kyc.review_days.'.($user->canBorrow() ? 'borrower' : 'investor'));
    }

    /**
     * The Maldives date the review is due. A verified account with no review date on record
     * (verification sets one, and the PB-62 migration gave every existing account one) is
     * treated as overdue: with nothing on record, a review is needed.
     */
    public static function dueDate(User $user): CarbonImmutable
    {
        if ($user->kyc_reviewed_at === null) {
            return self::today()->subDay();
        }

        return CarbonImmutable::parse($user->kyc_reviewed_at)->setTimezone(Campaign::LOCAL_TIMEZONE)
            ->startOfDay()->addDays(self::periodDays($user));
    }

    /**
     * One of the constants above, or null when the review doesn't apply.
     */
    public static function state(User $user): ?string
    {
        if (! self::applies($user)) {
            return null;
        }
        if ($user->pendingKycUpdate !== null) {
            return self::UNDER_REVIEW;
        }

        $days = self::daysLeft($user);
        if ($days < 0) {
            return self::OVERDUE;
        }

        return $days <= (int) config('kyc.due_soon_days') ? self::DUE_SOON : self::CURRENT;
    }

    /**
     * Days from today to the due date: 0 on the due date, negative once overdue.
     */
    public static function daysLeft(User $user): int
    {
        return (int) self::today()->diffInDays(self::dueDate($user), false);
    }

    /**
     * Whether new financing requests and new pledges are refused. Never repayments, top-ups,
     * withdrawals, distributions or anything about existing financing.
     */
    public static function blocksNewExposure(User $user): bool
    {
        return self::state($user) === self::OVERDUE;
    }

    /**
     * For the shared page props: the banner and the Update KYC page.
     *
     * @return array{state: string, dueDate: string, daysLeft: int, periodDays: int, url: string}|null
     */
    public static function toArray(User $user): ?array
    {
        $state = self::state($user);
        if ($state === null) {
            return null;
        }

        return [
            'state' => $state,
            'dueDate' => self::dueDate($user)->toDateString(),
            'daysLeft' => self::daysLeft($user),
            'periodDays' => self::periodDays($user),
            'url' => route($user->portalPrefix().'.kyc.show'),
        ];
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(Campaign::LOCAL_TIMEZONE)->startOfDay();
    }
}
