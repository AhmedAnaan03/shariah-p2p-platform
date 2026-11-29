import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import RiskAssessment from './RiskAssessment';

const READY = {
    state: 'ready',
    label: 'Owner risk (model)',
    grade: 'C',
    meaning: 'Moderate owner risk',
    description: 'An AI-assisted estimate.',
    model: '1.0.0',
    caveat: 'Indicative only — the model is less reliable for business financing; this application also passed platform review',
    factors: [{ label: 'Credit history', effect: 22, direction: 'raises' }],
    considered: [],
};

const HEALTH = {
    label: 'Business health (rules)',
    summary: '4 of 6 checks passed',
    checks: [{ key: 'cover', label: 'Capacity cover', result: 'pass', sentence: 'Monthly profit covers the planned monthly capital return 2.00 times.' }],
};

/** PB-26 / PB-61: the model's grade and the rules-based health check, as two separate things. */
describe('RiskAssessment', () => {
    it('shows "Owner risk (model): C" and "Business health (rules): 4 of 6 checks passed"', () => {
        const html = renderToStaticMarkup(<RiskAssessment risk={READY} health={HEALTH} />);

        expect(html).toContain('Owner risk (model): C');
        expect(html).toContain('Moderate owner risk');
        expect(html).toContain('Business health (rules): 4 of 6 checks passed');
        expect(html).toContain('Indicative only — the model is less reliable for business financing');
    });

    it('shows the admin-only parts only when they are sent', () => {
        const admin = { ...READY, probability: 15.2, probabilityLabel: 'Estimated chance of missed payments', threshold: 'Above the model’s review threshold — look closer', flagged: true, advisory: 'Advisory only.', outOfRange: [{ label: 'Repayment period', value: '12 months', reason: 'The model was only trained on 36 and 60.' }] };

        const html = renderToStaticMarkup(<RiskAssessment risk={admin} />);
        expect(html).toContain('15.2%');
        expect(html).toContain('Above the model’s review threshold — look closer');
        expect(html).toContain('The grade is advisory');
        expect(html).toContain('The model was only trained on 36 and 60.');

        const investor = renderToStaticMarkup(<RiskAssessment risk={READY} />);
        expect(investor).not.toContain('Estimated chance');
        expect(investor).not.toContain('review threshold');
    });

    it('says the score is pending before there is one', () => {
        const html = renderToStaticMarkup(<RiskAssessment risk={{ ...READY, state: 'pending', grade: null, factors: [] }} />);

        expect(html).toContain('Owner risk (model): score pending');
        expect(html).not.toContain('Owner risk (model): C');
    });

    it('never says interest or guaranteed', () => {
        const html = renderToStaticMarkup(<RiskAssessment risk={READY} health={HEALTH} />).toLowerCase();

        expect(html).not.toContain('interest');
        expect(html).not.toContain('guarantee');
    });
});
