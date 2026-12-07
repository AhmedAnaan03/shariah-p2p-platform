import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../../components/Alert';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import Checkbox from '../../../components/Checkbox';
import ConfirmDialog from '../../../components/ConfirmDialog';
import CreditReportPanel from '../../../components/CreditReportPanel';
import DescriptionList from '../../../components/DescriptionList';
import DocumentList from '../../../components/DocumentList';
import RadioCards from '../../../components/RadioCards';
import Reference from '../../../components/Reference';
import StatusBadge from '../../../components/StatusBadge';
import Table from '../../../components/Table';
import Textarea from '../../../components/Textarea';
import TextLink from '../../../components/TextLink';
import { formatDate } from '../../../lib/format';

const DECISIONS = [
    { value: 'approve', label: 'Approve', icon: 'check-circle', description: 'The new details match the documents. They replace the verified ones.' },
    { value: 'reject', label: 'Reject', icon: 'x-circle', description: 'Something is wrong or missing. The verified details stay; the user sees your reason.' },
];

/**
 * Review one KYC update (PB-62): each changed detail as the verified value against the proposed
 * one, each new document next to the one it would replace, then approve or reject. Approving
 * applies the whole update at once and rescores the user's requests still awaiting review;
 * rejecting changes nothing. Rejecting asks for confirmation first, like every Danger action.
 */
const KIND_DESCRIPTIONS = {
    confirmation: 'Quarterly confirmation with new bank statements',
    // ACCOUNTS-1: approving it switches borrowing on for this Individual.
    financing: 'Financing application: approving it switches borrowing on',
};

export default function KycUpdateShow({ update, applicant, changes, documents, renewsReview, canDecide, decideUrl, checksDateOfBirth = false, creditReport = null, back }) {
    const form = useForm({ decision: '', reason: '', dob_matches: false, credit_report_note: '', return_to: back.fromLink ? back.url : '' });
    const [confirming, setConfirming] = useState(false);
    const rejecting = form.data.decision === 'reject';

    function send() {
        form.post(decideUrl, { preserveScroll: true, onError: () => setConfirming(false) });
    }

    function submit(event) {
        event.preventDefault();
        if (rejecting) {
            setConfirming(true);
        } else {
            send();
        }
    }

    const mono = (value, isMono) => <span className={isMono ? 'tabular-nums' : undefined}>{value}</span>;

    return (
        <>
            <TextLink href={back.url} variant="back">
                {back.label}
            </TextLink>

            <Card
                title={applicant.name}
                description={`${applicant.account_label} · ${applicant.email} · sent ${formatDate(update.submitted_at)}`}
                actions={
                    <>
                        <Reference value={update.ref} />
                        <StatusBadge status={update.status} />
                    </>
                }
            >
                <div className="space-y-4">
                    <DescriptionList
                        items={[
                            ['Type', KIND_DESCRIPTIONS[update.kind] ?? update.kind_label],
                            ['KYC review due', applicant.reviewDue ? formatDate(applicant.reviewDue) : '—'],
                        ]}
                    />
                    <TextLink variant="action" href={applicant.verificationUrl}>
                        See the full verified profile
                    </TextLink>
                    {update.reason && (
                        <Alert tone="danger" role="note">
                            Reason given: {update.reason}
                        </Alert>
                    )}
                </div>
            </Card>

            {changes.length > 0 && (
                <Card title="Changed details" description="Compare the new values with the documents before approving.">
                    <Table
                        caption="Verified and proposed values"
                        rowKey={(row) => row.field}
                        columns={[
                            { key: 'label', label: 'Detail' },
                            { key: 'old', label: 'Verified now', render: (row) => mono(row.old, row.mono) },
                            { key: 'new', label: 'Proposed', render: (row) => mono(row.new, row.mono) },
                        ]}
                        rows={changes}
                    />
                </Card>
            )}

            <CreditReportPanel report={creditReport} />

            {documents.length > 0 && (
                <div className="grid gap-6 @bp-lg/shell:grid-cols-2">
                    <Card title="New documents" description="Each opens in a new tab.">
                        <DocumentList documents={documents.map((pair) => pair.proposed)} />
                    </Card>
                    <Card title="Verified documents they would replace">
                        <DocumentList documents={documents.map((pair) => pair.current).filter(Boolean)} emptyTitle="Nothing on file in these slots yet" />
                    </Card>
                </div>
            )}

            {canDecide && (
                <Card title="Decision">
                    <form onSubmit={submit} noValidate className="space-y-5">
                        {form.errors.decision && (
                            <Alert tone="danger" role="alert">
                                {form.errors.decision}
                            </Alert>
                        )}
                        {!renewsReview && (
                            <Alert tone="info" role="note">
                                This update has no new bank statements, so approving it won’t renew the business’s quarterly review.
                            </Alert>
                        )}
                        <RadioCards name="decision" legend="Your decision" options={DECISIONS} value={form.data.decision} onChange={(value) => form.setData('decision', value)} />
                        {form.data.decision === 'approve' && checksDateOfBirth && (
                            <Checkbox
                                id="dob_matches"
                                label="Date of birth matches ID"
                                description="This update corrects the date of birth. Compare the proposed date with the national ID card before you approve."
                                checked={form.data.dob_matches}
                                onChange={(checked) => form.setData('dob_matches', checked)}
                                error={form.errors.dob_matches}
                            />
                        )}
                        {form.data.decision === 'approve' && creditReport?.needsNote && (
                            <Textarea
                                id="credit_report_note"
                                label="Note on the credit report"
                                hint="The credit report needs manual review. 10 to 500 characters on what you checked, e.g. “The overdue loan was settled; the borrower sent the closure letter.”"
                                maxLength={500}
                                value={form.data.credit_report_note}
                                onChange={(e) => form.setData('credit_report_note', e.target.value)}
                                error={form.errors.credit_report_note}
                            />
                        )}
                        {rejecting && (
                            <Textarea
                                id="reason"
                                label="Reason for rejecting"
                                hint="10 to 255 characters. Say what the user needs to fix, e.g. “The new payslip shows a different income.”"
                                maxLength={255}
                                value={form.data.reason}
                                onChange={(e) => form.setData('reason', e.target.value)}
                                error={form.errors.reason}
                            />
                        )}
                        <Button type="submit" variant={rejecting ? 'danger' : 'primary'} loading={form.processing && !confirming}>
                            {rejecting ? 'Reject and notify user' : 'Approve and notify user'}
                        </Button>
                    </form>
                    <ConfirmDialog
                        open={confirming}
                        onClose={() => setConfirming(false)}
                        onConfirm={send}
                        tone="danger"
                        title={`Reject ${applicant.name}’s update?`}
                        consequence={`${applicant.name} keeps their verified details and is told why the update was not approved. If their review date has passed, it is overdue again straight away.`}
                        rows={[['Reason', form.data.reason]]}
                        confirmLabel="Reject and notify user"
                        loading={form.processing}
                    />
                </Card>
            )}
        </>
    );
}

KycUpdateShow.layout = (props) => ({
    title: `KYC update: ${props.applicant.name}`,
    breadcrumbs: [{ label: props.back.crumb, href: props.back.url }, { label: props.applicant.name }],
});
