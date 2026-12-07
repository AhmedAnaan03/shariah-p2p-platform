import Badge from './Badge';

const ICONS = { review: 'warning', checking: 'clock', clear: 'check-circle', none: 'minus' };

/**
 * PB-69: a credit report's check status in a review queue: "Manual review needed",
 * "No manual review needed", "Checking", or no checked report. Always a word and an icon, never
 * colour alone. `report` comes from CreditReportPresenter::forQueue().
 *
 *   <CreditReportBadge report={{ status: 'review', label: 'Manual review needed', tone: 'warning' }} />
 */
export default function CreditReportBadge({ report, size = 'sm' }) {
    if (!report) {
        return null;
    }

    return (
        <Badge tone={report.tone} icon={ICONS[report.status] ?? 'minus'} size={size}>
            {report.label}
        </Badge>
    );
}
