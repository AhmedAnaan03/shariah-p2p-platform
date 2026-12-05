import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../../components/Alert';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ConfirmDialog from '../../../components/ConfirmDialog';
import ContractBadge from '../../../components/ContractBadge';
import DescriptionList from '../../../components/DescriptionList';
import DocumentList from '../../../components/DocumentList';
import EmptyState from '../../../components/EmptyState';
import Money from '../../../components/Money';
import NoteList from '../../../components/NoteList';
import RadioCards from '../../../components/RadioCards';
import RiskAssessment from '../../../components/RiskAssessment';
import StatusBadge from '../../../components/StatusBadge';
import Textarea from '../../../components/Textarea';
import TextLink from '../../../components/TextLink';
import { formatDate } from '../../../lib/format';
import useScorePolling from '../../../lib/useScorePolling';
import { withReturn } from '../../../lib/returnUrl';

const DECISIONS = {
    approve: { label: 'Approve', icon: 'check-circle', description: 'Open it to investors until the funding deadline.' },
    reject: { label: 'Reject', icon: 'x-circle', description: 'Not suitable for investors. The borrower sees your reason.' },
    suspend: { label: 'Suspend', icon: 'pause-circle', description: 'Take it off the marketplace now. The borrower sees your reason.' },
};

const BUTTONS = {
    approve: 'Approve and notify borrower',
    reject: 'Reject and notify borrower',
    suspend: 'Suspend and notify borrower',
};

/**
 * Review one campaign (PB-15). The borrower's self-declared credit history is shown next to
 * the MMA credit report they attached (PB-14), so the two can be compared before deciding.
 * Every decision is confirmed first; rejecting and suspending need a reason.
 *
 * PB-26 / PB-61: the model's grade with its factors, model version, review threshold and any
 * out-of-range flags, stated as advisory, and for an SME the business health check and the
 * figures behind it. Approval waits until the latest score is in (PB-25).
 */
