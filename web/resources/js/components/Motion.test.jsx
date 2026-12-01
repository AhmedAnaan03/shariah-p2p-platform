import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { curveEasing, fillEasing, FILL_CURVE } from '../lib/motion';
import { captureTrigger, originFor, returnFocus, triggerPoint } from '../lib/triggerOrigin';
import Card from './Card';
import Dialog from './Dialog';
import Money from './Money';
import NavRail from './NavRail';
import Sheet, { shouldDismiss } from './Sheet';
import Skeleton, { SKELETON_DELAY } from './Skeleton';
import Tabs from './Tabs';
import { MAX_TOASTS } from './Toast';
import { TooltipProvider } from './Tooltip';

const html = (element) => renderToStaticMarkup(element);
const count = (markup, text) => markup.split(text).length - 1;
const tokens = JSON.parse(readFileSync(fileURLToPath(new URL('../../design/tokens.json', import.meta.url)), 'utf8'));

/** REDESIGN-3: the motion patterns of design system v2 (2-Motion.md). */
describe('nav pill and tab indicators (patterns 1 and 9)', () => {
    const groups = [
        {
            items: [
                { href: '/a', label: 'Dashboard', icon: 'squares-four', active: true },
                { href: '/b', label: 'Wallet', icon: 'wallet', active: false },
            ],
        },
    ];

    it('TC-R3-P01 the accent pill is one element in the active item only, in the rail and in the bar', () => {
        const markup = html(
            <TooltipProvider>
                <NavRail portal="Investor" groups={groups} />
            </TooltipProvider>,
        );
        expect(count(markup, 'absolute inset-0 rounded-lg bg-accent')).toBe(2);
        // The link itself no longer carries the accent: the pill does, so it can slide.
        expect(markup).not.toMatch(/<a[^>]*class="[^"]*\bbg-accent\b/);
    });

    it('TC-R3-P02 no active item (blank): no pill', () => {
        const none = [{ items: groups[0].items.map((item) => ({ ...item, active: false })) }];
        expect(
            html(
                <TooltipProvider>
                    <NavRail portal="Investor" groups={none} />
                </TooltipProvider>,
            ),
        ).not.toContain('bg-accent');
    });

    it('TC-R3-P03 a tab group has exactly one indicator, in the selected tab', () => {
        const markup = html(
            <Tabs
                tabs={[
                    { value: 'a', label: 'Pending' },
                    { value: 'b', label: 'Verified' },
                ]}
                defaultValue="b"
                aria-label="Queue"
            >
                {() => null}
            </Tabs>,
        );
        expect(count(markup, 'h-0.5 rounded-full bg-ink')).toBe(1);
        expect(markup).toMatch(/aria-selected="true"[^>]*>(?:(?!<\/button>).)*h-0\.5 rounded-full bg-ink(?:(?!<\/button>).)*Verified/);
    });
});

describe('page entry and tiles (patterns 2 and 3)', () => {
    it('TC-R3-P04 a Card outside a page transition simply renders, fully visible', () => {
        const markup = html(<Card title="Wallet">Body</Card>);
        expect(markup).toContain('<section');
        expect(markup).not.toContain('opacity');
    });
});

describe('money rolling (pattern 5)', () => {
    it('TC-R3-P05 the first render shows the value itself, never a count from 0', () => {
        expect(html(<Money value={17500} roll />)).toContain('17,500.00');
        expect(html(<Money value={17500} roll />)).not.toContain('>0.00<');
    });

    it('TC-R3-P06 a rolling figure is hidden from screen readers, which get the final amount once', () => {
        const markup = html(<Money value={17500} roll />);
        expect(markup).toContain('<span class="sr-only">MVR 17,500.00</span>');
        expect(markup).toContain('aria-hidden="true"');
    });

    it('TC-R3-P07 without `roll` the figure is unchanged (no hidden copy)', () => {
        expect(html(<Money value={17500} />)).not.toContain('sr-only');
    });

    it('TC-R3-P08 a blank amount (invalid) still shows the dash', () => {
        expect(html(<Money value={null} roll />)).toContain('—');
    });
});

