import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

/**
 * PB-65: cards side by side in a dashboard row are always the same height on a wide screen: the
 * row stretches its cells (items-stretch) and the cards fill them (`fill`: h-full, content
 * top-aligned). Stacked on a phone, each card is as tall as its content.
 */
const read = (page) => readFileSync(fileURLToPath(new URL(`./${page}`, import.meta.url)), 'utf8');

describe('dashboard rows (PB-65)', () => {
    it('TC-65-D01 Individual: the cash flow and KYC row stretches and both cards fill it', () => {
        const source = read('Individual/Portal.jsx');
        const row = source.slice(source.indexOf('function CashFlowAndKyc'));
        expect(row).toContain('grid items-stretch gap-6');
        expect(row).not.toContain('items-start');
        expect(row).toMatch(/<UpcomingCashFlow[^>]* fill \/>/);
        expect(row).toMatch(/<KycReviewCard kyc=\{kyc\} fill \/>/);
    });

    it('TC-65-D02 SME: the requests card and the right-hand column end level, the KYC card taking the rest', () => {
        const source = read('Borrower/Portal.jsx');
        expect(source).toContain('grid items-stretch gap-6 @bp-lg/shell:grid-cols-12');
        expect(source).toMatch(/title="Requests in progress"\s+fill/);
        expect(source).toContain('flex flex-col gap-6 @bp-lg/shell:col-span-5');
        expect(source).toContain('<KycReviewCard kyc={kyc} fill className="flex-1" />');
    });

    it('TC-65-D03 no other dashboard row is top-aligned (which would let cards differ in height)', () => {
        for (const page of ['Individual/Portal.jsx', 'Borrower/Portal.jsx']) {
            expect(read(page)).not.toMatch(/grid[^"]*items-start/);
        }
    });
});
