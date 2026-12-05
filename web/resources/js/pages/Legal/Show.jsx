import { Head, usePage } from '@inertiajs/react';
import Button from '../../components/Button';
import LegalDocument from '../../components/LegalDocument';
import PageHeading from '../../components/PageHeading';
import SiteHeader from '../../components/SiteHeader';
import { formatDate } from '../../lib/format';

/**
 * PB-65: a public legal page (/terms, /privacy, /risk-disclosure): the site header, the title on
 * the canvas with the version and the date it took effect, then the document with its table of
 * contents and the other documents (LegalDocument). Guests get "Sign in"; a signed-in user gets
 * "Go to dashboard". Printed, the header and navigation are left out.
 */
export default function LegalShow({ document, documents }) {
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
            <div id="top" className="@container/shell min-h-dvh">
                <div className="print:hidden">
                    <SiteHeader actions={actions} />
                </div>
                <main id="main" className="mx-auto max-w-(--content-max) space-y-8 px-4 pt-6 pb-16 @bp-sm/shell:px-10 print:max-w-none print:p-0">
                    <PageHeading eyebrow="Amanah P2P" title={document.title} lead={`Version ${document.version}, in force from ${formatDate(document.effective)}.`} />
                    <LegalDocument document={document} documents={documents} />
                </main>
            </div>
        </>
    );
}
