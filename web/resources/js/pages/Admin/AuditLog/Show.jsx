import Alert from '../../../components/Alert';
import Card from '../../../components/Card';
import DescriptionList from '../../../components/DescriptionList';
import EmptyState from '../../../components/EmptyState';
import Reference from '../../../components/Reference';
import RoleBadge from '../../../components/RoleBadge';
import TextLink from '../../../components/TextLink';
import { formatDate, formatTime } from '../../../lib/format';

/**
 * PB-41: one audit entry: what happened, when, who did it (with their account), what it was
 * about (with a link to that record's admin page), the IP address, and every detail recorded
 * with it. Read-only: there is nothing to edit, and no route that could.
 */
export default function AuditEntryShow({ entry, back }) {
    const { actor, subject } = entry;

    return (
        <>
            <TextLink href={back.url} variant="back">
                {back.label}
            </TextLink>

            <Card title={entry.label} description={entry.area ?? undefined} actions={<Reference value={entry.ref} />}>
                <div className="space-y-5">
                    <DescriptionList
                        items={[
                            ['When', `${formatDate(entry.at)} ${formatTime(entry.at)}`, true],
                            [
                                'By',
                                actor.url ? (
                                    <span key="by" className="inline-flex flex-wrap items-center gap-2">
                                        <TextLink href={actor.url}>{actor.name}</TextLink>
                                        <RoleBadge role={actor.account_type} size="sm" />
                                        <Reference value={actor.ref} size="sm" />
                                    </span>
                                ) : (
                                    actor.name
                                ),
                            ],
                            [
                                'About',
                                subject ? (
                                    <span key="about" className="inline-flex flex-wrap items-center gap-2">
                                        {subject.kind}
                                        {subject.ref && <Reference value={subject.ref} href={subject.url ?? undefined} size="sm" />}
                                        {!subject.ref && subject.url && <TextLink href={subject.url}>Open</TextLink>}
                                    </span>
                                ) : (
                                    'Nothing in particular'
                                ),
                            ],
                            ['Action', entry.action, true],
                            ['IP address', entry.ip_address ?? 'Not recorded', true],
                        ]}
                    />
                    <Alert tone="info" role="note">
                        Audit entries are read-only. They can’t be changed or deleted, here or anywhere else in the platform.
                    </Alert>
                </div>
            </Card>

            <Card title="Details recorded">
                {entry.details.length === 0 ? (
                    <EmptyState kind="queue" title="No details were recorded with this entry" />
                ) : (
                    <DescriptionList items={entry.details.map((item) => [item.label, item.value])} />
                )}
            </Card>
        </>
    );
}

AuditEntryShow.layout = (props) => ({
    title: `Audit entry ${props.entry.ref}`,
    breadcrumbs: [{ label: props.back.crumb, href: props.back.url }, { label: props.entry.ref }],
});
