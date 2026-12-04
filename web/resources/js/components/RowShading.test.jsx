import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import CashFlowGrid from './CashFlowGrid';
import DocumentList from './DocumentList';
import HealthCheckList from './HealthCheckList';
import Table from './Table';
import WalletCard from './WalletCard';

const html = (element) => renderToStaticMarkup(element);
const css = readFileSync(fileURLToPath(new URL('../../css/app.css', import.meta.url)), 'utf8');
const noop = () => {};

/**
 * ACCOUNTS-2: alternating row shading in every table and list (surface-stripe, with the stronger
 * surface-hover-strong on hover), and calendar days as separate filled cells with no striping.
 */
describe('alternating row shading', () => {
    it('TC-A2-R01 the shared Table shades every other row and uses the stronger hover', () => {
        const markup = html(<Table columns={[{ key: 'name', label: 'Name' }]} rows={[{ id: 1, name: 'A' }, { id: 2, name: 'B' }]} caption="People" />);
        expect(markup).toContain('group-even:bg-surface-stripe');
        expect(markup).toContain('group-hover:bg-surface-hover-strong');
        expect(markup).not.toContain('group-hover:bg-surface-hover ');
    });

    it('TC-A2-R02 the list-row utility stripes even rows and hovers with the stronger colour', () => {
        const rule = css.slice(css.indexOf('@utility list-row {'), css.indexOf('@utility control-disabled'));
        expect(rule).toContain('&:nth-child(even) {\n        background-color: var(--surface-stripe);');
        expect(rule).toContain('&:hover {\n        background-color: var(--surface-hover-strong);');
    });

    it.each([
        ['WalletCard', <WalletCard key="w" available="100.00" held={null} transactions={[{ title: 'Top-up', date: '2026-12-01', amount: '100.00' }, { title: 'Pledge', date: '2026-12-02', amount: '-50.00' }]} onTopUp={noop} onWithdraw={noop} />],
        ['DocumentList', <DocumentList key="d" documents={[{ id: 1, type_label: 'National ID card', original_name: 'id.pdf', size_bytes: 1000, uploaded_at: '2026-12-01', status: 'pending', url: '/documents/1' }]} />],
        ['HealthCheckList', <HealthCheckList key="h" label="Demo data" summary="All good" checks={[{ key: 'a', label: 'Ledger', sentence: 'Reconciles.', result: 'pass' }]} />],
    ])('TC-A2-R03 %s rows use list-row instead of divider lines', (_, element) => {
        const markup = html(element);
        expect(markup).toContain('list-row');
        expect(markup).not.toContain('divide-y');
    });
});

describe('calendar day cells', () => {
    const items = [];
    const grid = () => html(<CashFlowGrid month="2026-12" label="December 2026" items={items} today="2026-12-04" onOpen={noop} />);

    it('TC-A2-R04 every day is its own filled cell with space between cells, and a darker fill on hover', () => {
        const markup = grid();
        expect(markup).toContain('border-spacing-1.5');
        expect(markup.match(/bg-surface-hover p-1\.5/g)).toHaveLength(31);
        expect(markup.match(/hover:bg-surface-hover-strong/g)).toHaveLength(31);
    });

    it('TC-A2-R05 today keeps its ring; no other day has one', () => {
        expect(grid().match(/ring-2 ring-accent-strong ring-inset/g)).toHaveLength(1);
    });

    it('TC-A2-R06 the calendar has no alternating rows', () => {
        expect(grid()).not.toContain('surface-stripe');
        expect(grid()).not.toContain('list-row');
    });
});
