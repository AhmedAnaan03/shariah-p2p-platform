import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import cx from '../lib/cx';
import Icon from './Icon';
import { linkClasses } from './TextLink';

/**
 * A record's reference number (PB-68), e.g. CMP-7K2Q9D: in tabular figures so a column of them
 * lines up, with a copy button beside it. The button's name says what it copies ("Copy reference
 * CMP-7K2Q9D"); after copying, the icon turns into a tick and a polite live region says "Copied",
 * for 2 seconds. If the browser refuses the clipboard, the reference is selected instead, so it
 * can still be copied by hand.
 *
 *   <Reference value="CMP-7K2Q9D" />            <Reference value={row.ref} size="sm" />
 *   <Reference value={row.ref} href={row.url} size="sm" />   a dense table's first column: the
 *                                                            reference is the row's link
 *
 * Nothing is shown for an empty value, so a record from before references never shows a blank.
 */
export default function Reference({ value, href, size = 'md', copy = true, className = '' }) {
    const [copied, setCopied] = useState(false);
    const text = useRef(null);
    const timer = useRef(null);
    useEffect(() => () => clearTimeout(timer.current), []);

    if (!value) {
        return null;
    }

    async function copyValue(event) {
        // Inside a clickable table row, copying mustn't also open the record.
        event.stopPropagation();
        try {
            await navigator.clipboard.writeText(value);
            setCopied(true);
            clearTimeout(timer.current);
            timer.current = setTimeout(() => setCopied(false), 2000);
        } catch {
            const range = document.createRange();
            range.selectNodeContents(text.current);
            window.getSelection()?.removeAllRanges();
            window.getSelection()?.addRange(range);
        }
    }

    return (
        <span className={cx('inline-flex items-center gap-1 whitespace-nowrap', className)} data-reference={value}>
            {href ? (
                <Link ref={text} href={href} className={cx('tabular-nums', size === 'sm' ? 'text-small' : 'text-body-strong', linkClasses('inline'))}>
                    {value}
                </Link>
            ) : (
                <span ref={text} className={cx('tabular-nums text-ink', size === 'sm' ? 'text-small' : 'text-body-strong')}>
                    {value}
                </span>
            )}
            {copy && (
                <button
                    type="button"
                    onClick={copyValue}
                    aria-label={`Copy reference ${value}`}
                    className="inline-grid size-7 shrink-0 place-items-center rounded-xs text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:bg-surface-sunken hover:text-ink"
                >
                    <Icon name={copied ? 'check' : 'copy'} size={14} />
                </button>
            )}
            <span className="sr-only" role="status" aria-live="polite">
                {copied ? 'Copied' : ''}
            </span>
        </span>
    );
}
