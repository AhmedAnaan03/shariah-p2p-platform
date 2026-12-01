import * as RadixTabs from '@radix-ui/react-tabs';
import { useState } from 'react';
import cx from '../lib/cx';

// Design system v2 Tabs (bundle.css .amn-tabs). Underline: 40 px tabs 20 px apart, the active one
// in ink over a 2 px ink underline. Segmented: a sunken pill track with the active tab on a
// surface-raised thumb (shadow-pill). REDESIGN-3 makes the underline and the thumb slide.
const LIST = {
    underline: 'flex gap-5 overflow-x-auto',
    segmented: 'inline-flex max-w-full overflow-x-auto rounded-pill bg-surface-sunken p-1',
};
const TRIGGER = {
    underline:
        'relative flex h-10 items-center gap-1.5 border-b-2 border-transparent px-0.5 text-body-strong whitespace-nowrap text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:text-ink data-[state=active]:border-ink data-[state=active]:text-ink pointer-coarse:min-h-(--touch-target)',
    segmented:
        'relative flex h-9 items-center gap-1.5 rounded-pill px-4 text-small-strong whitespace-nowrap text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:text-ink data-[state=active]:bg-surface-raised data-[state=active]:text-ink data-[state=active]:shadow-pill pointer-coarse:min-h-(--touch-target)',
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

    function change(value) {
        setActive(value);
        onChange?.(value);
    }

    return (
        <RadixTabs.Root value={active} onValueChange={change}>
            <RadixTabs.List aria-label={ariaLabel} className={LIST[kind]}>
                {tabs.map((tab) => (
                    <RadixTabs.Trigger
                        key={tab.value}
                        value={tab.value}
                        className={TRIGGER[kind]}
                    >
                        {tab.label}
                        {tab.count !== undefined && (
                            <span className={cx('inline-grid h-5 min-w-5.5 place-items-center rounded-pill px-1.5 tabular-nums text-small', kind === 'underline' && 'bg-neutral-soft text-neutral-ink')}>
                                {tab.count}
                            </span>
                        )}
                    </RadixTabs.Trigger>
                ))}
            </RadixTabs.List>
            {tabs.map((tab) => (
                <RadixTabs.Content key={tab.value} value={tab.value} className="pt-5">
                    {typeof children === 'function' ? children(tab.value) : children}
                </RadixTabs.Content>
            ))}
        </RadixTabs.Root>
    );
}
