import { useId } from 'react';

/**
 * One titled group of controls inside a card (PB-32): a fieldset whose legend is the visible
 * section title, with an optional description under it. Use it to split one form card into
 * sections, such as the Shariah rules' allowed contracts and prohibited sectors.
 *
 *   <FormSection title="Prohibited sectors" description="...">{checkboxes}</FormSection>
 *
 * The legend names the group for screen readers, so the controls inside need no extra label.
 */
export default function FormSection({ title, description, children }) {
    const id = useId();
    const descriptionId = description ? `${id}-description` : undefined;

    return (
        <fieldset className="min-w-0" aria-describedby={descriptionId}>
            <legend className="text-body-strong text-ink">{title}</legend>
            {description && (
                <p id={descriptionId} className="mt-1 max-w-prose text-small text-ink-muted">
                    {description}
                </p>
            )}
            <div className="mt-4">{children}</div>
        </fieldset>
    );
}
