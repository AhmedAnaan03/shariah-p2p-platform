import * as RadixDialog from '@radix-ui/react-dialog';
import { AnimatePresence, motion, useDragControls } from 'motion/react';
import { useRef } from 'react';
import cx from '../lib/cx';
import { returnFocus, useTrigger } from '../lib/triggerOrigin';
import { exit, fade, spring, useReducedMotion } from '../lib/motion';
import Button from './Button';
import { Scrim } from './Dialog';

/** A bottom sheet closes when it is dragged down past 30 % of its height, or flicked down. */
export const DISMISS_FRACTION = 0.3;
export const DISMISS_VELOCITY = 500; // px/s

/** Whether a drag of the bottom sheet that ended here should close it. */
export function shouldDismiss({ offset, velocity }, height) {
    return offset > height * DISMISS_FRACTION || velocity > DISMISS_VELOCITY;
}

// Where each side comes in from (2-Motion.md, pattern 7): a side sheet 32 px from the right, the
// bottom sheet from below the screen.
const SLIDE = { right: { x: 32 }, bottom: { y: '100%' } };

/**
 * A side or bottom sheet (design system v2, Sheet; index.d.ts SheetProps). Built on Radix Dialog
 * like Dialog, so focus is trapped, Escape and the close button close it, and focus returns to
 * the control that opened it.
 *
 *   <Sheet open={open} onClose={() => setOpen(false)} title="Account" side="bottom">...</Sheet>
 *
 * `side="right"`: a floating panel 12 px from the right edge, up to 440 px wide, radius-xl.
 * `side="bottom"`: the phone sheet, full width at the bottom with radius-2xl top corners, a grab
 * handle and at most 85 % of the screen's height. Both sit on the scrim with the 12 px backdrop
 * blur, on surface-raised with shadow-overlay.
 *
 * Motion: the side sheet slides 32 px in from the right, the bottom sheet up from below the
 * screen, on spring.smooth; both leave over duration-fast. The bottom sheet can be dragged down
 * by its handle or header, and closes past 30 % of its height or on a downward flick (otherwise
 * it springs back); the close button does the same for anyone who can't drag. Reduced motion:
 * the scrim and the sheet only fade, and a released drag snaps back at once.
 */
export default function Sheet({ open, onClose, title, description, footer, side = 'right', children }) {
    const bottom = side === 'bottom';
    const reduced = useReducedMotion();
    const drag = useDragControls();
    const panel = useRef(null);
    const trigger = useTrigger(open);
    const slide = SLIDE[bottom ? 'bottom' : 'right'];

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
                                ref={panel}
                                initial={reduced ? { opacity: 0 } : { opacity: 0, ...slide }}
                                animate={{ opacity: 1, x: 0, y: 0, transition: reduced ? fade : spring.smooth }}
                                exit={reduced ? { opacity: 0, transition: exit } : { opacity: 0, ...slide, transition: exit }}
                                {...(bottom && {
                                    drag: 'y',
                                    dragControls: drag,
                                    dragListener: false,
                                    dragConstraints: { top: 0, bottom: 0 },
                                    dragElastic: { top: 0, bottom: 1 },
                                    onDragEnd: (event, info) => {
                                        if (
                                            shouldDismiss(
                                                { offset: info.offset.y, velocity: info.velocity.y },
                                                panel.current?.offsetHeight ?? window.innerHeight,
                                            )
                                        )
                                            onClose?.();
                                    },
                                })}
                                className={cx(
                                    'fixed z-(--z-overlay) flex flex-col overflow-hidden bg-surface-raised shadow-overlay',
                                    bottom
                                        ? 'inset-x-0 bottom-0 max-h-[85dvh] rounded-t-2xl'
                                        : 'top-3 right-3 bottom-3 w-[min(440px,calc(100%-24px))] rounded-xl',
                                )}
                            >
                                {/* The bottom sheet's drag area: the handle and the header. */}
                                <div onPointerDown={bottom ? (event) => drag.start(event) : undefined} className={cx(bottom && 'touch-none pt-3')}>
                                    {bottom && <span aria-hidden="true" className="mx-auto mb-4 block h-1.25 w-10 shrink-0 rounded-full bg-line" />}
                                    <div className={cx('flex items-start justify-between gap-4 px-7', bottom ? 'pt-0' : 'pt-7')}>
                                        <div className="min-w-0">
                                            <RadixDialog.Title className="text-title text-ink">{title}</RadixDialog.Title>
                                            {description && (
                                                <RadixDialog.Description className="mt-1 text-body text-ink-muted">{description}</RadixDialog.Description>
                                            )}
                                        </div>
                                        <RadixDialog.Close asChild>
                                            <Button icon="x" variant="ghost" size="sm" aria-label="Close" className="-mt-1 -mr-2" />
                                        </RadixDialog.Close>
                                    </div>
                                </div>
                                {children && <div className="min-h-0 flex-1 overflow-y-auto px-7 pt-5 pb-7">{children}</div>}
                                {footer && <div className="flex flex-wrap justify-end gap-3 px-7 pb-7">{footer}</div>}
                            </motion.div>
                        </RadixDialog.Content>
                    </RadixDialog.Portal>
                )}
            </AnimatePresence>
        </RadixDialog.Root>
    );
}
