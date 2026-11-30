import { describe, expect, it } from 'vitest';
import { CONTRACT_COLORS, contractChart, dashboardText, expectedNote, GRADE_COLORS, gradeChart, kycCardLine } from './dashboard';

const kyc = (state, daysLeft = 5) => ({ state, dueDate: '2027-01-15', daysLeft, periodDays: 90, url: 'http://localhost/investor/kyc' });

const byContract = [
    { key: 'murabahah', label: 'Murabahah', value: '6000.00', percent: 60, url: '/investor/investments?contract=murabahah' },
    { key: 'mudarabah', label: 'Mudarabah', value: '4000.00', percent: 40, url: '/investor/investments?contract=mudarabah' },
];

/** PB-37, PB-38: the dashboards' words and chart shapes. */
describe('expectedNote', () => {
    it('TC-3738-J02 words expected returns as conditional, never certain', () => {
        expect(expectedNote('1200.50')).toBe('MVR 1,200.50 more expected if payments are made as scheduled.');
    });
});

describe('kycCardLine', () => {
    it.each([
        ['current', 'Next review due 15 Jan 2027'],
        ['due_soon', 'Next review due 15 Jan 2027'],
        ['overdue', 'Was due 15 Jan 2027'],
        ['under_review', 'Your changes are with an administrator.'],
    ])('TC-3738-J03 gives one short line for a %s review', (state, line) => {
        expect(kycCardLine(kyc(state))).toBe(line);
    });

    it('TC-3738-J04 shows nothing without a review', () => {
        expect(kycCardLine(null)).toBeNull();
    });
});

describe('contractChart', () => {
    it('TC-3738-J05 uses the server figures and shares as they are, with a link per contract', () => {
        const chart = contractChart(byContract, '10000.00');

        expect(chart.data).toEqual([
            { key: 'murabahah', label: 'Murabahah', value: 6000, color: CONTRACT_COLORS.murabahah },
            { key: 'mudarabah', label: 'Mudarabah', value: 4000, color: CONTRACT_COLORS.mudarabah },
        ]);
        expect(chart.table.rows).toEqual([
            ['Murabahah', '60.0%', 'MVR 6,000.00'],
            ['Mudarabah', '40.0%', 'MVR 4,000.00'],
        ]);
        expect(chart.legendLinks.map((item) => item.href)).toEqual(['/investor/investments?contract=murabahah', '/investor/investments?contract=mudarabah']);
        expect(chart.takeaway).toBe('MVR 10,000.00 at work, 60.0% of it in Murabahah.');
    });

    it('TC-3738-J06 says why there is nothing to chart rather than drawing zeros', () => {
        expect(contractChart([], '0.00').takeaway).toBe('Nothing is at work right now: your money is back in your wallet.');
    });
});

describe('gradeChart', () => {
    it('TC-3738-J07 labels every grade and colours it with the shared risk colours', () => {
        const chart = gradeChart([
            { grade: 'A', label: 'Grade A', value: '0.00', percent: 0 },
            { grade: 'B', label: 'Grade B', value: '3000.00', percent: 75 },
            { grade: null, label: 'Not graded', value: '1000.00', percent: 25 },
        ]);

        expect(chart.data.map((row) => [row.label, row.value, row.color])).toEqual([
            ['Grade A', 0, GRADE_COLORS.A],
            ['Grade B', 3000, GRADE_COLORS.B],
            ['Not graded', 1000, GRADE_COLORS.none],
        ]);
        expect(chart.takeaway).toBe('The largest share, 75.0%, is in grade B.');
        expect(chart.table.rows[2]).toEqual(['Not graded', '25.0%', 'MVR 1,000.00']);
    });
});

describe('dashboardText', () => {
    it('TC-3738-J08 never says interest or guaranteed, nor owed, instalment or late', () => {
        // Whole words, as the PHP wording tests check them ("simulated" is not "late").
        const text = dashboardText().join(' ');
        expect(dashboardText().length).toBeGreaterThan(20);
        expect(text).not.toMatch(/\b(interest|guarantee[ds]?|owed?|instalments?|late)\b/i);
    });
});
