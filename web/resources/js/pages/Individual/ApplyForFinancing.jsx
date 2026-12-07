import { useForm } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Card from '../../components/Card';
import DisclosureNotice from '../../components/DisclosureNotice';
import FileDropzone from '../../components/FileDropzone';
import { CreditHistoryFields, FinanceFields } from '../../components/ProfileFields';
import { toNumber } from '../../lib/format';

/**
 * ACCOUNTS-1, "Apply for financing": an Individual's financial profile (the fields of PB-58's
 * finance step) and their salary slips, sent together as one financing application. An
 * administrator checks them in the KYC updates queue; borrowing switches on when they approve
 * it, because these figures feed the risk score and the credit decision.
 */
export default function ApplyForFinancing({ finances, salarySlip, creditReport, housing, employmentYears, investorDisclosure, submitUrl, maxBytes, tooLargeMessage }) {
    const form = useForm({
        ...finances,
        monthly_income: toNumber(finances.monthly_income),
        monthly_debt_repayments: toNumber(finances.monthly_debt_repayments),
        salary_slip: null,
        credit_report: null,
    });

    function submit(event) {
        event.preventDefault();
        form.post(submitUrl, { forceFormData: true, preserveScroll: true });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            {form.errors.application && (
                <Alert tone="danger" role="alert">
                    {form.errors.application}
                </Alert>
            )}

            <Card title="Your finances" description="Used to assess your financing requests fairly. Investors don’t see these figures.">
                <FinanceFields form={form} isSme={false} housing={housing} employmentYears={employmentYears} />
            </Card>

            {/* ACCOUNTS-2: the full content width; on desktop the credit history sits beside the salary slip. */}
            <div className="grid items-start gap-6 @bp-lg/shell:grid-cols-2">
                <Card
                    title="Your credit history"
                    description="Answer from your MMA Credit Information System report. Your report is checked against these answers when you send it below."
                >
                    <div className="space-y-5">
                        <CreditHistoryFields form={form} />
                        {/* PB-17, PB-26: what investors see, and that they never see these answers. */}
                        <DisclosureNotice notice={investorDisclosure} />
                    </div>
                </Card>

                <Card title={salarySlip.label} description="An administrator checks your monthly income against it.">
                    <FileDropzone
                        id="salary_slip"
                        label={salarySlip.label}
                        hint={`${salarySlip.description} PDF, JPG or PNG, 5 MB or smaller.`}
                        accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                        maxBytes={maxBytes}
                        tooLargeMessage={tooLargeMessage}
                        progress={form.progress?.percentage}
                        onChange={(file) => form.setData('salary_slip', file)}
                        error={form.errors.salary_slip}
                    />
                </Card>
            </div>

            {/* PB-69: required. Read automatically and compared with your details; an administrator decides. */}
            <Card title={creditReport.label} description="Your financing requests use it, so you don’t upload it each time.">
                <FileDropzone
                    id="credit_report"
                    label={creditReport.label}
                    hint={`${creditReport.description} PDF only, 5 MB or smaller.`}
                    accept=".pdf,application/pdf"
                    maxBytes={maxBytes}
                    tooLargeMessage={tooLargeMessage}
                    progress={form.progress?.percentage}
                    onChange={(file) => form.setData('credit_report', file)}
                    error={form.errors.credit_report}
                />
            </Card>

            <Button type="submit" loading={form.processing} iconRight="arrow-right">
                Send my application
            </Button>
        </form>
    );
}

ApplyForFinancing.layout = {
    title: 'Apply for financing',
    description: 'Tell us about your finances. An administrator checks them, then you can submit financing requests.',
};
