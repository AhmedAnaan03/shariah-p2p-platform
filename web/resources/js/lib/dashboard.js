/**
 * The dashboards' words and chart shapes (PB-37, PB-38). The server (App\Support\Dashboard\*)
 * works out every figure and percentage; these helpers only reshape them for ChartFrame and the
 * charts, and hold the sentences the pages show, in one place so the wording test can read them.
 *
 * No sentence here says interest, guaranteed, owed, instalment or late, so every one suits both
 * modes and every contract. Expected returns are never worded as certain.
 *
 * Plain functions with no React, so they are unit-tested on their own (dashboard.test.js).
 */
import { formatDate, formatMoney, formatPercent, toNumber } from './format';

/** Each contract's colour in the portfolio donut: the first two follow the mode. */
export const CONTRACT_COLORS = {
    murabahah: 'var(--color-chart-1)',
    mudarabah: 'var(--color-chart-2)',
    conventional: 'var(--color-chart-3)',
};

/** Each grade's colour: the shared risk colours (never green), grey for "Not graded". */
export const GRADE_COLORS = {
    A: 'var(--color-risk-a)',
    B: 'var(--color-risk-b)',
    C: 'var(--color-risk-c)',
    D: 'var(--color-risk-d)',
    E: 'var(--color-risk-e)',
    none: 'var(--color-chart-5)',
};

export const TEXT = {
    investor: {
        emptyTitle: 'Make your first investment',
        emptyBody: 'Browse the marketplace for campaigns that suit you. Your pledges, returns and upcoming distributions will appear here.',
        emptyAction: 'Browse the marketplace',
        topUpHint: 'Top up your simulated wallet before you pledge.',
        heldNote: 'held in escrow until funding closes',
        noActivity: 'No wallet activity yet.',
        contractTitle: 'Portfolio by contract type',
        gradeTitle: 'Portfolio by risk grade',
        noChart: 'Nothing is at work right now: your money is back in your wallet.',
    },
    borrower: {
        emptyTitle: 'Raise your first financing',
        emptyBody: 'Submit a financing request and an administrator will review it. Its status, funding and schedule will appear here.',
        emptyAction: 'New request',
        noActive: 'You have no requests in progress.',
        noNext: 'Nothing scheduled yet',
        notScored: 'Not graded yet',
        scoreFailed: 'The grade could not be worked out. An administrator will try again.',
    },
    kyc: {
        title: 'KYC review',
        action: 'Go to Update KYC',
    },
    // ACCOUNTS-2: the Individual dashboard. No word here reads as a debt for a Mudarabah
    // (repay, instalment, late, owed) or says interest or guaranteed, so it suits every contract.
    individual: {
        investedLabel: 'Invested',
        investedCaption: 'Capital at work in campaigns',
        outstandingLabel: 'Amount outstanding',
        paidTitle: 'Financing paid so far',
        paidCaption: 'paid',
        paidLegend: 'Paid',
        leftLegend: 'Still to pay',
        noPaid: 'Nothing is being paid yet. Once a request is funded, this shows how much of it you have paid.',
        historyTitle: 'Activity history',
        historyDescription: 'Your own activity on both sides, newest first.',
        historyLink: 'View full history',
        noHistory: 'Nothing here yet.',
    },
};

/**
 * Under "Returns received": what fixed-return contracts should still pay. Never certain, never
 * "guaranteed" (PB-37 review).
 */
export function expectedNote(amount) {
    return `${formatMoney(amount)} more expected if payments are made as scheduled.`;
}

/** The KYC card's one line: just the date, or that an update is with an administrator. */
export function kycCardLine(kyc) {
    if (!kyc) return null;
    const date = formatDate(kyc.dueDate);
    switch (kyc.state) {
        case 'under_review':
            return 'Your changes are with an administrator.';
        case 'overdue':
            return `Was due ${date}`;
        default:
            return `Next review due ${date}`;
    }
}

