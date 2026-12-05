import { TEXT, kycCardLine } from '../lib/dashboard';
import { kycStatus } from '../lib/kyc';
import Badge from './Badge';
import Card from './Card';
import TextLink from './TextLink';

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
export default function KycReviewCard({ kyc, fill = false, className = '' }) {
    if (!kyc) {
        return null;
    }
    const status = kycStatus(kyc);

    return (
        // `fill` (PB-65): as tall as the row, with the link at the bottom so the card never looks half empty.
        <Card title={TEXT.kyc.title} fill={fill} className={className}>
            <div className="flex flex-1 flex-col gap-4">
                <div className="flex flex-wrap items-center gap-3">
                    <Badge tone={status.tone} icon={ICONS[status.tone]}>
                        {status.badge}
                    </Badge>
                    <p className="text-body text-ink-muted">{kycCardLine(kyc)}</p>
                </div>
                <div className="mt-auto">
                    <TextLink variant="action" href={kyc.url}>
                        {TEXT.kyc.action}
                    </TextLink>
                </div>
            </div>
        </Card>
    );
}
