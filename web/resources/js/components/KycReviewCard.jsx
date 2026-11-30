import { TEXT, kycCardLine } from '../lib/dashboard';
import { kycStatus } from '../lib/kyc';
import Badge from './Badge';
import Button from './Button';
import Card from './Card';

const ICONS = { success: 'seal-check', warning: 'clock', danger: 'warning', info: 'magnifying-glass' };

/**
 * The periodic KYC review on a dashboard (PB-37, PB-38): a badge (Up to date, Due soon, Overdue
 * or Under review), the date and a link to Update KYC. Deliberately short: the portal banner
 * (KycReviewNotice) already carries the warning when the review is due soon or overdue, so this
 * card never repeats it.
 *
 *   <KycReviewCard kyc={auth.user.kyc} />
 *
 * `kyc` is the shared auth.user.kyc prop (KycReview::toArray); nothing shows when it is null
 * (an account the review doesn't apply to).
 */
export default function KycReviewCard({ kyc, className = '' }) {
    if (!kyc) {
        return null;
    }
    const status = kycStatus(kyc);

    return (
        <Card title={TEXT.kyc.title} className={className}>
            <div className="space-y-4">
                <div className="flex flex-wrap items-center gap-3">
                    <Badge tone={status.tone} icon={ICONS[status.tone]}>
                        {status.badge}
                    </Badge>
                    <p className="text-body text-text-secondary">{kycCardLine(kyc)}</p>
                </div>
                <Button href={kyc.url} variant="secondary" size="sm" iconLeft="identification-card">
                    {TEXT.kyc.action}
                </Button>
            </div>
        </Card>
    );
}
