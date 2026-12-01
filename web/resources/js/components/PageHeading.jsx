/**
 * The heading at the top of a public page (the welcome page): an overline eyebrow, the h1 and
 * an optional lead paragraph, straight on the v2 canvas like a portal page title. Not a hero.
 */
export default function PageHeading({ eyebrow, title, lead }) {
    return (
        <header>
            {eyebrow && <p className="text-caption text-accent-ink uppercase">{eyebrow}</p>}
            <h1 className="mt-3 text-page-title-compact text-ink @bp-md/shell:text-page-title">{title}</h1>
            {lead && <p className="mt-4 max-w-prose text-body-lg text-ink-muted">{lead}</p>}
        </header>
    );
}
