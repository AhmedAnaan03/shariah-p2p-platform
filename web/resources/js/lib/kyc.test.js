import { describe, expect, it } from 'vitest';
import { dueIn, KEEPS_WORKING, kycNotice, kycStatus, kycText } from './kyc';

const kyc = (state, daysLeft = 5) => ({ state, dueDate: '2027-01-15', daysLeft, periodDays: 90, url: 'http://localhost/borrower/kyc' });

/** PB-62: the periodic KYC review's wording. */
describe('kycNotice', () => {
    it('TC-62-J01 warns when the review is due soon', () => {
        expect(kycNotice(kyc('due_soon', 10))).toEqual({
            tone: 'warning',
            title: 'Your KYC review is due in 10 days',
            body: 'Please check your details by 15 Jan 2027. If nothing has changed, you can confirm them in one click.',
        });
    });

    it('TC-62-J02 is a danger alert once overdue, and says what still works', () => {
        const notice = kycNotice(kyc('overdue', -3));
        expect(notice.tone).toBe('danger');
        expect(notice.title).toBe('Your KYC review is overdue');
        expect(notice.body).toContain('you can’t start new financing requests or new investments');
        expect(notice.body).toContain(KEEPS_WORKING);
    });

    it.each(['current', 'under_review'])('TC-62-J03 shows nothing when the review is %s', (state) => {
        expect(kycNotice(kyc(state))).toBeNull();
    });

    it('TC-62-J04 shows nothing without a review (admins, accounts not verified yet)', () => {
        expect(kycNotice(null)).toBeNull();
    });
});

describe('dueIn', () => {
    it.each([
        [10, 'in 10 days'],
        [1, 'tomorrow'],
        [0, 'today'],
        [-1, 'yesterday'],
        [-4, '4 days ago'],
    ])('TC-62-J05 %i days is "%s"', (days, text) => {
        expect(dueIn(days)).toBe(text);
    });
});

describe('kycStatus', () => {
    it.each([
        ['current', 'success', 'Up to date'],
        ['due_soon', 'warning', 'Due soon'],
        ['overdue', 'danger', 'Overdue'],
        ['under_review', 'info', 'Under review'],
    ])('TC-62-J06 %s is a %s "%s" badge', (state, tone, badge) => {
        expect(kycStatus(kyc(state))).toMatchObject({ tone, badge });
    });
});

describe('the wording', () => {
    it('TC-62-J07 never says interest or guaranteed, nor owed, instalment or late (it suits every contract)', () => {
        const text = kycText().join(' ').toLowerCase();
        ['interest', 'guarantee', 'owed', 'instalment', 'late'].forEach((word) => expect(text).not.toContain(word));
    });
});
