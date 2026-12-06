import * as RadixSelect from '@radix-ui/react-select';
import cx from '../lib/cx';
import Field, { describedBy } from './Field';
import Icon from './Icon';
import { CSP_NONCE } from '../lib/cspNonce';

// v2 control heights: 40 / 48 / 56 px.
const SIZES = {
    sm: 'h-10 text-body',
    md: 'h-12 text-body',
    lg: 'h-14 text-body-lg',
};

/**
 * A drop-down list built on Radix Select (keyboard, type-ahead and screen-reader support).
 * `options` is a list of { value, label }; `placeholder` shows until something is chosen.
 * onChange receives the chosen value, not a browser event.
 *
 *   <Select id="sector" label="Sector" options={sectors} placeholder="Choose a sector"
 *           value={form.data.sector} onChange={(value) => form.setData('sector', value)} error={form.errors.sector} />
 *
 * With a `label` it comes in a Field; without one it is the bare control.
 */
export default function Select({ id, label, hint, error, invalid, options, placeholder, value, defaultValue, onChange, size = 'md', disabled = false, className = '' }) {
    const isInvalid = invalid ?? Boolean(error);

    const control = (
        <RadixSelect.Root value={value ?? undefined} defaultValue={defaultValue} onValueChange={onChange} disabled={disabled}>
            <RadixSelect.Trigger
                id={id}
                {...describedBy(id, { hint, error })}
                aria-invalid={isInvalid ? 'true' : undefined}
                className={cx(
                    'control flex w-full items-center justify-between gap-2 px-4 text-left text-ink',
                    // The empty state is an instruction ("Choose a sector"), so it gets ink-muted
                    // (secondary text), not the placeholder colour meant for examples.
                    'data-placeholder:text-ink-muted',
                    SIZES[size],
                    isInvalid && 'control-invalid',
                    disabled && 'control-disabled',
                    !label && className,
                )}
            >
                <span className="truncate">
                    <RadixSelect.Value placeholder={placeholder} />
                </span>
                <RadixSelect.Icon>
                    <Icon name="caret-down" size={16} className="text-ink-muted" />
                </RadixSelect.Icon>
            </RadixSelect.Trigger>

            <RadixSelect.Portal>
                <RadixSelect.Content
                    position="popper"
                    sideOffset={4}
                    className="z-(--z-overlay) max-h-(--radix-select-content-available-height) w-(--radix-select-trigger-width) animate-pop overflow-hidden rounded-md bg-surface-raised p-1 shadow-float"
                >
                    {/* PB-44: Radix adds a <style> here (hiding the scrollbar); it needs the CSP nonce. */}
                    <RadixSelect.Viewport nonce={CSP_NONCE}>
                        {options.map((option) => (
                            <RadixSelect.Item
                                key={option.value}
                                value={String(option.value)}
                                className="relative flex h-10 cursor-pointer items-center rounded-sm pr-3 pl-8 text-body text-ink outline-none select-none data-disabled:opacity-(--opacity-disabled) data-highlighted:bg-surface-sunken pointer-coarse:min-h-(--touch-target)"
                            >
                                <RadixSelect.ItemIndicator className="absolute left-2 text-accent-strong">
                                    <Icon name="check" size={16} />
                                </RadixSelect.ItemIndicator>
                                <RadixSelect.ItemText>{option.label}</RadixSelect.ItemText>
                            </RadixSelect.Item>
                        ))}
                    </RadixSelect.Viewport>
                </RadixSelect.Content>
            </RadixSelect.Portal>
        </RadixSelect.Root>
    );

    if (!label) {
        return control;
    }

    return (
        <Field htmlFor={id} label={label} helper={hint} error={error} className={className}>
            {control}
        </Field>
    );
}
