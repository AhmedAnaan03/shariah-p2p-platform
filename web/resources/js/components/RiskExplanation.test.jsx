import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import RiskExplanation, { caption, FactorBar } from './RiskExplanation';

const FACTORS = [
    { label: 'Purpose of financing', effect: 45, direction: 'raises', phrase: 'What the financing is for: business, education or personal use.' },
    { label: 'Existing repayments', effect: -7, direction: 'lowers', phrase: 'The borrower spends little of their income on existing repayments.' },
];

/** PB-26: the factors behind a grade, readable without colour. */
describe('RiskExplanation', () => {
    it('says the direction and signed size of each factor in words', () => {
        const html = renderToStaticMarkup(<RiskExplanation factors={FACTORS} />);

        expect(html).toContain('Purpose of financing');
        expect(html).toContain('raises risk');
        expect(html).toContain('+45.0%');
        expect(html).toContain('lowers risk');
        expect(html).toContain('−7.0%');
        expect(html).toContain('The borrower spends little of their income on existing repayments.');
    });

    it('lists neutral factors with no direction under "Also considered"', () => {
        const html = renderToStaticMarkup(<RiskExplanation factors={[]} considered={[{ label: 'Housing', phrase: 'Whether the borrower rents or owns.' }]} />);

        expect(html).toContain('Also considered');
        expect(html).toContain('Housing');
        expect(html).not.toContain('raises risk');
        expect(html).not.toContain('lowers risk');
    });

    it('TC-67-J04 a sector that was not assessed gets a neutral pill, no bar and no share', () => {
        const factors = [
            { label: 'Amount requested', effect: -69.1, direction: 'lowers', phrase: 'The amount requested lowers the estimated risk.' },
            { label: 'Business sector', effect: 0, direction: 'not_assessed', phrase: 'Sector not assessed: too few comparable loans in the training data.' },
        ];
        const html = renderToStaticMarkup(<RiskExplanation factors={factors} />);

        expect(html).toContain('Not assessed');
        expect(html).toContain('Sector not assessed: too few comparable loans in the training data.');
        // One bar (the amount), and the sector never reads as raising or lowering.
        expect(html.match(/data-shape=/g)).toHaveLength(1);
        expect(html).not.toMatch(/Business sector<\/span> (raises|lowers) risk/);
        expect(html).not.toContain('+0.0%');
    });

    it('TC-67-J05 investors see the not-assessed sector row without a share', () => {
        const html = renderToStaticMarkup(
            <RiskExplanation shares={false} factors={[{ label: 'The business’s sector', effect: 0, direction: 'not_assessed', phrase: 'Sector not assessed: too few comparable loans in the training data.' }]} />,
        );

        expect(html).toContain('The business’s sector');
        expect(html).toContain('Not assessed');
        expect(html).not.toContain('raises');
    });

    it('shows only the first five factors', () => {
        const many = Array.from({ length: 7 }, (_, i) => ({ label: `Factor ${i + 1}`, effect: 10 - i, direction: 'raises' }));
        const html = renderToStaticMarkup(<RiskExplanation factors={many} />);

        expect(html).toContain('Factor 5');
        expect(html).not.toContain('Factor 6');
    });

    it('investors get labels and directions with no sentences', () => {
        const html = renderToStaticMarkup(<RiskExplanation factors={[{ label: 'Credit history', effect: 22, direction: 'raises' }]} />);

        expect(html).toContain('Credit history');
        expect(html).toContain('raises risk');
    });

    it.each([
        ['pending', 'Score pending, we’ll update this automatically.'],
        ['scoring', 'Scoring…'],
        ['failed', 'couldn’t score this request'],
    ])('shows the %s state', (state, text) => {
        expect(renderToStaticMarkup(<RiskExplanation state={state} />)).toContain(text);
    });

    it('offers "Try again" on a failed score only when it can retry', () => {
        expect(renderToStaticMarkup(<RiskExplanation state="failed" onRetry={() => {}} />)).toContain('Try again');
        expect(renderToStaticMarkup(<RiskExplanation state="failed" />)).not.toContain('Try again');
    });

    it('shows the model version', () => {
        expect(renderToStaticMarkup(<RiskExplanation factors={FACTORS} model="1.0.0" />)).toContain('Model 1.0.0');
    });

    it('TC-26-C01: ends every bar in a short label with its share, so it reads without colour', () => {
        const html = renderToStaticMarkup(<RiskExplanation factors={FACTORS} />);

        expect(html).toContain('raises · 45%');
        expect(html).toContain('lowers · 7%');
    });

    it.each([
        [{ effect: 34.4, direction: 'raises' }, true, 'raises · 34%'],
        [{ effect: -18.2, direction: 'lowers' }, true, 'lowers · 18%'],
        [{ effect: 0.3, direction: 'raises' }, true, 'raises · <1%'],
        [{ effect: 34.4, direction: 'raises' }, false, 'raises'],
        [{ effect: -18.2, direction: 'lowers' }, false, 'lowers'],
    ])('TC-26-C02: caption(%o, shares %s) is "%s"', (factor, shares, expected) => {
        expect(caption(factor, shares)).toBe(expected);
    });

    it('TC-26-C03: investors get "raises" or "lowers" with no percentages anywhere', () => {
        const html = renderToStaticMarkup(
            <RiskExplanation
                shares={false}
                factors={[
                    { label: 'Credit history', effect: 22, direction: 'raises' },
                    { label: 'Stability', effect: -9, direction: 'lowers' },
                ]}
            />,
        );

        const text = html.replace(/<[^>]*>/g, ' ');
        expect(html).toContain('>raises<');
        expect(html).toContain('>lowers<');
        expect(text).not.toContain('%');
        expect(html).not.toContain('Share of this score’s movement');
    });

    it('TC-26-C04: rounds only the outer end of each bar, chosen by its sign', () => {
        const right = renderToStaticMarkup(<FactorBar effect={20} max={40} caption="raises · 20%" reduced />);
        const left = renderToStaticMarkup(<FactorBar effect={-20} max={40} caption="lowers · 20%" reduced />);

        expect(right).toContain('data-shape="rounded-end"');
        expect(right).toContain('rounded-e-sm');
        expect(right).not.toContain('rounded-s-sm');
        expect(left).toContain('data-shape="rounded-start"');
        expect(left).toContain('rounded-s-sm');
        expect(left).not.toContain('rounded-e-sm');
    });

    it('TC-26-C05: the axis is symmetric, so the biggest bar fills its half and others are to scale', () => {
        expect(renderToStaticMarkup(<FactorBar effect={-40} max={40} caption="lowers · 40%" reduced />)).toContain('width:100%');
        expect(renderToStaticMarkup(<FactorBar effect={10} max={40} caption="raises · 10%" reduced />)).toContain('width:25%');
    });

    it('TC-26-C06: shows the admin each factor’s answer inline, not in a tooltip', () => {
        const html = renderToStaticMarkup(<RiskExplanation factors={[{ ...FACTORS[1], value: '15.0% of income' }]} />);

        expect(html).toContain('15.0% of income');
        expect(html).toContain('Answer: ');
    });

    it('TC-26-C07: while scoring, shows the loading skeleton and says the region is busy', () => {
        const html = renderToStaticMarkup(<RiskExplanation state="scoring" />);

        expect(html).toContain('aria-busy="true"');
        expect(html).toContain('Scoring…');
        expect(html).toContain('aria-hidden="true"');
    });
});
