import cx from '../lib/cx';

/**
 * A heading for one labelled part of a page or card (ACCOUNTS-1): the Individual dashboard's
 * "Investing" and "Borrowing" sections, or the same groups on Update KYC. Optional description
 * under it and actions (links) at the end of the row. `as` picks the level so the outline stays
 * correct: h2 for a section of a page, h3 inside a titled card.
 *
 *   <SectionHeading as="h2" title="Investing" description="..." actions={<TextLink ...>} />
 */
export default function SectionHeading({ as: Heading = 'h3', id, title, description, actions, className = '' }) {
    return (
        <div className={cx('flex flex-wrap items-end justify-between gap-x-4 gap-y-2', className)}>
            <div className="min-w-0">
                <Heading id={id} className={Heading === 'h2' ? 'text-title-lg text-ink' : 'text-title text-ink'}>
                    {title}
                </Heading>
                {description && <p className="mt-1 max-w-prose text-small text-ink-muted">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-3">{actions}</div>}
        </div>
    );
}
