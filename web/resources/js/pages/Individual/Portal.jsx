import { usePage } from '@inertiajs/react';
import Card from '../../components/Card';
import KycReviewCard from '../../components/KycReviewCard';
import OnboardingStepper from '../../components/OnboardingStepper';
import SectionHeading from '../../components/SectionHeading';
import SideStartCard from '../../components/SideStartCard';
import StatCard, { StatGrid } from '../../components/StatCard';
import TextLink from '../../components/TextLink';
import UpcomingCashFlow from '../../components/UpcomingCashFlow';
import { setupSteps } from '../../lib/onboarding';

/**
 * ACCOUNTS-1: an Individual's home. Until the account is verified, the account setup steps
 * (identity only). Then one section per side, "Investing" and "Borrowing": the side's key figures
 * once it is switched on (InvestorDashboard, BorrowerDashboard), or a single "Start investing" /
 * "Apply for financing" tile while it is off. Below them the upcoming cash flow in both
 * directions and the KYC review.
 *
 * (ACCOUNTS-2 builds the full dashboard composition on this.)
 */
export default function IndividualPortal({ onboarding, investing, borrowing, start, cashFlow }) {
    const { auth } = usePage().props;
    const { url } = usePage();

    if (auth.user.status !== 'verified') {
        return (
            <Card title="Get verified" description="Set up your account with your details, address and ID. Once an administrator has verified it, you can start investing, apply for financing, or both.">
                <OnboardingStepper steps={setupSteps(onboarding, auth.user.status)} orientation="vertical" />
            </Card>
        );
    }

    return (
        <div className="space-y-8">
            <section aria-labelledby="investing-heading" className="space-y-4">
                <SectionHeading
                    as="h2"
                    id="investing-heading"
                    title="Investing"
                    actions={investing && <TextLink variant="action" href="/investor/investments">View your investments</TextLink>}
                />
                {investing ? (
                    <StatGrid>
                        <StatCard label="Invested" value={investing.stats.invested} format="money" icon="hand-coins" />
                        <StatCard label="Capital still out" value={investing.stats.capitalOut} format="money" icon="arrows-clockwise" />
                        <StatCard label="Returns received" value={investing.stats.returnsReceived} format="money" icon="trend-up" />
                        <StatCard label="Wallet balance" value={investing.stats.walletBalance} format="money" icon="wallet" action={<TextLink variant="action" href="/individual/wallet">Go to wallet</TextLink>} />
                    </StatGrid>
                ) : (
                    <SideStartCard start={start.invest} titleAs="h3" />
                )}
            </section>

            <section aria-labelledby="borrowing-heading" className="space-y-4">
                <SectionHeading
                    as="h2"
                    id="borrowing-heading"
                    title="Borrowing"
                    actions={borrowing && <TextLink variant="action" href="/borrower/campaigns">View your financing requests</TextLink>}
                />
                {borrowing ? (
                    <StatGrid>
                        <StatCard label={borrowing.stats.next?.cardLabel ?? 'Next payment due'} value={borrowing.stats.next?.amount ?? null} format="money" icon="calendar-blank" />
                        <StatCard label="Amount outstanding" value={borrowing.stats.hasFunded ? borrowing.stats.outstanding : null} format="money" icon="scales">
                            {borrowing.stats.outstandingNote}
                        </StatCard>
                        {/* "—" until a payment is due: 0 would read as none made on time. */}
                        <StatCard label="Payments made on time" value={borrowing.stats.paymentsDue === 0 ? null : borrowing.stats.paidOnTime} icon="check-circle">
                            {borrowing.stats.onTimeNote}
                        </StatCard>
                    </StatGrid>
                ) : (
                    <SideStartCard start={start.borrow} titleAs="h3" />
                )}
            </section>

            <div className="grid gap-6 @bp-lg/shell:grid-cols-2">
                <UpcomingCashFlow items={cashFlow} href="/individual/cash-flow" returnTo={url} />
                <KycReviewCard kyc={auth.user.kyc} />
            </div>
        </div>
    );
}

IndividualPortal.layout = { title: 'Overview' };