describe('fills on the spring curve (pattern 6, charts)', () => {
    it('TC-R3-P09 the fill curve is tokens.json easing-spring-fill', () => {
        const css = tokens.easing.tokens.find((t) => t.name === 'easing-spring-fill').value;
        expect(FILL_CURVE).toEqual(css.match(/[\d.]+/g).map(Number));
    });

    it.each([
        [-1, 0],
        [0, 0],
        [0.5, FILL_CURVE[9]],
        [1, 1],
        [2, 1],
    ])('TC-R3-P10 fillEasing(%f) is %f', (t, expected) => {
        expect(fillEasing(t)).toBeCloseTo(expected, 5);
    });

    it('TC-R3-P11 the easing interpolates between points and never goes backwards', () => {
        expect(curveEasing([0, 1])(0.25)).toBe(0.25);
        const samples = Array.from({ length: 101 }, (_, i) => fillEasing(i / 100));
        expect(samples.every((v, i) => i === 0 || v >= samples[i - 1])).toBe(true);
    });
});

describe('modal from its trigger, sheets and toasts (patterns 7 and 8)', () => {
    const viewport = { width: 1440, height: 900 };
    const panel = { width: 520, height: 300 };

    it('TC-R3-P12 the origin is the trigger centre relative to the centred panel', () => {
        // Panel top-left is (460, 300); a button at (700, 320) is 240 px right, 20 px down.
        expect(originFor({ x: 700, y: 320 }, panel, viewport)).toBe('240px 20px');
        expect(originFor({ x: 100, y: 50 }, panel, viewport)).toBe('-360px -250px');
    });

    it('TC-R3-P13 no trigger (blank): the panel scales from its own centre', () => {
        expect(originFor(null, panel, viewport)).toBe('50% 50%');
    });

    it('TC-R3-P14 the trigger is the focused control, else the control just pressed, else none', () => {
        const button = { getBoundingClientRect: () => ({ left: 100, top: 200, width: 40, height: 20 }) };
        const pressed = { tagName: 'BUTTON' };
        const body = {};
        expect(captureTrigger({ activeElement: button, body })).toBe(button);
        expect(captureTrigger({ activeElement: body, body }, { x: 5, y: 6, at: 1000, target: pressed }, 1500)).toBe(pressed); // Safari
        expect(captureTrigger({ activeElement: body, body }, { x: 5, y: 6, at: 1000, target: pressed }, 3000)).toBeNull(); // stale press
        expect(captureTrigger(undefined, null)).toBeNull(); // server render
    });

    it('TC-R3-P15 the modal grows from the trigger centre, else the press point, else its own centre', () => {
        const button = { getBoundingClientRect: () => ({ left: 100, top: 200, width: 40, height: 20 }) };
        expect(triggerPoint(button)).toEqual({ x: 120, y: 210 });
        expect(triggerPoint(null, { x: 5, y: 6, at: 1000 }, 1500)).toEqual({ x: 5, y: 6 });
        expect(triggerPoint(null, null)).toBeNull();
    });

    it('TC-R3-P16 focus goes back to the trigger only while it is still on the page', () => {
        let focused = 0;
        returnFocus({ isConnected: true, focus: () => (focused += 1) });
        returnFocus({ isConnected: false, focus: () => (focused += 10) });
        returnFocus(null);
        expect(focused).toBe(1);
    });

    it.each([
        [0, 0, false],
        [119, 0, false], // 29.75 % of 400
        [121, 0, true], // past 30 %
        [40, 600, true], // a flick
        [-50, -900, false], // dragged up (invalid): never closes
    ])('TC-R3-P17 a bottom sheet 400 px tall dragged %i px at %i px/s closes: %s', (offset, velocity, closes) => {
        expect(shouldDismiss({ offset, velocity }, 400)).toBe(closes);
    });

    it('TC-R3-P18 a closed Dialog or Sheet renders nothing', () => {
        expect(html(<Dialog open={false} onClose={() => {}} title="Confirm" />)).toBe('');
        expect(html(<Sheet open={false} onClose={() => {}} title="Account" side="bottom" />)).toBe('');
    });

    it('TC-R3-P19 at most three toasts show at once', () => {
        expect(MAX_TOASTS).toBe(3);
    });
});

describe('skeletons (pattern 10)', () => {
    it('TC-R3-P20 a skeleton waits 150 ms before it shows, so a fast load never flashes', () => {
        expect(SKELETON_DELAY).toBe(150);
        expect(html(<Skeleton />)).toContain('invisible');
    });

    it('TC-R3-P21 once shown it shimmers (still with reduced motion, in CSS) and is hidden from screen readers', () => {
        const markup = html(<Skeleton delay={0} />);
        expect(markup).toContain('animate-shimmer');
        expect(markup).toContain('aria-hidden="true"');
    });
});
