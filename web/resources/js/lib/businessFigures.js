import { toNumber } from './format';

/**
 * An SME's average monthly profit is stored signed (a loss is negative), but asked as "a profit
 * or a loss" and a positive amount, so nobody has to type a minus sign (PB-61, on the profile
 * since PB-62).
 */
export const BUSINESS_FIGURE_FIELDS = ['monthly_profit', 'revenue_latest_year', 'revenue_previous_year', 'monthly_business_commitments'];

/** The stored figures as form values: `profit_kind` plus the profit without its sign. */
export function businessFormValues(values = {}) {
    const profit = toNumber(values.monthly_profit);
    return {
        profit_kind: profit !== null && profit < 0 ? 'loss' : 'profit',
        monthly_profit: profit === null ? null : String(Math.abs(profit)),
        revenue_latest_year: values.revenue_latest_year === '' ? null : (values.revenue_latest_year ?? null),
        revenue_previous_year: values.revenue_previous_year === '' ? null : (values.revenue_previous_year ?? null),
        monthly_business_commitments: values.monthly_business_commitments === '' ? null : (values.monthly_business_commitments ?? null),
    };
}

/** The form values as sent: a loss as a negative profit, and no `profit_kind`. */
export function signedBusinessFigures(data) {
    const sent = { ...data };
    const profit = toNumber(sent.monthly_profit);
    if (profit !== null && sent.profit_kind === 'loss') {
        sent.monthly_profit = String(-Math.abs(profit));
    }
    delete sent.profit_kind;
    return sent;
}
