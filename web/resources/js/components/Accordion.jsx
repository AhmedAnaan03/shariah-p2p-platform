import * as RadixAccordion from '@radix-ui/react-accordion';
import { motion } from 'motion/react';
import { useState } from 'react';
import cx from '../lib/cx';
import { spring, useReducedMotion } from '../lib/motion';
import Icon from './Icon';

/**
 * Questions and answers that open in place (PB-64, the landing page's FAQ). Each item is its own
 * tile (surface, radius-xl, shadow-card): the question is a button with a plus that turns into a
 * cross, and the answer opens under it.
 *
 *   <Accordion items={[{ value: 'escrow', title: 'What happens to my money…?', content: 'It waits in escrow…' }]} defaultValue="escrow" />
 *
 * Built on Radix Accordion: each question is a <button> inside a heading (`headingLevel`, h3 by
 * default) with aria-expanded and aria-controls, and its answer is a region labelled by it.
 * Enter and Space open and close; with `type="single"` (the default) one answer is open at a
 * time and the open one can be closed again. A closed answer is not rendered.
 *
 * `variant="rows"` (PB-64, the landing FAQ inside one full-width tile): no tile per item, just
 * rows divided by `line` hairlines, so a tile never sits inside a tile. `columns={2}` lays the
 * items out in two columns from the `bp-md` width up (one on phones), still one accordion.
 *
 * Motion: an answer expands on spring.smooth's CSS form and collapses with the exit timing
 * (app.css, accordion-open / accordion-close: an answer is short, so animating its height is
 * fine), and the plus turns into a minus (the two icons cross with a quarter turn on
 * spring.snappy). Under reduced motion all of it is instant.
 */
const LOOKS = {
    tiles: {
        root: 'grid gap-3',
        item: 'rounded-xl bg-surface shadow-card',
        trigger: 'rounded-xl px-8 py-6.5 max-md:px-6 max-md:py-5.5',
        content: 'px-8 pb-7 max-md:px-6 max-md:pb-6',
    },
    rows: {
        root: 'grid gap-x-12',
        item: 'border-b border-line last:border-b-0',
        trigger: 'rounded-sm py-5',
        content: 'pb-6',
    },
};

export default function Accordion({ items, type = 'single', defaultValue, headingLevel = 3, variant = 'tiles', columns = 1, className = '' }) {
    const look = LOOKS[variant] ?? LOOKS.tiles;
    const reduced = useReducedMotion();
    const single = type === 'single';
    const [open, setOpen] = useState(() => (single ? (defaultValue ?? '') : (defaultValue ?? [])));
    const isOpen = (value) => (single ? open === value : open.includes(value));
    const Heading = `h${headingLevel}`;

    const rootProps = single ? { type: 'single', collapsible: true } : { type: 'multiple' };

    return (
        <RadixAccordion.Root
            {...rootProps}
            value={open}
            onValueChange={setOpen}
            className={cx(look.root, columns === 2 && 'items-start md:grid-cols-2 md:[&>*:nth-last-child(2)]:border-b-0', className)}
        >
            {items.map((item) => (
                <RadixAccordion.Item key={item.value} value={item.value} className={look.item}>
                    <RadixAccordion.Header asChild>
                        <Heading className="m-0">
                            <RadixAccordion.Trigger
                                className={cx(
                                    'flex w-full items-center justify-between gap-4 text-start text-title text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring',
                                    look.trigger,
                                )}
                            >
                                <span>{item.title}</span>
                                <OpenIcon open={isOpen(item.value)} reduced={reduced} />
                            </RadixAccordion.Trigger>
                        </Heading>
                    </RadixAccordion.Header>
                    <RadixAccordion.Content className="overflow-hidden data-[state=closed]:animate-[accordion-close_var(--duration-fast)_var(--easing-in)] data-[state=open]:animate-[accordion-open_var(--duration-spring-smooth)_var(--easing-spring-smooth)] reduce-motion:animate-none">
                        <div className={cx('max-w-prose text-body-lg text-ink-muted', look.content)}>{item.content}</div>
                    </RadixAccordion.Content>
                </RadixAccordion.Item>
            ))}
        </RadixAccordion.Root>
    );
}

/** A plus that turns into a minus as its answer opens: the two icons cross with a quarter turn. */
function OpenIcon({ open, reduced }) {
    const transition = reduced ? { duration: 0 } : spring.snappy;

    return (
        <span aria-hidden="true" className="relative flex size-5 shrink-0 text-ink-muted" data-open-icon={open ? 'minus' : 'plus'}>
            <motion.span className="absolute inset-0 flex" initial={false} animate={{ opacity: open ? 0 : 1, rotate: open ? 90 : 0 }} transition={transition}>
                <Icon name="plus" size={20} />
            </motion.span>
            <motion.span className="absolute inset-0 flex" initial={false} animate={{ opacity: open ? 1 : 0, rotate: open ? 0 : -90 }} transition={transition}>
                <Icon name="minus" size={20} />
            </motion.span>
        </span>
    );
}