export default function AdminCampaignShow({ campaign, borrower, finances, creditHistory, creditReport, ratios, tenureOutsideTrainingRange, risk, health, business, bankStatement, scored, rescoreUrl, decisions, fundingDays, deadlineIfApproved, decideUrl, back, shariahRuleVersion = null, pledgeBlocked = null, riskNotes = [], riskNoteUrl }) {
    const { url } = usePage();
    const [retrying, setRetrying] = useState(false);
    // While the score is on its way, reload only the risk props, including whether approval is
    // now possible, until it is in (PB-26).
    const poll = useScorePolling(risk.state, { only: ['risk', 'health', 'scored', 'rescoreUrl'], enabled: risk.queued });
    const retry = rescoreUrl
        ? () => router.post(rescoreUrl, {}, { preserveScroll: true, onStart: () => setRetrying(true), onFinish: () => setRetrying(false) })
        : undefined;
    // After the decision the server goes back to where the review was opened from (PB-54).
    const form = useForm({ decision: '', reason: '', return_to: back.fromLink ? back.url : '' });
    const [confirming, setConfirming] = useState(false);
    const decision = form.data.decision;
    const needsReason = decision === 'reject' || decision === 'suspend';

    function send() {
        form.post(decideUrl, {
            preserveScroll: true,
            // On a validation error, close the dialog so the message under the field is visible.
            onError: () => setConfirming(false),
        });
    }

    function submit(event) {
        event.preventDefault();
        if (!decision) {
            send(); // the server says "Choose a decision."
        } else {
            setConfirming(true);
        }
    }

    return (
        <>
            <TextLink href={back.url} variant="back">
                {back.label}
            </TextLink>

            <Card
                title={campaign.title}
                description={`${borrower.name} · ${campaign.purpose_label} · submitted ${formatDate(campaign.submitted_at)}`}
                actions={
                    <>
                        <ContractBadge type={campaign.contract_type} />
                        <StatusBadge status={campaign.badge_status} />
                    </>
                }
            >
                {campaign.status === 'live' && <Alert tone="info">Open to investors until {campaign.funding_deadline_label}.</Alert>}
                {/* PB-30: the business's sector was prohibited after approval. */}
                {pledgeBlocked && (
                    <Alert tone="warning" role="note" title="Not taking new pledges">
                        {pledgeBlocked} Suspend the campaign below if it should leave the marketplace.
                    </Alert>
                )}
                {campaign.status_reason && (
                    <Alert tone="danger" role="note">
                        Reason given: {campaign.status_reason}
                    </Alert>
                )}
            </Card>

            <Card title="Risk assessment" description={risk.description}>
                <div className="space-y-5">
                    <RiskAssessment risk={risk} health={health} onRetry={retry} retrying={retrying} poll={poll} />
                    {/* A request never scored (made before PB-25) can be started from here too. */}
                    {rescoreUrl && risk.state === 'pending' && (
                        <Button variant="secondary" size="sm" iconLeft="arrows-clockwise" onClick={retry} loading={retrying}>
                            Score again
                        </Button>
                    )}
                </div>
            </Card>

            <RiskNotes notes={riskNotes} url={riskNoteUrl} />

            {business && (
                <Card title="Business figures" description="What the business declared on this request. Years trading and sector were copied from its verified profile when it was submitted.">
                    <div className="grid gap-6 @bp-md/shell:grid-cols-2">
                        <DescriptionList columns={1} items={business.map((row) => [row.label, row.value, row.mono])} />
                        {bankStatement ? (
                            <DocumentList documents={[bankStatement]} />
                        ) : (
                            <EmptyState kind="documents" title="No bank statements attached" compact>
                                The business didn’t attach its last 6 months of bank statements, so the documents check is flagged.
                            </EmptyState>
                        )}
                    </div>
                </Card>
            )}

            <Card title="Credit history: check the answers against the report" description="The borrower’s own answers. Compare each one with the MMA Credit Information System report.">
                <div className="grid gap-6 @bp-md/shell:grid-cols-2">
                    <DescriptionList columns={1} items={creditHistory.map((row) => [row.label, row.value, row.mono])} />
                    {creditReport ? (
                        <DocumentList documents={[creditReport]} />
                    ) : (
                        <EmptyState kind="documents" title="No credit report attached" compact>
                            The answers can’t be checked. Ask the borrower for the report, or take that into account.
                        </EmptyState>
                    )}
                </div>
            </Card>

            <div className="grid gap-6 @bp-lg/shell:grid-cols-2">
                <Card title="Request">
                    <div className="space-y-5">
                        <DescriptionList
                            items={[
                                [campaign.contract_type === 'murabahah' ? 'Asset cost' : 'Amount', <Money key="amount" value={campaign.amount_requested} />],
                                ['Tenure', `${campaign.tenure_months} months`, true],
                                ['Purpose', campaign.purpose_label],
                                ['Contract', campaign.contract_label],
                                ...campaign.terms.map((term) => [term.label, term.value, term.mono]),
                                ...(campaign.is_shariah ? [['Checked against', shariahRuleVersion ? `Shariah rules, version ${shariahRuleVersion}` : 'Shariah rules not recorded (sent before rules were versioned)']] : []),
                            ]}
                        />
                        {tenureOutsideTrainingRange && risk.state !== 'ready' && (
                            <Alert tone="info" role="note">
                                The risk model learned from 36 and 60 month loans only. A {campaign.tenure_months} month tenure is outside that range, so treat its risk grade with care.
                            </Alert>
                        )}
                    </div>
                </Card>

                <Card title="Borrower" actions={<StatusBadge status={borrower.status} size="sm" />}>
                    <div className="space-y-5">
                        <DescriptionList
                            items={[
                                ['Name', borrower.name],
                                ['Email', borrower.email],
                                ['Borrowing as', borrower.borrowing_as],
                                ['Business name', borrower.business_name],
                            ]}
                        />
                        {/* Carries this page's address, so the record's back link returns here (PB-54). */}
                        <TextLink variant="action" href={withReturn(borrower.verification_url, url)}>
                            Open the borrower’s verification record
                        </TextLink>
                    </div>
                </Card>

                <Card title="Finances">
                    <DescriptionList items={finances.map((row) => [row.label, row.value, row.mono])} />
                </Card>

                <Card title="What the risk model will see" description="Worked out from the figures on the left.">
                    <DescriptionList columns={1} items={ratios.map((row) => [row.label, row.value, row.mono])} />
                </Card>

                <Card title="What the money is for" className="@bp-lg/shell:col-span-2">
                    <DescriptionList
                        columns={1}
                        items={[
                            ['Description', campaign.description],
                            ['Business background', campaign.business_background],
                        ]}
                    />
                </Card>
            </div>

            {decisions.length > 0 && (
                <Card title="Decision">
                    <form onSubmit={submit} noValidate className="space-y-5">
                        {form.errors.decision && (
                            <Alert tone="danger" role="alert">
                                {form.errors.decision}
                            </Alert>
                        )}
                        {!scored && decisions.includes('approve') && !form.errors.decision && (
                            <Alert tone="info" role="note">
                                Approval waits until the risk score is in, so no campaign is listed without one. You can reject at any time.
                            </Alert>
                        )}

                        <RadioCards
                            name="decision"
                            legend="Your decision"
                            columns={decisions.length}
                            options={decisions.map((value) => ({ value, ...DECISIONS[value] }))}
                            value={decision}
                            onChange={(value) => form.setData('decision', value)}
                        />

                        {needsReason && (
                            <Textarea
                                id="reason"
                                label={decision === 'reject' ? 'Reason for rejecting' : 'Reason for suspending'}
                                hint="10 to 255 characters. The borrower sees this, so say what is wrong."
                                maxLength={255}
                                value={form.data.reason}
                                onChange={(e) => form.setData('reason', e.target.value)}
                                error={form.errors.reason}
                            />
                        )}

                        <Button type="submit" variant={needsReason ? 'danger' : 'primary'} loading={form.processing && !confirming}>
                            {BUTTONS[decision] ?? 'Record decision'}
                        </Button>
                    </form>

                    <ConfirmDialog
                        open={confirming}
                        onClose={() => setConfirming(false)}
                        onConfirm={send}
                        tone={needsReason ? 'danger' : 'primary'}
                        title={`${DECISIONS[decision]?.label ?? 'Decide'} “${campaign.title}”?`}
                        consequence={
                            decision === 'approve'
                                ? `It will be listed in the marketplace for ${fundingDays} days, until ${deadlineIfApproved}. The borrower will be notified.`
                                : decision === 'reject'
                                  ? 'The borrower will be told the request was not approved, with your reason.'
                                  : 'It leaves the marketplace straight away and investors can no longer pledge. The borrower will be told, with your reason.'
                        }
                        rows={needsReason ? [['Reason', form.data.reason]] : undefined}
                        confirmLabel={BUTTONS[decision]}
                        loading={form.processing}
                    />
                </Card>
            )}
        </>
    );
}

