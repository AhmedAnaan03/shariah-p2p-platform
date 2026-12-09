import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../../components/Alert';
import Badge from '../../../components/Badge';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ConfirmDialog from '../../../components/ConfirmDialog';
import CreditReportPanel from '../../../components/CreditReportPanel';
import ContractBadge from '../../../components/ContractBadge';
import DescriptionList from '../../../components/DescriptionList';
import DocumentList from '../../../components/DocumentList';
import EmptyState from '../../../components/EmptyState';
import ExpandableTable from '../../../components/ExpandableTable';
import FundingRing from '../../../components/FundingRing';
import HealthCheckList from '../../../components/HealthCheckList';
import Money from '../../../components/Money';
import NoteList from '../../../components/NoteList';
import RadioCards from '../../../components/RadioCards';
import RiskAssessment from '../../../components/RiskAssessment';
import Reference from '../../../components/Reference';
import RiskGrade from '../../../components/RiskGrade';
import SectionHeading from '../../../components/SectionHeading';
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
 * Review one campaign (PB-15), laid out so the reviewer reads the request and the evidence
 * before the model's opinion: context (what the money is for, the request, the borrower), then
 * evidence (finances, business figures, credit history against the MMA report, documents),
 * then assessment (the rules-based business health check, then the model's grade with the
 * ratios it saw), then the reviewer notes. On a wide screen a sticky right column keeps a
 * compact summary and the decision in reach; on a phone they come last.
 *
 * PB-26 / PB-61: the grade is advisory, with its factors, model version, review threshold and
 * any out-of-range flags. Approval waits until the latest score is in (PB-25). Every decision is
 * confirmed first; rejecting and suspending need a reason.
 */
