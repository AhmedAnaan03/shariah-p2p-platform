import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import cx from '../lib/cx';
import Accordion from './Accordion';
import Alert from './Alert';
import BulletList from './BulletList';
import Card from './Card';
import Icon from './Icon';

// The document's own typography (the HTML comes from the server, rendered from our own Markdown
// files with raw HTML stripped). Body text in body-lg (17/26) at about 65 characters a line, 16 px
// between paragraphs and 8 px between list items; a table becomes stacked rows on a narrow card.
const PROSE = [
    'max-w-prose text-body-lg text-ink',
    '[&_p+*]:mt-4 [&_ul+*]:mt-4 [&_table+*]:mt-4 [&_*+ul]:mt-4 [&_*+table]:mt-4',
    '[&_ul]:list-disc [&_ul]:pl-6 [&_li+li]:mt-2 [&_li>ul]:mt-2',
    '[&_h3]:mt-8 [&_h3]:mb-2 [&_h3]:text-heading [&_h3]:text-ink',
    '[&_strong]:font-semibold [&_a]:underline [&_a]:decoration-ink/35 [&_a]:underline-offset-4',
    '[&_code]:font-sans [&_code]:rounded-xs [&_code]:bg-surface-sunken [&_code]:px-1 [&_code]:text-body [&_code]:break-all',
    '[&_table]:w-full [&_table]:text-body [&_th]:pb-2 [&_th]:pr-4 [&_th]:text-left [&_th]:align-bottom [&_th]:text-small-strong',
    '[&_td]:border-t [&_td]:border-line [&_td]:py-3 [&_td]:pr-4 [&_td]:align-top',
    '@max-[34rem]:[&_thead]:sr-only @max-[34rem]:[&_tr]:block @max-[34rem]:[&_tr]:border-t @max-[34rem]:[&_tr]:border-line @max-[34rem]:[&_tr]:py-3',
    '@max-[34rem]:[&_td]:block @max-[34rem]:[&_td]:border-0 @max-[34rem]:[&_td]:py-0.5',
].join(' ');

const ICONS = { terms: 'scales', privacy: 'shield-check', risk_disclosure: 'warning' };

/**
 * PB-65: a legal document (Terms of Use, Privacy Policy, Risk Disclosure), laid out for reading:
 *
 *   - the opening "academic prototype" paragraph as an info Alert;
 *   - "At a glance" (Privacy Policy and Risk Disclosure): a short summary card that repeats the
 *     full text and never says more;
 *   - the document in one tile, a faint line between sections, each heading with an anchor link
 *     (a link icon on hover or focus), more space above a heading (48 px) than below it (12 px),
 *     and "Back to top" at the end;
 *   - on a wide screen, beside it, the table of contents (sticky, with the section being read
 *     marked by an accent bar) and "Other documents" below it; on a phone, a collapsible
 *     "On this page" above the document and "Other documents" at the end;
 *   - printed, only the title, the notice, the summary and the text.
 *
 *   <LegalDocument document={document} documents={documents} />
 *
 * `document` comes from App\Support\Legal\LegalDocuments::render(); `documents` is every document
 * (LegalDocuments::links()), the current one marked "You're reading this".
 */
