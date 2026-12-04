import { router, usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import { useState } from 'react';
import Button from '../../components/Button';
import Card from '../../components/Card';
import CashFlowAgenda from '../../components/CashFlowAgenda';
import CashFlowGrid from '../../components/CashFlowGrid';
import CashFlowItem from '../../components/CashFlowItem';
import EmptyState from '../../components/EmptyState';
import Sheet from '../../components/Sheet';
import StatCard, { StatGrid } from '../../components/StatCard';
import Switch from '../../components/Switch';
import Tabs from '../../components/Tabs';
import { DIRECTION_FILTERS, TEXT, byDay, dayLabel, longDate, viewParams } from '../../lib/cashFlow';
import { formatMoney, toNumber } from '../../lib/format';
import { monthSlide, useReducedMotion } from '../../lib/motion';
import useMediaQuery, { PHONE } from '../../lib/useMediaQuery';

/**
 * The cash flow calendar (PB-63), for borrowers and investors alike: what has moved in and out of
 * the wallet (from the ledger) and what is expected if paid as scheduled (from the schedules), a
 * month at a time. The server (CashFlowCalendar) works out every item and total; this page lays
 * them out as a grid on desktop and an agenda on phones, and opens a day in a side panel (a bottom
 * sheet on phones) whose items link to their request or campaign.
 *
 * The month and filters live in the URL, so changing them is a partial reload of `calendar`.
 */
export default function CashFlowShow({ calendar, filters }) {
    const { url } = usePage();
    const reduced = useReducedMotion();
    const phone = useMediaQuery(PHONE);
    const [open, setOpen] = useState(null);
    const [direction, setDirection] = useState(1);
    const days = byDay(calendar.items);
    const view = { month: calendar.month, current: calendar.current, direction: filters.direction ?? 'all', kyc: filters.kyc };

    function visit(change, options = {}) {
        router.get(url.split('?')[0], viewParams({ ...view, ...change }), { only: ['calendar', 'filters'], preserveState: true, preserveScroll: true, ...options });
    }

    function goTo(month) {
        setDirection(month < calendar.month ? -1 : 1);
        visit({ month });
    }

    const { summary } = calendar;
    const expected = (amount) => (toNumber(amount) > 0 ? `${formatMoney(amount)} of it expected, if paid as scheduled.` : null);
    const openItems = open ? (days.get(open) ?? []) : [];

    return (
        <div className="space-y-6">
            <StatGrid>
                <StatCard label={`Money in, ${calendar.label}`} value={summary.in} format="money" icon="arrow-down">
                    {expected(summary.expectedIn)}
                </StatCard>
                <StatCard label={`Money out, ${calendar.label}`} value={summary.out} format="money" icon="arrow-up">
                    {expected(summary.expectedOut)}
                </StatCard>
                <StatCard label="Items this month" value={summary.count} icon="calendar-blank">
                    Dates to know about, like a funding deadline, are counted here but not in the money totals.
                </StatCard>
            </StatGrid>

            <Card
                title={calendar.label}
                description={TEXT.expectedNote}
                actions={
                    <>
                        <Button variant="secondary" size="sm" icon="caret-left" aria-label="Previous month" onClick={() => goTo(calendar.previous)} />
                        <Button variant="secondary" size="sm" onClick={() => goTo(calendar.current)} disabled={calendar.month === calendar.current}>
                            Today
                        </Button>
                        <Button variant="secondary" size="sm" icon="caret-right" aria-label="Next month" onClick={() => goTo(calendar.next)} />
                    </>
                }
            >
                <p className="sr-only" aria-live="polite">
                    {calendar.label}
                </p>
                <div className="space-y-4">
                    {calendar.hasKyc && (
                        <Switch label={TEXT.kycSwitch} checked={filters.kyc !== 'hide'} onChange={(on) => visit({ kyc: on ? null : 'hide' }, { replace: true })} />
                    )}
                    <Tabs
                        variant="segmented"
                        aria-label="Show"
                        tabs={DIRECTION_FILTERS}
                        defaultValue={filters.direction ?? 'all'}
                        onChange={(value) => visit({ direction: value }, { replace: true })}
                    >
                        <AnimatePresence initial={false} mode="wait" custom={direction}>
                            <motion.div key={calendar.month} custom={direction} variants={monthSlide(reduced)} initial="enter" animate="center" exit="leave">
                                <div className="hidden @bp-md/shell:block">
                                    <CashFlowGrid month={calendar.month} label={calendar.label} items={calendar.items} today={calendar.today} onOpen={setOpen} />
                                </div>
                                <div className="@bp-md/shell:hidden">
                                    <CashFlowAgenda items={calendar.items} caption={calendar.label} empty={`Nothing in ${calendar.label}.`} onOpen={setOpen} />
                                </div>
                            </motion.div>
                        </AnimatePresence>
                    </Tabs>
                </div>
            </Card>

            <Sheet
                open={open !== null}
                onClose={() => setOpen(null)}
                side={phone ? 'bottom' : 'right'}
                title={open ? longDate(open) : ''}
                description={open ? dayLabel(open, openItems, calendar.today).split(': ')[1] : undefined}
            >
                {openItems.length === 0 ? (
                    <EmptyState kind="notifications" compact title="Nothing on this day." />
                ) : (
                    <ul className="space-y-5">
                        {openItems.map((item) => (
                            <CashFlowItem key={item.id} item={item} returnTo={url} />
                        ))}
                    </ul>
                )}
            </Sheet>
        </div>
    );
}

CashFlowShow.layout = {
    title: TEXT.title,
    description: 'Money in and out of your wallet by day: what has moved, and what is expected if paid as scheduled.',
};
