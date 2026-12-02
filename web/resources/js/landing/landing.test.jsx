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
const { fanPose, PLANE_FLAT, stepBuild, stepInFocus } = await import('./scroll');
const { lengthOf, pathKeyframes, pathThrough, travelTime, wrapWords } = await import('./paths');
const { DIAGRAMS } = await import('./diagrams');

/** Runs a hook once, in a component rendered on the server. */
const renderHook = (hook) => {
    function Probe() {
        hook();
        return null;
    }
    renderToStaticMarkup(<Probe />);
};

const render = (element, { mode = 'conventional', reduced = false, dashboardUrl = null } = {}) =>
    renderToStaticMarkup(<LandingContext.Provider value={landingValue({ mode, reduced, dashboardUrl })}>{element}</LandingContext.Provider>);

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

    it('TC-64-JS10 the mode control shows the current mode as checked', () => {
        expect(render(<Hero />, { mode: 'shariah' })).toMatch(/aria-checked="true"[^>]*>(?:(?!<\/button>).)*Shariah/);
        expect(render(<Hero />)).toMatch(/aria-checked="true"[^>]*>(?:(?!<\/button>).)*Conventional/);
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
        expect(markup).toContain('MVR 43,200.00 of MVR 60,000.00');
        expect(markup).toContain(`${HERO_SAMPLE.investors} investors`);
    });

    it('TC-64-JS17 the scroll helpers only move graphics: a build or a pose, never a number shown', () => {
        expect(stepBuild(0, 0, 4)).toBe(1); // the first tile is in place when the list arrives
        expect(stepBuild(0, 1, 4)).toBe(0);
        expect(stepBuild(0.25, 1, 4)).toBe(1);
        expect(stepBuild(0.1875, 1, 4)).toBeCloseTo(0.5);
        expect(stepBuild(-1, 3, 4)).toBe(0);
        expect(stepBuild(2, 3, 4)).toBe(1);
        expect(stepInFocus(0, 0, 4)).toBe(true);
        expect(stepInFocus(0.6, 2, 4)).toBe(true);
        expect(stepInFocus(1, 3, 4)).toBe(true);
        expect(fanPose(1, 0)).toEqual({ x: '0%', y: 0, rotate: 0 });
        expect(fanPose(0, 2)).toEqual({ x: '-108%', y: 30, rotate: 9 });
    });

    it('TC-64-JS18 the hero sample is labelled as an illustration', () => {
        expect(render(<Hero />)).toContain('Sample data, for illustration');
        expect(render(<HeroPlane />)).toContain('Sample data, for illustration.');
    });
});

describe('reduced motion collapses every sequence to its final layout', () => {
    it('TC-64-JS19 the hero plane rests flat at its end pose', () => {
        const markup = render(<HeroPlane />, { reduced: true });
        expect(markup).toContain('data-pose="flat"');
        expect(markup).toContain(`rotateX(${PLANE_FLAT.rotateX}deg)`);
        // No tile waits to land.
        expect(markup).not.toMatch(/style="[^"]*opacity:\s*0/);
    });

    it('TC-64-JS20 "How it works" is not pinned and shows all four tiles in place', () => {
        const reduced = render(<HowItWorks />, { reduced: true });
        expect(reduced).not.toContain('data-pinned');
        expect(reduced).not.toContain('sticky');
        expect(reduced).not.toMatch(/style="[^"]*opacity/);
        expect(reduced.match(/class="lp-how-tile"/g)).toHaveLength(4);
        // Every progress dot is full (no scaleX below 1 on any dot).
        expect(reduced).not.toMatch(/scaleX\(0/);
        const moving = render(<HowItWorks />);
        expect(moving).toContain('data-pinned');
        expect(moving).toContain('sticky');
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

describe('landing.css', () => {
    const read = (path) => readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8');

    it('TC-64-JS34 the per-tile cross-fade lists every colour token theme.css cross-fades', () => {
        const tokens = (css, rule) => css.match(rule)[1].split(',').map((name) => name.trim());
        const theme = tokens(read('../../css/theme.css'), /:root \{[^}]*transition-property: ([^;]+);/);
        const landing = tokens(read('../components/landing/landing.css'), /\.lp\[data-flooding\] \[data-flood\] \{\s*transition-property:([^;]+);/);
        expect(landing).toEqual(theme);
        expect(theme.length).toBeGreaterThan(40);
    });
});
