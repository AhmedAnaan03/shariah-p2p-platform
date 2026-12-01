import * as RadixDialog from '@radix-ui/react-dialog';
import cx from '../lib/cx';
import Button from './Button';

// v2 Modal widths: 400 / 520 / 720 px.
const SIZES = { sm: 'max-w-100', md: 'max-w-130', lg: 'max-w-180' };

/**
 * A modal dialog built on Radix Dialog: focus is trapped inside, Escape and the close button
 * close it, and focus returns to what opened it. Design system v2 Modal: the scrim with a 12 px
 * backdrop blur, a borderless surface-raised panel (radius-xl, shadow-overlay, 28 px padding)
 * that scales in from 0.96.
 *
 *   <Dialog open={open} onClose={() => setOpen(false)} title="..." footer={<Button ...>}>...</Dialog>
 */
export default function Dialog({ open, onClose, title, description, children, footer, size = 'md' }) {
    return (
        <RadixDialog.Root open={open} onOpenChange={(next) => !next && onClose?.()}>
            <RadixDialog.Portal>
                <RadixDialog.Overlay className="fixed inset-0 z-(--z-overlay) animate-overlay bg-scrim backdrop-blur-backdrop" />
                <RadixDialog.Content
                    className={cx(
                        'fixed top-1/2 left-1/2 z-(--z-overlay) flex max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] -translate-1/2 animate-pop flex-col overflow-hidden rounded-xl bg-surface-raised shadow-overlay [--pop-from:0.96]',
                        SIZES[size],
                    )}
                    {...(description ? {} : { 'aria-describedby': undefined })}
                >
                    <div className="flex items-start justify-between gap-4 px-7 pt-7">
                        <div>
                            <RadixDialog.Title className="text-title text-ink">{title}</RadixDialog.Title>
                            {description && <RadixDialog.Description className="mt-1 text-body text-ink-muted">{description}</RadixDialog.Description>}
                        </div>
                        <RadixDialog.Close asChild>
                            <Button icon="x" variant="ghost" size="sm" aria-label="Close" className="-mt-1 -mr-2" />
                        </RadixDialog.Close>
                    </div>
                    {children && <div className="overflow-y-auto px-7 pt-5 pb-7">{children}</div>}
                    {footer && <div className="flex flex-wrap justify-end gap-3 px-7 pb-7">{footer}</div>}
                </RadixDialog.Content>
            </RadixDialog.Portal>
        </RadixDialog.Root>
    );
}