export default function AdminCampaignShow({
    campaign,
    borrower,
    finances,
    creditHistory,
    creditReport,
    creditReportPanel = null,
    ratios,
    ratiosDescription,
    tenureOutsideTrainingRange,
    risk,
    health,
    business,
    bankStatement,
    scored,
    rescoreUrl,
    decisions,
    fundingDays,
    deadlineIfApproved,
    decideUrl,
    back,
    shariahRuleVersion = null,
    pledgeBlocked = null,
    riskNotes = [],
    riskNoteUrl,
    funding = null,
    pledges = [],
}) {
    const { url } = usePage();
    const [retrying, setRetrying] = useState(false);
    // While the score is on its way, reload only the risk props, including whether approval is
    // now possible, until it is in (PB-26).
    const poll = useScorePolling(risk.state, { only: ['risk', 'health', 'scored', 'rescoreUrl'], enabled: risk.queued });
    const retry = rescoreUrl ? () => router.post(rescoreUrl, {}, { preserveScroll: true, onStart: () => setRetrying(true), onFinish: () => setRetrying(false) }) : undefined;
    const amountLabel = campaign.contract_type === 'murabahah' ? 'Asset cost' : 'Amount';

    return (
        <>
            <TextLink href={back.url} variant="back">
                {back.label}
            </TextLink>

            <div className="grid gap-6 @bp-xl/shell:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] @bp-xl/shell:items-start">
                <div className="min-w-0 space-y-6">
                    {/* PB-30: the business's sector was prohibited after approval. */}
                    {pledgeBlocked && (
                        <Alert tone="warning" role="note" title="Not taking new pledges">
                            {pledgeBlocked} Suspend the campaign if it should leave the marketplace.
                        </Alert>
                    )}

                    <Card
                        title={campaign.title}
                        description={`${borrower.name} · ${campaign.purpose_label} · submitted ${formatDate(campaign.submitted_at)}`}
                        actions={
                            <>
                                <Reference value={campaign.ref} />
                                <ContractBadge type={campaign.contract_type} />
                                <StatusBadge status={campaign.badge_status} />
                            </>
                        }
                    >
                        {(campaign.status === 'live' || campaign.status_reason) && (
                            <div className="space-y-4">
                                {campaign.status === 'live' && <Alert tone="info">Open to investors until {campaign.funding_deadline_label}.</Alert>}
                                {campaign.status_reason && (
                                    <Alert tone="danger" role="note">
                                        Reason given: {campaign.status_reason}
                                    </Alert>
                                )}
                            </div>
                        )}
                    </Card>

                    {/* PB-40: once approved, how the funding went and every pledge. */}
                    {funding && <Funding funding={funding} pledges={pledges} />}

                    <Card title="What the money is for">
                        <DescriptionList
                            columns={2}
                            items={[
                                ['Description', campaign.description],
                                ['Business background', campaign.business_background],
                            ]}
                        />
                    </Card>

                    <Card title="Request">
                        <DescriptionList
                            items={[
                                [amountLabel, <Money key="amount" value={campaign.amount_requested} />],
                                ...campaign.terms.map((term) => [term.label, term.value, term.mono]),
                                ['Tenure', `${campaign.tenure_months} months`, true],
                                ['Purpose', campaign.purpose_label],
                                ['Contract', campaign.contract_label],
                                ...(campaign.is_shariah
                                    ? [
                                          [
                                              'Checked against',
                                              shariahRuleVersion ? `Shariah rules, version ${shariahRuleVersion}` : 'Shariah rules not recorded (sent before rules were versioned)',
                                          ],
                                      ]
                                    : []),
                            ]}
                        />
                    </Card>

                    <Card title="Borrower" actions={<StatusBadge status={borrower.status} size="sm" />}>
                        <div className="space-y-5">
                            <DescriptionList
                                items={[
                                    ['Name', borrower.name],
                                    ['Email', borrower.email],
                                    ['Account type', borrower.account_label],
                                    ['Borrowing as', borrower.borrowing_as],
                                    ['Business name', borrower.business_name],
                                    ...sectorRows(borrower.sector),
                                ]}
                            />
                            {/* Carries this page's address, so the record's back link returns here (PB-54). */}
                            <TextLink variant="action" href={withReturn(borrower.verification_url, url)}>
                                Open the borrower’s verification record
                            </TextLink>
                        </div>
                    </Card>

                    <section className="space-y-6" aria-labelledby="evidence-heading">
                        <SectionHeading
                            as="h2"
                            id="evidence-heading"
                            title="Evidence"
                            description="What the borrower declared and the documents behind it. Read these before the assessment."
                        />

                        <CreditReportPanel report={creditReportPanel} reloadOnly={['creditReportPanel']} />

                        <Card titleAs="h3" title="Finances" description="The owner’s own finances, declared on every request.">
                            <DescriptionList items={finances.map((row) => [row.label, row.value, row.mono])} />
                        </Card>

                        {business && (
                            <Card
                                titleAs="h3"
                                title="Business figures"
                                description="What the business declared on this request. Years trading and sector were copied from its verified profile when it was submitted."
                            >
                                <DescriptionList items={business.map((row) => [row.label, row.value, row.mono])} />
                            </Card>
                        )}

                        <Card
                            titleAs="h3"
                            title="Credit history: check the answers against the report"
                            description="The borrower’s own answers. Compare each one with the MMA Credit Information System report."
                        >
                            <div className="grid gap-6 @bp-md/shell:grid-cols-2">
                                <DescriptionList columns={2} items={creditHistory.map((row) => [row.label, row.value, row.mono])} />
                                {creditReport ? (
                                    <DocumentList documents={[creditReport]} />
                                ) : (
                                    <EmptyState kind="documents" title="No credit report attached" compact>
                                        The answers can’t be checked. Ask the borrower for the report, or take that into account.
                                    </EmptyState>
                                )}
                            </div>
                        </Card>

                        <Card titleAs="h3" title="Documents on file" description="Each document opens in a new tab.">
                            <div className="space-y-4">
                                {(bankStatement || creditReport) && <DocumentList documents={[bankStatement, creditReport].filter(Boolean)} />}
                                {business && !bankStatement && (
                                    <EmptyState kind="documents" title="No bank statements on file" compact>
                                        {NO_BANK_STATEMENTS}
                                    </EmptyState>
                                )}
                                {!creditReport && (
                                    <EmptyState kind="documents" title="No credit report attached" compact>
                                        The borrower didn’t attach their MMA credit report to this request.
                                    </EmptyState>
                                )}
                            </div>
                        </Card>
                    </section>

                    <section className="space-y-6" aria-labelledby="assessment-heading">
                        <SectionHeading
                            as="h2"
                            id="assessment-heading"
                            title="Assessment"
                            description={
                                risk.family === 'sme'
                                    ? 'The rules’ view of the business first, then the business risk model’s. Both are advisory: the decision is yours.'
                                    : 'The rules’ view of the business first, then the model’s view of the owner. Both are advisory: the decision is yours.'
                            }
                        />

                        {health && (
                            <Card>
                                <HealthCheckList label={health.label} summary={health.summary} description={health.description} checks={health.checks} />
                            </Card>
                        )}

                        <Card titleAs="h3" title="The model’s risk grade" description={risk.description}>
                            <div className="space-y-8">
                                <div className="space-y-5">
                                    <RiskAssessment risk={risk} onRetry={retry} retrying={retrying} poll={poll} />
                                    {tenureOutsideTrainingRange && risk.state !== 'ready' && (
                                        <Alert tone="info" role="note">
                                            The risk model learned from 36 and 60 month loans only. A {campaign.tenure_months} month tenure is outside that range, so treat its risk
                                            grade with care.
                                        </Alert>
                                    )}
                                    {/* A request never scored (made before PB-25) can be started from here too. */}
                                    {rescoreUrl && risk.state === 'pending' && (
                                        <Button variant="secondary" size="sm" iconLeft="arrows-clockwise" onClick={retry} loading={retrying}>
                                            Score again
                                        </Button>
                                    )}
                                </div>
                                <div className="space-y-4">
                                    <SectionHeading as="h4" title="What the risk model sees" description={ratiosDescription} />
                                    <DescriptionList columns={2} items={ratios.map((row) => [row.label, row.value, row.mono])} />
                                </div>
                            </div>
                        </Card>
                    </section>

                    <div id="reviewer-notes" className="scroll-mt-6">
                        <RiskNotes notes={riskNotes} url={riskNoteUrl} />
                    </div>
                </div>

                {/* Sticky beside the review on a wide screen (scrolling inside itself if taller than the window); last on a phone. */}
                <aside
                    aria-label="Summary and decision"
                    className="min-w-0 space-y-6 @bp-xl/shell:sticky @bp-xl/shell:top-6 @bp-xl/shell:-mx-3 @bp-xl/shell:max-h-(--rail-height) @bp-xl/shell:overflow-y-auto @bp-xl/shell:overscroll-contain @bp-xl/shell:px-3 @bp-xl/shell:pb-3"
                >
                    <Card title="Summary">
                        <DescriptionList
                            items={[
                                // The badge pair needs the whole row of this narrow card: first, so the pairs after it stay whole.
                                ['Contract', <ContractBadge key="contract" type={campaign.contract_type} size="sm" compact />, false, true],
                                ['Reference', <Reference key="ref" value={campaign.ref} size="sm" />],
                                [amountLabel, <Money key="amount" value={campaign.amount_requested} />],
                                ['Tenure', `${campaign.tenure_months} months`, true],
                                ...campaign.terms.map((term) => [term.label, term.value, term.mono]),
                                ['Status', <StatusBadge key="status" status={campaign.badge_status} size="sm" />],
                                ['Funding deadline', deadlineText(campaign, decisions, deadlineIfApproved), true],
                                ['Risk grade', <GradeSummary key="grade" risk={risk} />],
                            ]}
                        />
                    </Card>

                    {decisions.length > 0 && (
                        <Decision
                            campaign={campaign}
                            decisions={decisions}
                            scored={scored}
                            fundingDays={fundingDays}
                            deadlineIfApproved={deadlineIfApproved}
                            decideUrl={decideUrl}
                            needsNote={Boolean(creditReportPanel?.needsNote)}
                            back={back}
                        />
                    )}

                    <TextLink variant="action" external href="#reviewer-notes">
                        {riskNotes.length > 0 ? `Reviewer notes (${riskNotes.length})` : 'Reviewer notes'}
                    </TextLink>
                </aside>
            </div>
        </>
    );
}

