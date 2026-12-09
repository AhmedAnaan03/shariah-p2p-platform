import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import Alert from '../../../components/Alert';
import Button from '../../../components/Button';
import Card from '../../../components/Card';
import ContractTypePicker from '../../../components/ContractTypePicker';
import DescriptionList from '../../../components/DescriptionList';
import DisclosureNotice from '../../../components/DisclosureNotice';
import DocumentList from '../../../components/DocumentList';
import Input from '../../../components/Input';
import Money from '../../../components/Money';
import MoneyInput from '../../../components/MoneyInput';
import PercentInput from '../../../components/PercentInput';
import RadioCards from '../../../components/RadioCards';
import Select from '../../../components/Select';
import ShariahDisclaimer from '../../../components/ShariahDisclaimer';
import Term from '../../../components/Term';
import TextLink from '../../../components/TextLink';
import Textarea from '../../../components/Textarea';
import { CONVENTIONAL, DEFINITIONS, fillLimits, isShariahContract, MUDARABAH, MURABAHAH, TERM_FIELDS } from '../../../lib/contracts';
import { formatDate, formatPercent, toNumber } from '../../../lib/format';

const PURPOSE_ICONS = { start_up: 'rocket-launch', growth: 'trend-up', education: 'graduation-cap', personal: 'user' };

// Each contract's own terms. The others are left out of the request, so a Shariah request
// never sends a rate (and the server would refuse one).
const TERMS_BY_CONTRACT = {
    [CONVENTIONAL]: ['interest_rate_percent'],
    [MURABAHAH]: ['asset_description', 'markup_amount'],
    [MUDARABAH]: ['investor_profit_share_percent'],
};
const ALL_TERMS = Object.values(TERMS_BY_CONTRACT).flat();

/**
 * A new financing request (PB-13) with the borrower's financial information and optional MMA
 * credit report (PB-14), sent in one go. Every field the risk model uses is required; the
 * server says what is missing next to each field.
 *
 * PB-65: the page stays in the user's own mode whatever contract is picked. In Shariah mode only
 * Murabahah and Mudarabah are offered (`conventionalNote` says how to get conventional financing).
 *
 * PB-62: an SME's business figures come from its verified business profile (Update KYC), shown
 * here read-only; the business health check runs on them, with the platform's own figures and
 * this request's monthly payment, when the request is submitted. The form itself only asks
 * about this request.
 */
