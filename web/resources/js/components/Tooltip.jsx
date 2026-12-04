import * as RadixTooltip from '@radix-ui/react-tooltip';
import { useState } from 'react';

/**
 * A short hint on hover or keyboard focus, built on Radix Tooltip (announced as the trigger's
 * description). For anything a touch user must be able to read, use Term or Popover: tooltips
 * don't open on tap.
 *
 *   <Tooltip content="Complete your profile first"><span tabIndex={0}>...</span></Tooltip>
 *
 * The child must be focusable. AppRoot provides the shared TooltipProvider.
 */
// PB-65: `variant="rail"` is the nav rail's v2 tooltip: a surface-raised pill with shadow-float,
// radius-md and small-strong ink text, 12 px out from the rail, centred on the icon, after 300 ms.
export const VARIANTS = {
    default: { offset: 6, delay: undefined, className: 'max-w-64 animate-tooltip rounded-xs bg-ink px-2.5 py-1.5 text-small-strong text-surface', arrow: true },
    rail: { offset: 12, delay: 300, className: 'animate-rail-tooltip rounded-md bg-surface-raised px-3 py-2 text-small-strong whitespace-nowrap text-ink shadow-float', arrow: false },
};

export default function Tooltip({ content, children, side = 'top', defaultOpen, disabled = false, variant = 'default' }) {
    const look = VARIANTS[variant] ?? VARIANTS.default;
    const [open, setOpen] = useState(defaultOpen ?? false);
    // `disabled` keeps the same elements (so the trigger isn't re-created, which would restart its
    // transitions) but never opens: a trigger whose label is already shown.
    return (
        <RadixTooltip.Root open={open && !disabled} onOpenChange={setOpen} delayDuration={look.delay}>
            <RadixTooltip.Trigger asChild>{children}</RadixTooltip.Trigger>
            <RadixTooltip.Portal>
                <RadixTooltip.Content
                    side={side}
                    align="center"
                    sideOffset={look.offset}
                    collisionPadding={16}
                    className={`z-(--z-tooltip) ${look.className}`}
                >
                    {content}
                    {look.arrow && <RadixTooltip.Arrow className="fill-ink" />}
                </RadixTooltip.Content>
            </RadixTooltip.Portal>
        </RadixTooltip.Root>
    );
}

export const TooltipProvider = RadixTooltip.Provider;