export default function LegalDocument({ document, documents = [] }) {
    const active = useActiveSection(document.contents.map((item) => item.id));

    return (
        <div className="grid gap-6 @bp-lg/shell:grid-cols-[minmax(0,1fr)_minmax(0,3fr)]">
            <aside className="hidden print:hidden @bp-lg/shell:block">
                <div className="space-y-6 @bp-lg/shell:sticky @bp-lg/shell:top-6 @bp-lg/shell:max-h-[calc(100dvh-(--spacing(12)))] @bp-lg/shell:overflow-y-auto">
                    <nav aria-label="On this page">
                        <Card title="On this page" titleAs="h2">
                            <Contents contents={document.contents} active={active} />
                        </Card>
                    </nav>
                    <OtherDocuments documents={documents} current={document.slug} />
                </div>
            </aside>

            <div className="min-w-0 space-y-6">
                <nav aria-label="On this page" className="print:hidden @bp-lg/shell:hidden">
                    <Accordion headingLevel={2} items={[{ value: 'contents', title: 'On this page', content: <Contents contents={document.contents} active={active} /> }]} />
                </nav>

                {document.notice && (
                    <Alert tone="info" role="note" title={document.notice.title}>
                        {document.notice.body}
                    </Alert>
                )}

                {document.glance.length > 0 && (
                    <Card title="At a glance" titleAs="h2" description="The most important points. The full text below says the same in detail." className="print:shadow-none">
                        <BulletList items={document.glance} />
                    </Card>
                )}

                <Card className="@container print:p-0 print:shadow-none">
                    <article aria-label={document.title}>
                        {document.sections.map((section, index) => (
                            <section key={section.id} aria-labelledby={section.id} className={cx(index > 0 && 'mt-12 border-t border-line pt-12')}>
                                <h2 id={section.id} className="group mb-3 flex max-w-prose scroll-mt-6 items-baseline gap-2 text-title text-ink">
                                    {section.title}
                                    <a
                                        href={`#${section.id}`}
                                        aria-label={`Link to this section: ${section.title}`}
                                        className="rounded-sm text-ink-muted opacity-0 transition-opacity duration-(--duration-fast) ease-out group-hover:opacity-100 hover:text-ink focus-visible:opacity-100 print:hidden"
                                    >
                                        <Icon name="link-simple" size={18} />
                                    </a>
                                </h2>
                                {/* Ours (resources/legal), rendered on the server with raw HTML stripped. */}
                                <div className={PROSE} dangerouslySetInnerHTML={{ __html: section.html }} />
                            </section>
                        ))}
                    </article>
                    <p className="mt-12 border-t border-line pt-6 print:hidden">
                        <a href="#top" className="inline-flex items-center gap-1.5 rounded-sm text-body-strong text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:text-ink">
                            <Icon name="arrow-up" size={16} />
                            Back to top
                        </a>
                    </p>
                </Card>

                <div className="print:hidden @bp-lg/shell:hidden">
                    <OtherDocuments documents={documents} current={document.slug} />
                </div>
            </div>
        </div>
    );
}

/** The table of contents: plain muted links, the section being read with an accent bar. */
function Contents({ contents, active }) {
    return (
        <ol className="space-y-1">
            {contents.map((item) => {
                const current = item.id === active;
                return (
                    <li key={item.id}>
                        <a
                            href={`#${item.id}`}
                            aria-current={current ? 'location' : undefined}
                            className={cx(
                                'block rounded-r-sm border-l-2 py-1 pl-3 text-body transition-colors duration-(--duration-fast) ease-out hover:text-ink',
                                current ? 'border-accent text-ink' : 'border-transparent text-ink-muted',
                            )}
                        >
                            {item.title}
                        </a>
                    </li>
                );
            })}
        </ol>
    );
}

/** Every document as a row (icon, title, one line on what it's for, arrow); the current one isn't a link. */
function OtherDocuments({ documents, current }) {
    if (documents.length < 2) return null;

    return (
        <Card title="Other documents" titleAs="h2">
            <ul className="-mx-3 space-y-1">
                {documents.map((doc) => {
                    const reading = doc.slug === current;
                    const body = (
                        <>
                            <span className="grid size-9 shrink-0 place-items-center rounded-full bg-surface-sunken text-ink-muted">
                                <Icon name={ICONS[doc.slug] ?? 'file-text'} size={18} />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block text-body-strong text-ink">{doc.title}</span>
                                <span className="block text-small text-ink-muted">{reading ? 'You’re reading this' : doc.description}</span>
                            </span>
                            {!reading && <Icon name="arrow-right" size={16} className="shrink-0 text-ink-muted" />}
                        </>
                    );

                    return (
                        <li key={doc.slug}>
                            {reading ? (
                                <div aria-current="page" className="flex items-center gap-3 rounded-lg p-3">
                                    {body}
                                </div>
                            ) : (
                                <Link href={doc.url} className="flex items-center gap-3 rounded-lg p-3 transition-colors duration-(--duration-fast) ease-out hover:bg-surface-sunken">
                                    {body}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ul>
        </Card>
    );
}

/**
 * The section being read: the last one whose heading has passed the top third of the window.
 * Exported for the tests.
 */
export function activeSectionFor(tops, threshold) {
    let active = null;
    for (const [id, top] of tops) {
        if (top <= threshold) active = id;
    }
    return active ?? tops[0]?.[0] ?? null;
}

function useActiveSection(ids) {
    const [active, setActive] = useState(ids[0] ?? null);
    const key = ids.join(' ');

    useEffect(() => {
        const update = () => {
            const tops = ids.map((id) => [id, globalThis.document.getElementById(id)?.getBoundingClientRect().top ?? Infinity]);
            setActive(activeSectionFor(tops, window.innerHeight / 3));
        };
        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
        };
    }, [key]);

    return active;
}
