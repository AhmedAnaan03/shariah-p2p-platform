import { REGISTER_BORROWER, REGISTER_INVESTOR } from '../../landing/copy';
import Accordion from '../Accordion';
import Button from '../Button';
import Icon from '../Icon';
import { useLanding } from './LandingContext';
import Reveal, { SectionHeading } from './Reveal';

/**
 * The FAQ (PB-64): the heading on the canvas like every section, then one full-width tile (the
 * page's outer width, padding and radius) holding the shared Accordion in two columns of rows on
 * wide screens and one on phones, with the first answer open.
 */
export function Faq() {
    const { copy } = useLanding();
    const faq = copy.faq;

    return (
        <section id="faq" aria-labelledby="lp-faq-title" className="lp-section relative">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-faq-title" eyebrow={faq.eyebrow} title={faq.title} />
                <Reveal data-flood data-faq className="lp-tile mt-16 px-12 py-6 max-md:mt-10 max-md:px-6 max-md:py-2">
                    <Accordion
                        variant="rows"
                        columns={2}
                        defaultValue={faq.items[0].id}
                        items={faq.items.map((item) => ({ value: item.id, title: item.question, content: item.answer }))}
                    />
                </Reveal>
            </div>
        </section>
    );
}

/** The closing call to action (PB-64). */
export function Closing() {
    const { copy, dashboardUrl } = useLanding();
    const closing = copy.closing;

    return (
        <section aria-labelledby="lp-closing-title" className="lp-section relative">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <Reveal data-flood className="lp-final px-12 py-24 text-center max-md:rounded-(--radius-2xl) max-md:px-6 max-md:py-18">
                    <h2 id="lp-closing-title" className="text-landing-section text-balance">
                        {closing.title}
                    </h2>
                    <p className="lp-final__lead mx-auto mt-5 max-w-140 text-landing-lead">{closing.lead}</p>
                    <div className="mt-10 flex flex-wrap justify-center gap-3 max-md:flex-col max-md:items-stretch">
                        {dashboardUrl ? (
                            <Button href={dashboardUrl} variant="outline" size="lg" iconRight="arrow-right">
                                {closing.dashboard}
                            </Button>
                        ) : (
                            <>
                                <Button href={REGISTER_INVESTOR} variant="outline" size="lg" iconRight="arrow-right">
                                    {closing.invest}
                                </Button>
                                <Button href={REGISTER_BORROWER} variant="outline" size="lg">
                                    {closing.apply}
                                </Button>
                            </>
                        )}
                    </div>
                </Reveal>
            </div>
        </section>
    );
}

/**
 * The page footer (PB-64), the contentinfo landmark. It always carries the risk warning and
 * "Academic prototype, not a licensed investment platform".
 */
export function LandingFooter({ onSection }) {
    const { copy } = useLanding();
    const footer = copy.footer;

    function follow(event, href) {
        if (!onSection) return;
        event.preventDefault();
        onSection(href);
    }

    return (
        <footer className="relative mx-auto w-full max-w-310 px-8 pt-14 pb-14 text-small text-ink-muted max-md:px-5 max-md:pt-8">
            <div className="grid grid-cols-[1.4fr_1fr] gap-12 max-md:grid-cols-1">
                <div>
                    <a href="#top" className="lp-logo text-title-lg" onClick={(event) => follow(event, '#top')}>
                        amanah<span>.</span>
                    </a>
                    <p className="mt-3 max-w-90 text-body">{footer.tagline}</p>
                    <p className="lp-prototype mt-4 inline-flex items-center gap-2 px-3.5 py-2">
                        <Icon name="info" size={16} />
                        {footer.prototype}
                    </p>
                </div>
                <div className="lp-warning px-7 py-6 text-body">
                    <h2 className="mb-1.5 text-heading">{footer.warningTitle}</h2>
                    <p>{footer.warning}</p>
                </div>
            </div>
            <nav aria-label={footer.linksLabel} className="lp-footer-links mt-10 flex flex-wrap items-center gap-6 pt-6">
                {copy.nav.links.map((link) => (
                    <a key={link.href} href={link.href} className="lp-anchor" onClick={(event) => follow(event, link.href)}>
                        {link.label}
                    </a>
                ))}
                <span className="ms-auto">{footer.copyright}</span>
            </nav>
        </footer>
    );
}
