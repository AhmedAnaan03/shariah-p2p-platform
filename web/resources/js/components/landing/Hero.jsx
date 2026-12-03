import { cubicBezier, motion, useScroll, useTransform } from 'motion/react';
import { useRef } from 'react';
import { formatMoney } from '../../lib/format';
import { ease, spring } from '../../lib/motion';
import { REGISTER_BORROWER, REGISTER_INVESTOR } from '../../landing/copy';
import { PLANE, PLANE_REST } from '../../landing/scroll';
import Button from '../Button';
import Card from '../Card';
import FundingRing from '../FundingRing';
import ProgressBar from '../ProgressBar';
import RepaymentScheduleChart from '../RepaymentScheduleChart';
import RiskGrade from '../RiskGrade';
import SegmentedControl from '../SegmentedControl';
import StatusBadge from '../StatusBadge';
import { useLanding } from './LandingContext';

/**
 * The example figures in the hero's tiles (PB-64). They are fixed: nothing here is a platform
 * statistic (the plane's text alternative calls them example tiles), and nothing changes with
 * scrolling. The rings and bars fill once on first view (useFill), but every number and
 * label is final from the first render.
 */
export const HERO_SAMPLE = {
    raised: 43200,
    target: 60000,
    investors: 112,
    daysLeft: 9,
    factors: [78, 58],
    months: ['May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'].map((label, i) => ({ label, capital: 5200 + i * 120, ret: 1500 - i * 40 })),
};

/** The four facts in the stats row: final values, always (no counting up, no reveal). */
export function StatsRow() {
    const { copy } = useLanding();

    return (
        <ul role="list" className="mt-24 grid grid-cols-4 gap-6 max-md:mt-16 max-md:grid-cols-2 max-md:gap-3" data-stats>
            {copy.stats.map((stat) => (
                <li key={stat.label} data-flood className="lp-tile lp-stat max-md:p-6">
                    <span className="block text-landing-stat tabular-nums">{stat.value}</span>
                    <p className="mt-3 text-body text-ink-muted">{stat.label}</p>
                </li>
            ))}
        </ul>
    );
}

/**
 * The hero (PB-64): the eyebrow, the h1, the lead, the two calls to action (or "Go to dashboard"
 * when signed in), the mode control, the product plane and the stats row.
 *
 * The text arrives once on load (fade and rise on spring.smooth, staggered); under reduced motion
 * MotionConfig keeps only the fade. `onModeChange(next, point)` runs the flood from the point
 * where the visitor pressed (or the control's centre for a keyboard choice).
 */
export default function Hero({ onModeChange }) {
    const { copy, mode, dashboardUrl } = useLanding();
    const hero = copy.hero;
    const toggleRef = useRef(null);
    const section = useRef(null);
    const press = useRef(null);

    const enter = (order) => ({
        initial: { opacity: 0, y: 40 },
        animate: { opacity: 1, y: 0 },
        transition: { ...spring.smooth, delay: 0.08 + order * 0.09 },
    });

    function change(next) {
        const rect = toggleRef.current?.getBoundingClientRect();
        const point = press.current ?? (rect ? { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 } : null);
        press.current = null;
        onModeChange?.(next, point);
    }

    return (
        <section ref={section} id="top" aria-labelledby="lp-title" className="relative pt-28 pb-14 text-center max-md:pt-16 max-md:pb-8">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <motion.p className="lp-eyebrow" {...enter(0)}>
                    {hero.eyebrow}
                </motion.p>
                <h1 id="lp-title" className="lp-hero-title mx-auto max-w-270 text-landing-hero text-balance">
                    <motion.span className="block" {...enter(0)}>
                        {hero.titleLines[0]}
                    </motion.span>
                    <motion.span className="block" {...enter(1)}>
                        <em>{hero.titleLines[1]}</em>
                    </motion.span>
                </h1>
                <motion.p className="mx-auto mt-8 max-w-160 text-landing-lead text-ink-muted text-pretty" {...enter(2)}>
                    {hero.lead} {hero.leadMode}
                </motion.p>

                <motion.div className="mt-10 flex flex-wrap justify-center gap-3 max-md:flex-col max-md:items-stretch" {...enter(3)}>
                    {dashboardUrl ? (
                        <Button href={dashboardUrl} size="lg" iconRight="arrow-right">
                            {hero.dashboard}
                        </Button>
                    ) : (
                        <>
                            <Button href={REGISTER_INVESTOR} size="lg" iconRight="arrow-right">
                                {hero.invest}
                            </Button>
                            <Button href={REGISTER_BORROWER} variant="secondary" size="lg">
                                {hero.apply}
                            </Button>
                        </>
                    )}
                </motion.div>

                <motion.div ref={toggleRef} className="mt-10 inline-flex flex-col items-center gap-2.5" {...enter(4)}>
                    <p className="text-small-strong text-ink-muted">{hero.toggleLabel}</p>
                    <SegmentedControl
                        size="lg"
                        aria-label={hero.toggleLabel}
                        value={mode}
                        onChange={change}
                        onOptionPointerDown={(event) => {
                            press.current = { x: event.clientX, y: event.clientY };
                        }}
                        options={hero.modeLabels}
                    />
                </motion.div>

                <HeroPlane heroRef={section} />

                <StatsRow />
            </div>
        </section>
    );
}

/** easing-out as a function, for the plane's scroll-linked lift. */
const liftEase = cubicBezier(...ease.out);

