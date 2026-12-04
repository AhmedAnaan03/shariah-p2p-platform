import { Head, usePage } from '@inertiajs/react';
import Button from '../../components/Button';
import LegalDocument from '../../components/LegalDocument';
import PageHeading from '../../components/PageHeading';
import SiteHeader from '../../components/SiteHeader';
import { formatDate } from '../../lib/format';

/**
 * PB-65: a public legal page (/terms, /privacy, /risk-disclosure): the site header, the title on
 * the canvas with the version and the date it took effect, then the document with its table of
 * contents (LegalDocument). Guests get "Sign in"; a signed-in user gets "Go to dashboard".
 */
export default function LegalShow({ document, others }) {
    const { auth } = usePage().props;
    const actions = auth?.user ? (
        <Button href={`/${auth.user.portal}`} variant="secondary">
            Go to dashboard
        </Button>
    ) : (
        <Button href="/login" variant="secondary">
            Sign in
        </Button>
    );

    return (
        <>
            <Head title={document.title} />
            <div className="@container/shell min-h-dvh">
                <SiteHeader actions={actions} />
                <main id="main" className="mx-auto max-w-(--content-max) space-y-8 px-4 pt-6 pb-16 @bp-sm/shell:px-10">
                    <PageHeading eyebrow="Amanah P2P" title={document.title} lead={`Version ${document.version}, effective ${formatDate(document.effective)}. An academic prototype: not a licensed platform, and not reviewed by a lawyer.`} />
                    <LegalDocument document={document} others={others} />
                </main>
            </div>
        </>
    );
}
