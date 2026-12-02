import * as RadixAccordion from '@radix-ui/react-accordion';
import { motion } from 'motion/react';
import { useState } from 'react';
import cx from '../lib/cx';
import { spring } from '../lib/motion';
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
 * Motion (2-Motion.md): only transform and opacity animate, never height, so an opened answer
 * fades in and rises 8 px on spring.smooth and the plus turns 45° on spring.snappy. Under reduced
 * motion MotionConfig drops both movements and the answer simply fades in.
 */
export default function Accordion({ items, type = 'single', defaultValue, headingLevel = 3, className = '' }) {
    const single = type === 'single';
    const [open, setOpen] = useState(() => (single ? (defaultValue ?? '') : (defaultValue ?? [])));
    const isOpen = (value) => (single ? open === value : open.includes(value));
    const Heading = `h${headingLevel}`;

    const rootProps = single ? { type: 'single', collapsible: true } : { type: 'multiple' };

    return (
        <RadixAccordion.Root {...rootProps} value={open} onValueChange={setOpen} className={cx('grid gap-3', className)}>
            {items.map((item) => (
                <RadixAccordion.Item key={item.value} value={item.value} className="rounded-xl bg-surface shadow-card">
                    <RadixAccordion.Header asChild>
                        <Heading className="m-0">
                            <RadixAccordion.Trigger className="flex w-full items-center justify-between gap-4 rounded-xl px-8 py-6.5 text-start text-title text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring max-md:px-6 max-md:py-5.5">
                                <span>{item.title}</span>
                                <motion.span
                                    aria-hidden="true"
                                    animate={{ rotate: isOpen(item.value) ? 45 : 0 }}
                                    transition={spring.snappy}
                                    className="flex shrink-0 text-ink-muted"
                                >
                                    <Icon name="plus" size={20} />
                                </motion.span>
                            </RadixAccordion.Trigger>
                        </Heading>
                    </RadixAccordion.Header>
                    <RadixAccordion.Content>
                        <motion.div
                            initial={{ opacity: 0, y: -8 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={spring.smooth}
                            className="max-w-prose px-8 pb-7 text-body-lg text-ink-muted max-md:px-6 max-md:pb-6"
                        >
                            {item.content}
                        </motion.div>
                    </RadixAccordion.Content>
                </RadixAccordion.Item>
            ))}
        </RadixAccordion.Root>
    );
}
