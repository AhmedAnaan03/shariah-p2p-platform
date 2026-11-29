import Badge from './Badge';

// Each result is a word and an icon as well as a colour, so it never relies on colour alone.
const RESULTS = {
    pass: { tone: 'success', icon: 'check-circle', label: 'Pass' },
    warning: { tone: 'warning', icon: 'warning', label: 'Warning' },
    flag: { tone: 'danger', icon: 'warning-circle', label: 'Flag' },
};

/**
 * The business health check on an SME request (PB-61): "Business health (rules): 4 of 6 checks
 * passed", then one row per check with its result and plain sentence. Rule-based and separate
 * from the model's grade, which RiskGradeCard shows beside it.
 *
 *   <HealthCheckList label="Business health (rules)" summary="4 of 6 checks passed" checks={health.checks} />
 */
export default function HealthCheckList({ label, summary, description, checks = [] }) {
    return (
        <section className="space-y-4" aria-label={`${label}: ${summary}`}>
            <div className="space-y-1">
                <h3 className="text-h4 text-text">
                    {label}: {summary}
                </h3>
                {description && <p className="max-w-prose text-body-sm text-text-muted">{description}</p>}
            </div>
            <ul className="divide-y divide-border-subtle">
                {checks.map((check) => {
                    const result = RESULTS[check.result] ?? RESULTS.warning;
                    return (
                        <li key={check.key} className="flex flex-col gap-2 py-3 first:pt-0 last:pb-0 @bp-sm/shell:flex-row @bp-sm/shell:items-start @bp-sm/shell:gap-4">
                            <Badge tone={result.tone} icon={result.icon} size="sm" className="w-24 justify-center">
                                {result.label}
                            </Badge>
                            <div className="min-w-0">
                                <p className="text-label text-text">{check.label}</p>
                                <p className="max-w-prose text-body-sm text-text-secondary">{check.sentence}</p>
                            </div>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