export default function CampaignCreate({ canSubmit, blockedReason, blockedAction, isSme, businessProfile, finances, creditHistory, investorDisclosure, financesUrl, purposes, tenures, limits, creditReport = null, unavailableContracts = {}, conventionalNote = null }) {
    const form = useForm({
        title: '',
        purpose: '',
        description: '',
        business_background: '',
        amount_requested: null,
        tenure_months: '',
        contract_type: '',
        interest_rate_percent: '',
        asset_description: '',
        markup_amount: null,
        investor_profit_share_percent: '',
    });

    const contract = form.data.contract_type;
    // Shariah mode turned on with the toggle while conventional was picked: that card is gone.
    useEffect(() => {
        if (conventionalNote && contract === CONVENTIONAL) {
            form.setData('contract_type', '');
        }
    }, [conventionalNote, contract]);

    if (!canSubmit) {
        return (
            <Alert
                tone="warning"
                title="You can’t submit a request yet"
                action={
                    <Button href={blockedAction.href} variant="secondary" size="sm">
                        {blockedAction.label}
                    </Button>
                }
            >
                {blockedReason}
            </Alert>
        );
    }

    function submit(event) {
        event.preventDefault();
        const keep = TERMS_BY_CONTRACT[contract] ?? [];
        form.transform((data) => {
            const sent = { ...data };
            ALL_TERMS.filter((term) => !keep.includes(term)).forEach((term) => delete sent[term]);
            return sent;
        });
        form.post('/borrower/campaigns', { preserveScroll: true });
    }

    const text = (name) => ({
        id: name,
        value: form.data[name],
        onChange: (e) => form.setData(name, e.target.value),
        error: form.errors[name],
    });
    const money = (name) => ({
        id: name,
        value: form.data[name],
        onValueChange: (amount) => form.setData(name, amount),
        error: form.errors[name],
    });
    const field = (contractType, name) => TERM_FIELDS[contractType][name];
    const errorCount = Object.keys(form.errors).length;

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            {errorCount > 0 && (
                <Alert tone="danger" role="alert" title="Your request was not submitted">
                    {errorCount === 1 ? '1 field needs' : `${errorCount} fields need`} attention. Each one says what to fix.
                </Alert>
            )}

            <Card title="Your request" description="Investors see this when your request is approved.">
                <div className="space-y-5">
                    <Input {...text('title')} label="Title" hint="A short name for the request, like “Second delivery van for Malé routes”." maxLength={150} />
                    <RadioCards
                        name="purpose"
                        legend="What is the financing for?"
                        options={purposes.map((purpose) => ({ ...purpose, icon: PURPOSE_ICONS[purpose.value] }))}
                        value={form.data.purpose}
                        onChange={(value) => form.setData('purpose', value)}
                        error={form.errors.purpose}
                    />
                    <Textarea {...text('description')} label="What the money will be used for" hint="At least 30 characters." rows={4} maxLength={5000} />
                    <Textarea
                        {...text('business_background')}
                        label="Business background"
                        optional
                        hint={isSme ? 'What the business does, how long it has run and how it earns.' : 'If the financing is for a business, say what it does.'}
                        rows={3}
                        maxLength={5000}
                    />
                </div>
            </Card>

            <Card title="Amount and repayment">
                <div className="grid gap-5 @bp-sm/shell:grid-cols-2">
                    <MoneyInput
                        {...money('amount_requested')}
                        label={contract === MURABAHAH ? 'Asset cost' : 'Amount needed'}
                        hint={<>From <Money value={limits.minAmount} decimals={0} /> to <Money value={limits.maxAmount} decimals={0} />.</>}
                    />
                    <Select
                        id="tenure_months"
                        label="Tenure"
                        hint="How many months you need to repay."
                        placeholder="Choose a tenure"
                        options={tenures}
                        value={form.data.tenure_months}
                        onChange={(value) => form.setData('tenure_months', value)}
                        error={form.errors.tenure_months}
                    />
                </div>
            </Card>

            <Card
                title="Contract"
                description={
                    <>
                        Choose how investors are paid. <Term definition={DEFINITIONS[MURABAHAH]}>Murabahah</Term> and{' '}
                        <Term definition={DEFINITIONS[MUDARABAH]}>Mudarabah</Term> are Shariah-compliant.
                    </>
                }
            >
                <div className="space-y-5">
                    <ContractTypePicker
                        value={contract}
                        onChange={(value) => form.setData('contract_type', value)}
                        error={form.errors.contract_type}
                        unavailable={unavailableContracts}
                        shariahOnly={Boolean(conventionalNote)}
                    />

                    {conventionalNote && (
                        <Alert tone="info" role="note">
                            {conventionalNote}
                        </Alert>
                    )}

                    {/* PB-32: why a Shariah contract is switched off for this borrower (one line per reason). */}
                    {[...new Set(Object.values(unavailableContracts))].map((reason) => (
                        <Alert key={reason} tone="info" role="note">
                            {reason}
                        </Alert>
                    ))}

                    {contract === CONVENTIONAL && (
                        <PercentInput
                            id="interest_rate_percent"
                            label={field(CONVENTIONAL, 'interest_rate_percent').label}
                            hint={fillLimits(field(CONVENTIONAL, 'interest_rate_percent').hint, limits)}
                            value={form.data.interest_rate_percent}
                            onChange={(value) => form.setData('interest_rate_percent', value)}
                            error={form.errors.interest_rate_percent}
                            className="max-w-xs"
                        />
                    )}

                    {contract === MURABAHAH && (
                        <div className="grid gap-5 @bp-sm/shell:grid-cols-2">
                            <Input {...text('asset_description')} label={field(MURABAHAH, 'asset_description').label} hint={field(MURABAHAH, 'asset_description').hint} maxLength={255} className="@bp-sm/shell:col-span-2" />
                            <MoneyInput {...money('markup_amount')} label={field(MURABAHAH, 'markup_amount').label} hint={field(MURABAHAH, 'markup_amount').hint} />
                            <DescriptionList
                                columns={2}
                                items={[[field(MURABAHAH, 'sale_price').label, <Money key="price" value={(form.data.amount_requested ?? 0) + (form.data.markup_amount ?? 0)} />]]}
                            />
                        </div>
                    )}

                    {contract === MUDARABAH && (
                        <div className="grid gap-5 @bp-sm/shell:grid-cols-2">
                            <PercentInput
                                id="investor_profit_share_percent"
                                label={field(MUDARABAH, 'investor_profit_share_percent').label}
                                hint={fillLimits(field(MUDARABAH, 'investor_profit_share_percent').hint, limits)}
                                value={form.data.investor_profit_share_percent}
                                onChange={(value) => form.setData('investor_profit_share_percent', value)}
                                error={form.errors.investor_profit_share_percent}
                            />
                            <DescriptionList
                                columns={2}
                                items={[[field(MUDARABAH, 'business_share').label, profitKept(form.data.investor_profit_share_percent), true]]}
                            />
                        </div>
                    )}

                    {isShariahContract(contract) && <ShariahDisclaimer />}
                </div>
            </Card>

            {/* PB-58: the verified financial profile, read-only. It is copied into the request when it
                is submitted, so the request is scored on these figures. */}
            <Card
                title="Your finances"
                description="From your verified financial profile. They are saved with this request. Investors don’t see your income figures."
                actions={
                    <TextLink variant="action" href={financesUrl}>
                        Update in Update KYC
                    </TextLink>
                }
            >
                <div className="space-y-5">
                    <DescriptionList items={finances.map((row) => [row.label, row.value, row.mono])} />
                    <DescriptionList items={creditHistory.map((row) => [row.label, row.value, row.mono])} />
                    {/* PB-17, PB-26: what investors see, and that they never see the credit history answers. */}
                    <DisclosureNotice notice={investorDisclosure} />
                    <p className="max-w-prose text-small text-ink-muted">
                        {/* PB-67: an SME's grade comes from the business-loan model, not from these figures. */}
                        {isSme
                            ? 'A change is checked by an administrator first. Until then these verified figures are the ones used. The administrator sees them with your request; your business risk grade doesn’t use them.'
                            : 'A change is checked by an administrator first. Until then these verified figures are the ones used. Your commitments on this platform are worked out from your schedules and added for the risk assessment.'}
                    </p>
                </div>
            </Card>

            {/* PB-62: the verified business figures, read-only. The health check runs on them at submission. */}
            {isSme && (
                <Card
                    title="Your business"
                    description="From your verified business profile. Your business risk grade comes from the sector, years trading, number of employees and franchise answer, with this request’s amount. The business health check next to it runs on the figures, with your commitments on this platform and this request’s monthly payment. Investors see the check’s sentences, never these figures."
                    actions={
                        <TextLink variant="action" href={businessProfile.editUrl}>
                            Update in Update KYC
                        </TextLink>
                    }
                >
                    <DescriptionList items={businessProfile.rows} />
                </Card>
            )}

            {/* PB-69: the request uses the report on the account; replacing it is a KYC update. */}
            {creditReport && (
                <Card
                    title="MMA credit report"
                    description={`This request uses the report on your account, generated on ${formatDate(creditReport.generatedOn)}. A request needs one from the last 90 days.`}
                    actions={
                        <TextLink variant="action" href={creditReport.replaceUrl}>
                            Replace in Update KYC
                        </TextLink>
                    }
                >
                    <DocumentList documents={[creditReport.document]} />
                    {form.errors.credit_report && (
                        <Alert tone="danger" role="alert">
                            {form.errors.credit_report}
                        </Alert>
                    )}
                </Card>
            )}

            <Button type="submit" iconRight="arrow-right" loading={form.processing}>
                Submit request for review
            </Button>
        </form>
    );
}

/** "40.0%" for an investors' share of 60, or a dash while the share isn't a valid number. */
function profitKept(investorShare) {
    const share = toNumber(investorShare);
    return share === null || share <= 0 || share >= 100 ? null : formatPercent(100 - share);
}

CampaignCreate.layout = {
    title: 'New financing request',
    description: 'An administrator reviews every request before investors can see it.',
};
