import { useRef, useState } from 'react';
import TextLink from './TextLink';
import Tooltip from './Tooltip';

/**
 * A link on one line that ends in an ellipsis when it doesn't fit (PB-68: a thin row's title).
 * The whole text stays in the link, so a screen reader hears all of it; a sighted user sees all
 * of it in a tooltip on hover or keyboard focus, offered only when the text really is cut off.
 *
 *   <TruncatedLink href={row.url}>{row.title}</TruncatedLink>
 */
export default function TruncatedLink({ href, children }) {
    const link = useRef(null);
    const [truncated, setTruncated] = useState(false);
    const measure = () => setTruncated(Boolean(link.current && link.current.scrollWidth > link.current.clientWidth));

    return (
        <Tooltip content={children} disabled={!truncated}>
            <TextLink ref={link} href={href} className="block min-w-0 truncate" onPointerEnter={measure} onFocus={measure}>
                {children}
            </TextLink>
        </Tooltip>
    );
}
