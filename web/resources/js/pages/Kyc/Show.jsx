import { useForm } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import Card from '../../components/Card';
import DescriptionList from '../../components/DescriptionList';
import DocumentList from '../../components/DocumentList';
import FileDropzone from '../../components/FileDropzone';
import StatCard, { StatGrid } from '../../components/StatCard';
import Table from '../../components/Table';
import TextLink from '../../components/TextLink';
import { formatDate } from '../../lib/format';
import { kycStatus } from '../../lib/kyc';

/**
 * Update KYC (PB-62): what "Account setup" becomes once the account is verified.
 *
 * - The periodic review: its state, its due date, and "Nothing has changed — confirm my
 *   details", which renews it at once (an SME also uploads its last 3 months of bank
 *   statements, which an administrator checks first).
 * - "From your activity on the platform": worked out from the schedules and the ledger, always
 *   current, never typed in.
 * - The verified details, section by section, each with Change. A change waits for an
 *   administrator; the verified details stay in force until it is approved.
 */
export default function KycShow({ review, activity, role, isSme, sections, documents, documentsUrl, pending, lastDecision, confirmUrl, maxBytes, tooLargeMessage }) {
    const status = kycStatus(review);

    return (
        <>
            <ReviewCard review={review} status={status} pending={pending} isSme={isSme} confirmUrl={confirmUrl} maxBytes={maxBytes} tooLargeMessage={tooLargeMessage} />

            {lastDecision?.status === 'rejected' && !pending && (
                <Alert tone="danger" role="note" title="Your last update was not approved">
                    <p>Reason: {lastDecision.reason}</p>
                    <p>Your verified details are unchanged. You can send the update again with the problem fixed.</p>
                </Alert>
            )}

            {pending && <PendingCard pending={pending} />}

            <ActivityCard role={role} activity={activity} />

            {sections.map((section) => (
                <Card
                    key={section.key}
                    title={section.title}
                    actions={
                        <TextLink href={section.editUrl} icon="pencil-simple">
                            Change<span className="sr-only"> {section.title.toLowerCase()}</span>
                        </TextLink>
                    }
                >
                    <DescriptionList items={section.rows.map((row) => [row.label, row.value, row.mono])} />
                </Card>
            ))}

            <Card
                title="Documents"
                description="The documents an administrator verified. A new upload is checked first; until then the verified one stays in force."
                actions={
                    <TextLink href={documentsUrl} icon="upload-simple">
                        Upload new documents
                    </TextLink>
                }
            >
                <DocumentList documents={documents.filter((slot) => slot.document).map((slot) => ({ ...slot.document, type_label: slot.label }))} />
            </Card>
        </>
    );
}

function ReviewCard({ review, status, pending, isSme, confirmUrl, maxBytes, tooLargeMessage }) {
    const form = useForm({ file: null });
    const canConfirm = !pending;

    function confirm(event) {
        event.preventDefault();
        form.post(confirmUrl, { forceFormData: isSme, preserveScroll: true });
    }

    return (
        <Card
            title="Your KYC review"
            description={`Every ${review.periodDays} days we ask you to check your details, so your verification and risk assessments stay current.`}
            actions={<Badge tone={status.tone}>{status.badge}</Badge>}
        >
            <div className="space-y-5">
                <p className="max-w-prose text-body text-text">{status.text}</p>
                {review.reviewedAt && (
                    <DescriptionList
                        items={[
                            ['Last verified or confirmed', formatDate(review.reviewedAt)],
                            ['Next review due', formatDate(review.dueDate)],
                        ]}
                    />
                )}
                {form.errors.confirm && (
                    <Alert tone="danger" role="alert">
                        {form.errors.confirm}
                    </Alert>
                )}
                {canConfirm && (
                    <form onSubmit={confirm} noValidate className="space-y-4">
                        {isSme && (
                            <FileDropzone
                                id="confirm_bank_statement"
                                label="Business bank statements for the last 3 months"
                                hint="One PDF, JPG or PNG, 5 MB or smaller. An administrator checks them, then your review renews."
                                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                maxBytes={maxBytes}
                                tooLargeMessage={tooLargeMessage}
                                progress={form.progress?.percentage}
                                onChange={(file) => form.setData('file', file)}
                                error={form.errors.file}
                            />
                        )}
                        <Button type="submit" variant="secondary" iconLeft="check-circle" wrap loading={form.processing}>
                            Nothing has changed — confirm my details
                        </Button>
                    </form>
                )}
            </div>
        </Card>
    );
}

function PendingCard({ pending }) {
    return (
        <Card
            title={pending.kind === 'confirmation' ? 'Your confirmation is with an administrator' : 'Changes waiting for review'}
            description={`Sent ${formatDate(pending.submittedAt)}. Your verified details stay in force until an administrator approves these. You can keep changing them until then.`}
            actions={<Badge tone="warning" icon="hourglass">Awaiting review</Badge>}
        >
            <div className="space-y-5">
                {pending.changes.length > 0 && (
                    <Table
                        caption="Changes waiting for review"
                        rowKey={(row) => row.label}
                        columns={[
                            { key: 'label', label: 'Detail' },
                            { key: 'old', label: 'Verified now', render: (row) => <span className={row.mono ? 'tabular-nums' : undefined}>{row.old}</span> },
                            { key: 'new', label: 'Changing to', render: (row) => <span className={row.mono ? 'tabular-nums' : undefined}>{row.new}</span> },
                        ]}
                        rows={pending.changes}
                    />
                )}
                {pending.documents.length > 0 && <DocumentList documents={pending.documents} />}
            </div>
        </Card>
    );
}

function ActivityCard({ role, activity }) {
    return (
        <Card title="From your activity on the platform" description="Worked out from your own financing and wallet on Amanah P2P, so it is always current. You don’t need to enter or confirm these.">
            <StatGrid>
                {role === 'investor' ? (
                    <>
                        <StatCard label="Total invested" value={activity.totalInvested} format="money" icon="hand-coins" />
                        <StatCard label="Held in escrow" value={activity.heldInEscrow} format="money" icon="lock" />
                        <StatCard label="Capital still out" value={activity.capitalOut} format="money" icon="arrows-clockwise" />
                        <StatCard label="Returns received" value={activity.returnsReceived} format="money" icon="trend-up" />
                    </>
                ) : (
                    <>
                        <StatCard label="Monthly commitments on this platform" value={activity.monthlyCommitments} format="money" icon="calendar-blank" />
                        <StatCard label="Amount outstanding" value={activity.outstanding} format="money" icon="scales">
                            {activity.outstandingNote}
                        </StatCard>
                        {/* "—" until a payment is due: 0 would read as none made on time. */}
                        <StatCard label="Payments made on time" value={activity.paymentsDue === 0 ? null : activity.paidOnTime} icon="check-circle">
                            {activity.paymentsDue === 0 ? 'No payments due yet' : `of ${activity.paymentsDue} due so far`}
                        </StatCard>
                        <StatCard label="Total financed" value={activity.totalFinanced} format="money" icon="hand-coins" />
                    </>
                )}
            </StatGrid>
        </Card>
    );
}

KycShow.layout = {
    title: 'Update KYC',
    description: 'Your verified details, and anything you have changed since.',
};
