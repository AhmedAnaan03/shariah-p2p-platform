import * as RadixTabs from '@radix-ui/react-tabs';
import { LayoutGroup, motion } from 'motion/react';
import { useId, useState } from 'react';
import cx from '../lib/cx';
import { spring } from '../lib/motion';

// Design system v2 Tabs (bundle.css .amn-tabs). Underline: 40 px tabs 20 px apart, the active one
// in ink over a 2 px ink underline. Segmented: a sunken pill track with the active tab on a
// surface-raised thumb (shadow-pill). The underline and the thumb are one element per Tabs that
// slides to the active tab on spring.snappy (2-Motion.md, pattern 9); reduced motion: it jumps.
const LIST = {
    underline: 'flex gap-5 overflow-x-auto',
    segmented: 'inline-flex max-w-full overflow-x-auto rounded-pill bg-surface-sunken p-1',
};
const TRIGGER = {
    underline:
        'relative flex h-10 items-center gap-1.5 px-0.5 text-body-strong whitespace-nowrap text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:text-ink data-[state=active]:text-ink pointer-coarse:min-h-(--touch-target)',
    segmented:
        'relative flex h-9 items-center gap-1.5 rounded-pill px-4 text-small-strong whitespace-nowrap text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:text-ink data-[state=active]:text-ink pointer-coarse:min-h-(--touch-target)',
};

// The indicator: a 2 px ink underline, or the raised thumb behind the label.
const INDICATOR = {
    underline: 'absolute inset-x-0 bottom-0 h-0.5 rounded-full bg-ink',
    segmented: 'absolute inset-0 rounded-pill bg-surface-raised shadow-pill',
};

/**
 * Tabs built on Radix Tabs (arrow keys move between tabs). `children` is either one panel's
 * content for every tab, or a function of the active tab's value.
 *
 *   <Tabs tabs={[{ value: 'pending', label: 'Pending', count: 3 }, ...]}>{(active) => <List status={active} />}</Tabs>
 *   <Tabs variant="segmented" ...>                       v2's segmented control
 */
export default function Tabs({ tabs, defaultValue, onChange, variant = 'underline', children, 'aria-label': ariaLabel }) {
    const kind = LIST[variant] ? variant : 'underline';
    const [active, setActive] = useState(defaultValue ?? tabs[0]?.value);
    const group = useId();

    function change(value) {
        setActive(value);
        onChange?.(value);
    }

    return (
        <RadixTabs.Root value={active} onValueChange={change}>
            <LayoutGroup id={group}>
                <RadixTabs.List aria-label={ariaLabel} className={LIST[kind]}>
                    {tabs.map((tab) => (
                        <RadixTabs.Trigger key={tab.value} value={tab.value} className={TRIGGER[kind]}>
                            {tab.value === active && (
                                <motion.span aria-hidden="true" layoutId="tab-indicator" transition={spring.snappy} className={INDICATOR[kind]} />
                            )}
                            <span className="relative">{tab.label}</span>
                            {tab.count !== undefined && (
                                <span
                                    className={cx(
                                        'relative inline-grid h-5 min-w-5.5 place-items-center rounded-pill px-1.5 tabular-nums text-small',
                                        kind === 'underline' && 'bg-neutral-soft text-neutral-ink',
                                    )}
                                >
                                    {tab.count}
                                </span>
                            )}
                        </RadixTabs.Trigger>
                    ))}
                </RadixTabs.List>
            </LayoutGroup>
            {tabs.map((tab) => (
                <RadixTabs.Content key={tab.value} value={tab.value} className="pt-5">
                    {typeof children === 'function' ? children(tab.value) : children}
                </RadixTabs.Content>
            ))}
        </RadixTabs.Root>
    );
}
