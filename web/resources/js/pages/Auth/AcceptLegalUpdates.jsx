import { useForm } from '@inertiajs/react';
import Button from '../../components/Button';
import TextLink from '../../components/TextLink';
import { formatDate } from '../../lib/format';

/**
 * PB-65: "We've updated our documents". RequireCurrentLegalAcceptance sends a signed-in user here
 * when a newer version of a document they accepted is in force; every other page waits until they
 * accept. Each document opens in a new tab so the user can read it and come back. Accepting
 * records the versions (time, IP address, source `update`) and goes on to the page they were
 * opening.
 */
export default function AcceptLegalUpdates({ documents }) {
    const form = useForm({});

    function submit(event) {
        event.preventDefault();
        form.post('/legal/accept');
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-5">
            <ul className="space-y-3">
                {documents.map((doc) => (
                    <li key={doc.slug} className="text-body text-ink">
                        <TextLink href={doc.url} external target="_blank" rel="noopener">
                            {doc.title}
                            <span className="sr-only"> (opens in a new tab)</span>
                        </TextLink>
                        <span className="text-ink-muted">
                            , version {doc.version}, in force from {formatDate(doc.effective)}
                        </span>
                    </li>
                ))}
            </ul>

            <Button type="submit" loading={form.processing} fullWidth>
                Accept and continue
            </Button>
        </form>
    );
}

function SignOut() {
    return (
        <>
            Not now?{' '}
            <TextLink href="/logout" method="post" as="button">
                Sign out
            </TextLink>
        </>
    );
}

AcceptLegalUpdates.layout = {
    title: 'We’ve updated our documents',
    intro: 'Please read what changed and accept the new versions to carry on using Amanah P2P.',
    footer: <SignOut />,
};