/**
 * The product as illustration: four real tiles (a campaign, a risk assessment, a payment chart,
 * this week's calendar) on one shared plane, with their status pills inside the tiles. At rest the
 * plane is tilted back 35° with a mild −12° diagonal (PLANE_REST); no tile turns on its own. On
 * load it starts further back (55°, a little lower and at 92% scale) and lifts to the resting tilt
 * as the visitor scrolls the first 40% of the hero (useScroll + useTransform with easing-out). It
 * never goes flat. The tiles settle onto the plane one by one on load.
 *
 * Reduced motion: the resting tilt, static from the start.
 * The whole plane is one image to assistive technology (role="img" with a text alternative);
 * its tiles are inert, so nothing inside can take focus.
 */
export function HeroPlane({ heroRef }) {
    const { copy, reduced } = useLanding();
    const stage = useRef(null);
    // The hero's own scroll: 0 at the top of the page, 1 once the hero has scrolled away.
    const { scrollYProgress } = useScroll({ target: heroRef, offset: ['start start', 'end start'] });
    const lift = useTransform(scrollYProgress, [PLANE.from, PLANE.to], [0, 1], { clamp: true });
    const rotateX = useTransform(lift, [0, 1], PLANE.tilt, { ease: liftEase });
    const scale = useTransform(lift, [0, 1], PLANE.scale, { ease: liftEase });
    const y = useTransform(lift, [0, 1], PLANE.drop, { ease: liftEase });
    const tiles = copy.hero.tiles;

    const pose = reduced ? PLANE_REST : { rotateX, rotateZ: PLANE.turn, scale, y };
    const land = (order) =>
        reduced
            ? {}
            : {
                  initial: { opacity: 0, y: 36 },
                  animate: { opacity: 1, y: 0 },
                  transition: { ...spring.smooth, delay: 0.35 + order * 0.14 },
              };

    return (
        <div ref={stage} role="img" aria-label={copy.hero.illustrationLabel} className="lp-stage mt-14 max-md:mt-12" data-plane>
            <motion.div className="lp-plane" style={pose} data-pose={reduced ? 'rest' : 'scroll'} inert>
                <div className="lp-plane__floor" data-dot-grid />
                <div className="lp-plane__glow" />
                <div className="lp-plane__grid text-start">
                    <motion.div className="lp-plane__campaign" data-flood {...land(0)}>
                        <Card title={tiles.campaign.title} titleAs="p" description={tiles.campaign.subtitle}>
                            <div className="grid gap-5">
                                <div className="justify-self-start">
                                    <StatusBadge status="pending">{tiles.campaign.status}</StatusBadge>
                                </div>
                                <div className="justify-self-center" data-ring>
                                    <FundingRing value={HERO_SAMPLE.raised} max={HERO_SAMPLE.target} size={150} stroke={13} />
                                </div>
                                <dl className="lp-ring-figures grid grid-cols-2 gap-x-4 gap-y-3 text-center tabular-nums">
                                    {[
                                        [tiles.campaign.figures.raised, formatMoney(HERO_SAMPLE.raised)],
                                        [tiles.campaign.figures.target, formatMoney(HERO_SAMPLE.target)],
                                        [tiles.campaign.figures.daysLeft, HERO_SAMPLE.daysLeft],
                                        [tiles.campaign.figures.investors, HERO_SAMPLE.investors],
                                    ].map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-small text-ink-muted">{label}</dt>
                                            <dd className="text-small-strong text-ink">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            </div>
                        </Card>
                    </motion.div>
                    <motion.div data-flood {...land(1)}>
                        <Card title={tiles.risk.title} titleAs="p" description={tiles.risk.subtitle}>
                            <div className="grid gap-4">
                                <RiskGrade grade="B" />
                                {tiles.risk.factors.map((factor, i) => (
                                    <div key={factor.label} className="grid gap-1">
                                        <p className="flex justify-between text-small text-ink">
                                            <span>{factor.label}</span>
                                            <span className="text-ink-muted">{factor.valueLabel}</span>
                                        </p>
                                        <ProgressBar value={HERO_SAMPLE.factors[i]} label={factor.label} tone={i === 0 ? 'success' : 'warning'} />
                                    </div>
                                ))}
                            </div>
                        </Card>
                    </motion.div>
                    <motion.div data-flood {...land(2)}>
                        <Card title={tiles.chart.title} titleAs="p" description={tiles.chart.subtitle}>
                            <RepaymentScheduleChart
                                data={HERO_SAMPLE.months}
                                height={120}
                                capitalLabel={tiles.chart.capitalLabel}
                                returnLabel={tiles.chart.returnLabel}
                            />
                        </Card>
                    </motion.div>
                    <motion.div className="lp-plane__week" data-flood {...land(3)}>
                        <Card title={tiles.calendar.title} titleAs="p" description={tiles.calendar.subtitle}>
                            <div className="lp-week">
                                <Day name="Mon" date={1}>
                                    <StatusBadge status="paid" size="sm">
                                        {tiles.calendar.paid}
                                    </StatusBadge>
                                </Day>
                                <Day name="Tue" date={2} />
                                <Day name="Wed" date={3} today>
                                    <StatusBadge status="due" size="sm">
                                        {tiles.calendar.due}
                                    </StatusBadge>
                                </Day>
                                <Day name="Thu" date={4} />
                                <Day name="Fri" date={5}>
                                    <StatusBadge status="pending" size="sm">
                                        {tiles.calendar.scheduled}
                                    </StatusBadge>
                                </Day>
                            </div>
                        </Card>
                    </motion.div>
                </div>
            </motion.div>
        </div>
    );
}

function Day({ name, date, today = false, children }) {
    return (
        <div data-today={today || undefined}>
            <span className="lp-week__day">{name}</span>
            <b className="lp-week__date tabular-nums">{date}</b>
            {children ?? <i className="lp-week__gap" />}
        </div>
    );
}
