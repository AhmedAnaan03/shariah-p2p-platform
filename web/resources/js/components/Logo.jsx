import { Link } from '@inertiajs/react';
import { PLATFORM_NAME } from '../lib/brand';
import cx from '../lib/cx';
import { A_PATH, DOT_PATH, MARK_HEIGHT, MARK_VIEWBOX, MARK_WIDTH } from './logo-paths';

/**
 * The Amanah P2P logo, "a.": a lowercase Geist Bold "a" in the text colour and a full stop in the
 * accent (blue in conventional mode, sage in Shariah mode), so it follows the mode and the theme
 * like any other token. The shapes are traced from the font (scripts/brand/build-logo.py), the
 * same paths as the files in resources/brand/, so the mark looks the same everywhere.
 *
 * Always the link home, named "Amanah P2P home"; the drawing itself is hidden from screen readers.
 *
 *   <Logo className="..." />             the mark alone: the nav rail and the phone header
 *   <Logo wordmark />                    "a. Amanah P2P": the public site header
 *   <Logo wordmark size="lg" />          larger, on the sign-in and register pages (and errors)
 *   <Logo wordmark href="#top" onClick={...} />  the landing page's nav and footer: home is the
 *                                        page itself, so it goes back to the top
 *
 * The mark is sized in em, so it is as big as the plain "a" it replaced: the "a" is the font's
 * own "a" at the same size, and the wordmark's name keeps its old type style.
 */
export function Mark({ className = '' }) {
    return (
        <svg
            aria-hidden="true"
            focusable="false"
            viewBox={MARK_VIEWBOX}
            width={`${+(MARK_WIDTH / 1000).toFixed(4)}em`}
            height={`${+(MARK_HEIGHT / 1000).toFixed(4)}em`}
            className={cx('shrink-0', className)}
        >
            <path className="fill-ink" d={A_PATH} />
            <path className="fill-accent-strong" d={DOT_PATH} />
        </svg>
    );
}

export default function Logo({ wordmark = false, size = 'md', href = '/', onClick, className = '' }) {
    // An in-page anchor is a plain link; anywhere else Inertia's, so going home is a page visit.
    const Anchor = href.startsWith('#') ? 'a' : Link;
    const link = { href, onClick, 'aria-label': `${PLATFORM_NAME} home` };

    if (!wordmark) {
        return (
            <Anchor {...link} className={cx('text-title-lg leading-none', className)}>
                <Mark />
            </Anchor>
        );
    }

    return (
        <Anchor
            {...link}
            className={cx('inline-block rounded-sm font-semibold tracking-tight whitespace-nowrap text-ink', size === 'lg' ? 'text-title-lg' : 'text-title', className)}
        >
            {/* One space after the dot, as in the wordmark file; the mark's foot is on the baseline. */}
            <Mark className="inline align-baseline" /> {PLATFORM_NAME}
        </Anchor>
    );
}
