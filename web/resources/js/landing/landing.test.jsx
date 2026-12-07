import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/', props: { auth: { user: null } } }),
    router: { patch: () => {}, on: () => () => {} },
    Head: () => null,
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { LandingContext, landingValue } = await import('../components/landing/LandingContext');
const { default: Hero, HeroPlane, HERO_SAMPLE, StatsRow } = await import('../components/landing/Hero');
const { default: LandingNav } = await import('../components/landing/LandingNav');
const { default: BelowFold, LandingFooter } = await import('../components/landing/BelowFold');
const { default: HowItWorks } = await import('../components/landing/HowItWorks');
const { default: FlowDiagram } = await import('../components/landing/FlowDiagram');
const { default: Reveal } = await import('../components/landing/Reveal');
const { useModeFlood } = await import('../components/landing/LandingBackground');
const { allStrings, copyFor, isModePair, resolveMode, REGISTER_BORROWER, REGISTER_INVESTOR } = await import('./copy');
const { rememberLandingMode, switchLandingMode } = await import('./mode');
const { floodDelay, floodRadius, nearestPoint } = await import('./flood');
const { centredTop, fanPose, fitZoom, linkFill, PLANE, openContract, pinnedProgress, PLANE_REST, sequenceIndex, stickyTop } = await import('./scroll');
const {
    captionLayout,
    captionWidth,
    CAPTION_LINE,
    lengthOf,
    piecesLength,
    pointAlong,
    roundedPath,
    roundedPieces,
    pathKeyframes,
    pathThrough,
    travelTime,
    wrapWords,
} = await import('./paths');
const { default: ContractDeck, CONTRACTS, detailPose, DETAIL_SLIDE } = await import('../components/landing/ContractDeck');
const { BEND_TOKEN, tokenPx } = await import('../components/landing/FlowDiagram');
const { LIFT, stackPose, TILT } = await import('../components/landing/HowItWorks');
const { Faq } = await import('../components/landing/Closing');
const { default: RiskSection, formatRate, meterBars, sampleFactors } = await import('../components/landing/RiskSection');
const { default: Audiences } = await import('../components/landing/Audiences');
const { default: ModeSection, exampleTransition, marketplaceRows, MODE_CARDS } = await import('../components/landing/ModeSection');
const { DIAGRAMS } = await import('./diagrams');

/** Runs a hook once, in a component rendered on the server. */
const renderHook = (hook) => {
    function Probe() {
        hook();
        return null;
    }
    renderToStaticMarkup(<Probe />);
};

/** The committed holdout grade bands (risk-service/reports/grade-bands-holdout.csv), as ModelReports sends them. */
const GRADE_BANDS = {
    loans: 155480,
    grades: [
        { grade: 'A', rate: 8.7, loans: 33376 },
        { grade: 'B', rate: 11.9, loans: 37751 },
        { grade: 'C', rate: 15.0, loans: 34631 },
        { grade: 'D', rate: 19.4, loans: 34780 },
        { grade: 'E', rate: 28.6, loans: 14942 },
    ],
};

const render = (element, { mode = 'conventional', reduced = false, dashboardUrl = null, gradeBands = GRADE_BANDS, factorWeights = null } = {}) =>
    renderToStaticMarkup(
        <LandingContext.Provider value={landingValue({ mode, reduced, dashboardUrl, gradeBands, factorWeights })}>{element}</LandingContext.Provider>,
    );

const wholePage = (options) =>
    render(
        <>
            <LandingNav />
            <main>
                <Hero />
                <BelowFold />
            </main>
            <LandingFooter />
        </>,
        options,
    );

/** Visible text and every aria-label of rendered markup, as one lowercase string. */
const words = (markup) => {
    const labels = [...markup.matchAll(/aria-label="([^"]*)"/g)].map((match) => match[1]);
    return `${markup.replace(/<[^>]+>/g, ' ')} ${labels.join(' ')}`.toLowerCase();
};

const SHARIAH_BANNED = ['interest', 'guarantee'];
const MUDARABAH_BANNED = ['owed', 'owe ', 'instalment', 'late', 'repay', 'default', 'interest', 'guarantee'];

// ---------------------------------------------------------------------------------------------

describe('copy by mode', () => {
    it('TC-64-JS01 a { conventional, shariah } pair resolves to the chosen branch (valid)', () => {
        const value = { a: { conventional: 'Loan', shariah: 'Financing' }, b: ['x', { conventional: 1, shariah: 2 }] };
        expect(resolveMode(value, 'shariah')).toEqual({ a: 'Financing', b: ['x', 2] });
        expect(resolveMode(value, 'conventional')).toEqual({ a: 'Loan', b: ['x', 1] });
    });

    it('TC-64-JS02 an unknown mode (invalid) resolves to conventional; null means "not in this mode"', () => {
        expect(resolveMode({ conventional: 'A', shariah: 'B' }, 'other')).toBe('A');
        expect(resolveMode({ conventional: null, shariah: 'B' }, 'conventional')).toBeNull();
        expect(isModePair({ conventional: 1 })).toBe(false);
        expect(isModePair({ conventional: 1, shariah: 2, extra: 3 })).toBe(false);
    });

    it('TC-64-JS03 the Shariah copy has no "interest" or "guarantee" anywhere', () => {
        const text = allStrings(copyFor('shariah')).join(' ').toLowerCase();
        for (const word of SHARIAH_BANNED) expect(text).not.toContain(word);
    });

    it('TC-64-JS04 the Mudarabah copy has none of the debt words, in either mode', () => {
        for (const mode of ['conventional', 'shariah']) {
            const text = allStrings(copyFor(mode).contracts.mudarabah).join(' ').toLowerCase();
            for (const word of MUDARABAH_BANNED) expect(text).not.toContain(word);
        }
    });

    it('TC-64-JS05 no copy says the platform buys or owns the asset (issue #97)', () => {
        for (const mode of ['conventional', 'shariah']) {
            const text = allStrings(copyFor(mode)).join(' ').toLowerCase();
            expect(text).not.toMatch(/(amanah|platform) (buys|owns|bought)/);
            expect(text).not.toContain('owned, then sold');
            expect(text).not.toContain('to be bought');
        }
        expect(copyFor('shariah').contracts.murabahah.diagram.nodes.asset).toEqual(['Asset', 'named in the request, at its cost']);
    });
});

