import { kycNotice } from '../lib/kyc';
import { Banner } from './Alert';
import Button from './Button';

/**
 * The periodic KYC review banner on every portal page (PB-62): a warning in the 14 days before
 * the due date and a danger alert once it is overdue, each with a link to Update KYC. Not shown
 * on the Update KYC pages themselves, which show the review's state in full.
 */
export default function KycReviewNotice({ kyc, url = '' }) {
    const notice = kycNotice(kyc);
    if (!notice || url.split('?')[0].startsWith(kyc.url.replace(/^https?:\/\/[^/]+/, ''))) {
        return null;
    }

    return (
        <Banner
            tone={notice.tone}
            role="note"
            title={notice.title}
            action={
                <Button href={kyc.url} variant="secondary" size="sm" iconLeft="identification-card">
                    Go to Update KYC
                </Button>
            }
        >
            {notice.body}
        </Banner>
    );
}
