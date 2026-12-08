import { afterEach, describe, expect, it, vi } from 'vitest';
import { acceptedExtensions, cancelRemoval, checkFile, fileTypeLabel, progressAnnouncement, runAllRemovals, runRemoval, scheduleRemoval, uploadIds, WRONG_TYPE, xsrfToken } from './uploads';

const MB = 1024 * 1024;
const file = (name, size = 1000) => ({ name, size });
const PDF_ONLY = '.pdf,application/pdf';
const ANY = '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png';
const CREDIT = 'Upload your credit report as the PDF from the MMA Credit Information System, not a photo.';

describe('Checking a file before it is sent (PB-69)', () => {
    it.each([
        ['TC-69-J40 no file', null, ANY, null],
        ['TC-69-J41 a PDF', file('slips.pdf'), ANY, null],
        ['TC-69-J42 a JPEG named .jpeg', file('id.JPEG'), ANY, null],
        ['TC-69-J43 a Word document', file('slips.docx'), ANY, WRONG_TYPE],
        ['TC-69-J44 no extension', file('slips'), ANY, WRONG_TYPE],
        ['TC-69-J45 a photo for a PDF-only slot', file('report.jpg'), PDF_ONLY, CREDIT],
        ['TC-69-J46 exactly 5 MB', file('big.pdf', 5 * MB), ANY, null],
        ['TC-69-J47 one byte over 5 MB', file('big.pdf', 5 * MB + 1), ANY, 'This file is 5.0 MB. Files must be 5 MB or smaller.'],
    ])('%s', (_, chosen, accept, expected) => {
        expect(checkFile(chosen, { accept, maxBytes: 5 * MB, tooLargeMessage: 'Files must be 5 MB or smaller.', wrongTypeMessage: accept === PDF_ONLY ? CREDIT : undefined })).toBe(expected);
    });

    it('TC-69-J48 reads the extensions from accept and labels the type', () => {
        expect(acceptedExtensions(ANY)).toEqual(['pdf', 'jpg', 'jpeg', 'png']);
        expect(acceptedExtensions(PDF_ONLY)).toEqual(['pdf']);
        expect([fileTypeLabel('a.pdf'), fileTypeLabel('b.jpeg'), fileTypeLabel('c.PNG'), fileTypeLabel('d')]).toEqual(['PDF', 'JPG', 'PNG', 'File']);
    });
});

describe('What a screen reader hears while a file uploads (PB-69)', () => {
    it('TC-69-J49 once at the start, at each quarter, and when done; nothing in between', () => {
        const heard = [];
        let last = -1;
        for (const percent of [0, 5, 24, 25, 40, 50, 74, 75, 99, 100]) {
            const said = progressAnnouncement('credit report', percent, last);
            if (said) {
                last = said.quarter;
                heard.push(said.text);
            }
        }
        expect(heard).toEqual(['Uploading credit report.', 'credit report: 25% uploaded.', 'credit report: 50% uploaded.', 'credit report: 75% uploaded.', 'credit report uploaded.']);
    });
});

describe('Removing with Undo (PB-69)', () => {
    afterEach(() => vi.useRealTimers());

    it('TC-69-J50 the file is deleted once the Undo time has passed, and only once', () => {
        vi.useFakeTimers();
        const run = vi.fn();
        scheduleRemoval('slip', run, 8000);
        vi.advanceTimersByTime(7999);
        expect(run).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(run).toHaveBeenCalledTimes(1);
        runRemoval('slip');
        expect(run).toHaveBeenCalledTimes(1);
    });

    it('TC-69-J51 Undo cancels it: nothing is deleted', () => {
        vi.useFakeTimers();
        const run = vi.fn();
        scheduleRemoval('report', run, 8000);
        expect(cancelRemoval('report')).toBe(true);
        vi.advanceTimersByTime(10000);
        expect(run).not.toHaveBeenCalled();
        expect(cancelRemoval('report')).toBe(false);
    });

    it('TC-69-J52 closing the toast or leaving the page deletes it at once', () => {
        const closed = vi.fn();
        const left = vi.fn();
        scheduleRemoval('a', closed);
        scheduleRemoval('b', left);
        runRemoval('a');
        expect(closed).toHaveBeenCalledTimes(1);
        runAllRemovals();
        expect(left).toHaveBeenCalledTimes(1);
    });
});

describe('Sending the form (PB-69)', () => {
    it('TC-69-J53 the form sends the uploads’ ids, never the files; an empty slot sends null', () => {
        expect(uploadIds({ salary_slip: { id: '01JSLIP', name: 'slips.pdf' }, credit_report: null, monthly_income: 5 }, ['salary_slip', 'credit_report'])).toEqual({ salary_slip: '01JSLIP', credit_report: null });
    });

    it('TC-69-J54 the CSRF token comes from the XSRF-TOKEN cookie', () => {
        expect(xsrfToken('theme=dark; XSRF-TOKEN=eyJpdi%3D%3D; other=1')).toBe('eyJpdi==');
        expect(xsrfToken('theme=dark')).toBe('');
    });
});
