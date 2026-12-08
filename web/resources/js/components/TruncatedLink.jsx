import { useRef, useState } from 'react';
import TextLink from './TextLink';
import Tooltip from './Tooltip';

/**
 * A link on one line that ends in an ellipsis when it doesn't fit (PB-68: a thin row's title).
 * The whole text stays in the link, so a screen reader hears all of it. A mouse user sees all of
 * it in the native hint of the link's `title` (PB-69), and a keyboard user in a tooltip on focus,
 * offered only when the text really is cut off. (The tooltip no longer opens on hover, so the
 * two never show at once.) The thin row's details repeat the whole text too.
 *
 *   <TruncatedLink href={row.url}>{row.title}</TruncatedLink>
 */
export default function TruncatedLink({ href, children }) {
    const link = useRef(null);
    const [truncated, setTruncated] = useState(false);
    const [focused, setFocused] = useState(false);
    const measure = () => setTruncated(Boolean(link.current && link.current.scrollWidth > link.current.clientWidth));
    const text = typeof children === 'string' ? children : undefined;

    return (
        <Tooltip content={children} disabled={!(truncated && focused)}>
            <TextLink
                ref={link}
                href={href}
                title={text}
                className="block min-w-0 truncate"
                onFocus={(event) => {
                    measure();
                    setFocused(event.currentTarget.matches(':focus-visible'));
                }}
                onBlur={() => setFocused(false)}
            >
                {children}
            </TextLink>
        </Tooltip>
    );
}