describe('the mode toggle switches the wording', () => {
    it('TC-64-JS06 the hero and deck speak Conventional in conventional mode', () => {
        const markup = render(<Hero />);
        expect(markup).toContain('P2P financing · Maldives');
        expect(markup).toContain('Lend, and earn interest as businesses repay.');
    });

    it('TC-64-JS07 the same components speak Shariah in Shariah mode, with the other wording out of the DOM', () => {
        const markup = render(<Hero />, { mode: 'shariah' });
        expect(markup).toContain('Shariah-structured financing · Maldives');
        expect(markup).toContain('Fund businesses through Murabahah and Mudarabah');
        expect(markup).not.toContain('earn interest');
    });

    it('TC-64-JS08 the whole page in Shariah mode has no banned word in its text or labels', () => {
        const text = words(wholePage({ mode: 'shariah' }));
        for (const word of SHARIAH_BANNED) expect(text).not.toContain(word);
    });

    it('TC-64-JS09 the whole page in Conventional mode still explains the conventional loan', () => {
        const markup = wholePage({ mode: 'conventional' });
        expect(markup).toContain('The interest rate is set before funding');
        expect(markup).not.toContain('Switch to Conventional view');
    });

    it('TC-64-JS10 the mode control shows the current mode as checked (in the Two modes section since PB-67)', () => {
        expect(render(<ModeSection />, { mode: 'shariah' })).toMatch(/aria-checked="true"[^>]*>(?:(?!<\/button>).)*Shariah/);
        expect(render(<ModeSection />)).toMatch(/aria-checked="true"[^>]*>(?:(?!<\/button>).)*Conventional/);
    });

    it('TC-64-JS11 switchLandingMode writes <html data-mode> and the visit cookie', () => {
        const doc = { documentElement: { dataset: {} }, cookie: '' };
        expect(switchLandingMode('shariah', doc)).toBe(true);
        expect(doc.documentElement.dataset.mode).toBe('shariah');
        expect(doc.cookie).toBe('landing_mode=shariah; path=/; SameSite=Lax');
        expect(doc.cookie).not.toContain('max-age'); // a session cookie: for the visit only
    });

    it('TC-64-JS12 an unknown mode (invalid) is written as conventional', () => {
        const doc = { documentElement: { dataset: {} }, cookie: '' };
        switchLandingMode('<script>', doc);
        expect(doc.documentElement.dataset.mode).toBe('conventional');
        expect(doc.cookie).toBe('landing_mode=conventional; path=/; SameSite=Lax');
    });

    it('TC-64-JS13 a browser that refuses cookies still switches the page (try/catch)', () => {
        const doc = {
            documentElement: { dataset: {} },
            set cookie(value) {
                throw new Error(`cookies are blocked: ${value}`);
            },
        };
        expect(switchLandingMode('shariah', doc)).toBe(false);
        expect(doc.documentElement.dataset.mode).toBe('shariah');
        expect(rememberLandingMode('shariah', undefined)).toBe(false);
    });
});

describe('figures never depend on scrolling', () => {
    it('TC-64-JS14 the stats row shows its final values on the first render, with no observer or scroll', () => {
        // Rendered on the server: no IntersectionObserver ever fires and scroll progress is 0.
        const markup = render(<StatsRow />);
        for (const value of ['4', '3', 'A–E', '2']) expect(markup).toContain(`>${value}</span>`);
        expect(markup).not.toMatch(/style="[^"]*opacity/);
        expect(markup).not.toContain('data-in=');
    });

    it('TC-64-JS15 the stats are the same in every mode and with or without reduced motion', () => {
        const stats = (options) => render(<StatsRow />, options).replace(/<[^>]+>/g, '|');
        const base = stats();
        expect(stats({ mode: 'shariah' })).toBe(base);
        expect(stats({ reduced: true })).toBe(base);
    });

    it('TC-64-JS16 the hero tiles show their sample figures in full before any scroll', () => {
        const markup = render(<HeroPlane />);
        expect(markup).toContain('>72%<'); // 43,200 of 60,000
        for (const [label, value] of [
            ['Raised', 'MVR 43,200.00'],
            ['Target', 'MVR 60,000.00'],
            ['Days left', '9'],
            ['Investors', String(HERO_SAMPLE.investors)],
        ]) {
            expect(markup).toContain(`<dt class="text-small text-ink-muted">${label}</dt><dd class="text-small-strong text-ink">${value}</dd>`);
        }
    });

    it('TC-64-JS17 the scroll helpers only move graphics: a build or a pose, never a number shown', () => {
        expect(sequenceIndex(0, 4)).toBe(0); // the first step is open when the list arrives
        expect(sequenceIndex(0.3, 4)).toBe(1);
        expect(sequenceIndex(1, 4)).toBe(3);
        expect(linkFill(-1, 0, 4)).toBe(0);
        expect(linkFill(2, 3, 4)).toBe(1);
        expect(fanPose(1, 0)).toEqual({ x: '0%', y: 0, rotate: 0 });
        expect(fanPose(0, 2)).toEqual({ x: '-108%', y: 30, rotate: 9 });
    });

    it('TC-64-JS18 no "Sample data, for illustration" caption anywhere; the plane is described as example tiles', () => {
        for (const mode of ['conventional', 'shariah']) expect(wholePage({ mode })).not.toContain('Sample data');
        expect(render(<HeroPlane />)).toContain('aria-label="Example product tiles on a tilted plane');
    });

    it('TC-64-JS35 the investor tile is named by mode, and the vignettes carry no pill or grade badge', () => {
        const conventional = render(<Audiences />);
        const shariah = render(<Audiences />, { mode: 'shariah' });
        expect(conventional).toContain('Interest earned');
        expect(conventional).not.toContain('Profit earned');
        expect(shariah).toContain('Profit earned');
        expect(shariah).not.toContain('Interest earned');
        for (const markup of [conventional, shariah]) {
            const vignettes = [...markup.matchAll(/<div role="img"[^>]*class="lp-vignette">([\s\S]*?)<\/div><h3/g)].map((match) => match[1]);
            expect(vignettes).toHaveLength(2);
            for (const vignette of vignettes) {
                expect(vignette).not.toContain('items-center rounded-pill whitespace-nowrap'); // a status pill (StatusBadge)
                expect(vignette).not.toContain('Risk grade'); // the RiskGrade badge's label
            }
        }
    });
});

