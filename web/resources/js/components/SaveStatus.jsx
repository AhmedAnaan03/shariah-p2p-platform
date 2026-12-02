import Badge from './Badge';

/**
 * The line beside a form's save button (PB-32): while nothing has changed, a short hint saying
 * what would enable the button; once something has, an "Unsaved changes" badge (icon and word,
 * never colour alone). It is a polite live region, so a screen reader hears the change, and the
 * button points at it with aria-describedby.
 *
 *   <SaveStatus id="rules-status" dirty={changed} hint="Change a contract or sector to save" />
 */
export default function SaveStatus({ id, dirty, hint, dirtyLabel = 'Unsaved changes' }) {
    return (
        <p id={id} role="status" aria-live="polite" className="text-small text-ink-muted">
            {dirty ? (
                <Badge tone="warning" icon="pencil-simple" size="sm">
                    {dirtyLabel}
                </Badge>
            ) : (
                hint
            )}
        </p>
    );
}