/** The portfolio donut: data, legend, table and takeaway from the server's byContract rows. */
export function contractChart(byContract, atWork) {
    const data = byContract.map((row) => ({ key: row.key, label: row.label, value: toNumber(row.value), color: CONTRACT_COLORS[row.key] }));
    const top = byContract[0];

    return {
        data,
        // The donut's legend, each contract linking to the Investments page filtered to it.
        legendLinks: byContract.map((row) => ({ key: row.key, label: row.label, color: CONTRACT_COLORS[row.key], percent: row.percent, value: row.value, href: row.url })),
        table: {
            columns: ['Contract', 'Share', 'At work'],
            rows: byContract.map((row) => [row.label, formatPercent(row.percent), formatMoney(row.value)]),
        },
        takeaway: top ? `${formatMoney(atWork)} at work, ${formatPercent(top.percent)} of it in ${top.label}.` : TEXT.investor.noChart,
    };
}

/** The risk grade bars: every grade A to E (and "Not graded" when there is any). */
export function gradeChart(byGrade) {
    const data = byGrade.map((row) => ({ label: row.label, value: toNumber(row.value), color: GRADE_COLORS[row.grade ?? 'none'] }));
    const top = [...byGrade].sort((a, b) => toNumber(b.value) - toNumber(a.value))[0];

    return {
        data,
        table: {
            columns: ['Grade', 'Share', 'At work'],
            rows: byGrade.map((row) => [row.label, formatPercent(row.percent), formatMoney(row.value)]),
        },
        takeaway:
            top && toNumber(top.value) > 0
                ? `The largest share, ${formatPercent(top.percent)}, is in ${top.grade ? `grade ${top.grade}` : 'campaigns not graded yet'}.`
                : TEXT.investor.noChart,
    };
}

/**
 * ACCOUNTS-2: the borrowing ring, how much of the financing being paid back is paid, with the
 * percentage in the centre. `borrowing` is the server's (IndividualDashboard): repaid,
 * outstanding and repaidPercent (null when nothing is being paid back).
 */
export function paidChart(borrowing) {
    const paid = toNumber(borrowing.repaid);
    const left = toNumber(borrowing.outstanding);
    const words = TEXT.individual;

    return {
        data: [
            { key: 'paid', label: words.paidLegend, value: paid, color: 'var(--color-chart-1)' },
            { key: 'left', label: words.leftLegend, value: left, color: 'var(--color-chart-2)' },
        ],
        legend: [
            { label: words.paidLegend, color: 'var(--color-chart-1)' },
            { label: words.leftLegend, color: 'var(--color-chart-2)' },
        ],
        center: borrowing.repaidPercent === null ? null : formatPercent(borrowing.repaidPercent),
        // Same shape as the other chart tables (name, share, amount), so the amount column is
        // right-aligned and never wraps (ChartFrame).
        table: {
            columns: ['Part', 'Share', 'Amount'],
            rows: [
                [words.paidLegend, formatPercent(borrowing.repaidPercent ?? 0), formatMoney(borrowing.repaid)],
                [words.leftLegend, formatPercent(borrowing.repaidPercent === null ? 0 : 100 - borrowing.repaidPercent), formatMoney(borrowing.outstanding)],
            ],
        },
        takeaway:
            borrowing.repaidPercent === null
                ? words.noPaid
                : `${formatPercent(borrowing.repaidPercent)} paid: ${formatMoney(borrowing.repaid)} of ${formatMoney(paid + left)} on the financing you are paying now.`,
    };
}

/** Every sentence above, with sample values, for the wording test. */
export function dashboardText() {
    const sampleKyc = { dueDate: '2027-02-12', daysLeft: 10 };
    return [
        ...Object.values(TEXT).flatMap((group) => Object.values(group)),
        expectedNote('1200.00'),
        ...['current', 'due_soon', 'overdue', 'under_review'].map((state) => kycCardLine({ ...sampleKyc, state })),
        contractChart([{ key: 'murabahah', label: 'Murabahah', value: '600.00', percent: 60 }], '1000.00').takeaway,
        gradeChart([{ grade: 'B', label: 'Grade B', value: '600.00', percent: 60 }]).takeaway,
        paidChart({ repaid: '600.00', outstanding: '400.00', repaidPercent: 60 }).takeaway,
        paidChart({ repaid: '0.00', outstanding: '0.00', repaidPercent: null }).takeaway,
    ];
}
