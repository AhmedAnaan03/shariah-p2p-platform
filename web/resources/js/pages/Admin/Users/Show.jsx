import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../../components/Alert';
import Badge from '../../../components/Badge';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ConfirmDialog from '../../../components/ConfirmDialog';
import DescriptionList from '../../../components/DescriptionList';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable from '../../../components/ExpandableTable';
import Money from '../../../components/Money';
import Reference from '../../../components/Reference';
import StatusBadge from '../../../components/StatusBadge';
import Textarea from '../../../components/Textarea';
import TextLink from '../../../components/TextLink';
import { formatDate, formatTime } from '../../../lib/format';
import { withReturn } from '../../../lib/returnUrl';

const dateTime = (value) => `${formatDate(value)} ${formatTime(value)}`;

/**
 * PB-43: one account for the administrator: who it is, its status, where it is signed in, the
 * actions it allows (suspend, reinstate, close at the user's request), every legal document
 * version it accepted (PB-65), and its latest audit entries (PB-41). Administrator accounts and
 * your own are shown without actions.
 */
export default function UserShow({ account, sessions, legal, activity, activityUrl, actions, back }) {
    const { url } = usePage();

    return (
        <>
            <TextLink href={back.url} variant="back">
                {back.label}
            </TextLink>

            <Card
                title={account.name}
                description={`${account.account_label} · ${account.email}`}
                actions={
                    <>
                        <Reference value={account.ref} />
                        <StatusBadge status={account.status}>{account.status_label}</StatusBadge>
                    </>
                }
            >
                <div className="space-y-5">
                    <StatusNotice account={account} />
                    {account.age_restricted_at && (
                        <Alert tone="danger" role="note" title="Restricted: under 18">
                            The date of birth added on {formatDate(account.age_restricted_at)} shows this account holder is under 18. The account can’t pledge or submit financing requests. Contact them, and close the account if the date is right.
                        </Alert>
                    )}
                    <DescriptionList
                        items={[
                            ['Business', account.business_name ?? '—'],
                            ['Switched on', account.sides.length ? account.sides.join(' and ') : 'Neither yet'],
                            ['Registered', formatDate(account.registered_at), true],
                            ['KYC last reviewed', account.kyc_reviewed_at ? formatDate(account.kyc_reviewed_at) : '—', true],
                            ['Financing requests', account.requests, true],
                            ['Pledges', account.pledges, true],
                            ['Wallet balance', <Money key="balance" value={account.balance} />],
                            ['Signed in', signedIn(sessions)],
                        ]}
                    />
                    {account.verification_url && (
                        <TextLink variant="action" href={account.verification_url}>
                            See the verification record and documents
                        </TextLink>
                    )}
                </div>
            </Card>

            {actions.managed && <AccountActions account={account} actions={actions} />}

            <Card title="Legal acceptances" description="Each document’s version in force, and every version this account accepted.">
                <ExpandableTable
                    caption="Legal acceptances"
                    rowKey={(row) => row.document}
                    rowLabel={(row) => row.title}
                    rows={legal}
                    columns={[
                        { key: 'title', label: 'Document', grow: true },
                        {
                            key: 'accepted',
                            label: 'Version in force',
                            render: (row) => (
                                <Badge tone={row.acceptedCurrent ? 'success' : 'warning'} size="sm">
                                    {row.acceptedCurrent ? `${row.current}, accepted` : `${row.current}, not accepted`}
                                </Badge>
                            ),
                        },
                        { key: 'when', label: 'Last accepted', show: 'wide', mono: true, render: (row) => (row.acceptances[0] ? dateTime(row.acceptances[0].accepted_at) : '—') },
                    ]}
                    // Each acceptance on record (one per version): when, how, and from which IP address.
                    details={(row) =>
                        row.acceptances.length === 0
                            ? null
                            : {
                                  items: row.acceptances.map((item) => ({
                                      label: `Version ${item.version}`,
                                      value: `${dateTime(item.accepted_at)} · ${item.source} · IP ${item.ip_address ?? 'not recorded'}`,
                                  })),
                              }
                    }
                />
            </Card>

            <Card
                title="Recent activity"
                description="The latest audit entries about this account or by it."
                actions={
                    <TextLink variant="action" href={withReturn(activityUrl, url)}>
                        See all in the audit log
                    </TextLink>
                }
            >
                {activity.length === 0 ? (
                    <EmptyState kind="queue" title="Nothing recorded yet" />
                ) : (
                    <ExpandableTable
                        caption="Recent audit entries"
                        rows={activity}
                        rowHref={(row) => row.url}
                        rowLabel={(row) => row.action}
                        columns={[
                            { key: 'ref', label: 'Ref', show: 'wide', render: (row) => <Reference value={row.ref} size="sm" /> },
                            {
                                key: 'action',
                                label: 'What happened',
                                grow: true,
                                render: (row) => (
                                    <TextLink href={row.url} className="block min-w-0 truncate">
                                        {row.action}
                                    </TextLink>
                                ),
                            },
                            { key: 'actor', label: 'By', show: 'wider' },
                            { key: 'at', label: 'When', mono: true, render: (row) => dateTime(row.at) },
                        ]}
                    />
                )}
            </Card>
        </>
    );
}

function signedIn(sessions) {
    if (sessions === null) return '—';
    if (sessions.count === 0) return 'Not signed in';

    return `${sessions.count === 1 ? 'On 1 device' : `On ${sessions.count} devices`}, last active ${dateTime(sessions.lastActive)}`;
}

