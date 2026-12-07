import { describe, expect, it } from 'vitest';
import { businessFormValues, signedBusinessFigures } from './businessFigures';

/** PB-62: an SME's profit is stored signed but asked as "a profit or a loss". */
describe('businessFormValues', () => {
    it.each([
        [{ monthly_profit: '25000.00' }, 'profit', '25000'],
        [{ monthly_profit: '-2500.50' }, 'loss', '2500.5'],
        [{ monthly_profit: '0.00' }, 'profit', '0'],
        [{ monthly_profit: '' }, 'profit', null],
        [{}, 'profit', null],
    ])('TC-62-J08 %o is %s %s', (values, kind, profit) => {
        expect(businessFormValues(values)).toMatchObject({ profit_kind: kind, monthly_profit: profit });
    });

    it('TC-62-J09 keeps the other figures and turns blanks into null', () => {
        expect(businessFormValues({ revenue_latest_year: '900000.00', revenue_previous_year: '', monthly_business_commitments: '0.00' })).toMatchObject({
            revenue_latest_year: '900000.00',
            revenue_previous_year: null,
            monthly_business_commitments: '0.00',
        });
    });
});

describe('employees and franchise (PB-67)', () => {
    it.each([
        [{ employees: 12, is_franchise: true }, '12', 'yes'],
        [{ employees: 0, is_franchise: false }, '0', 'no'],
        [{ employees: null, is_franchise: null }, null, null],
        [{}, null, null],
    ])('TC-67-J01 %o shows as employees %s, franchise %s', (values, employees, franchise) => {
        expect(businessFormValues(values)).toMatchObject({ employees, is_franchise: franchise });
    });

    it.each([
        ['yes', true],
        ['no', false],
        [null, null],
    ])('TC-67-J02 the franchise answer %s is sent as %s', (answer, sent) => {
        expect(signedBusinessFigures({ profit_kind: 'profit', is_franchise: answer }).is_franchise).toBe(sent);
    });

    it('TC-67-J03 round-trips a stored franchise answer', () => {
        expect(signedBusinessFigures(businessFormValues({ is_franchise: false })).is_franchise).toBe(false);
    });
});

describe('signedBusinessFigures', () => {
    it.each([
        [{ profit_kind: 'loss', monthly_profit: '2500.5' }, '-2500.5'],
        [{ profit_kind: 'profit', monthly_profit: '2500' }, '2500'],
        [{ profit_kind: 'loss', monthly_profit: null }, null],
    ])('TC-62-J10 %o is sent as %s, without profit_kind', (data, sent) => {
        const result = signedBusinessFigures(data);
        expect(result.monthly_profit).toBe(sent);
        expect(result).not.toHaveProperty('profit_kind');
    });

    it('TC-62-J11 round-trips a stored loss', () => {
        expect(signedBusinessFigures(businessFormValues({ monthly_profit: '-800.00' })).monthly_profit).toBe('-800');
    });
});
