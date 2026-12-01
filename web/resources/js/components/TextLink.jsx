import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import cx from '../lib/cx';
import { arrowNudge, nudgeProps, useReducedMotion } from '../lib/motion';
import Icon from './Icon';

const MotionLink = motion.create(Link);

/**
 * The three link looks (REDESIGN-4). All are ink, not the accent: the accent is kept for the one
 * primary action per view. Keyboard focus is the global 2 px focus-ring (app.css), so none of
 * them removes the outline; `rounded-xs` only rounds it.
 *
 * - action: a standalone link ("View all", "Go to wallet"). Medium weight, no underline, and a
 *   trailing arrow that nudges 2 px right on hover. Standing alone, it isn't surrounded by text it
 *   must be told apart from, so the arrow and its place are the cue.
 * - inline: a link inside a sentence or a table cell. A 1 px underline 4 px below the text in ink
 *   at 35 %, solid on hover and focus. The underline is the non-colour cue WCAG 1.4.1 asks for.
 * - back: a back link or breadcrumb. ink-muted with a leading chevron, ink on hover and focus.
 */
export const LINK_VARIANTS = {
    action: 'inline-flex items-center gap-1 rounded-xs font-medium text-ink',
    inline: 'rounded-xs text-ink underline decoration-ink/35 decoration-1 underline-offset-4 hover:decoration-ink focus-visible:decoration-ink',
    back: 'inline-flex items-center gap-1 rounded-xs text-ink-muted hover:text-ink focus-visible:text-ink',
};

const TRANSITION = 'transition-colors duration-(--duration-fast) ease-out';

/** The class string of a link variant, for an element that looks like a link but isn't one (FileDropzone's "Choose a file"). */
export function linkClasses(variant = 'inline') {
    return cx(LINK_VARIANTS[variant] ?? LINK_VARIANTS.inline, TRANSITION);
}

/**
 * A link that isn't a button (design system v2; REDESIGN-4). Pick the variant by where it sits:
 *
 *   <TextLink variant="action" href="/investor/investments">View all investments</TextLink>
 *   New here? <TextLink href="/register">Create an account</TextLink>           (inline is the default)
 *   <TextLink variant="back" href={back.url}>{back.label}</TextLink>
 *
 * Pass `external` for a link that must be a normal browser request rather than an Inertia visit,
 * such as a file download. Under reduced motion the action arrow stays still; the colour changes
 * remain, since they aren't movement.
 */
export default function TextLink({ href, variant = 'inline', external = false, className = '', children, ...props }) {
    const reduced = useReducedMotion();
    const kind = LINK_VARIANTS[variant] ? variant : 'inline';
    const classes = cx(linkClasses(kind), className);

    const content = (
        <>
            {kind === 'back' && <Icon name="caret-left" size={16} />}
            {children}
            {kind === 'action' && (
                <motion.span className="inline-flex" variants={arrowNudge}>
                    <Icon name="arrow-right" size={16} />
                </motion.span>
            )}
        </>
    );

    const Element = external ? motion.a : MotionLink;

    return (
        <Element href={href} className={classes} data-variant={kind} {...(kind === 'action' ? nudgeProps(reduced) : {})} {...props}>
            {content}
        </Element>
    );
}
