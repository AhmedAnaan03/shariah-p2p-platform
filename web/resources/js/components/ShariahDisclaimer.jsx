import Alert from './Alert';
import { SHARIAH_DISCLAIMER } from '../lib/contracts';

/**
 * PB-33: the one way to say that the platform's Shariah compliance is rule-based and not a formal
 * Shariah certification. Every page that shows a Murabahah or Mudarabah (with ShariahBadge or a
 * contract choice) carries it: the request form, and the borrower's and the investor's campaign
 * pages. The legal documents and Settings say the same in their own sentences.
 *
 *   {isShariahContract(campaign.contract_type) && <ShariahDisclaimer />}
 */
export default function ShariahDisclaimer() {
    return (
        <Alert tone="info" role="note">
            {SHARIAH_DISCLAIMER}
        </Alert>
    );
}
