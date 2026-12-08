import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import FileDropzone from './FileDropzone';
import { ToastProvider } from './Toast';

const FILE = { id: '01JREPORT', name: 'SAMPLE-credit-report.pdf', size: 245760, type: 'PDF', url: '/uploads/01JREPORT' };
const render = (props = {}) =>
    renderToStaticMarkup(
        <ToastProvider>
            <FileDropzone id="credit_report" label="MMA credit report" documentName="credit report" purpose="credit_report" accept=".pdf,application/pdf" hint="PDF only, 5 MB or smaller." required {...props} />
        </ToastProvider>,
    );

describe('One upload slot everywhere (PB-69)', () => {
    it('TC-69-J60 empty: only the drop area, with the allowed types and largest size, and no Upload button', () => {
        const html = render();
        expect(html).toContain('Choose a file</span> or drag it here');
        expect(html).toContain('PDF only, 5 MB or smaller.');
        expect(html).toMatch(/<input[^>]*id="credit_report"[^>]*type="file"[^>]*accept=".pdf,application\/pdf"[^>]*aria-required="true"/);
        expect(html).toMatch(/<label for="credit_report">MMA credit report<\/label>/);
        expect(html).not.toMatch(/>Upload</);
        expect(html).not.toContain('Remove');
        // The input sends nothing itself: the form sends the upload's id.
        expect(html).not.toMatch(/<input[^>]*name=/);
    });

    it('TC-69-J61 uploaded: the drop area goes; name, type, size, View, Replace and Remove show, each naming the document', () => {
        const html = render({ value: FILE });
        expect(html).not.toContain('or drag it here');
        expect(html).toContain('SAMPLE-credit-report.pdf');
        expect(html).toMatch(/PDF · <span class="tabular-nums">240(\.0)? KB<\/span>/);
        expect(html).toMatch(/<a href="\/uploads\/01JREPORT" target="_blank" rel="noopener"[^>]*>.*View<span class="sr-only"> credit report \(opens in a new tab\)<\/span><\/a>/);
        expect(html).toContain('Replace<span class="sr-only"> credit report</span>');
        expect(html).toContain('Remove<span class="sr-only"> credit report</span>');
        // The picker stays for Replace, out of the tab order and out of sight.
        expect(html).toMatch(/<input[^>]*type="file"[^>]*class="sr-only" tabindex="-1"/);
        expect(html).not.toContain('aria-required');
    });

    it('TC-69-J62 a document already sent shows View only (locked); a verified one has Replace but no Remove', () => {
        const locked = render({ value: FILE, locked: true });
        expect(locked).toContain('View<span');
        expect(locked).not.toContain('Replace<span');
        expect(locked).not.toContain('Remove<span');

        const verified = render({ value: FILE, removable: false });
        expect(verified).toContain('Replace<span');
        expect(verified).not.toContain('Remove<span');
    });

    it('TC-69-J63 an error shows under the slot, and the slot stays empty', () => {
        const html = render({ error: 'Upload your MMA credit report.' });
        expect(html).toContain('id="credit_report-error"');
        expect(html).toContain('Upload your MMA credit report.');
        expect(html).toMatch(/aria-describedby="[^"]*credit_report-error/);
        expect(html).toContain('or drag it here');
    });

    it('TC-69-J64 a polite live region is ready for the progress and the result', () => {
        expect(render()).toContain('<p class="sr-only" aria-live="polite" aria-atomic="true"></p>');
    });

    it('TC-69-J65 a review status shows beside the file', () => {
        expect(render({ value: FILE, status: 'pending' })).toContain('Awaiting review');
    });

    it('TC-69-J66 every empty box looks the same, and hovering never changes its fill (which hid the icon’s circle)', () => {
        const box = (html) => html.match(/<div class="([^"]*border-dashed[^"]*)">/)[1];
        const report = render();
        const slips = render({ id: 'salary_slip', label: 'Salary slip', purpose: 'salary_slip', hint: 'PDF, JPG or PNG, 5 MB or smaller.' });
        expect(box(slips)).toBe(box(report));
        expect(box(report)).not.toMatch(/hover:bg-/);
        for (const html of [slips, report]) {
            expect(html).toMatch(/<span class="[^"]*rounded-full bg-surface-sunken/);
        }
    });
});
