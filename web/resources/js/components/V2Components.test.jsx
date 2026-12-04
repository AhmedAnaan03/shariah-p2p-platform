import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { matches, PHONE } from '../lib/useMediaQuery';
import Alert, { Banner } from './Alert';
import Badge from './Badge';
import Button from './Button';
import EmptyState from './EmptyState';
import FundingRing from './FundingRing';
import ProgressBar from './ProgressBar';
import RiskGrade from './RiskGrade';
import Sheet from './Sheet';
import StatusBadge from './StatusBadge';
import Table from './Table';
import Tabs from './Tabs';

const html = (element) => renderToStaticMarkup(element);
const classOf = (markup, tag) => markup.match(new RegExp(`<${tag}[^>]*class="([^"]*)"`))?.[1] ?? '';

/** REDESIGN-2: the components on design system v2. */
describe('Button (v2)', () => {
    it('TC-R2-B01 primary is the soft accent with on-accent text, never white on the accent', () => {
        const cls = classOf(html(<Button>Pledge MVR 5,000</Button>), 'button');

        expect(cls).toContain('bg-accent text-on-accent');
        expect(cls).not.toMatch(/text-(surface|white)\b/);
    });

    it.each([
        ['secondary', 'bg-surface-sunken'],
        ['outline', 'border-control-border'],
        ['ghost', 'hover:bg-surface-sunken'],
        ['danger', 'bg-danger text-on-danger'],
    ])('TC-R2-B02 %s uses %s', (variant, expected) => {
        expect(classOf(html(<Button variant={variant}>Go</Button>), 'button')).toContain(expected);
    });

    it.each([
        ['sm', 'h-9'],
        ['md', 'h-11'],
        ['lg', 'h-13'],
    ])('TC-R2-B03 size %s is %s tall (v2 36 / 44 / 52 px) and a pill', (size, height) => {
        const cls = classOf(html(<Button size={size}>Go</Button>), 'button');
        expect(cls).toContain(height);
        expect(cls).toContain('rounded-pill');
    });

    it('TC-R2-B04 an icon-only button is round and keeps its accessible name', () => {
        const markup = html(<Button icon="x" aria-label="Close" variant="ghost" />);
        expect(classOf(markup, 'button')).toContain('w-11');
        expect(markup).toContain('aria-label="Close"');
    });
});

describe('Badge and StatusBadge (v2)', () => {
    it.each(['neutral', 'success', 'warning', 'danger', 'info'])('TC-R2-S01 %s is its -soft ground with -ink text and no border', (tone) => {
        const cls = classOf(html(<Badge tone={tone}>Word</Badge>), 'span');
        expect(cls).toContain(`bg-${tone}-soft text-${tone}-ink`);
        expect(cls).not.toMatch(/\bborder\b/);
    });

    it('TC-R2-S02 a status is an icon and a word, never colour alone', () => {
        const markup = html(<StatusBadge status="pending" />);
        expect(markup).toContain('<svg');
        expect(markup).toContain('Awaiting review');
    });

    it('TC-R2-S03 an unknown status (invalid) falls back to neutral with the raw word', () => {
        const markup = html(<StatusBadge status="mystery" />);
        expect(markup).toContain('bg-neutral-soft');
        expect(markup).toContain('mystery');
    });
});

describe('RiskGrade (v2)', () => {
    const lit = (markup, grade) => (markup.match(new RegExp(`bg-risk-${grade}(?![\\w-])`, 'g')) ?? []).length;

    it.each([
        ['A', 1],
        ['C', 3],
        ['E', 5],
    ])('TC-R2-G01 grade %s lights %i of the 5 meter bars', (grade, on) => {
        const markup = html(<RiskGrade grade={grade} />);
        expect(lit(markup, grade.toLowerCase())).toBe(on);
        expect((markup.match(/w-1 rounded-full/g) ?? []).length).toBe(5);
    });

    it('TC-R2-G02 shows the letter in ink on the soft ground with the grade ring, and reads the meaning', () => {
        const markup = html(<RiskGrade grade="B" />);
        expect(markup).toContain('bg-risk-b-soft text-ink ring-risk-b');
        expect(markup).toContain('aria-label="Risk grade B, low risk"');
    });

    it('TC-R2-G03 the large grade has no meter', () => {
        expect(html(<RiskGrade grade="D" size="lg" />)).not.toContain('w-1 rounded-full');
    });

    it.each([undefined, '', 'F'])('TC-R2-G04 renders nothing for a blank or invalid grade (%s)', (grade) => {
        expect(html(<RiskGrade grade={grade} />)).toBe('');
    });
});

