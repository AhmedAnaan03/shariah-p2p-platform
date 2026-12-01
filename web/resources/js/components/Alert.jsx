import cx from '../lib/cx';
import Button from './Button';
import Icon from './Icon';

// Design system v2 Alert (bundle.css .amn-alert): the tone's soft ground with all text and the
// icon in its -ink colour (4.5:1 or better), no border.
const TONES = {
    info: { box: 'bg-info-soft text-info-ink', icon: 'info' },
    success: { box: 'bg-success-soft text-success-ink', icon: 'check-circle' },
    warning: { box: 'bg-warning-soft text-warning-ink', icon: 'warning' },
    danger: { box: 'bg-danger-soft text-danger-ink', icon: 'warning-circle' },
    accent: { box: 'bg-accent text-on-accent', icon: 'info' },
};

/**
 * A message box with an icon, an optional title, an optional action and an optional dismiss
 * button (design system v2, Alert). The icon and the words carry the meaning, not the colour.
 *
 *   <Alert tone="warning" title="Your account is pending verification">...</Alert>
 *   <Banner tone="danger" title="Your account is suspended">...</Banner>   page-level notice
 *
 * `variant="banner"` (or <Banner>) is v2's page-wide notice: a radius-xl tile with the icon in a
 * 36 px round surface ground, for notices about the whole account (verification, KYC review).
 *
 * `role` defaults to "status" (read out politely by screen readers); use "alert" for errors
 * the user must act on now, or "note" for standing information.
 */
export default function Alert({ tone = 'info', title, action, onDismiss, role = 'status', variant = 'inline', className = '', children }) {
    const style = TONES[tone] ?? TONES.info;
    const banner = variant === 'banner';

    return (
        <div role={role} className={cx('flex gap-3', banner ? 'rounded-xl px-5 py-4' : 'rounded-md px-4 py-3.5', style.box, className)}>
            {banner ? (
                <span aria-hidden="true" className="grid size-9 shrink-0 place-items-center rounded-full bg-surface">
                    <Icon name={style.icon} />
                </span>
            ) : (
                <Icon name={style.icon} className="mt-0.5" />
            )}
            <div className={cx('min-w-0 flex-1 text-body', banner && 'self-center')}>
                {title && <p className="font-semibold">{title}</p>}
                {children && <div className={cx('space-y-1', title && 'mt-0.5')}>{children}</div>}
                {action && <div className="mt-3">{action}</div>}
            </div>
            {onDismiss && <Button icon="x" size="sm" variant="ghost" aria-label="Dismiss" onClick={onDismiss} className="-my-1 -mr-1 text-inherit hover:bg-transparent" />}
        </div>
    );
}

/** v2 Banner: an Alert with variant="banner". */
export function Banner(props) {
    return <Alert {...props} variant="banner" />;
}
