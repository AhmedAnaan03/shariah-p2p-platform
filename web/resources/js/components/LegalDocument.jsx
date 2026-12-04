import Card from './Card';
import TextLink from './TextLink';

// The document's own typography: headings, paragraphs and lists at a reading width (the HTML
// comes from the server, rendered from our own Markdown files, with raw HTML stripped).
const PROSE = [
    'max-w-prose text-body text-ink',
    '[&_h2]:mt-10 [&_h2]:scroll-mt-8 [&_h2]:text-title [&_h2]:text-ink first:[&_h2]:mt-0',
    '[&_p]:mt-4 [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-6',
    '[&_strong]:font-semibold [&_a]:underline [&_a]:decoration-ink/35 [&_a]:underline-offset-4',
].join(' ');

/**
 * PB-65: a legal document (Terms of Use, Privacy Policy, Risk Disclosure) in the v2 style: a
 * table of contents beside the text on a wide screen (above it on a narrow one), the text in one
 * tile at a reading width, and its version and effective date under the title.
 *
 *   <LegalDocument document={document} others={others} />
 *
 * `document` comes from App\Support\Legal\LegalDocuments::render(): title, version, effective
 * date, the HTML body and the second-level headings as `contents`.
 */
export default function LegalDocument({ document, others = [] }) {
    return (
        <div className="grid items-start gap-6 @bp-lg/shell:grid-cols-[minmax(0,1fr)_minmax(0,3fr)]">
            <nav aria-label="On this page" className="@bp-lg/shell:sticky @bp-lg/shell:top-6">
                <Card>
                    <p className="text-small-strong text-ink">On this page</p>
                    <ol className="mt-3 space-y-2">
                        {document.contents.map((item) => (
                            <li key={item.id}>
                                <TextLink href={`#${item.id}`}>{item.title}</TextLink>
                            </li>
                        ))}
                    </ol>
                    {others.length > 0 && (
                        <>
                            <p className="mt-6 text-small-strong text-ink">Other documents</p>
                            <ul className="mt-3 space-y-2">
                                {others.map((other) => (
                                    <li key={other.slug}>
                                        <TextLink href={other.url}>{other.title}</TextLink>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </Card>
            </nav>

            <Card>
                {/* The HTML is ours (resources/legal), rendered on the server with raw HTML stripped. */}
                <article className={PROSE} dangerouslySetInnerHTML={{ __html: document.html }} />
            </Card>
        </div>
    );
}