describe('Alert and Banner (v2)', () => {
    it('TC-R2-A01 an alert is the soft ground with all text in the tone ink, no border', () => {
        const cls = classOf(html(<Alert tone="warning" title="Pending">Body</Alert>), 'div');
        expect(cls).toContain('bg-warning-soft text-warning-ink');
        expect(cls).toContain('rounded-md');
        expect(cls).not.toMatch(/\bborder\b/);
    });

    it('TC-R2-A02 a banner is a radius-xl tile with the icon on a round surface ground', () => {
        const markup = html(<Banner tone="danger" title="Your account is suspended" />);
        expect(classOf(markup, 'div')).toContain('rounded-xl');
        expect(markup).toContain('size-9 shrink-0 place-items-center rounded-full bg-surface');
    });
});

describe('Tabs (v2)', () => {
    const tabs = [
        { value: 'a', label: 'Pending', count: 3 },
        { value: 'b', label: 'Verified' },
    ];

    it('TC-R2-T01 underline tabs mark the active tab with a 2 px ink underline and a neutral count pill', () => {
        // REDESIGN-3: the underline is one element in the active tab (it slides), not a border.
        const markup = html(
            <Tabs tabs={tabs} aria-label="Queue">
                {() => null}
            </Tabs>,
        );
        expect(markup).toContain('absolute inset-x-0 bottom-0 h-0.5 rounded-full bg-ink');
        expect(markup).toContain('bg-neutral-soft text-neutral-ink');
    });

    it('TC-R2-T02 segmented tabs sit on a sunken pill track with a raised thumb', () => {
        const markup = html(
            <Tabs tabs={tabs} variant="segmented" aria-label="View">
                {() => null}
            </Tabs>,
        );
        expect(markup).toContain('rounded-pill bg-surface-sunken p-1');
        expect(markup).toContain('absolute inset-0 rounded-pill bg-surface-raised shadow-pill');
    });

    it('TC-R2-T03 an unknown variant (invalid) falls back to underline', () => {
        expect(
            html(
                <Tabs tabs={tabs} variant="pills" aria-label="X">
                    {() => null}
                </Tabs>,
            ),
        ).toContain('h-0.5 rounded-full bg-ink');
    });
});

describe('Table (v2)', () => {
    const markup = html(
        <Table
            caption="Queue"
            columns={[
                { key: 'name', label: 'Name' },
                { key: 'amount', label: 'Amount', align: 'right', mono: true },
            ]}
            rows={[{ id: 1, name: 'Aishath', amount: 'MVR 5,000.00' }]}
        />,
    );

    it('TC-R2-D01 has no panel border; the header is a sunken pill with rounded ends', () => {
        expect(markup).not.toContain('rounded-xl border');
        expect(markup).toMatch(/bg-surface-sunken[^"]*h-12/);
        expect(markup).toContain('first:rounded-l-lg');
    });

    it('TC-R2-D02 cells are ink with 18 px vertical padding; figures are tabular and right-aligned', () => {
        expect(markup).toMatch(/text-body text-ink min-h-\(--row\) py-4\.5 break-words/);
        expect(markup).toContain('justify-end text-right');
        expect(markup).toContain('tabular-nums text-money');
    });

    it('TC-R2-D03 an empty table (blank) still renders its header', () => {
        expect(html(<Table caption="Queue" columns={[{ key: 'name', label: 'Name' }]} rows={[]} />)).toContain('>Name</th>');
    });
});

describe('Progress and feedback (v2)', () => {
    it('TC-R2-P01 the ProgressBar track is chart-track and the fill accent-strong', () => {
        const markup = html(<ProgressBar value={40} label="Funded" />);
        expect(markup).toContain('bg-chart-track');
        expect(markup).toContain('bg-accent-strong');
    });

    it('TC-R2-P02 the FundingRing track is chart-track and the arc accent-strong', () => {
        const markup = html(<FundingRing value={30000} max={120000} />);
        expect(markup).toContain('stroke-chart-track');
        expect(markup).toContain('stroke-accent-strong');
    });

    it('TC-R2-P03 an EmptyState shows its icon in a 52 px sunken circle', () => {
        expect(html(<EmptyState title="No campaigns yet" />)).toContain('size-13');
    });

    it('TC-R2-P04 a closed Sheet renders nothing', () => {
        expect(html(<Sheet open={false} onClose={() => {}} title="Account" />)).toBe('');
    });
});

describe('useMediaQuery', () => {
    it('TC-R2-M01 uses the fallback where there is no matchMedia (server, tests)', () => {
        expect(matches(PHONE, false, {})).toBe(false);
        expect(matches(PHONE, true, undefined)).toBe(true);
    });

    it('TC-R2-M02 asks matchMedia where there is one', () => {
        const win = { matchMedia: (query) => ({ matches: query === PHONE }) };
        expect(matches(PHONE, false, win)).toBe(true);
        expect(matches('(min-width: 768px)', true, win)).toBe(false);
    });
});
