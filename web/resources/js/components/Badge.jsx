import cx from '../lib/cx';
import Icon from './Icon';

// Design system v2 StatusBadge tones (bundle.css .amn-badge): a -soft ground with its -ink text.
const TONES = {
    neutral: 'bg-neutral-soft text-neutral-ink',
    success: 'bg-success-soft text-success-ink',
    warning: 'bg-warning-soft text-warning-ink',
    danger: 'bg-danger-soft text-danger-ink',
    info: 'bg-info-soft text-info-ink',
    // The mode's accent: the Shariah badge.
    primary: 'bg-accent text-on-accent',
};

// v2: 26 px pills (22 small), the icon a little tighter to the word than the far end.
const SIZES = {
    sm: 'h-5.5 gap-1 pr-2.25 pl-1.75 text-small leading-none font-medium',
    md: 'h-6.5 gap-1.25 pr-2.75 pl-2.25 text-small-strong leading-none',
};

/**
 * A small label (design system v2, StatusBadge pill). Status colours are shared by both modes;
 * pair a tone with an icon and a word, never colour alone. For statuses use StatusBadge.
 *
 *   <Badge tone="info" icon="clock">Closes in 3 days</Badge>
 */
export default function Badge({ tone = 'neutral', icon, size = 'md', className = '', children, ...props }) {
    return (
        <span {...props} className={cx('inline-flex shrink-0 items-center rounded-pill whitespace-nowrap', TONES[tone] ?? TONES.neutral, SIZES[size], className)}>
            {icon && <Icon name={icon} size={size === 'sm' ? 12 : 14} weight="bold" />}
            {children}
        </span>
    );
}