/**
 * PB-27: administrators' notes on the risk assessment, newest first, and a form to add one.
 * Append-only: a correction is a new note. Never shown to the borrower or investors.
 */
function RiskNotes({ notes, url }) {
    const form = useForm({ body: '' });

    function submit(event) {
        event.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: () => form.reset() });
    }

    return (
        <Card title="Reviewer notes" description="Your judgement next to the model’s. Visible to administrators only, and kept as written: add a new note to correct one.">
            <div className="space-y-6">
                {notes.length > 0 ? (
                    <NoteList
                        label="Reviewer notes"
                        notes={notes.map((note) => ({ ...note, tag: note.grade ? `Grade ${note.grade} · model ${note.model_version}` : 'Before scoring' }))}
                    />
                ) : (
                    <EmptyState kind="documents" title="No notes yet" compact>
                        Record anything the model can’t see, such as what you checked in the documents.
                    </EmptyState>
                )}
                <form onSubmit={submit} noValidate className="space-y-4">
                    <Textarea
                        id="risk-note"
                        label="Add a note"
                        hint="Up to 2,000 characters. Saved with your name and the time."
                        rows={4}
                        maxLength={2000}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        error={form.errors.body}
                    />
                    <Button type="submit" variant="secondary" loading={form.processing}>
                        Add note
                    </Button>
                </form>
            </div>
        </Card>
    );
}

// The breadcrumb's first link is the page the admin came from, with its filters (PB-54).
AdminCampaignShow.layout = (props) => ({
    title: `Review ${props.campaign.title}`,
    breadcrumbs: [{ label: props.back.crumb, href: props.back.url }, { label: props.campaign.title }],
});
