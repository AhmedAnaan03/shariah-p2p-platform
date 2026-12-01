import * as RadixDialog from '@radix-ui/react-dialog';
import { AnimatePresence, motion } from 'motion/react';
import { useCallback } from 'react';
import cx from '../lib/cx';
import { exit, fade, spring, useReducedMotion } from '../lib/motion';
import { originFor, returnFocus, triggerPoint, useTrigger } from '../lib/triggerOrigin';
import Button from './Button';

// v2 Modal widths: 400 / 520 / 720 px.
const SIZES = { sm: 'max-w-100', md: 'max-w-130', lg: 'max-w-180' };

/**
 * A modal dialog built on Radix Dialog: focus is trapped inside, Escape and the close button
 * close it, and focus returns to the control that opened it (lib/triggerOrigin.js: Radix only does
 * that for its own Dialog.Trigger). Design system v2 Modal: the scrim with a 12 px
 * backdrop blur, a borderless surface-raised panel (radius-xl, shadow-overlay, 28 px padding).
 *
 *   <Dialog open={open} onClose={() => setOpen(false)} title="..." footer={<Button ...>}>...</Dialog>
 *
 * Motion (2-Motion.md, pattern 7): the scrim fades in; the panel scales up from 0.94 out of the
 * button that opened it (lib/triggerOrigin.js) on spring.smooth, and leaves to 0.97 with a fade
 * over duration-fast. Radix stays mounted through the exit (forceMount inside AnimatePresence).
 * Reduced motion: the scrim and the panel only fade.
 */
export default function Dialog({ open, onClose, title, description, children, footer, size = 'md' }) {
    const reduced = useReducedMotion();
    const trigger = useTrigger(open);

    // Runs once as the panel mounts, before paint.
    const growFromTrigger = useCallback(
        (panel) => {
            if (!panel || reduced) return;
            const viewport = { width: window.innerWidth, height: window.innerHeight };
            panel.style.transformOrigin = originFor(triggerPoint(trigger.current), { width: panel.offsetWidth, height: panel.offsetHeight }, viewport);
        },
        [reduced, trigger],
    );

    return (
        <RadixDialog.Root open={open} onOpenChange={(next) => !next && onClose?.()}>
            <AnimatePresence>
                {open && (
                    <RadixDialog.Portal forceMount>
                        <Scrim />
                        <RadixDialog.Content
                            forceMount
                            asChild
                            onCloseAutoFocus={(event) => {
                                event.preventDefault();
                                returnFocus(trigger.current);
                            }}
                            {...(description ? {} : { 'aria-describedby': undefined })}
                        >
                            <motion.div
                                ref={growFromTrigger}
                                initial={reduced ? { opacity: 0 } : { opacity: 0, scale: 0.94 }}
                                animate={{ opacity: 1, scale: 1, transition: reduced ? fade : spring.smooth }}
                                exit={reduced ? { opacity: 0, transition: exit } : { opacity: 0, scale: 0.97, transition: exit }}
                                className={cx(
                                    'fixed top-1/2 left-1/2 z-(--z-overlay) flex max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] -translate-1/2 flex-col overflow-hidden rounded-xl bg-surface-raised shadow-overlay',
                                    SIZES[size],
                                )}
                            >
                                <div className="flex items-start justify-between gap-4 px-7 pt-7">
                                    <div>
                                        <RadixDialog.Title className="text-title text-ink">{title}</RadixDialog.Title>
                                        {description && (
                                            <RadixDialog.Description className="mt-1 text-body text-ink-muted">{description}</RadixDialog.Description>
                                        )}
                                    </div>
                                    <RadixDialog.Close asChild>
                                        <Button icon="x" variant="ghost" size="sm" aria-label="Close" className="-mt-1 -mr-2" />
                                    </RadixDialog.Close>
                                </div>
                                {children && <div className="overflow-y-auto px-7 pt-5 pb-7">{children}</div>}
                                {footer && <div className="flex flex-wrap justify-end gap-3 px-7 pb-7">{footer}</div>}
                            </motion.div>
                        </RadixDialog.Content>
                    </RadixDialog.Portal>
                )}
            </AnimatePresence>
        </RadixDialog.Root>
    );
}

/** The scrim behind a modal or sheet: fades in, fades out over duration-fast. */
export function Scrim() {
    return (
        <RadixDialog.Overlay forceMount asChild>
            <motion.div
                initial={{ opacity: 0 }}
                animate={{ opacity: 1, transition: fade }}
                exit={{ opacity: 0, transition: exit }}
                className="fixed inset-0 z-(--z-overlay) bg-scrim backdrop-blur-backdrop"
            />
        </RadixDialog.Overlay>
    );
}
