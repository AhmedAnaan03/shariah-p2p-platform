import { router, usePage } from '@inertiajs/react';
import { useId } from 'react';
import cx from '../lib/cx';
import { usePlatformMode } from '../lib/mode';
import KhatamIcon from './KhatamIcon';
import { SwitchControl } from './Switch';
import { useToasts } from './Toast';
import Tooltip from './Tooltip';

/**
 * The Shariah mode toggle (README, "Modes"; PB-65): the khatam, a label (hidden on phones, still
 * read by screen readers) and a switch.
 *
 *   <ModeSwitch mode={mode} onChange={setMode} />
 *
 * `disabledReason` disables it and explains why in a tooltip.
 */
export default function ModeSwitch({ mode, onChange, label = 'Shariah mode', disabledReason, compactLabel = true }) {
    const id = useId();
    const on = mode === 'shariah';
    const disabled = Boolean(disabledReason);

    const control = (
        <span
            className={cx(
                // A v2 header chip: a 56 px surface pill with shadow-card, like the bell and the profile.
                'inline-flex h-14 items-center gap-2 rounded-pill bg-surface pr-3 pl-4 shadow-card',
                disabled && 'opacity-(--opacity-disabled)',
            )}
        >
            <KhatamIcon className={on ? 'text-accent-strong' : 'text-ink-muted'} />
            <label htmlFor={id} className={cx('text-small-strong whitespace-nowrap text-ink', compactLabel && 'sr-only @bp-sm/shell:not-sr-only', disabled ? 'cursor-not-allowed' : 'cursor-pointer')}>
                {label}
            </label>
            <SwitchControl id={id} checked={on} disabled={disabled} onChange={(checked) => onChange?.(checked ? 'shariah' : 'conventional')} />
        </span>
    );

    if (!disabled) {
        return control;
    }

    // A disabled control can't take focus, so the explanation hangs off a focusable wrapper.
    return (
        <Tooltip content={disabledReason}>
            <span tabIndex={0} aria-label={`${label}: ${disabledReason}`} className="rounded-pill">
                {control}
            </span>
        </Tooltip>
    );
}

/**
 * The Shariah mode toggle wired to the server (PB-65), for every Individual and SME. Switching it:
 *   1. changes <html data-mode> straight away, so the 320 ms colour cross-fade plays;
 *   2. saves the choice with PATCH /account/shariah-mode.
 * If the save fails, the palette goes back and a toast says so. Returns null for administrators
 * and guests (the server sends modeSwitch: null). It is the only thing that changes the mode.
 */
export function useShariahSwitch() {
    const { modeSwitch } = usePage().props;
    const [mode, setMode] = usePlatformMode();
    const { push } = useToasts();

    if (!modeSwitch) {
        return null;
    }

    function change(next) {
        const previous = mode;
        setMode(next);

        const fail = (message) => {
            setMode(previous);
            push({ tone: 'danger', title: "We couldn't save Shariah mode", children: message });
        };

        router.patch(
            modeSwitch.url,
            { shariah_mode: next === 'shariah' },
            {
                preserveScroll: true,
                // The page's props still come back for the new mode (the marketplace's list, the
                // request form's contracts); only what the user typed is kept.
                preserveState: true,
                onError: (errors) => fail(errors.shariah_mode ?? 'Please try again.'),
                onHttpException: () => fail('Please try again.'),
                onNetworkError: () => fail('Check your connection and try again.'),
            },
        );
    }

    return { mode, change };
}
