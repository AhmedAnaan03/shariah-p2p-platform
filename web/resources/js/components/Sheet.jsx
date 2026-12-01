import * as RadixDialog from '@radix-ui/react-dialog';
import cx from '../lib/cx';
import Button from './Button';

/**
 * A side or bottom sheet (design system v2, Sheet; index.d.ts SheetProps). Built on Radix Dialog
 * like Dialog, so focus is trapped, Escape and the close button close it, and focus returns to
 * the trigger.
 *
 *   <Sheet open={open} onClose={() => setOpen(false)} title="Account" side="bottom">...</Sheet>
 *
 * `side="right"`: a floating panel 12 px from the right edge, up to 440 px wide, radius-xl.
 * `side="bottom"`: the phone sheet, full width at the bottom with radius-2xl top corners, a grab
 * handle and at most 85 % of the screen's height. Both sit on the scrim with the 12 px backdrop
 * blur, on surface-raised with shadow-overlay. REDESIGN-3 adds the slide in.
 */
export default function Sheet({ open, onClose, title, description, footer, side = 'right', children }) {
    const bottom = side === 'bottom';

    return (
        <RadixDialog.Root open={open} onOpenChange={(next) => !next && onClose?.()}>
            <RadixDialog.Portal>
                <RadixDialog.Overlay className="fixed inset-0 z-(--z-overlay) animate-overlay bg-scrim backdrop-blur-backdrop" />
                <RadixDialog.Content
                    className={cx(
                        'fixed z-(--z-overlay) flex animate-overlay flex-col overflow-hidden bg-surface-raised shadow-overlay',
                        bottom ? 'inset-x-0 bottom-0 max-h-[85dvh] rounded-t-2xl pt-3' : 'top-3 right-3 bottom-3 w-[min(440px,calc(100%-24px))] rounded-xl',
                    )}
                    {...(description ? {} : { 'aria-describedby': undefined })}
                >
                    {bottom && <span aria-hidden="true" className="mx-auto mb-4 block h-1.25 w-10 shrink-0 rounded-full bg-line" />}
                    <div className={cx('flex items-start justify-between gap-4 px-7', bottom ? 'pt-0' : 'pt-7')}>
                        <div className="min-w-0">
                            <RadixDialog.Title className="text-title text-ink">{title}</RadixDialog.Title>
                            {description && <RadixDialog.Description className="mt-1 text-body text-ink-muted">{description}</RadixDialog.Description>}
                        </div>
                        <RadixDialog.Close asChild>
                            <Button icon="x" variant="ghost" size="sm" aria-label="Close" className="-mt-1 -mr-2" />
                        </RadixDialog.Close>
                    </div>
                    {children && <div className="min-h-0 flex-1 overflow-y-auto px-7 pt-5 pb-7">{children}</div>}
                    {footer && <div className="flex flex-wrap justify-end gap-3 px-7 pb-7">{footer}</div>}
                </RadixDialog.Content>
            </RadixDialog.Portal>
        </RadixDialog.Root>
    );
}
