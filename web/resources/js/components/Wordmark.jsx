import { PLATFORM_NAME } from '../lib/brand';
import cx from '../lib/cx';

/**
 * The platform's name as a placeholder wordmark (design system v2, "Logo"): there is no logo
 * file, so the name is set in plain Geist, and the nav rail shows a lowercase "a" in Geist Bold
 * (`mark`). Swap in the real mark as an asset when there is one; never draw one.
 *
 *   <Wordmark />           "Amanah P2P", the auth pages and the public site header
 *   <Wordmark size="lg" /> larger, on the auth pages
 *   <Wordmark mark />      the "a" at the top of the nav rail and the phone header
 */
export default function Wordmark({ size = 'md', mark = false, className = '' }) {
    if (mark) {
        return (
            <span aria-hidden="true" className={cx('block text-title-lg leading-none font-bold tracking-tighter text-ink', className)}>
                a
            </span>
        );
    }

    return <span className={cx('font-semibold tracking-tight text-ink', size === 'lg' ? 'text-title-lg' : 'text-title', className)}>{PLATFORM_NAME}</span>;
}
