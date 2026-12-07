import { useForm } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Card from '../../components/Card';
import DisclosureNotice from '../../components/DisclosureNotice';
import DocumentSlot from '../../components/DocumentSlot';
import { AddressFields, BusinessDetailsFields, BusinessFiguresFields, CreditHistoryFields, FinanceFields, PersonalFields } from '../../components/ProfileFields';
import TextLink from '../../components/TextLink';
import { businessFormValues, signedBusinessFigures } from '../../lib/businessFigures';
import { toNumber } from '../../lib/format';

const MONEY = ['monthly_income', 'monthly_debt_repayments'];

/**
 * Change one section of a verified account's details (PB-62): the onboarding fields, sent as
 * a KYC update for an administrator to check. The form starts from what the user has already
 * proposed, if anything, so editing again continues the same update. Documents upload one slot
 * at a time; a new document waits with the update, and the verified one stays in force.
 */
export default function KycEdit({ section, title, portal, isSme, values, pendingFields, saveUrl, backUrl, backLabel, ...options }) {
    return (
        <>
            <TextLink href={backUrl} variant="back">
                {backLabel}
            </TextLink>

            <Alert tone="info" role="note" title="Changes are checked before they take effect">
                An administrator checks what you change against your documents. Until then your verified details stay in force, and nothing you already have on the platform is affected.
                {section === 'details' && ' A new phone number is the exception: it is saved straight away.'}
            </Alert>

            {section === 'documents' ? (
                <Documents slots={options.slots} uploadUrl={options.uploadUrl} maxBytes={options.maxBytes} tooLargeMessage={options.tooLargeMessage} />
            ) : (
                <SectionForm section={section} title={title} isSme={isSme} values={values} pendingFields={pendingFields} saveUrl={saveUrl} backUrl={backUrl} options={options} />
            )}
        </>
    );
}

function SectionForm({ section, title, isSme, values, pendingFields, saveUrl, backUrl, options }) {
    const { investorDisclosure } = options;
    const form = useForm(initialValues(section, values));
    const waiting = pendingFields.some((field) => field in values);

    function submit(event) {
        event.preventDefault();
        form.transform((data) => (section === 'business' ? signedBusinessFigures(data) : data));
        form.put(saveUrl, { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            {waiting && (
                <Alert tone="warning" role="note" title="Some of these changes are already waiting for review">
                    The form shows them as you sent them. Saving again updates the same request; changing a value back to your verified one takes it out.
                </Alert>
            )}

            <Card title={title}>
                <div className="space-y-6">
                    {section === 'details' && (
                        <>
                            <PersonalFields form={form} latestBirthDate={options.latestBirthDate} />
                            {isSme && <BusinessDetailsFields form={form} sectors={options.sectors} />}
                        </>
                    )}
                    {section === 'address' && <AddressFields form={form} atolls={options.atolls} />}
                    {section === 'finances' && (
                        <>
                            <FinanceFields form={form} isSme={isSme} housing={options.housing} employmentYears={options.employmentYears} />
                            <CreditHistoryFields form={form} />
                            {/* PB-17, PB-26: what investors see, and that they never see these answers. */}
                            <DisclosureNotice notice={investorDisclosure} />
                        </>
                    )}
                    {section === 'business' && <BusinessFiguresFields form={form} />}
                </div>
            </Card>

            <div className="flex flex-wrap gap-3">
                <Button type="submit" iconRight="arrow-right" loading={form.processing}>
                    Send for review
                </Button>
                <Button href={backUrl} variant="ghost">
                    Cancel
                </Button>
            </div>
        </form>
    );
}

function Documents({ slots, uploadUrl, maxBytes, tooLargeMessage }) {
    return (
        <ul className="space-y-4" aria-label="Document slots">
            {slots.map((slot) => (
                <DocumentSlot key={slot.type} slot={slot} uploadUrl={uploadUrl} maxBytes={maxBytes} tooLargeMessage={tooLargeMessage} />
            ))}
        </ul>
    );
}

function initialValues(section, values) {
    if (section === 'business') {
        return businessFormValues(values);
    }
    const initial = { ...values };
    MONEY.forEach((name) => {
        if (name in initial) initial[name] = toNumber(initial[name]);
    });
    return initial;
}

KycEdit.layout = (props) => ({
    title: props.title,
    breadcrumbs: [{ label: 'Update KYC', href: `/${props.portal}/kyc` }, { label: props.title }],
});