describe('reduced motion collapses every sequence to its final layout', () => {
    it('TC-64-JS19 the hero plane rests tilted back about 35° with a mild diagonal, never flat; reduced motion shows only that', () => {
        expect(PLANE_REST).toEqual({ rotateX: 35, rotateZ: -12, scale: 1, y: 0 });
        const markup = render(<HeroPlane />, { reduced: true });
        expect(markup).toContain('data-pose="rest"');
        expect(markup).toMatch(/class="lp-plane" data-pose="rest" inert="" style="transform:rotateX\(35deg\) rotateZ\(-12deg\)"/);
        // No tile waiting to land, and no tile turned on its own: one shared plane.
        expect(markup).not.toMatch(/style="[^"]*opacity:\s*0/);
        expect(markup.match(/rotateZ/g)).toHaveLength(1);
    });

    it('TC-64-JS53 with motion the plane starts further back (55°), lower and at 92%, and lifts to the 35° rest', () => {
        const markup = render(<HeroPlane />);
        expect(markup).toContain('data-pose="scroll"');
        expect(markup).toMatch(/class="lp-plane"[^>]*style="transform:translateY\(48px\) scale\(0\.92\) rotateX\(55deg\) rotateZ\(-12deg\)"/);
        expect(PLANE).toMatchObject({ from: 0, to: 0.4, tilt: [55, 35], scale: [0.92, 1], turn: -12 });
        expect(PLANE.tilt[1]).toBeGreaterThan(0); // it never goes flat
    });

    it('TC-64-JS66 the funding ring is centred in the campaign card, with its four figures in an even grid beneath', () => {
        const markup = render(<HeroPlane />);
        expect(markup).toMatch(/<div class="justify-self-center" data-ring="true"><div role="progressbar"/);
        expect(markup).toMatch(/<dl class="lp-ring-figures grid grid-cols-2[^"]*text-center/);
        const figures = markup.match(/<dl class="lp-ring-figures[\s\S]*?<\/dl>/)[0];
        expect(figures.match(/<dt/g)).toHaveLength(4);
        expect(markup.indexOf('data-ring')).toBeLessThan(markup.indexOf('lp-ring-figures'));
    });

    it('TC-64-JS20 "How it works" is not pinned and shows all four tiles in place', () => {
        const reduced = render(<HowItWorks />, { reduced: true });
        expect(reduced).not.toContain('data-pinned');
        expect(reduced).not.toContain('sticky');
        expect(reduced).not.toMatch(/opacity:\s*0[;"]/);
        expect(reduced.match(/class="lp-how-tile"/g)).toHaveLength(4);
        // Every step is open and every progress dot is full (no scaleX below 1 on any dot).
        expect(reduced.match(/data-open="true"/g)).toHaveLength(4);
        expect(reduced).not.toMatch(/scaleX\(0/);
        const moving = render(<HowItWorks />);
        expect(moving).toContain('data-pinned');
        expect(moving).toContain('position:sticky');
    });

    it('TC-64-JS36 with motion, one step is open on screen, and screen readers get every step in full', () => {
        const moving = render(<HowItWorks />);
        expect(moving.match(/<li class="lp-step[^"]*" data-open="true"/g)).toHaveLength(1);
        const readerList = moving.match(/<ol class="sr-only">([\s\S]*?)<\/ol>/)[1];
        for (const [index, step] of copyFor('conventional').how.steps.entries()) {
            expect(readerList).toContain(`<h3 class="sr-only">Step ${index + 1}: ${step.title}</h3>`);
            expect(readerList).toContain(step.body);
        }
        // The on-screen list follows the scroll, so it is hidden from screen readers.
        expect(moving).toMatch(/<ol role="list" aria-hidden="true" class="lp-how-steps/);
        // Under reduced motion there is one list, every step open, with real headings.
        const reduced = render(<HowItWorks />, { reduced: true });
        expect(reduced).not.toContain('class="sr-only"><li');
        expect(reduced.match(/<h3/g)).toHaveLength(4);
    });

    it('TC-64-JS21 headings and tiles are not hidden waiting to scroll into view', () => {
        expect(render(<Reveal>Text</Reveal>, { reduced: true })).toBe('<div>Text</div>');
        expect(render(<Reveal>Text</Reveal>)).toContain('opacity:0');
    });

    it('TC-64-JS22 the diagrams draw no moving dots', () => {
        const copy = copyFor('conventional').contracts.murabahah.diagram;
        expect(render(<FlowDiagram contract="murabahah" copy={copy} />, { reduced: true })).not.toContain('lp-flow__dot');
    });

    it('TC-64-JS23 the flood is instant: no circle, no delays', () => {
        let flood;
        const pending = [];
        renderHook(() => {
            flood = useModeFlood({ current: null }, true, (mode) => pending.push(mode));
        });
        flood.switchMode('conventional', 'shariah', { x: 10, y: 10 });
        expect(flood.opacity.get()).toBe(0);
        expect(pending).toEqual([]); // nothing waits for a wave: the page switches at once
        expect(floodDelay({ left: 0, top: 0, right: 10, bottom: 10 }, { x: 500, y: 500 }, 900, { entering: true, reduced: true })).toBe(0);
    });
});

describe('the flood and the diagrams (geometry)', () => {
    it('TC-64-JS24 the flood reaches the farthest corner of the viewport', () => {
        expect(floodRadius({ x: 0, y: 0 }, { width: 300, height: 400 })).toBe(500);
        expect(floodRadius({ x: 150, y: 200 }, { width: 300, height: 400 })).toBe(250);
    });

    it('TC-64-JS25 near tiles change first entering Shariah, far tiles first leaving it', () => {
        const point = { x: 0, y: 0 };
        const near = { left: 0, top: 0, right: 10, bottom: 10 };
        const far = { left: 400, top: 0, right: 500, bottom: 10 };
        expect(nearestPoint(far, point)).toEqual({ x: 400, y: 0 });
        expect(floodDelay(near, point, 500, { entering: true, total: 1000 })).toBe(0);
        expect(floodDelay(far, point, 500, { entering: true, total: 1000 })).toBe(800);
        expect(floodDelay(far, point, 500, { entering: false, total: 1000 })).toBe(200);
        expect(floodDelay(near, point, 0, { entering: true })).toBe(0); // no radius (blank)
    });

    it('TC-64-JS26 dots travel at one steady speed along straight paths', () => {
        const points = [
            [0, 0],
            [100, 0],
            [100, 300],
        ];
        expect(pathThrough(points)).toBe('M0 0 L100 0 L100 300');
        expect(lengthOf(points)).toBe(400);
        expect(pathKeyframes(points)).toEqual({ cx: [0, 100, 100], cy: [0, 0, 300], times: [0, 0.25, 1] });
        expect(travelTime(points)).toBe(2.5);
        expect(
            travelTime([
                [0, 0],
                [1, 0],
            ]),
        ).toBe(0.6); // never faster than 0.6 s
    });

    it('TC-64-JS27 captions wrap by words and never split one', () => {
        expect(wrapWords('Released once funded', 12)).toEqual(['Released', 'once funded']);
        expect(wrapWords('', 10)).toEqual([]);
        expect(wrapWords('Extraordinarily', 5)).toEqual(['Extraordinarily']);
    });

    it('TC-64-JS28 every diagram has both layouts, and every path is straight (horizontal or vertical segments)', () => {
        for (const contract of ['conventional', 'murabahah', 'mudarabah']) {
            for (const layout of ['h', 'v']) {
                const spec = DIAGRAMS[contract][layout];
                expect(spec.nodes.length).toBeGreaterThan(2);
                for (const link of spec.links) {
                    for (let i = 1; i < link.points.length; i++) {
                        const [a, b] = [link.points[i - 1], link.points[i]];
                        expect(a[0] === b[0] || a[1] === b[1]).toBe(true);
                    }
                }
            }
        }
    });

    it('TC-64-JS29 every diagram caption and node has words in the copy', () => {
        for (const contract of ['conventional', 'murabahah', 'mudarabah']) {
            const copy = copyFor('conventional').contracts[contract].diagram;
            for (const layout of ['h', 'v']) {
                const spec = DIAGRAMS[contract][layout];
                for (const node of spec.nodes) expect(copy.nodes[node.id]).toHaveLength(2);
                for (const caption of spec.captions) expect(copy.captions[caption.text]).toEqual(expect.any(String));
            }
        }
    });

    it('TC-64-JS30 the Mudarabah diagram is an image with its text alternative, in both layouts', () => {
        const copy = copyFor('shariah').contracts.mudarabah.diagram;
        const markup = render(<FlowDiagram contract="mudarabah" copy={copy} />, { mode: 'shariah' });
        expect(markup.match(/role="img"/g)).toHaveLength(2);
        expect(markup).toContain('negligence or misconduct');
    });
});

describe('calls to action', () => {
    it('TC-64-JS31 a guest gets registration links with the role chosen, and "Sign in"', () => {
        const markup = wholePage();
        expect(markup).toContain(`href="${REGISTER_INVESTOR}"`);
        expect(markup).toContain(`href="${REGISTER_BORROWER}"`);
        expect(markup).toContain('href="/login"');
        expect(markup).not.toContain('Go to dashboard');
    });

    it('TC-A2-JS01 (ACCOUNTS-2) "Start investing" pre-selects an Individual account; "Apply for financing" lets the visitor choose', () => {
        expect(REGISTER_INVESTOR).toBe('/register?type=individual');
        expect(REGISTER_BORROWER).toBe('/register?intent=financing');
    });

    it('TC-64-JS32 a signed-in user gets "Go to dashboard" to their portal instead', () => {
        const markup = wholePage({ dashboardUrl: '/investor' });
        expect(markup).toContain('Go to dashboard');
        expect(markup).toContain('href="/investor"');
        expect(markup).not.toContain(REGISTER_INVESTOR);
        expect(markup).not.toContain('href="/login"');
    });

    it('TC-64-JS33 the footer keeps the risk warning and the prototype notice', () => {
        const markup = render(<LandingFooter />);
        expect(markup).toContain('Risk warning');
        expect(markup).toContain('Academic prototype, not a licensed investment platform');
        expect(markup).toMatch(/^<footer/);
    });
});

describe('the contract deck', () => {
    it('TC-64-JS37 the first contract is open by default, one at a time, with no Close button', () => {
        for (const options of [{}, { reduced: true }, { mode: 'shariah' }]) {
            const markup = render(<ContractDeck />, options);
            expect(markup.match(/class="lp-detail-slot" data-open="true"/g)).toHaveLength(1);
            expect(markup).toMatch(/data-open="true"[^>]*data-contract="conventional"/);
            expect(markup.match(/aria-expanded="true"/g)).toHaveLength(1);
            expect(markup).not.toContain('>Close<');
        }
    });

    it('TC-33-JS05 the Murabahah and Mudarabah details say the check is rule-based, not a formal certification, in both modes', () => {
        for (const mode of ['conventional', 'shariah']) {
            const markup = render(<ContractDeck />, { mode });
            const details = [...markup.matchAll(/data-contract="(\w+)"[\s\S]*?(?=data-contract="|$)/g)].map(([text, contract]) => [contract, text]);
            expect(details.map(([contract]) => contract)).toEqual(['conventional', 'murabahah', 'mudarabah']);
            for (const [contract, text] of details) {
                expect(text.includes('not a formal Shariah certification'), `${mode} ${contract}`).toBe(contract !== 'conventional');
            }
        }
    });

    it('TC-64-JS38 the closed details are inert, so only the open one is reachable', () => {
        const markup = render(<ContractDeck />);
        expect(markup.match(/<div class="lp-detail-slot"[^>]*inert=""/g)).toHaveLength(2);
        expect(markup.match(/<div class="lp-detail-slot"[^>]*data-open="true"[^>]*>/g)).toHaveLength(1);
    });

    it('TC-64-JS39 scrolling advances Conventional → Murabahah → Mudarabah while the visitor hasn’t chosen', () => {
        const at = (progress) => openContract({ manual: false, chosen: 'conventional', progress, contracts: CONTRACTS });
        expect([0, 0.2, 0.34, 0.5, 0.67, 0.9, 1].map(at)).toEqual([
            'conventional',
            'conventional',
            'murabahah',
            'murabahah',
            'mudarabah',
            'mudarabah',
            'mudarabah',
        ]);
    });

    it('TC-64-JS40 once a card is clicked the auto-cycle stops: the chosen contract stays whatever the scroll', () => {
        for (const progress of [0, 0.5, 1]) {
            expect(openContract({ manual: true, chosen: 'murabahah', progress, contracts: CONTRACTS })).toBe('murabahah');
        }
    });

    it('TC-64-JS41 reduced motion: no pin and no auto-cycle; with motion the deck pins and cycles', () => {
        const reduced = render(<ContractDeck />, { reduced: true });
        expect(reduced).not.toContain('data-pinned');
        expect(reduced).not.toContain('data-cycling');
        expect(reduced).not.toContain('position:sticky');
        const moving = render(<ContractDeck />);
        expect(moving).toContain('data-pinned');
        expect(moving).toContain('data-cycling');
    });

    it('TC-64-JS42 only the open contract’s diagram runs dots', () => {
        const copy = copyFor('conventional').contracts.murabahah.diagram;
        expect(render(<FlowDiagram contract="murabahah" copy={copy} active={false} />)).not.toContain('lp-flow__dot');
    });
});

describe('pinned sequences', () => {
    it('TC-64-JS43 progress runs 0 → 1 over the track’s extra scroll (blank: no extra scroll gives 0)', () => {
        expect(pinnedProgress(100, 1600, 600, 100)).toBe(0); // track top at the sticky offset
        expect(pinnedProgress(-400, 1600, 600, 100)).toBe(0.5);
        expect(pinnedProgress(-2000, 1600, 600, 100)).toBe(1);
        expect(pinnedProgress(0, 600, 600, 100)).toBe(0);
        expect(sequenceIndex(0.99, 4)).toBe(3);
        expect(sequenceIndex(-1, 4)).toBe(0);
    });

    it('TC-64-JS44 the block pins under the header, or higher when it is taller than the room left', () => {
        expect(stickyTop(900, 88, 600)).toBe(88);
        expect(stickyTop(720, 88, 700)).toBe(4);
    });

    it('TC-64-JS45 the tile stack zooms to fit 1440 × 900, 1280 × 720 and a phone, within its limits', () => {
        const zoom = (viewportHeight, fixed) => fitZoom({ viewportHeight, top: 88, fixed, base: 640 });
        expect(zoom(900, 90)).toBeCloseTo(0.8); // capped at the largest
        expect(zoom(720, 200)).toBeCloseTo((720 - 88 - 16 - 200) / 640);
        expect(zoom(844, 380)).toBeCloseTo((844 - 88 - 16 - 380) / 640);
        expect(zoom(400, 380)).toBe(0.35); // never below the smallest
    });
});

describe('step and contract transitions', () => {
    it('TC-64-JS54 the pinned block is centred under the header, with equal room above and below', () => {
        const top = centredTop(900, 98, 588);
        expect(top).toBe(98 + (900 - 98 - 588) / 2);
        expect(top - 98).toBe(900 - (top + 588)); // room above (under the header) = room below
        expect(centredTop(720, 98, 700)).toBe(4); // too tall to centre: raised so its bottom shows
    });

    it('TC-64-JS55 the line between steps fills from halfway through a step to the moment the next opens', () => {
        expect(linkFill(0, 0, 4)).toBe(0);
        expect(linkFill(0.125, 0, 4)).toBe(0);
        expect(linkFill(0.1875, 0, 4)).toBeCloseTo(0.5);
        expect(linkFill(0.25, 0, 4)).toBe(1);
        expect(linkFill(0.25, 1, 4)).toBe(0);
        expect(linkFill(2, 2, 4)).toBe(1);
    });

    it('TC-64-JS56 the step tiles build a deck: reached ones landed (offset and turned), the next waiting above to drop on', () => {
        expect(stackPose(0, 2)).toEqual({ opacity: 1, y: 0, scale: 1, rotate: TILT[0] });
        expect(stackPose(2, 2)).toEqual({ opacity: 1, y: 0, scale: 1, rotate: TILT[2] });
        expect(stackPose(3, 2)).toEqual({ opacity: 0, y: -LIFT, scale: 1.04, rotate: TILT[3] + 4 });
        // Going back from step 3 to step 2 lifts the top tile (3) off again.
        expect(stackPose(2, 1).opacity).toBe(0);
        expect(stackPose(2, 1).y).toBe(-LIFT);
    });

    it('TC-64-JS57 with motion one tile has landed at first and the counter rolls; reduced: the finished stack of four, no counter', () => {
        const moving = render(<HowItWorks />);
        expect(moving.match(/class="lp-how-tile" data-landed="true"/g)).toHaveLength(1);
        expect(moving.match(/class="lp-how-tile"/g)).toHaveLength(4);
        expect(moving).toMatch(
            /class="lp-how-counter[^"]*"[^>]*>Step <span class="lp-how-counter__digit"><span class="inline-block"[^>]*>1<\/span><\/span> of 4/,
        );
        const reduced = render(<HowItWorks />, { reduced: true });
        expect(reduced).not.toContain('lp-how-counter');
        expect(reduced.match(/class="lp-how-tile" data-landed="true"/g)).toHaveLength(4);
        expect(reduced).not.toMatch(/opacity:\s*0[;"]/);
        expect(reduced).not.toContain('translateY(-60px)');
    });

    it('TC-64-JS58 a contract detail slides in the direction of travel; reduced motion fades only', () => {
        expect(detailPose(1, 1)).toEqual({ opacity: 1, x: 0, visibility: 'visible' });
        expect(detailPose(0, 1)).toEqual({ opacity: 0, x: -DETAIL_SLIDE, transitionEnd: { visibility: 'hidden' } });
        expect(detailPose(2, 1)).toEqual({ opacity: 0, x: DETAIL_SLIDE, transitionEnd: { visibility: 'hidden' } });
        expect(detailPose(0, 1, true).x).toBe(0);
        expect(detailPose(2, 1, true).x).toBe(0);
    });

    it('TC-64-JS59 the open card lifts; the others rest', () => {
        const markup = render(<ContractDeck />);
        const cards = [...markup.matchAll(/<button type="button" class="lp-card"[^>]*>/g)].map((match) => match[0]);
        expect(cards).toHaveLength(3);
        expect(cards[0]).toContain('translateY(-8px)');
        expect(cards[1]).not.toContain('translateY(-8px)');
        expect(render(<ContractDeck />, { reduced: true })).not.toContain('translateY(-8px)');
    });

    it('TC-64-JS60 reduced motion: the diagram is drawn complete from the start, with no draw-in and no dots', () => {
        const copy = copyFor('conventional').contracts.conventional.diagram;
        const reduced = render(<FlowDiagram contract="conventional" copy={copy} />, { reduced: true });
        expect(reduced).not.toContain('stroke-dashoffset');
        expect(reduced).not.toContain('lp-flow__dot');
        expect(reduced).not.toMatch(/[^-]opacity:\s*0[;"]/); // nothing hidden (the glow's stop-opacity aside)
        // With motion it waits, undrawn, to play when it comes into view.
        const moving = render(<FlowDiagram contract="conventional" copy={copy} />);
        expect(moving).toContain('stroke-dashoffset');
    });
});

describe('FAQ', () => {
    it('TC-64-JS67 the FAQ is one full-width tile split a third / two thirds: heading on the left, one column of questions', () => {
        const markup = render(<Faq />);
        const tile = markup.match(
            /<div class="lp-tile grid grid-cols-\[minmax\(0,1fr\)_minmax\(0,2fr\)\][^"]*max-md:grid-cols-1[^"]*"[^>]*data-faq="true"[^>]*>/,
        );
        expect(tile).not.toBeNull();
        // The overline, the heading (now inside the tile) and the short line, sticky on wide screens.
        expect(markup).toMatch(
            /<div class="self-start md:sticky md:top-28" data-faq-heading="true"><p class="lp-eyebrow">FAQ<\/p><h2 id="lp-faq-title"[^>]*>Questions, answered\.<\/h2><p[^>]*>Anything else\? Read how it works above or start with a free account\.<\/p>/,
        );
        expect(markup.indexOf('data-faq="true"')).toBeLessThan(markup.indexOf('id="lp-faq-title"'));
        // One accordion, one column, all six questions, hairline rows, no tile inside the tile.
        expect(markup.match(/<button/g)).toHaveLength(6);
        expect(markup).not.toContain('md:grid-cols-2');
        expect(markup).not.toContain('shadow-card');
        expect(markup.match(/aria-expanded="true"/g)).toHaveLength(1);
        expect(markup).toContain('max-w-prose');
    });
});

describe('rounded connectors', () => {
    const tokens = JSON.parse(readFileSync(fileURLToPath(new URL('../../design/tokens.json', import.meta.url)), 'utf8'));
    const radius = parseFloat(tokens.radius.tokens.find((token) => token.name === BEND_TOKEN.slice(2)).value);

    it('TC-64-JS61 the bend radius is the --radius-md token (16), read from the theme, not written in', () => {
        expect(BEND_TOKEN).toBe('--radius-md');
        expect(radius).toBe(16);
        expect(tokenPx(BEND_TOKEN, undefined)).toBe(0); // off the page (blank): straight corners, no guess
    });

    it('TC-64-JS62 each bend is an arc of that radius, and the path still starts and ends where it did', () => {
        const pieces = roundedPieces(
            [
                [895, 134],
                [895, 282],
                [115, 282],
                [115, 134],
            ],
            radius,
        );
        expect(roundedPath(pieces)).toBe('M895 134 L895 266 A16 16 0 0 1 879 282 L131 282 A16 16 0 0 1 115 266 L115 134');
        expect(piecesLength(pieces)).toBeCloseTo(132 + 748 + 132 + Math.PI * 16);
    });

    it('TC-64-JS63 a short run shared by two bends gets tighter arcs, each at most half of it', () => {
        const pieces = roundedPieces(
            [
                [0, 0],
                [0, 40],
                [20, 40],
                [20, 80],
            ],
            radius,
        );
        expect(pieces.filter((piece) => piece.type === 'arc').map((arc) => arc.r)).toEqual([10, 10]);
        // An end run can give its whole length.
        const end = roundedPieces(
            [
                [0, 0],
                [12, 0],
                [12, 80],
            ],
            radius,
        );
        expect(end.filter((piece) => piece.type === 'arc').map((arc) => arc.r)).toEqual([12]);
    });

    it('TC-64-JS64 a dot following the path stays exactly on it, including round the arcs', () => {
        const pieces = roundedPieces(
            [
                [895, 134],
                [895, 282],
                [115, 282],
                [115, 134],
            ],
            radius,
        );
        const total = piecesLength(pieces);
        expect(pointAlong(pieces, 0)).toEqual({ x: 895, y: 134 });
        expect(pointAlong(pieces, total)).toEqual({ x: 115, y: 134 });
        for (const arc of pieces.filter((piece) => piece.type === 'arc')) {
            let before = 0;
            for (const piece of pieces) {
                if (piece === arc) break;
                before += piece.length;
            }
            for (const t of [0.25, 0.5, 0.75]) {
                const point = pointAlong(pieces, before + arc.length * t);
                expect(Math.hypot(point.x - arc.centre[0], point.y - arc.centre[1])).toBeCloseTo(arc.r);
            }
        }
        const point = pointAlong(pieces, 500);
        expect(point.y).toBe(282); // on the straight bottom run
    });

    it('TC-64-JS65 every connector in every diagram rounds its bends without leaving its corner', () => {
        for (const spec of Object.values(DIAGRAMS)) {
            for (const layout of Object.values(spec)) {
                for (const link of layout.links) {
                    const pieces = roundedPieces(link.points, radius);
                    expect(pieces.filter((piece) => piece.type === 'arc')).toHaveLength(link.points.length - 2);
                    for (const piece of pieces) expect(piece.length).toBeGreaterThanOrEqual(0);
                }
            }
        }
    });
});

describe('diagram captions', () => {
    const layouts = Object.entries(DIAGRAMS).flatMap(([contract, spec]) =>
        Object.entries(spec).map(([name, layout]) => ({ name: `${contract} ${name}`, layout, copy: copyFor('conventional').contracts[contract].diagram })),
    );
    const placed = (layout, copy) =>
        layout.captions.map((caption) => ({ caption, ...captionLayout(caption, layout.links, layout.offset, copy.captions[caption.text]) }));

    it.each(layouts.map((entry) => [entry.name, entry]))('TC-64-JS46 %s: every caption dot is the same distance from its connector', (_, { layout, copy }) => {
        for (const { caption, dot } of placed(layout, copy)) {
            const points = layout.links[caption.link].points;
            const seg = caption.seg ?? 0;
            const [a, b] = [points[seg], points[seg + 1]];
            const distance = a[1] === b[1] ? Math.abs(dot.y - a[1]) : Math.abs(dot.x - a[0]);
            expect(distance).toBe(layout.offset);
        }
    });

    it.each(layouts.map((entry) => [entry.name, entry]))(
        'TC-64-JS47 %s: a wrapped caption keeps its dot on the line nearest the connector',
        (_, { layout, copy }) => {
            for (const { caption, dot, lines, dotLine } of placed(layout, copy)) {
                expect(lines[dotLine].y - 4).toBe(dot.y);
                if (caption.side === 'above') expect(dotLine).toBe(lines.length - 1);
                else expect(dotLine).toBe(0);
            }
        },
    );

    it.each(layouts.map((entry) => [entry.name, entry]))(
        'TC-64-JS48 %s: captions stay inside the drawing and clear of the boxes and of each other',
        (_, { layout, copy }) => {
            const boxes = placed(layout, copy).flatMap(({ lines, anchor }) =>
                lines.map((line) => {
                    const width = captionWidth(line.text);
                    const left = anchor === 'end' ? line.x - width : line.x;
                    return { left, right: left + width, top: line.y - 10, bottom: line.y + 3, text: line.text };
                }),
            );
            const overlaps = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
            for (const box of boxes) {
                expect(box.left, box.text).toBeGreaterThanOrEqual(0);
                expect(box.right, box.text).toBeLessThanOrEqual(layout.width);
                expect(box.top, box.text).toBeGreaterThanOrEqual(0);
                expect(box.bottom, box.text).toBeLessThanOrEqual(layout.height);
                for (const node of layout.nodes) {
                    expect(overlaps(box, { left: node.x, right: node.x + node.w, top: node.y, bottom: node.y + node.h }), `${box.text} / ${node.id}`).toBe(
                        false,
                    );
                }
            }
            boxes.forEach((a, i) => boxes.slice(i + 1).forEach((b) => expect(overlaps(a, b), `${a.text} / ${b.text}`).toBe(false)));
        },
    );

    it('TC-64-JS49 in each wide diagram the captions above the main row share one dot height', () => {
        for (const contract of ['conventional', 'murabahah']) {
            const layout = DIAGRAMS[contract].h;
            const ys = placed(layout, copyFor('conventional').contracts[contract].diagram)
                .filter(({ caption }) => caption.side === 'above')
                .map(({ dot }) => dot.y);
            expect(new Set(ys).size).toBe(1);
        }
        expect(CAPTION_LINE).toBe(16);
    });
});

describe('risk section', () => {
    it('TC-64-JS50 the grade bars are proportional to the measured default rates, each labelled with its rate', () => {
        const bars = meterBars(GRADE_BANDS);
        expect(bars.map((bar) => bar.grade)).toEqual(['A', 'B', 'C', 'D', 'E']);
        expect(bars[4].height).toBe(100);
        expect(bars[0].height).toBeCloseTo((8.7 / 28.6) * 100);
        const markup = render(<RiskSection />);
        for (const rate of ['8.7%', '11.9%', '15.0%', '19.4%', '28.6%']) expect(markup).toContain(`>${rate}</span>`);
        expect(markup).toContain('Default rate by grade on historical test data (the individuals’ model, LendingClub, 155,480 loans)');
        expect(markup).not.toContain('This campaign');
        expect(formatRate(15)).toBe('15.0%');
    });

    it('TC-64-JS51 without the report data (blank) the meter is left out rather than invented', () => {
        expect(meterBars(null)).toEqual([]);
        expect(render(<RiskSection />, { gradeBands: null })).not.toContain('data-meter');
    });

    it('TC-64-JS52 the sample factors are the model’s own: two lowering, two raising, with its wording', () => {
        const factors = sampleFactors(copyFor('conventional').risk.factors, { dti: 0.2, delinq_2yrs: 0.06, loan_to_income: 0.17, term_months: 0.13 });
        expect(factors.map((f) => f.label)).toEqual(['Existing repayments', 'Late payments, past 2 years', 'Amount against yearly income', 'Repayment period']);
        expect(factors.map((f) => f.direction)).toEqual(['lowers', 'lowers', 'raises', 'raises']);
        expect(factors.map((f) => f.effect)).toEqual([-0.2, -0.06, 0.17, 0.13]);
        const markup = render(<RiskSection />);
        for (const old of ['Trading history', 'Owner commitment', 'Customer concentration', 'Seasonality']) expect(markup).not.toContain(old);
    });
});

describe('landing.css', () => {
    const read = (path) => readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');

    it('TC-64-JS34 the per-tile cross-fade lists every colour token theme.css cross-fades', () => {
        const tokens = (css, rule) =>
            css
                .match(rule)[1]
                .split(',')
                .map((name) => name.trim());
        const theme = tokens(read('../../css/theme.css'), /:root \{[^}]*transition-property: ([^;]+);/);
        const landing = tokens(read('../components/landing/landing.css'), /\.lp\[data-flooding\] \[data-flood\] \{\s*transition-property:([^;]+);/);
        expect(landing).toEqual(theme);
        expect(theme.length).toBeGreaterThan(40);
    });
});

// ---------------------------------------------------------------------------------------------
// PB-67 follow-up: both risk models, and the "Two modes" section.

describe('two risk models (PB-67)', () => {
    it('TC-67-J20 the risk section and the FAQ name both models, in both modes', () => {
        for (const mode of ['conventional', 'shariah']) {
            const text = words(wholePage({ mode }));
            expect(text).toContain('for individuals, a model trained on lendingclub personal loans');
            expect(text).toContain('for smes, one trained on us small business administration (sba) business loans');
            expect(copyFor(mode).faq.items.find((item) => item.id === 'grades').answer).toContain('US Small Business Administration (SBA) business loans');
        }
    });
});

describe('the Two modes section (PB-67)', () => {
    it('TC-67-J21 the hero links to the section instead of carrying the toggle', () => {
        const markup = render(<Hero />);
        expect(markup).toContain('href="#modes"');
        expect(markup).toContain('Conventional or Shariah? See what each mode means');
        expect(markup).not.toContain('role="radiogroup"');
        expect(copyFor('conventional').nav.links[0]).toEqual({ href: '#modes', label: 'Two modes' });
    });

    it('TC-67-J22 the section is the first below the hero, with the toggle labelled as a preview', () => {
        const markup = render(<BelowFold />);
        expect(markup.indexOf('id="modes"')).toBeLessThan(markup.indexOf('id="how"'));
        const section = render(<ModeSection />);
        expect(section).toContain('aria-label="Preview a mode"');
        expect(section).toContain('A preview, not a commitment. If you sign up after previewing, your account starts in this mode');
    });

    it('TC-67-J23 the Shariah card is always sage and the Conventional card always blue, whatever the page mode', () => {
        expect(MODE_CARDS).toEqual(['shariah', 'conventional']);
        for (const mode of ['conventional', 'shariah']) {
            const markup = render(<ModeSection />, { mode });
            expect(markup).toMatch(/data-mode="shariah"[^>]*data-mode-card="shariah"/);
            expect(markup).toMatch(/data-mode="conventional"[^>]*data-mode-card="conventional"/);
            // Not flood tiles: the mode flood never repaints them.
            expect(markup).not.toMatch(/data-mode-card="[a-z]+"[^>]*data-flood/);
        }
    });

    it('TC-67-J24 the previewed mode\'s card is marked, and only that one', () => {
        const shariah = render(<ModeSection />, { mode: 'shariah' });
        expect(shariah).toMatch(/data-mode-card="shariah" data-active="true"/);
        expect(shariah).not.toMatch(/data-mode-card="conventional" data-active/);
        expect(shariah.match(/Previewing/g)).toHaveLength(1);
        expect(render(<ModeSection />)).toMatch(/data-mode-card="conventional" data-active="true"/);
    });

    it('TC-67-J25 each card says who it is for, the contracts, how returns are described and an example', () => {
        const text = words(render(<ModeSection />));
        for (const label of ['who it’s for', 'contracts shown', 'how returns are described', 'example']) {
            expect(text.split(label).length - 1).toBe(2);
        }
        // The approved contract wording, from the contract deck's own copy.
        expect(text).toContain('murabahah: financing for a named asset, priced at its cost plus a markup disclosed up front, paid in equal monthly amounts.');
        expect(text).toContain('mudarabah: investors provide the capital and the business provides the work and management.');
        expect(text).toContain('as a murabahah, a fixed markup of mvr 4,000.00 and 12 equal payments of mvr 4,500.00');
        expect(text).toContain('conventional loan at 8.0% a year: 12 monthly instalments of mvr 4,349.42 (the last mvr 4,349.44), with mvr 2,193.06 of interest in all.');
    });

    it('TC-67-J26 the example list follows the preview: three contracts in Conventional, two in Shariah', () => {
        const conventional = render(<ModeSection />);
        expect(conventional).toContain('The same MVR 50,000 request, as Conventional mode lists it');
        expect(conventional).toContain('Interest rate 8.0% a year');
        const shariah = render(<ModeSection />, { mode: 'shariah' });
        expect(shariah).toContain('The same MVR 50,000 request, as Shariah mode lists it');
        expect(shariah).not.toContain('Interest rate');
        expect(shariah).toContain('A conventional version of the request is not listed in Shariah mode.');
        expect(marketplaceRows(copyFor('shariah').modes.marketplace.rows).map((row) => row.type)).toEqual(['murabahah', 'mudarabah']);
        expect(marketplaceRows(copyFor('conventional').modes.marketplace.rows).map((row) => row.type)).toEqual(['conventional', 'murabahah', 'mudarabah']);
    });

    it('TC-67-J27 the section in Shariah mode has no banned word, and Conventional still says interest', () => {
        const shariah = words(render(<ModeSection />, { mode: 'shariah' }));
        for (const word of SHARIAH_BANNED) expect(shariah).not.toContain(word);
        expect(words(render(<ModeSection />))).toContain('interest');
    });

    it('TC-67-J28 what stays the same, signed contracts, Settings, and no certification claim', () => {
        const text = words(render(<ModeSection />, { mode: 'shariah' }));
        for (const item of ['risk grades', 'identity checks', 'your wallet', 'protections']) expect(text).toContain(item);
        expect(text).toContain('switching mode never changes a contract already signed: each contract keeps its own terms.');
        expect(text).toContain('you can change the mode at any time in settings');
        expect(text).toContain('it is not a formal shariah certification, and no shariah board has reviewed the platform.');
        expect(text).toContain('academic prototype, not a licensed investment platform');
        expect(text).not.toMatch(/fatwa|certified by|approved by a shariah board/);
    });

    it('TC-67-J29 the example fades and settles on spring.smooth, and only fades under reduced motion', () => {
        const full = exampleTransition(false);
        expect(full.transition.type).toBe('spring');
        expect(full.initial).toHaveProperty('y');
        const reduced = exampleTransition(true);
        expect(reduced.initial).toEqual({ opacity: 0 });
        expect(reduced.animate).toEqual({ opacity: 1 });
        expect(reduced.transition.type).toBeUndefined();
        // Rendered with reduced motion: nothing is offset.
        expect(render(<ModeSection />, { reduced: true })).not.toContain('translateY');
    });

    it('TC-67-J30 the cards stack below 768 px', () => {
        expect(render(<ModeSection />)).toContain('grid-cols-2 items-stretch gap-8 max-md:mt-8 max-md:grid-cols-1');
    });
});