/** Why the account can't sign in, and what reinstating restores. */
function StatusNotice({ account }) {
    if (account.status === 'closed') {
        return (
            <Alert tone="info" role="note" title={`Closed at the user’s request on ${formatDate(account.closed_at)}`}>
                The account can’t sign in. Its records are kept. Reinstating it reopens it as {account.restores_to?.toLowerCase() ?? 'it was'}.
            </Alert>
        );
    }
    if (account.status === 'suspended') {
        return (
            <Alert tone="danger" role="note" title={`Suspended on ${formatDate(account.suspended_at)}`}>
                <p>Reason the user sees when signing in: {account.status_reason}</p>
                {account.restores_to && <p>Reinstating it restores its status: {account.restores_to.toLowerCase()}.</p>}
            </Alert>
        );
    }

    return null;
}

/**
 * Suspend (with a reason), reinstate, or close at the user's request. Every one is confirmed
 * first, like every Danger action; a closure only when nothing is open (AccountClosure).
 */
function AccountActions({ account, actions }) {
    const suspend = useForm({ reason: '' });
    const close = useForm({ request: '' });
    const reinstate = useForm({});
    const [confirming, setConfirming] = useState(null);
    const forms = { suspend, close, reinstate };
    const busy = forms[confirming]?.processing ?? false;
    const error = suspend.errors.action ?? close.errors.action ?? reinstate.errors.action;

    function send() {
        forms[confirming].post(actions[confirming], {
            preserveScroll: true,
            onSuccess: () => forms[confirming].reset(),
            onFinish: () => setConfirming(null),
        });
    }

    const dialogs = {
        suspend: {
            title: `Suspend ${account.name}?`,
            consequence: 'They are signed out everywhere at once and can’t sign in until you reinstate the account. They see your reason when they try.',
            rows: [['Reason', suspend.data.reason]],
            label: 'Suspend and sign out',
            tone: 'danger',
        },
        reinstate: {
            title: `Reinstate ${account.name}?`,
            consequence: `They can sign in again, with the status the account had before${account.restores_to ? ` (${account.restores_to.toLowerCase()})` : ''}.`,
            label: 'Reinstate account',
            tone: 'primary',
        },
        close: {
            title: `Close ${account.name}’s account?`,
            consequence: 'They are signed out everywhere and can’t sign in. Their records are kept, as the Privacy Policy says. You can reopen it later by reinstating it.',
            rows: [['How they asked', close.data.request]],
            label: 'Close account',
            tone: 'danger',
        },
    };
    const dialog = dialogs[confirming];

    // A reason is checked before the dialog, so an empty one is never confirmed.
    function ask(name, form, field) {
        return (event) => {
            event.preventDefault();
            if (field && form.data[field].trim().length < 10) {
                form.post(actions[name], { preserveScroll: true });
                return;
            }
            setConfirming(name);
        };
    }

    return (
        <Card title="Account actions">
            <div className="space-y-6">
                {error && (
                    <Alert tone="danger" role="alert">
                        {error}
                    </Alert>
                )}

                {actions.suspend && (
                    <form onSubmit={ask('suspend', suspend, 'reason')} noValidate className="space-y-3">
                        <Textarea
                            id="suspend-reason"
                            label="Reason for suspending"
                            hint="10 to 255 characters. The user sees this when they try to sign in."
                            maxLength={255}
                            value={suspend.data.reason}
                            onChange={(e) => suspend.setData('reason', e.target.value)}
                            error={suspend.errors.reason}
                        />
                        <Button type="submit" variant="danger" iconLeft="prohibit">
                            Suspend account
                        </Button>
                    </form>
                )}

                {actions.reinstate && (
                    <form onSubmit={ask('reinstate', reinstate)} className="space-y-3">
                        <Button type="submit" variant="secondary" iconLeft="arrow-counter-clockwise">
                            {account.status === 'closed' ? 'Reopen account' : 'Reinstate account'}
                        </Button>
                    </form>
                )}

                {actions.close &&
                    (actions.closureBlockers.length > 0 ? (
                        <Alert tone="warning" role="note" title="The account can’t be closed yet">
                            <ul className="list-disc space-y-1 pl-5">
                                {actions.closureBlockers.map((blocker) => (
                                    <li key={blocker}>{blocker}</li>
                                ))}
                            </ul>
                        </Alert>
                    ) : (
                        <form onSubmit={ask('close', close, 'request')} noValidate className="space-y-3">
                            <Textarea
                                id="close-request"
                                label="How did the user ask to close it?"
                                hint="For the record, for example “Email from the registered address on 3 Dec”. 10 to 255 characters."
                                maxLength={255}
                                value={close.data.request}
                                onChange={(e) => close.setData('request', e.target.value)}
                                error={close.errors.request}
                            />
                            <Button type="submit" variant="danger" iconLeft="lock">
                                Close account
                            </Button>
                        </form>
                    ))}
            </div>

            <ConfirmDialog
                open={dialog !== undefined}
                onClose={() => setConfirming(null)}
                onConfirm={send}
                tone={dialog?.tone}
                title={dialog?.title}
                consequence={dialog?.consequence}
                rows={dialog?.rows}
                confirmLabel={dialog?.label}
                loading={busy}
            />
        </Card>
    );
}

UserShow.layout = (props) => ({
    title: props.account.name,
    breadcrumbs: [{ label: props.back.crumb, href: props.back.url }, { label: props.account.name }],
});
