import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import ContractTypePicker, { UNAVAILABLE_NOTE } from './ContractTypePicker';

const radio = (html, value) => html.match(new RegExp(`<button[^>]*value="${value}"[^>]*>|<input[^>]*value="${value}"[^>]*>`))?.[0] ?? '';

/** PB-32: a Shariah contract the rules refuse is disabled and says why it can't be chosen. */
describe('ContractTypePicker', () => {
    it('TC-32-J07 offers all three contracts by default', () => {
        const html = renderToStaticMarkup(<ContractTypePicker onChange={() => {}} />);
        ['conventional', 'murabahah', 'mudarabah'].forEach((value) => expect(radio(html, value)).not.toContain('disabled=""'));
        expect(html).not.toContain(UNAVAILABLE_NOTE);
    });

    it('TC-32-J08 disables only the unavailable contracts', () => {
        const html = renderToStaticMarkup(<ContractTypePicker onChange={() => {}} unavailable={{ mudarabah: 'Mudarabah requests are not being accepted at the moment.' }} />);
        expect(radio(html, 'mudarabah')).toContain('disabled=""');
        expect(radio(html, 'murabahah')).not.toContain('disabled=""');
        expect(radio(html, 'conventional')).not.toContain('disabled=""');
        expect(html.split(UNAVAILABLE_NOTE)).toHaveLength(2);
    });
});
