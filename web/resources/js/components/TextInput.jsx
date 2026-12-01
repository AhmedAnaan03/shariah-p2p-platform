import cx from '../lib/cx';
import Icon from './Icon';

// v2 control heights: 40 / 48 / 56 px.
const SIZES = {
    sm: 'h-10 text-body',
    md: 'h-12 text-body',
    lg: 'h-14 text-body-lg',
};

/**
 * A single-line input without a label (component-api.d.ts, TextInput). Put it in a Field, or
 * use Input, which does that for you.
 *
 *   <TextInput id="amount" prefix="MVR" inputMode="decimal" />
 *   <TextInput icon="magnifying-glass" size="sm" placeholder="Search" />
 *
 * `figures` sets numbers in Geist tabular digits (MoneyInput, PercentInput,
 * CountInput use it).
 *
 * Heights control-sm 32 / md 40 / lg 48 px with 12 px side padding. Placeholders are examples,
 * never instructions (they are only 3.6:1).
 */
export default function TextInput({
    size = 'md',
    prefix,
    suffix,
    icon,
    invalid = false,
    disabled = false,
    className = '',
    inputClassName = '',
    figures = false,
    type = 'text',
    ...inputProps
}) {
    return (
        <div
            className={cx(
                'control flex w-full items-center gap-2 px-4',
                SIZES[size],
                invalid && 'control-invalid',
                disabled && 'control-disabled',
                className,
            )}
        >
            {icon && <Icon name={icon} size={size === 'sm' ? 16 : 20} className="text-ink-muted" />}
            {prefix && <span className="shrink-0 tabular-nums text-ink-muted">{prefix}</span>}
            <input
                type={type}
                disabled={disabled}
                aria-invalid={invalid ? 'true' : undefined}
                className={cx(
                    'h-full min-w-0 flex-1 bg-transparent text-ink outline-none placeholder:text-ink-subtle disabled:cursor-not-allowed',
                    // Numbers (money, percentages, counts) in tabular digits, so amounts line up
                    // and don't shift as they change (PB-57).
                    figures && 'tabular-nums',
                    inputClassName,
                )}
                {...inputProps}
            />
            {suffix && <span className="shrink-0 text-ink-muted">{suffix}</span>}
        </div>
    );
}