/**
 * PB-40: the funding ring with raised, target, left to raise, investors and the deadline, then
 * every pledge in thin rows: its reference, investor, amount and status; the investor opens
 * their account.
 */
export function Funding({ funding, pledges }) {
    const { url } = usePage();
    const raised = Number(funding.raised);
    const investor = (pledge) => <TextLink href={withReturn(pledge.investor.url, url)}>{pledge.investor.name}</TextLink>;
    // No phone-only column: the table sits in the main column, narrower than a list's 640 px even
    // on a desktop, so it keeps one line a row everywhere; the reference and status join the row
    // once there is room, and are in the open row until then.
    const columns = [
        { key: 'ref', label: 'Ref', show: 'wide', render: (pledge) => <Reference value={pledge.ref} size="sm" /> },
        { key: 'investor', label: 'Investor', grow: true, render: investor },
        { key: 'amount', label: 'Amount', align: 'right', render: (pledge) => <Money value={pledge.amount} /> },
        {
            key: 'status',
            label: 'Status',
            show: 'wide',
            render: (pledge) => (
                <StatusBadge status={pledge.status} size="sm">
                    {pledge.status_label}
                </StatusBadge>
            ),
        },
    ];
    const details = (pledge) => ({
        items: [
            {
                label: 'Status',
                value: (
                    <StatusBadge status={pledge.status} size="sm">
                        {pledge.status_label}
                    </StatusBadge>
                ),
                hideFrom: 'wide',
            },
            { label: 'Reference', value: <Reference value={pledge.ref} size="sm" />, hideFrom: 'wide' },
            { label: 'Pledged on', value: formatDate(pledge.created_at), mono: true },
            { label: 'Investor reference', value: <Reference value={pledge.investor.ref} size="sm" /> },
        ],
    });

    return (
        <Card
            title="Funding"
            description="Pledges are held in escrow until the campaign closes; if the target isn’t reached by the deadline, every pledge goes back to its investor."
        >
            <div className="space-y-6">
                <FundingRing value={raised} max={Number(funding.target)}>
                    <DescriptionList
                        items={[
                            ['Raised', <Money key="raised" value={funding.raised} />],
                            ['Target', <Money key="target" value={funding.target} />],
                            ['Left to raise', <Money key="left" value={funding.remaining} />],
                            ['Investors', funding.investors, true],
                            ['Funding deadline', funding.deadline, true],
                            ...(Number(funding.refunded) > 0 ? [['Refunded', <Money key="refunded" value={funding.refunded} />]] : []),
                        ]}
                    />
                </FundingRing>
                {pledges.length === 0 ? (
                    <EmptyState kind="campaigns" compact title="No pledges yet" />
                ) : (
                    <ExpandableTable columns={columns} rows={pledges} details={details} rowLabel={(pledge) => `${pledge.ref}, ${pledge.investor.name}`} caption="Pledges" />
                )}
            </div>
        </Card>
    );
}

