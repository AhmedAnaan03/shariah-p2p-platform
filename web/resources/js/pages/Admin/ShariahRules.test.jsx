import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// The page's Inertia hooks, replaced so it renders to a string: useForm starts from the given
// data plus `state.draft`, the admin's unsaved edits.
const state = vi.hoisted(() => ({ draft: {} }));
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/admin/shariah-rules', props: {} }),
    useForm: (initial) => ({ data: { ...initial, ...state.draft }, errors: {}, processing: false, setData: () => {}, post: () => {}, reset: () => {} }),
    router: { on: () => () => {} },
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: ShariahRules } = await import('./ShariahRules');

const PROPS = {
    current: { version: 3, saved_at: '2026-12-02T15:48:00', saved_by: 'Aminath Nashwa', prohibited_sectors: ['alcohol_tobacco'], allowed_contracts: ['murabahah', 'mudarabah'] },
    sectors: [
        { value: 'alcohol_tobacco', label: 'Alcohol and tobacco' },
        { value: 'tourism', label: 'Tourism and hospitality' },
    ],
    contracts: ['murabahah', 'mudarabah'],
    history: [{ version: 3, saved_at: '2026-12-02T15:48:00', saved_by: 'Aminath Nashwa', changes: ['Switched on: Mudarabah'], reason: 'Mudarabah back on.' }],
    saved: null,
    updateUrl: '/admin/shariah-rules',
};

const saveButton = (html) => html.match(/<button[^>]*type="submit"[^>]*>[\s\S]*?<\/button>/)?.[0] ?? '';

/** PB-32: the Shariah rules page as one card. */
describe('Admin Shariah rules page', () => {
    beforeEach(() => {
        state.draft = {};
    });

    it('TC-32-J18 is one "Shariah rules" card with the current version as its subtitle and both sections', () => {
        const html = renderToStaticMarkup(<ShariahRules {...PROPS} />);
        expect(html).toContain('>Shariah rules</h2>');
        expect(html).toContain('Version 3, saved 2 Dec 2026 at 15:48 by Aminath Nashwa');
        expect(html).toContain('>Allowed Shariah contracts</legend>');
        expect(html).toContain('>Prohibited sectors</legend>');
        expect(html.match(/<h2/g)).toHaveLength(2); // the rules card and the version history
        expect(html).toContain('border-t border-line');
    });

    it('TC-32-J19 says "Save changes" with no version number, disabled with a hint while nothing changed', () => {
        const html = renderToStaticMarkup(<ShariahRules {...PROPS} />);
        const button = saveButton(html);
        const text = button.replace(/<[^>]+>/g, '').trim();
        expect(text).toBe('Save changes');
        expect(button).toContain('disabled=""');
        expect(button).toContain('aria-describedby="shariah-rules-save-status"');
        expect(html).toContain('id="shariah-rules-save-status"');
        expect(html).toContain('Change a contract or sector to save');
        expect(html).not.toContain('Unsaved changes');
    });

    it('TC-32-J20 enables the button and shows "Unsaved changes" once a sector or contract differs', () => {
        for (const draft of [{ prohibited_sectors: ['alcohol_tobacco', 'tourism'] }, { allowed_contracts: ['murabahah'] }]) {
            state.draft = draft;
            const html = renderToStaticMarkup(<ShariahRules {...PROPS} />);
            expect(saveButton(html)).not.toContain('disabled=""');
            expect(html).toContain('Unsaved changes');
            expect(html).not.toContain('Change a contract or sector to save');
        }
    });

    it('TC-32-J21 a typed reason alone is not a change to the rules', () => {
        state.draft = { reason: 'Only a reason, no rule changed.' };
        expect(saveButton(renderToStaticMarkup(<ShariahRules {...PROPS} />))).toContain('disabled=""');
    });
});
