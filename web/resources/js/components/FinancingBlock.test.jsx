import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import FinancingBlock from './FinancingBlock';

/**
 * fix/financing-gate: the request list and the new-request page say what is missing and link
 * straight to it, never "verify" to a verified account and never back to Overview.
 */
describe('FinancingBlock', () => {
    it('TC-FG-J01 shows the message and a button to the missing step', () => {
        const html = renderToStaticMarkup(
            <FinancingBlock
                blocked={{
                    state: 'kyc_review_overdue',
                    message: 'Your KYC review is overdue, so you can’t submit a new financing request.',
                    action: { label: 'Go to Update KYC', href: '/individual/kyc' },
                }}
            />,
        );

        expect(html).toContain('You can’t submit a request yet');
        expect(html).toContain('Your KYC review is overdue');
        expect(html).toContain('href="/individual/kyc"');
        expect(html).toContain('Go to Update KYC');
        expect(html).not.toMatch(/verif/i);
    });

    it('TC-FG-J02 has no button when there is nothing the user can do (under 18)', () => {
        const html = renderToStaticMarkup(
            <FinancingBlock blocked={{ state: 'age_restricted', message: 'Your account is restricted. An administrator will contact you.', action: null }} />,
        );

        expect(html).toContain('An administrator will contact you.');
        expect(html).not.toContain('<a ');
    });
});
