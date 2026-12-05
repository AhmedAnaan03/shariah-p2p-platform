import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original()),
    usePage: () => ({ url: '/admin/audit-log', props: {} }),
    router: { visit: () => {}, get: () => {}, reload: () => {}, on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: AuditLogIndex } = await import('./Index');
const { default: AuditEntryShow } = await import('./Show');
const { TooltipProvider } = await import('@radix-ui/react-tooltip');

const wrap = (node) => renderToStaticMarkup(<TooltipProvider>{node}</TooltipProvider>);
const page = (data) => ({ data, total: data.length, per_page: 25, current_page: 1, last_page: 1, from: 1, to: data.length, links: [] });
const ENTRY = {
    id: 9,
    ref: 'AUD-9QW2RT',
    action: 'user.suspended',
    label: 'Account suspended',
    area: 'Accounts and KYC',
    at: '2026-12-05T11:00:00Z',
    actor: { name: 'Platform Admin', ref: 'USR-ADM1N0', account_type: 'admin', url: '/admin/users/1' },
    subject: { kind: 'User', ref: 'USR-7K2Q9D', url: '/admin/users/7' },
    details: [{ label: 'Reason', value: 'Documents found to be forged.' }],
    url: '/admin/audit-log/9',
};
const OPTIONS = { area: [{ value: 'accounts', label: 'Accounts and KYC' }], actor: [{ value: 'admin', label: 'Administrators' }], period: [{ value: 'today', label: 'Today' }] };

beforeEach(() => {
    vi.stubGlobal('window', {
        location: { pathname: '/admin/audit-log', search: '' },
        getSelection: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
        matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
    });
});

describe('Audit log viewer (PB-41)', () => {
    it('TC-41-J01 lists entries as thin rows with their reference, what happened, who and about what', () => {
        const html = wrap(<AuditLogIndex entries={page([ENTRY])} hasAny filters={{}} filterOptions={OPTIONS} table={{ sort: 'when', dir: 'desc', per_page: 25 }} />);
        expect(html).toContain('data-expandable-table');
        expect(html).toContain('AUD-9QW2RT');
        expect(html).toContain('Account suspended');
        expect(html).toContain('Platform Admin');
        expect(html).toContain('USR-7K2Q9D');
        expect(html).toMatch(/<tr class="group cursor-pointer" data-row="true">/);
        expect(html).toContain('Search by reference, action or person');
    });

    it('TC-41-J02 the list and an entry are read-only: no form, no edit or delete control', () => {
        const list = wrap(<AuditLogIndex entries={page([ENTRY])} hasAny filters={{}} filterOptions={OPTIONS} table={{ sort: 'when', dir: 'desc', per_page: 25 }} />);
        const entry = wrap(<AuditEntryShow entry={{ ...ENTRY, ip_address: '10.0.0.5' }} back={{ url: '/admin/audit-log', label: 'Back to the audit log', crumb: 'Audit log' }} />);
        for (const html of [list, entry]) {
            expect(html).not.toMatch(/<form[^>]*method="post"/i);
            expect(html).not.toMatch(/>(Edit|Delete)</);
        }
        expect(entry).not.toContain('<form');
        expect(entry).toContain('Audit entries are read-only.');
    });

    it('TC-41-J03 an entry shows when, who (linked), about what (linked by its reference), the IP address and its details', () => {
        const html = wrap(<AuditEntryShow entry={{ ...ENTRY, ip_address: '10.0.0.5' }} back={{ url: '/admin/audit-log', label: 'Back to the audit log', crumb: 'Audit log' }} />);
        expect(html).toContain('href="/admin/users/1"');
        expect(html).toContain('href="/admin/users/7"');
        expect(html).toContain('10.0.0.5');
        expect(html).toContain('Documents found to be forged.');
        expect(html).toContain('user.suspended');
    });

    it('TC-41-J04 an empty log says what will be recorded there', () => {
        const html = wrap(<AuditLogIndex entries={page([])} hasAny={false} filters={{}} filterOptions={OPTIONS} table={{ sort: 'when', dir: 'desc', per_page: 25 }} />);
        expect(html).toContain('Nothing has been recorded yet');
        expect(html).not.toContain('data-expandable-table');
    });
});
