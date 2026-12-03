import { router, usePage } from '@inertiajs/react';
import cx from '../lib/cx';
import { applyTheme, rememberGuestTheme, systemTheme, useDocumentTheme } from '../lib/theme';
import Icon from './Icon';

/**
 * The light / dark switch (PB-55; a minimal icon-only sliding switch since PB-57), at the bottom
 * of the nav rail (REDESIGN-1; on phones the account menu has "Use dark theme" instead).
 *
 *   <ThemeToggle />              horizontal: the sun on the left, the moon on the right
 *   <ThemeToggle vertical />     the nav rail: sun at the top, moon below
 *   <ThemeToggle save={false} /> the design preview: switches the page without saving
 *
 * A button with role="switch", named "Dark theme" and aria-checked when dark, so screen readers
 * say "Dark theme, switch, on". The knob slides over the sun or moon on spring.snappy (its CSS
 * form, duration-spring-snappy with easing-spring-snappy); with reduced motion it jumps.
 *
 * It shows the theme on screen now, which may follow the device (lib/theme.js). Using it makes a
 * new choice, saved with the device's setting at that moment: the choice then holds until the
 * device's setting changes ("the most recent change wins"). A signed-in user's choice is saved
 * on the account; a guest's (the landing page, PB-64) in cookies, read back the same way.
 */
export default function ThemeToggle({ vertical = false, save = true }) {
    const dark = useDocumentTheme() === 'dark';
    const signedIn = Boolean(usePage().props.auth?.user);

    function toggle() {
        const next = dark ? 'light' : 'dark';
        applyTheme(next);
        if (!save) {
            return;
        }
        if (signedIn) {
            router.patch('/account/theme', { theme: next, system: systemTheme() }, { preserveState: true, preserveScroll: true, only: ['theme'] });
        } else {
            rememberGuestTheme(next, systemTheme());
        }
    }

    return (
        <button
            type="button"
            role="switch"
            aria-checked={dark}
            aria-label="Dark theme"
            onClick={toggle}
            className={cx(
                // v2 segmented track: sunken, with a 1 px control-border (3:1, WCAG 1.4.11).
                'relative flex shrink-0 rounded-pill border border-control-border bg-surface-sunken p-0.75 transition-colors duration-(--duration-fast) ease-standard',
                vertical ? 'h-14 w-8 flex-col' : 'h-8 w-14',
            )}
        >
            {/* The two ends of the track: what the switch turns on. */}
            <span
                aria-hidden="true"
                className={cx('absolute flex items-center justify-center text-ink-muted', vertical ? 'inset-x-0 top-1.5' : 'inset-y-0 left-1.5')}
            >
                <Icon name="sun" size={16} />
            </span>
            <span
                aria-hidden="true"
                className={cx('absolute flex items-center justify-center text-ink-muted', vertical ? 'inset-x-0 bottom-1.5' : 'inset-y-0 right-1.5')}
            >
                <Icon name="moon" size={16} />
            </span>
            <span
                aria-hidden="true"
                className={cx(
                    'relative flex size-6 items-center justify-center rounded-full bg-accent text-on-accent shadow-pill transition-transform duration-(--duration-spring-snappy) ease-spring-snappy motion-reduce:transition-none',
                    dark && (vertical ? 'translate-y-6' : 'translate-x-6'),
                )}
            >
                <Icon name={dark ? 'moon' : 'sun'} size={16} weight="bold" />
            </span>
        </button>
    );
}
