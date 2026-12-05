import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { kycNotice } from '../lib/kyc';
import KycReviewCard from './KycReviewCard';

const kyc = (state) => ({ state, dueDate: '2027-01-15', daysLeft: state === 'overdue' ? -2 : 6, periodDays: 90, url: 'http://localhost/borrower/kyc' });

/** PB-37, PB-38: the KYC review card on the dashboards. */
describe('KycReviewCard', () => {
    it.each([
        ['current', 'Up to date'],
        ['due_soon', 'Due soon'],
        ['overdue', 'Overdue'],
        ['under_review', 'Under review'],
    ])('TC-3738-J09 shows a %s review as a badge, a date line and the link', (state, badge) => {
        const html = renderToStaticMarkup(<KycReviewCard kyc={kyc(state)} />);

        expect(html).toContain(badge);
        expect(html).toContain('href="http://localhost/borrower/kyc"');
        expect(html).toContain('Go to Update KYC');
    });

    it.each(['due_soon', 'overdue'])('TC-3738-J10 never repeats the banner’s warning text (%s)', (state) => {
        const html = renderToStaticMarkup(<KycReviewCard kyc={kyc(state)} />);
        const notice = kycNotice(kyc(state));

        expect(html).not.toContain(notice.title);
        expect(html).not.toContain(notice.body.slice(0, 30));
    });

    it('TC-65-J16 with `fill` it is as tall as its row, with the link pushed to the bottom', () => {
        const html = renderToStaticMarkup(<KycReviewCard kyc={kyc('current')} fill />);

        expect(html).toMatch(/<section class="[^"]*flex h-full flex-col/);
        expect(html).toMatch(/<div class="mt-auto"><a[^>]*>Go to Update KYC/);
    });

    it('TC-3738-J11 shows nothing when the review does not apply', () => {
        expect(renderToStaticMarkup(<KycReviewCard kyc={null} />)).toBe('');
    });
});
