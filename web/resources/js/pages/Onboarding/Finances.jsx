import { useForm } from '@inertiajs/react';
import Card from '../../components/Card';
import DisclosureNotice from '../../components/DisclosureNotice';
import OnboardingFrame from '../../components/OnboardingFrame';
import { BusinessFiguresFields, CreditHistoryFields, FinanceFields } from '../../components/ProfileFields';
import { businessFormValues, signedBusinessFigures } from '../../lib/businessFigures';
import { toNumber } from '../../lib/format';

/**
 * The borrower's financial profile, an onboarding step (PB-58; on the financing request form
 * before). Declared once, checked by an administrator with the salary slip or financial
 * statement, and copied into each financing request when it is submitted.
 *
 * PB-62: an SME also gives its business figures here (on each request in PB-61), for the
 * business health check. Like every step it locks once the account is verified; after that
 * the borrower changes it in Update KYC, as a reviewed update, and the account stays verified.
 */
export default function OnboardingFinances({ wizard, finances, isSme, housing, employmentYears, investorDisclosure }) {
    const form = useForm({
        ...finances,
        monthly_income: toNumber(finances.monthly_income),
        monthly_debt_repayments: toNumber(finances.monthly_debt_repayments),
        ...(isSme ? businessFormValues(finances) : {}),
    });

    function submit(event) {
        event.preventDefault();
        form.transform((data) => (isSme ? signedBusinessFigures(data) : data));
        form.put('/borrower/onboarding/finances', { preserveScroll: true });
    }

    return (
        <OnboardingFrame wizard={wizard} onSubmit={submit} processing={form.processing}>
            <Card title="Your finances" description="Used to assess your financing requests fairly. Investors don’t see these figures.">
                <FinanceFields form={form} isSme={isSme} housing={housing} employmentYears={employmentYears} disabled={wizard.locked} />
            </Card>

            {isSme && (
                <Card title="Your business’s figures" description="Used for your business risk grade and the business health check shown next to it. Investors see the grade and the check’s sentences, never these figures.">
                    <BusinessFiguresFields form={form} disabled={wizard.locked} />
                </Card>
            )}

            <Card
                title="Your credit history"
                description="Answer from your MMA Credit Information System report. An administrator checks your answers against the report you attach to a financing request."
            >
                <div className="space-y-5">
                    <CreditHistoryFields form={form} disabled={wizard.locked} />
                    {/* PB-17, PB-26: what investors see, and that they never see these answers. */}
                    <DisclosureNotice notice={investorDisclosure} />
                </div>
            </Card>
        </OnboardingFrame>
    );
}

OnboardingFinances.layout = {
    title: 'Set up your account',
    description: 'A few steps, saved as you go. You can come back and finish later.',
};
