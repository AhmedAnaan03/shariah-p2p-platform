import * as RadixPopover from '@radix-ui/react-popover';

/**
 * Explains an Islamic finance term on first use (README, "Voice and content"): the word gets a
 * dotted underline, and tapping, clicking or pressing Enter on it shows the definition.
 *
 *   <Term definition="A sale at cost plus an agreed, fixed markup.">Murabahah</Term>
 *
 * A popover rather than a hover tooltip, so it also works on phones.
 */
export default function Term({ definition, children, defaultOpen }) {
    return (
        <RadixPopover.Root defaultOpen={defaultOpen}>
            <RadixPopover.Trigger className="cursor-help font-medium text-ink underline decoration-control-border decoration-dotted decoration-2 underline-offset-4 hover:decoration-accent-strong">
                {children}
            </RadixPopover.Trigger>
            <RadixPopover.Portal>
                <RadixPopover.Content
                    side="top"
                    sideOffset={6}
                    collisionPadding={16}
                    className="z-(--z-tooltip) max-w-72 animate-pop rounded-md bg-surface-raised p-3 text-small text-ink-muted shadow-float"
                >
                    <p className="text-small-strong text-ink">{children}</p>
                    <p className="mt-1">{definition}</p>
                    <RadixPopover.Arrow className="fill-surface-raised" />
                </RadixPopover.Content>
            </RadixPopover.Portal>
        </RadixPopover.Root>
    );
}