/** The documents check reads the same statements as the card (BusinessHealthInput::bankStatementFor). */
export const NO_BANK_STATEMENTS = 'The business has no approved bank statements for the last 3 months on file, so the documents check is flagged.';

/**
 * The business's sector and whether the Shariah rules in force allow it (PB-30, PB-32), or
 * "Individual: no sector".
 */
function sectorRows(sector) {
    if (!sector) return [];
    if (!sector.status) return [['Sector', sector.label]];

    return [
        ['Sector', sector.label],
        [
            'Shariah rules',
            <Badge key="rules" tone={sector.prohibited ? 'warning' : 'success'} icon={sector.prohibited ? 'warning' : 'check'} size="sm">
                {sector.status}
            </Badge>,
        ],
    ];
}

/** The deadline if open, or the one approving now would set. */
function deadlineText(campaign, decisions, deadlineIfApproved) {
    if (campaign.funding_deadline_label) return campaign.funding_deadline_label;
    if (decisions.includes('approve')) return `${deadlineIfApproved} if approved now`;

    return null;
}

function GradeSummary({ risk }) {
    if (risk.state === 'ready') return <RiskGrade grade={risk.grade} size="sm" />;

    return risk.state === 'failed' ? 'Not scored yet' : 'Score pending';
}

/**
 * The decision: approve, reject or suspend (whichever the campaign's status allows), confirmed
 * first. After it, the server goes back to where the review was opened from (PB-54).
 */
function Decision({ campaign, decisions, scored, fundingDays, deadlineIfApproved, decideUrl, needsNote = false, back }) {
    const form = useForm({ decision: '', reason: '', credit_report_note: '', return_to: back.fromLink ? back.url : '' });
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
                    columns={1}
                    options={decisions.map((value) => ({ value, ...DECISIONS[value] }))}
                    value={decision}
                    onChange={(value) => form.setData('decision', value)}
                />

                {decision === 'approve' && needsNote && (
                    <Textarea
                        id="credit_report_note"
                        label="Note on the credit report"
                        hint="The credit report needs manual review. 10 to 500 characters on what you checked, e.g. “The undeclared loan is the car financing in the bank statement.”"
                        maxLength={500}
                        value={form.data.credit_report_note}
                        onChange={(e) => form.setData('credit_report_note', e.target.value)}
                        error={form.errors.credit_report_note}
                    />
                )}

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
                rows={needsReason ? [['Reason', form.data.reason]] : decision === 'approve' && needsNote ? [['Note on the credit report', form.data.credit_report_note]] : undefined}
                confirmLabel={BUTTONS[decision]}
                loading={form.processing}
            />
        </Card>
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
