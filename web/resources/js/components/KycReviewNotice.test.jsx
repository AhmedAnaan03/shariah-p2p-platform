import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import KycReviewNotice from './KycReviewNotice';

const kyc = (state) => ({ state, dueDate: '2027-01-15', daysLeft: state === 'overdue' ? -2 : 6, periodDays: 90, url: 'http://localhost/borrower/kyc' });

/** PB-62: the banner on portal pages. */
describe('KycReviewNotice', () => {
    it('TC-62-J12 links an overdue user to Update KYC', () => {
        const html = renderToStaticMarkup(<KycReviewNotice kyc={kyc('overdue')} url="/borrower" />);

        expect(html).toContain('Your KYC review is overdue');
        expect(html).toContain('href="http://localhost/borrower/kyc"');
        expect(html).toContain('Go to Update KYC');
    });

    it('TC-62-J13 is not shown on the Update KYC pages themselves', () => {
        expect(renderToStaticMarkup(<KycReviewNotice kyc={kyc('overdue')} url="/borrower/kyc/finances?return_to=x" />)).toBe('');
    });

    it('TC-62-J14 is not shown while the review is current', () => {
        expect(renderToStaticMarkup(<KycReviewNotice kyc={kyc('current')} url="/borrower" />)).toBe('');
    });
});
