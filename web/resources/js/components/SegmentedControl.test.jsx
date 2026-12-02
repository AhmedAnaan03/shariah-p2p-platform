import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import SegmentedControl from './SegmentedControl';

const html = (element) => renderToStaticMarkup(element);
const count = (markup, text) => markup.split(text).length - 1;

const OPTIONS = [
    { value: 'conventional', label: 'Conventional' },
    { value: 'shariah', label: 'Shariah' },
];

/** PB-64: SegmentedControl, a radio group in the Tabs segmented look. */
describe('SegmentedControl', () => {
    it('TC-64-SC01 is a labelled radio group with one radio per option', () => {
        const markup = html(<SegmentedControl aria-label="View the platform as" value="conventional" options={OPTIONS} />);
        expect(markup).toContain('role="radiogroup"');
        expect(markup).toContain('aria-label="View the platform as"');
        expect(count(markup, 'role="radio"')).toBe(2);
        expect(markup).toContain('>Conventional<');
        expect(markup).toContain('>Shariah<');
    });

    it('TC-64-SC02 marks only the chosen option as checked (valid value)', () => {
        const markup = html(<SegmentedControl aria-label="Mode" value="shariah" options={OPTIONS} />);
        expect(count(markup, 'aria-checked="true"')).toBe(1);
        expect(count(markup, 'aria-checked="false"')).toBe(1);
        expect(markup).toMatch(/aria-checked="true"[^>]*>.*?Shariah/);
    });

    it('TC-64-SC03 draws exactly one thumb, inside the chosen option', () => {
        const markup = html(<SegmentedControl aria-label="Mode" value="conventional" options={OPTIONS} />);
        expect(count(markup, 'bg-surface-raised shadow-pill')).toBe(1);
        expect(markup.indexOf('bg-surface-raised')).toBeLessThan(markup.indexOf('>Shariah<'));
    });

    it('TC-64-SC04 a value that matches no option (invalid) checks nothing and draws no thumb', () => {
        const markup = html(<SegmentedControl aria-label="Mode" value="other" options={OPTIONS} />);
        expect(count(markup, 'aria-checked="true"')).toBe(0);
        expect(markup).not.toContain('bg-surface-raised');
    });

    it('TC-64-SC05 no value (blank) checks nothing', () => {
        const markup = html(<SegmentedControl aria-label="Mode" options={OPTIONS} />);
        expect(count(markup, 'aria-checked="true"')).toBe(0);
    });

    it('TC-64-SC06 every option keeps a visible focus ring and a 44 px touch target', () => {
        const markup = html(<SegmentedControl aria-label="Mode" value="conventional" options={OPTIONS} />);
        expect(count(markup, 'focus-visible:outline-focus-ring')).toBe(2);
        expect(count(markup, 'pointer-coarse:min-h-(--touch-target)')).toBe(2);
    });

    it('TC-64-SC07 the large size is taller than the default', () => {
        expect(html(<SegmentedControl aria-label="Mode" value="conventional" options={OPTIONS} size="lg" />)).toContain('h-11');
        expect(html(<SegmentedControl aria-label="Mode" value="conventional" options={OPTIONS} />)).toContain('h-9');
    });
});
