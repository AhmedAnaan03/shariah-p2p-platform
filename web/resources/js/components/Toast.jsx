import * as RadixToast from '@radix-ui/react-toast';
import { AnimatePresence, motion } from 'motion/react';
import { createContext, useCallback, useContext, useMemo, useReducer, useRef } from 'react';
import cx from '../lib/cx';
import { exit, fade, spring, useReducedMotion } from '../lib/motion';
import Button from './Button';
import Icon from './Icon';

// v2 Toast: the icon in the tone's 3:1 mark colour on surface-raised.
const TONES = {
    success: ['check-circle', 'text-success'],
    warning: ['warning', 'text-warning'],
    danger: ['warning-circle', 'text-danger'],
    info: ['info', 'text-info'],
    neutral: ['info', 'text-ink-muted'],
};

/**
 * A short confirmation that leaves after 5 s, paused while the pointer is over it or it has focus
 * (Radix Toast; announced to screen readers). Errors stay a little longer. Use it for the result
 * of an action ("Your profile has been saved."), not for anything the user must read to carry on:
 * that is an Alert.
 *
 * Motion (2-Motion.md, pattern 8): it rises 16 px into place on spring.smooth, leaves 12 px to the
 * right over duration-fast, and the stack closes up behind it (`layout`). Reduced motion: it fades.
 */
export function Toast({ tone = 'success', title, children, action, onClose, duration: ms = 5000, open = true }) {
    const [icon, ink] = TONES[tone] ?? TONES.neutral;
    const reduced = useReducedMotion();

    return (
        <RadixToast.Root
            open={open}
            duration={ms}
            type={tone === 'danger' ? 'foreground' : 'background'}
            onOpenChange={(next) => !next && onClose?.()}
            forceMount
            asChild
        >
            <motion.li
                layout
                initial={reduced ? { opacity: 0 } : { opacity: 0, y: 16, scale: 0.98 }}
                animate={{ opacity: 1, y: 0, scale: 1, transition: reduced ? fade : spring.smooth }}
                exit={reduced ? { opacity: 0, transition: exit } : { opacity: 0, x: 12, transition: exit }}
                className="flex w-full items-start gap-3 rounded-md bg-surface-raised py-3.5 pr-3 pl-4 shadow-float data-[swipe=cancel]:translate-x-0 data-[swipe=end]:translate-x-(--radix-toast-swipe-end-x) data-[swipe=move]:translate-x-(--radix-toast-swipe-move-x)"
            >
                <Icon name={icon} className={cx('mt-0.5', ink)} />
                <div className="min-w-0 flex-1">
                    <RadixToast.Title className="text-body font-semibold text-ink">{title}</RadixToast.Title>
                    {children && <RadixToast.Description className="mt-0.5 text-small text-ink-muted">{children}</RadixToast.Description>}
                    {action && <div className="mt-2">{action}</div>}
                </div>
                <RadixToast.Close asChild>
                    <Button icon="x" variant="ghost" size="sm" aria-label="Dismiss" className="-my-1 -mr-1" />
                </RadixToast.Close>
            </motion.li>
        </RadixToast.Root>
    );
}

/** At most three toasts show at once (v2); a fourth replaces the oldest. */
export const MAX_TOASTS = 3;

/**
 * The stack of toasts. `inline` renders them in place (the design preview page) instead of the
 * fixed corner viewport.
 */
export function Toaster({ toasts, onDismiss, inline = false }) {
    return (
        <>
            <AnimatePresence initial={false}>
                {toasts.map(({ id, ...toast }) => (
                    // PB-69: `onClosed` runs when the toast goes (an Undo's removal then goes ahead).
                    <Toast key={id} {...toast} onClose={() => {
                            toast.onClosed?.();
                            onDismiss(id);
                        }} />
                ))}
            </AnimatePresence>
            <RadixToast.Viewport
                label="Notifications ({hotkey})"
                className={cx(
                    'flex flex-col gap-3 outline-none',
                    // Bottom right; on a phone bottom centre, above the 72 px nav bar (v2 Toast).
                    inline ? 'relative w-full max-w-sm' : 'fixed right-0 bottom-0 z-(--z-toast) w-full max-w-sm p-4 pb-24 md:p-6',
                )}
            />
        </>
    );
}

const ToastContext = createContext(null);

/**
 * The toast list's state: whose toasts they are (`owner`, the signed-in user's id or null), the
 * toasts. PB-69: the toasts belong to the user they were shown to. When
 * the owner changes (sign-out, sign-in as someone else, a session that ended or a suspended
 * account sent to the sign-in page) the list starts empty, so nothing one user saw is shown to
 * the next. Kept in memory only: never in localStorage or sessionStorage.
 */
export function toastState(state, action) {
    switch (action.type) {
        case 'owner':
            return action.owner === state.owner ? state : { ...state, owner: action.owner, toasts: [] };
        case 'push': {
            const { toast, id } = action;
            // A fourth toast replaces the oldest, which leaves with its exit.
            const toasts = [...state.toasts, { duration: toast.tone === 'danger' ? 8000 : 5000, ...toast, id, open: true }].slice(-MAX_TOASTS);
            return { ...state, toasts };
        }
        case 'dismiss':
            return { ...state, toasts: state.toasts.filter((toast) => toast.id !== action.id) };
        case 'clear':
            return { ...state, toasts: [] };
        default:
            return state;
    }
}

/**
 * Holds the toasts for the whole app (in AppRoot). A dismissed toast leaves the list at once;
 * AnimatePresence keeps it on screen for its exit. `owner` is the signed-in user's id (null for a
 * guest): when it changes, every toast goes at once, with no exit animation (the stack is keyed
 * by its owner, so it is replaced rather than animated out).
 */
export function ToastProvider({ children, owner = null }) {
    const [state, dispatch] = useReducer(toastState, { owner, toasts: [] });
    const nextId = useRef(0);
    // Cleared in this render, before anything is painted for the new user.
    if (owner !== state.owner) dispatch({ type: 'owner', owner });
    const toasts = owner === state.owner ? state.toasts : [];

    const dismiss = useCallback((id) => dispatch({ type: 'dismiss', id }), []);
    const clear = useCallback(() => dispatch({ type: 'clear' }), []);
    const push = useCallback((toast) => {
        nextId.current += 1;
        const id = `toast-${nextId.current}`;
        dispatch({ type: 'push', toast, id });
        return id;
    }, []);

    const value = useMemo(() => ({ toasts, push, dismiss, clear }), [toasts, push, dismiss, clear]);

    return (
        <ToastContext.Provider value={value}>
            <RadixToast.Provider swipeDirection="right">
                {children}
                <Toaster key={owner ?? 'guest'} toasts={toasts} onDismiss={dismiss} />
            </RadixToast.Provider>
        </ToastContext.Provider>
    );
}

/** { toasts, push, dismiss, clear }. push({ tone, title, children }) shows a toast and returns its id. */
export function useToasts() {
    const context = useContext(ToastContext);
    if (!context) {
        throw new Error('useToasts() needs a <ToastProvider> (AppRoot has one).');
    }
    return context;
}

export default Toast;
