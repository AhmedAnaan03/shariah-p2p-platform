import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import cx from '../lib/cx';
import { pressProps, useReducedMotion } from '../lib/motion';
import Icon from './Icon';
import Spinner from './Spinner';

const MotionLink = motion.create(Link);

// Design system v2 Button (bundle.css .amn-btn): pills with no border or shadow. `primary` is the
// one soft accent per view (on-accent text, never white); `secondary` is v2's default sunken pill;
// `outline` adds the 1 px control-border (3:1) on surface.
const VARIANTS = {
    primary: 'bg-accent text-on-accent hover:bg-accent-hover',
    secondary: 'bg-surface-sunken text-ink hover:bg-line',
    outline: 'border border-control-border bg-surface text-ink hover:bg-surface-hover',
    ghost: 'text-ink hover:bg-surface-sunken',
    danger: 'bg-danger text-on-danger hover:bg-danger-ink',
    link: 'text-ink underline decoration-ink/35 decoration-1 underline-offset-4 hover:decoration-ink focus-visible:decoration-ink', // TextLink's inline look (REDESIGN-4)
};

// sm 36 / md 44 / lg 52 px tall (v2); icon-only buttons are round. 44 px on touch screens.
const SIZES = {
    sm: 'h-9 px-3.5 text-small-strong pointer-coarse:min-h-(--touch-target)',
    md: 'h-11 px-5 text-body-strong',
    lg: 'h-13 px-6.5 text-body-lg font-medium',
};

const ICON_ONLY = {
    sm: 'w-9 pointer-coarse:min-w-(--touch-target)',
    md: 'w-11',
    lg: 'w-13',
};

/**
 * Starts an action (design system v2, Button). The label names the action
 * and, where there is one, the amount: "Pledge MVR 5,000", "Approve borrower".
 *
 *   <Button type="submit" loading={form.processing}>Save profile</Button>
 *   <Button href="/borrower/profile" variant="secondary" iconRight="arrow-right">Complete profile</Button>
 *   <Button variant="outline">Choose files</Button>                  surface with a control-border
 *   <Button icon="x" aria-label="Close" variant="ghost" />          icon-only: always pass aria-label
 *   <Button href="/logout" method="post" variant="secondary">Sign out</Button>
 *
 * One primary button per region. Danger is for irreversible actions and is followed by a
 * ConfirmDialog. While `loading` (or the older `processing`) the button is disabled, keeps its
 * width and label, shows a spinner in place of the icon, and sets aria-busy. With `href` it is
 * an Inertia <Link>; `method="post"` makes that link send a POST and render as a <button>.
 *
 * `wrap` (PB-62) lets a long label break onto a second line instead of running off a narrow
 * screen: the button keeps at least its normal height and grows. For labels that must be said in
 * full, like "Nothing has changed — confirm my details".
 */
export default function Button({
    variant = 'primary',
    size = 'md',
    type = 'button',
    iconLeft,
    iconRight,
    icon,
    loading = false,
    processing = false,
    disabled = false,
    fullWidth = false,
    wrap = false,
    href,
    method,
    external = false,
    className = '',
    children,
    ...props
}) {
    const reduced = useReducedMotion();
    const busy = loading || processing;
    const isDisabled = disabled || busy;
    const iconSize = size === 'sm' ? 16 : 20;

    const classes = cx(
        'inline-flex items-center justify-center gap-2 rounded-pill select-none',
        wrap ? 'text-center whitespace-normal' : 'whitespace-nowrap',
        'transition-[background-color,color] duration-(--duration-fast) ease-out',
        'disabled:cursor-not-allowed disabled:opacity-(--opacity-disabled) aria-disabled:cursor-not-allowed aria-disabled:opacity-(--opacity-disabled)',
        VARIANTS[variant],
        variant === 'link' ? 'h-auto p-0 text-body-strong' : SIZES[size],
        // Grows with a second line: the normal height becomes the minimum.
        wrap && variant !== 'link' && 'h-auto min-h-11 py-2',
        icon && variant !== 'link' && cx(ICON_ONLY[size], 'px-0'),
        fullWidth && 'w-full',
        className,
    );

    const content = icon ? (
        busy ? <Spinner size={iconSize} /> : <Icon name={icon} size={iconSize} />
    ) : (
        <>
            {busy ? <Spinner size={iconSize} /> : iconLeft && <Icon name={iconLeft} size={iconSize} />}
            {children}
            {iconRight && <Icon name={iconRight} size={iconSize} />}
        </>
    );

    const motionProps = variant === 'link' ? {} : pressProps(reduced, isDisabled);

    // PB-65: `external` is a normal browser request rather than an Inertia visit, for a file
    // download (Download my data) or a page outside the app.
    if (href && external) {
        return (
            <motion.a href={href} className={classes} {...motionProps} {...props}>
                {content}
            </motion.a>
        );
    }

    if (href) {
        const asButton = method && method !== 'get';
        return (
            <MotionLink
                href={href}
                method={method}
                as={asButton ? 'button' : 'a'}
                type={asButton ? 'button' : undefined}
                className={classes}
                aria-busy={busy || undefined}
                {...motionProps}
                {...props}
            >
                {content}
            </MotionLink>
        );
    }

    return (
        <motion.button type={type} disabled={isDisabled} aria-busy={busy || undefined} className={classes} {...motionProps} {...props}>
            {content}
        </motion.button>
    );
}
