import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import RiskExplanation from './RiskExplanation';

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
});
