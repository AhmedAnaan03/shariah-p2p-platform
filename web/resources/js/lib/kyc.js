import { formatDate } from './format';

/**
 * The periodic KYC review's wording (PB-62), in one place for the portal banner, the Update KYC
 * page and the wording test. None of it says interest, guaranteed, owed, instalment or late, so
 * it suits every contract and both modes.
 *
 * `kyc` is the shared `auth.user.kyc` prop (App\Support\KycReview::toArray): { state, dueDate,
 * daysLeft, periodDays, url }.
 */
export const KEEPS_WORKING = 'Everything you already have on the platform carries on as usual: payments, top-ups, withdrawals and existing financing.';

/** "in 10 days", "tomorrow", "today", "3 days ago". */
export function dueIn(daysLeft) {
    if (daysLeft === 0) return 'today';
    if (daysLeft === 1) return 'tomorrow';
    if (daysLeft === -1) return 'yesterday';
    return daysLeft > 0 ? `in ${daysLeft} days` : `${-daysLeft} days ago`;
}

/**
 * The banner for the portal pages, or null when there is nothing to say (the review is current,
 * or an update is already with an administrator). Due soon is a warning; overdue is a danger
 * alert, like the other account notices.
 */
export function kycNotice(kyc) {
    if (!kyc) return null;
    const date = formatDate(kyc.dueDate);

    if (kyc.state === 'due_soon') {
        return {
            tone: 'warning',
            title: `Your KYC review is due ${dueIn(kyc.daysLeft)}`,
            body: `Please check your details by ${date}. If nothing has changed, you can confirm them in one click.`,
        };
    }
    if (kyc.state === 'overdue') {
        return {
            tone: 'danger',
            title: 'Your KYC review is overdue',
            body: `It was due on ${date}. Until you update or confirm your details, you can’t start new financing requests or new investments. ${KEEPS_WORKING}`,
        };
    }
    return null;
}

/** The Update KYC page's status line for each state. */
export function kycStatus(kyc) {
    const date = formatDate(kyc.dueDate);
    switch (kyc.state) {
        case 'under_review':
            return { tone: 'info', badge: 'Under review', text: 'Your changes are with an administrator. Your review is on hold until they are decided, so nothing is blocked meanwhile.' };
        case 'overdue':
            return { tone: 'danger', badge: 'Overdue', text: `Your review was due on ${date}. Update or confirm your details to start new financing requests or investments again. ${KEEPS_WORKING}` };
        case 'due_soon':
            return { tone: 'warning', badge: 'Due soon', text: `Your review is due on ${date} (${dueIn(kyc.daysLeft)}).` };
        default:
            return { tone: 'success', badge: 'Up to date', text: `Your next review is due on ${date}.` };
    }
}

/** Every fixed string above, for the wording test. */
export function kycText() {
    const sample = { dueDate: '2027-01-15', daysLeft: 5 };
    return [
        KEEPS_WORKING,
        ...['due_soon', 'overdue'].flatMap((state) => Object.values(kycNotice({ ...sample, state }))),
        ...['current', 'due_soon', 'overdue', 'under_review'].flatMap((state) => Object.values(kycStatus({ ...sample, state }))),
    ];
}
