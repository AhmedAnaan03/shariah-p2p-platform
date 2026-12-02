import * as RadixRadio from '@radix-ui/react-radio-group';
import { LayoutGroup, motion } from 'motion/react';
import { useId } from 'react';
import cx from '../lib/cx';
import { spring } from '../lib/motion';

const SIZES = {
    // The Tabs segmented look (v2 bundle .amn-tabs--segmented): a 36 px tab in a sunken pill.
    md: { track: 'p-1', option: 'h-9 px-4 text-small-strong' },
    // A larger control for a page-level choice, such as the landing page's mode (PB-64).
    lg: { track: 'p-1.25 ring-1 ring-line ring-inset', option: 'h-11 px-6 text-body-strong' },
};

/**
 * Picks one of a few options in place (design system v2, "segmented control"; 2-Motion.md,
 * pattern 9). It looks like Tabs' segmented variant (a sunken pill track, the chosen option on a
 * surface-raised thumb with shadow-pill that slides on spring.snappy), but it is a radio group,
 * not a tab list: it changes a setting and has no panels of its own (PB-64).
 *
 *   <SegmentedControl aria-label="View the platform as" value={mode} onChange={setMode}
 *       options={[{ value: 'conventional', label: 'Conventional' }, { value: 'shariah', label: 'Shariah' }]} />
 *
 * Built on Radix RadioGroup: Tab moves focus into and out of the group, the arrow keys move
 * between options and choose them, and each option is a role="radio" with aria-checked. Under
 * reduced motion the thumb jumps (MotionConfig drops the layout animation).
 *
 * `onPointerDown` on an option gets the pointer event first, before the change, so a caller can
 * read where the press happened (the landing page's mode flood starts there).
 */
export default function SegmentedControl({ options, value, onChange, size = 'md', 'aria-label': ariaLabel, onOptionPointerDown, className = '' }) {
    const group = useId();
    const look = SIZES[size] ?? SIZES.md;

    return (
        <RadixRadio.Root
            value={value}
            onValueChange={onChange}
            orientation="horizontal"
            aria-label={ariaLabel}
            className={cx('inline-flex max-w-full rounded-pill bg-surface-sunken', look.track, className)}
        >
            <LayoutGroup id={group}>
                {options.map((option) => (
                    <RadixRadio.Item
                        key={option.value}
                        value={option.value}
                        onPointerDown={onOptionPointerDown}
                        className={cx(
                            'relative flex items-center justify-center rounded-pill whitespace-nowrap text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring data-[state=checked]:text-ink pointer-coarse:min-h-(--touch-target)',
                            look.option,
                        )}
                    >
                        {option.value === value && (
                            <motion.span
                                aria-hidden="true"
                                layoutId="segment-thumb"
                                transition={spring.snappy}
                                className="absolute inset-0 rounded-pill bg-surface-raised shadow-pill"
                            />
                        )}
                        <span className="relative">{option.label}</span>
                    </RadixRadio.Item>
                ))}
            </LayoutGroup>
        </RadixRadio.Root>
    );
}
