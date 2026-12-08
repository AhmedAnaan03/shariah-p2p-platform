import { useForm } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import Card from '../../components/Card';
import DescriptionList from '../../components/DescriptionList';
import DocumentList from '../../components/DocumentList';
import FileDropzone from '../../components/FileDropzone';
import SectionHeading from '../../components/SectionHeading';
import StatCard, { StatGrid } from '../../components/StatCard';
import Table from '../../components/Table';
import TextLink from '../../components/TextLink';
import { formatDate } from '../../lib/format';
import { kycStatus } from '../../lib/kyc';
import { missingUploads, uploadIds } from '../../lib/uploads';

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
export default function KycShow({ review, activity, portal, isSme, sections, documents, documentsUrl, pending, lastDecision, confirmUrl, maxBytes, tooLargeMessage }) {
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

            <ActivityCard activity={activity} />

            {sections.map((section) => (
                <Card
                    key={section.key}
                    title={section.title}
                    actions={
                        <TextLink variant="action" href={section.editUrl}>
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
                    <TextLink variant="action" href={documentsUrl}>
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
        // PB-69: an SME's bank statements were uploaded when chosen; the form sends their id.
        if (isSme && missingUploads(form, { file: 'Upload your business bank statements for the last 3 months to confirm your details.' })) return;
        form.transform((data) => uploadIds(data, ['file']));
        form.post(confirmUrl, { preserveScroll: true });
    }

    return (
        <Card
            title="Your KYC review"
            description={`Every ${review.periodDays} days we ask you to check your details, so your verification and risk assessments stay current.`}
            actions={<Badge tone={status.tone}>{status.badge}</Badge>}
        >
            <div className="space-y-5">
                <p className="max-w-prose text-body text-ink">{status.text}</p>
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
                                documentName="bank statements"
                                purpose="bank_statement"
                                hint="One PDF, JPG or PNG, 5 MB or smaller. An administrator checks them, then your review renews."
                                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                maxBytes={maxBytes}
                                tooLargeMessage={tooLargeMessage}
                                value={form.data.file}
                                onChange={(file) => {
                                    form.setData('file', file);
                                    form.clearErrors('file');
                                }}
                                error={form.errors.file}
                                required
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

/**
 * ACCOUNTS-1: one group per side the account has switched on, each under its own heading when
 * there are two.
 */
function ActivityCard({ activity }) {
    const both = activity.borrowing && activity.investing;
    if (!activity.borrowing && !activity.investing) {
        return null;
    }

    return (
        <Card title="From your activity on the platform" description="Worked out from your own financing and wallet on Amanah P2P, so it is always current. You don’t need to enter or confirm these.">
            <div className="space-y-6">
                {activity.borrowing && (
                    <ActivityGroup title={both ? 'Borrowing' : null}>
                        <StatCard label="Monthly commitments on this platform" value={activity.borrowing.monthlyCommitments} format="money" icon="calendar-blank" />
                        <StatCard label="Amount outstanding" value={activity.borrowing.outstanding} format="money" icon="scales">
                            {activity.borrowing.outstandingNote}
                        </StatCard>
                        {/* "—" until a payment is due: 0 would read as none made on time. */}
                        <StatCard label="Payments made on time" value={activity.borrowing.paymentsDue === 0 ? null : activity.borrowing.paidOnTime} icon="check-circle">
                            {activity.borrowing.paymentsDue === 0 ? 'No payments due yet' : `of ${activity.borrowing.paymentsDue} due so far`}
                        </StatCard>
                        <StatCard label="Total financed" value={activity.borrowing.totalFinanced} format="money" icon="hand-coins" />
                    </ActivityGroup>
                )}
                {activity.investing && (
                    <ActivityGroup title={both ? 'Investing' : null}>
                        <StatCard label="Total invested" value={activity.investing.totalInvested} format="money" icon="hand-coins" />
                        <StatCard label="Held in escrow" value={activity.investing.heldInEscrow} format="money" icon="lock" />
                        <StatCard label="Capital still out" value={activity.investing.capitalOut} format="money" icon="arrows-clockwise" />
                        <StatCard label="Returns received" value={activity.investing.returnsReceived} format="money" icon="trend-up" />
                    </ActivityGroup>
                )}
            </div>
        </Card>
    );
}

function ActivityGroup({ title, children }) {
    return (
        <section aria-label={title ?? undefined} className="space-y-3">
            {title && <SectionHeading title={title} />}
            <StatGrid>{children}</StatGrid>
        </section>
    );
}

KycShow.layout = {
    title: 'Update KYC',
    description: 'Your verified details, and anything you have changed since.',
};
