import { motion } from 'motion/react';
import { spring } from '../../lib/motion';
import { useLanding } from './LandingContext';

/**
 * Rises into place the first time it scrolls into view (Motion `whileInView`, once), on
 * spring.smooth (PB-64). Used for headings and tiles, never for a figure: the stats row and every
 * number render final from the first paint, whatever the scroll position.
 *
 * Reduced motion: the final, static layout straight away (a plain element, nothing hidden).
 */
export default function Reveal({ as = 'div', delay = 0, className, children, ...props }) {
    const { reduced } = useLanding();

    if (reduced) {
        const Element = as;
        return (
            <Element className={className} {...props}>
                {children}
            </Element>
        );
    }

    const Element = motion[as] ?? motion.div;
    return (
        <Element
            initial={{ opacity: 0, y: 32 }}
            whileInView={{ opacity: 1, y: 0 }}
            viewport={{ once: true, amount: 0.25 }}
            transition={{ ...spring.smooth, delay }}
            className={className}
            {...props}
        >
            {children}
        </Element>
    );
}

/** A section's eyebrow, title and optional lead, each revealed in turn. */
export function SectionHeading({ id, eyebrow, title, lead }) {
    return (
        <>
            <Reveal as="p" className="lp-eyebrow">
                {eyebrow}
            </Reveal>
            <Reveal as="h2" id={id} className="max-w-4xl text-landing-section text-balance">
                {title}
            </Reveal>
            {lead && (
                <Reveal as="p" className="mt-6 max-w-2xl text-landing-lead text-ink-muted text-pretty">
                    {lead}
                </Reveal>
            )}
        </>
    );
}
