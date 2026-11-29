import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import HealthCheckList from './HealthCheckList';

const CHECKS = [
    { key: 'cover', label: 'Repayment cover', result: 'pass', sentence: 'Monthly profit covers the new monthly payment and existing commitments 1.60 times.' },
    { key: 'sector', label: 'Sector', result: 'warning', sentence: 'The business is in a sector more exposed to seasons.' },
    { key: 'documents', label: 'Documents', result: 'flag', sentence: 'Missing: Bank statements for the last 6 months.' },
];

/** PB-61: the business health check, separate from the model's grade. */
describe('HealthCheckList', () => {
    it('heads the list with the rules count', () => {
        const html = renderToStaticMarkup(<HealthCheckList label="Business health (rules)" summary="1 of 3 checks passed" checks={CHECKS} />);

        expect(html).toContain('Business health (rules): 1 of 3 checks passed');
    });

    it('names every result in words as well as colour', () => {
        const html = renderToStaticMarkup(<HealthCheckList label="Business health (rules)" summary="1 of 3 checks passed" checks={CHECKS} />);

        expect(html).toContain('Pass');
        expect(html).toContain('Warning');
        expect(html).toContain('Flag');
        expect(html).toContain('Missing: Bank statements for the last 6 months.');
    });
});
