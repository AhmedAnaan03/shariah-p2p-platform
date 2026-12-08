import { useForm } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Card from '../../components/Card';
import DisclosureNotice from '../../components/DisclosureNotice';
import FileDropzone from '../../components/FileDropzone';
import { CreditHistoryFields, FinanceFields } from '../../components/ProfileFields';
import { toNumber } from '../../lib/format';
import { missingUploads, uploadIds } from '../../lib/uploads';

/**
 * ACCOUNTS-1, "Apply for financing": an Individual's financial profile (the fields of PB-58's
 * finance step) and their salary slips, sent together as one financing application. An
 * administrator checks them in the KYC updates queue; borrowing switches on when they approve
 * it, because these figures feed the risk score and the credit decision.
 *
 * PB-69: each file uploads as soon as it is chosen (FileDropzone); the form sends their ids, and
 * only the files in the slots when it is sent count (the credit report is checked then).
 */
export default function ApplyForFinancing({ finances, salarySlip, creditReport, housing, employmentYears, investorDisclosure, submitUrl, maxBytes, tooLargeMessage }) {
    const form = useForm({
        ...finances,
        monthly_income: toNumber(finances.monthly_income),
        monthly_debt_repayments: toNumber(finances.monthly_debt_repayments),
        salary_slip: null,
        credit_report: null,
    });

    const required = { salary_slip: 'Upload your salary slips for the last 3 months.', credit_report: 'Upload your MMA credit report.' };

    function submit(event) {
        event.preventDefault();
        // A required slot still empty: say so under it and go there, rather than send the form.
        if (missingUploads(form, required)) return;
        form.transform((data) => ({ ...data, ...uploadIds(data, Object.keys(required)) }));
        form.post(submitUrl, { preserveScroll: true });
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

            {/* On desktop the credit history sits beside the two uploads, stacked. In one column the
                source order is the order on screen, so Tab and screen readers follow it at any width. */}
            <div className="grid items-start gap-6 @bp-lg/shell:grid-cols-2">
                <Card
                    title="Your credit history"
                    description="Answer from your MMA Credit Information System report. Your answers are checked against your MMA credit report."
                >
                    <div className="space-y-5">
                        <CreditHistoryFields form={form} />
                        {/* PB-17, PB-26: what investors see, and that they never see these answers. */}
                        <DisclosureNotice notice={investorDisclosure} />
                    </div>
                </Card>

                {/* Each card says what to upload; the boxes hold only the types and size, so they match. */}
                <div className="min-w-0 space-y-6">
                    <Card title={salarySlip.label} description={`${salarySlip.description} An administrator checks your monthly income against it.`}>
                        <FileDropzone
                            id="salary_slip"
                            label={salarySlip.label}
                            documentName="salary slips"
                            purpose="salary_slip"
                            hint="PDF, JPG or PNG, 5 MB or smaller."
                            accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                            maxBytes={maxBytes}
                            tooLargeMessage={tooLargeMessage}
                            value={form.data.salary_slip}
                            onChange={(file) => {
                                form.setData('salary_slip', file);
                                form.clearErrors('salary_slip');
                            }}
                            error={form.errors.salary_slip}
                            required
                        />
                    </Card>

                    {/* PB-69: required. Read automatically and compared with your details; an administrator decides. */}
                    <Card title={creditReport.label} description={`${creditReport.description} Your financing requests use it, so you don’t upload it each time.`}>
                        <FileDropzone
                            id="credit_report"
                            label={creditReport.label}
                            documentName="credit report"
                            purpose="credit_report"
                            hint="PDF only, 5 MB or smaller."
                            accept=".pdf,application/pdf"
                            wrongTypeMessage="Upload your credit report as the PDF from the MMA Credit Information System, not a photo."
                            maxBytes={maxBytes}
                            tooLargeMessage={tooLargeMessage}
                            value={form.data.credit_report}
                            onChange={(file) => {
                                form.setData('credit_report', file);
                                form.clearErrors('credit_report');
                            }}
                            error={form.errors.credit_report}
                            required
                        />
                    </Card>
                </div>
            </div>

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
