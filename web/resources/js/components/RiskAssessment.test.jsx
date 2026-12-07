import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import RiskAssessment, { arrivalMessage, STILL_SCORING } from './RiskAssessment';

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

const SME = {
    state: 'ready',
    family: 'sme',
    label: 'Business risk (model)',
    grade: 'C',
    meaning: 'Moderate risk',
    description: 'An AI-assisted estimate of the risk that the business runs into financial difficulty.',
    model: '1.0.0',
    caveat: null,
    notices: [
        { code: 'below_training_range', title: 'Indicative only', text: 'The amount requested is below MVR 123,360, the smallest financing the model learned from, so this grade is an estimate from larger loans.' },
        { code: 'sector_not_assessed', title: 'Indicative only', text: 'The sector was not assessed: the training data had too few comparable loans.' },
    ],
    factors: [{ label: 'Business sector', effect: 0, direction: 'not_assessed', phrase: 'Sector not assessed: too few comparable loans in the training data.' }],
    considered: [],
};

/** PB-67: a grade from the business-loan model, with its specific notices. */
describe('RiskAssessment for an SME (PB-67)', () => {
    it('TC-67-J06 shows "Business risk (model): C" with one "Indicative only" note per reason and no blanket caveat', () => {
        const html = renderToStaticMarkup(<RiskAssessment risk={SME} health={HEALTH} />);

        expect(html).toContain('Business risk (model): C');
        expect(html.match(/Indicative only/g)).toHaveLength(2);
        expect(html).toContain('below MVR 123,360');
        expect(html).toContain('The sector was not assessed');
        expect(html).not.toContain('less reliable for business financing');
        expect(html).toContain('Business health (rules): 4 of 6 checks passed');
    });

    it('TC-67-J07 a grade with no reason to be indicative shows no note', () => {
        const html = renderToStaticMarkup(<RiskAssessment risk={{ ...SME, notices: [], factors: [] }} />);

        expect(html).not.toContain('Indicative only');
    });
});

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

    it('TC-26-L01: while the page checks back for a pending score, shows "Scoring…" with the skeleton', () => {
        const pending = { ...READY, state: 'pending', grade: null, factors: [] };
        const html = renderToStaticMarkup(<RiskAssessment risk={pending} poll={{ polling: true, timedOut: false }} />);

        expect(html).toContain('Owner risk (model): scoring…');
        expect(html).toContain('aria-busy="true"');
        expect(html).toContain('aria-live="polite"');
    });

    it('TC-26-L02: after the timeout, says "Still scoring — check back shortly"', () => {
        const pending = { ...READY, state: 'pending', grade: null, factors: [] };
        const html = renderToStaticMarkup(<RiskAssessment risk={pending} poll={{ polling: false, timedOut: true }} />);

        expect(html).toContain(STILL_SCORING);
        expect(html).not.toContain('aria-busy');
    });

    it.each([
        [{ state: 'ready', grade: 'C' }, 'Risk grade ready: C'],
        [{ state: 'failed', grade: null }, 'The risk score couldn’t be worked out yet.'],
        [{ state: 'pending', grade: null }, ''],
    ])('TC-26-L03: announces %o as "%s"', (risk, expected) => {
        expect(arrivalMessage(risk)).toBe(expected);
    });

    it('TC-26-L04: investors’ factors carry no percentages', () => {
        const html = renderToStaticMarkup(<RiskAssessment risk={{ ...READY, shares: false }} />);

        expect(html).toContain('Credit history');
        expect(html).not.toContain('22%');
        expect(html).not.toContain('+22.0%');
    });
});
