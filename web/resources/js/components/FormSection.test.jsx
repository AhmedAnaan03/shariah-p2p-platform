import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import Card from './Card';
import FormSection from './FormSection';
import SaveStatus from './SaveStatus';

/** PB-32: the pieces of a one-card settings form. */
describe('FormSection, SaveStatus and Card footer', () => {
    it('TC-32-J15 FormSection is a fieldset named by its visible legend, described by its description', () => {
        const html = renderToStaticMarkup(
            <FormSection title="Prohibited sectors" description="Ticked sectors can’t use a Shariah contract.">
                <input />
            </FormSection>,
        );
        expect(html).toMatch(/^<fieldset[^>]*aria-describedby="([^"]+)"/);
        expect(html).toContain('<legend class="text-body-strong text-ink">Prohibited sectors</legend>');
        const id = html.match(/aria-describedby="([^"]+)"/)[1];
        expect(html).toContain(`id="${id}"`);
    });

    it('TC-32-J16 SaveStatus shows the hint while nothing changed, then an "Unsaved changes" badge, in a live region', () => {
        const clean = renderToStaticMarkup(<SaveStatus id="s" dirty={false} hint="Change a contract or sector to save" />);
        expect(clean).toContain('role="status"');
        expect(clean).toContain('Change a contract or sector to save');
        expect(clean).not.toContain('Unsaved changes');

        const dirty = renderToStaticMarkup(<SaveStatus id="s" dirty hint="Change a contract or sector to save" />);
        expect(dirty).toContain('Unsaved changes');
        expect(dirty).toContain('bg-warning-soft');
        expect(dirty).toContain('<svg');
        expect(dirty).not.toContain('Change a contract or sector to save');
    });

    it('TC-32-J17 Card puts its footer after a hairline line divider, and has no divider without one', () => {
        expect(renderToStaticMarkup(<Card title="Rules" footer={<button type="submit">Save changes</button>}>Body</Card>)).toMatch(/border-t border-line pt-6"><button[^>]*>Save changes/);
        expect(renderToStaticMarkup(<Card title="Rules">Body</Card>)).not.toContain('border-t');
    });
});
