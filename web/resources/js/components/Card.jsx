import cx from '../lib/cx';

/**
 * A tile (design system v2, Card; README, "Canvas and tiles"): surface, radius-xl (24 px),
 * shadow-card and no border, with an optional heading, description and actions (top right).
 * 28 px padding, 20 on phones. Static tiles never react to hover.
 *
 *   <Card title="Personal details" description="..." actions={<Button ...>Edit</Button>}>...</Card>
 *
 * The page's h1 is in the page header, so a card's title is an h2 by default (`titleAs` to change
 * it); it always looks like the v2 `title` style (20/26). Give every card a job.
 */
export default function Card({ title, titleAs: Heading = 'h2', description, actions, className = '', children }) {
    const hasHeader = title || description || actions;

    return (
        <section className={cx('min-w-0 rounded-xl bg-surface p-5 shadow-card @bp-sm/shell:p-7', className)}>
            {hasHeader && (
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0 max-w-prose">
                        {title && <Heading className={Heading === 'h1' ? 'text-title-lg text-ink' : 'text-title text-ink'}>{title}</Heading>}
                        {description && <p className="mt-1 text-small text-ink-muted">{description}</p>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            {children && <div className={hasHeader ? 'mt-5' : ''}>{children}</div>}
        </section>
    );
}
