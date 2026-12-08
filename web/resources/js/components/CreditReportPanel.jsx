import { router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Alert from './Alert';
import Badge from './Badge';
import Button from './Button';
import Card from './Card';
import DaysPastDueStrip from './DaysPastDueStrip';
import DescriptionList from './DescriptionList';

const STATUS_ICONS = { success: 'check-circle', warning: 'warning', neutral: 'clock' };

/**
 * PB-69: the credit report on an administrator's review page: whether it needs manual review,
 * each automatic check with what it compared, a compact summary of the report and the 24-month
 * payment history, and Open PDF / Re-run checks. `report` comes from CreditReportPresenter.
 *
 *   <CreditReportPanel report={creditReport} reloadOnly={['creditReport']} />
 *
 * While the checks are running the panel asks the server again every 5 seconds (only its own
 * prop), and stops once they finish. Nothing here approves anything: the administrator decides.
 */
export default function CreditReportPanel({ report, reloadOnly = ['creditReport'] }) {
    const checking = report?.status === 'checking';
    const { start, stop } = usePoll(5000, { only: reloadOnly }, { autoStart: false });
    const [rerunning, setRerunning] = useState(false);

    useEffect(() => {
        if (checking) {
            start();
        } else {
            stop();
        }
        return stop;
    }, [checking]); // eslint-disable-line react-hooks/exhaustive-deps

    if (!report) {
        return null;
    }

    function rerun() {
        router.post(report.recheckUrl, {}, { preserveScroll: true, onFinish: () => setRerunning(false), onStart: () => setRerunning(true) });
    }

    const summary = report.summary;

    return (
        <Card
            title="Credit report"
            titleAs="h3"
            description={report.disclaimer}
            actions={
                <Badge tone={report.tone} icon={STATUS_ICONS[report.tone]} role="status">
                    {report.label}
                </Badge>
            }
            footer={
                <div className="flex flex-wrap gap-3">
                    <Button href={report.document.url} external target="_blank" rel="noopener" variant="secondary" size="sm" iconLeft="file-pdf">
                        Open PDF<span className="sr-only"> (opens in a new tab)</span>
                    </Button>
                    {report.recheckUrl && (
                        <Button variant="ghost" size="sm" iconLeft="arrows-clockwise" onClick={rerun} loading={rerunning} disabled={checking}>
                            Re-run checks
                        </Button>
                    )}
                </div>
            }
        >
            <div className="space-y-5">
                {report.notChecked && <Alert tone="info">{report.notChecked}</Alert>}
                {checking && <p className="text-small text-ink-muted">The report is being read. This panel updates when the checks finish.</p>}

                {report.checks.length > 0 && (
                    <ul aria-label="Automatic checks">
                        {report.checks.map((check) => (
                            <li key={check.key} className="list-row flex flex-col gap-2 py-3 @bp-sm/shell:flex-row @bp-sm/shell:items-start @bp-sm/shell:gap-4">
                                <Badge tone={check.passed ? 'success' : 'warning'} icon={check.passed ? 'check-circle' : 'warning'} size="sm" className="w-24 justify-center">
                                    {check.passed ? 'Pass' : 'Check'}
                                </Badge>
                                <div className="min-w-0">
                                    <p className="text-small-strong text-ink">{check.label}</p>
                                    <p className="max-w-prose text-small text-ink-muted">{check.detail}</p>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {summary && (
                    <div className="space-y-5">
                        <DescriptionList
                            items={[
                                ['Report number', summary.reportNumber, true],
                                ['Generated', summary.generatedOn, true],
                                ['Open facilities', String(summary.openFacilities), true],
                                ['Total instalments', `${summary.totalInstalments} a month`, true],
                            ]}
                        />
                        <DaysPastDueStrip months={summary.months} />
                    </div>
                )}
            </div>
        </Card>
    );
}
