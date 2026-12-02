import Alert from '../Alert';
import Card from '../Card';
import Icon from '../Icon';
import OnboardingStepper from '../OnboardingStepper';
import ProgressBar from '../ProgressBar';
import RiskGrade from '../RiskGrade';
import StatCard from '../StatCard';
import StatusBadge from '../StatusBadge';
import { useLanding } from './LandingContext';
import Reveal, { SectionHeading } from './Reveal';

/** The investor vignette's sample figure (PB-64): an illustration, captioned as one. */
export const EARNED_SAMPLE = 18412.75;

/**
 * "Who it's for" (PB-64): one glass column for investors and one for businesses, each with a
 * small vignette of real product tiles (sample data, captioned) and four plain points. The
 * vignettes are one image each to assistive technology and their tiles are inert.
 */
export default function Audiences() {
    const { copy } = useLanding();
    const audiences = copy.audiences;

    return (
        <section aria-labelledby="lp-audiences-title" className="relative py-38 max-md:py-26">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-audiences-title" eyebrow={audiences.eyebrow} title={audiences.title} />

                <div className="mt-20 grid grid-cols-2 gap-7 max-md:mt-12 max-md:grid-cols-1">
                    <Column words={audiences.investors} caption={audiences.caption} vignette={<InvestorVignette words={audiences.investors.vignette} />} />
                    <Column
                        words={audiences.businesses}
                        caption={audiences.caption}
                        vignette={<BusinessVignette words={audiences.businesses.vignette} />}
                        delay={0.06}
                    />
                </div>
            </div>
        </section>
    );
}

function Column({ words, caption, vignette, delay = 0 }) {
    return (
        <Reveal data-flood delay={delay} className="lp-glass p-12 max-md:p-7">
            <div role="img" aria-label={caption} className="lp-vignette">
                <div className="lp-vignette__glow" />
                {vignette}
            </div>
            <p className="lp-caption -mt-3 mb-6">{caption}</p>
            <h3 className="text-title-lg">{words.title}</h3>
            <p className="mt-2 mb-8 text-body-lg text-ink-muted">{words.lead}</p>
            <ul role="list" className="lp-list grid">
                {words.items.map((item) => (
                    <li key={item.icon} className="grid grid-cols-[44px_1fr] gap-4 py-5">
                        <span className="lp-icon-chip" aria-hidden="true">
                            <Icon name={item.icon} size={20} />
                        </span>
                        <span>
                            <b className="block text-body-lg font-semibold">{item.title}</b>
                            {item.body && <span className="text-body text-ink-muted">{item.body}</span>}
                        </span>
                    </li>
                ))}
            </ul>
        </Reveal>
    );
}

function InvestorVignette({ words }) {
    return (
        <>
            <div className="lp-vignette__a" inert>
                <StatCard label={words.earned} value={EARNED_SAMPLE} format="money" />
            </div>
            <div className="lp-vignette__b" inert>
                <Card title={words.campaign} titleAs="p" description={words.campaignSub}>
                    <ProgressBar value={100} label={words.funded} tone="success" showValue />
                </Card>
            </div>
            <div className="lp-vignette__c" inert>
                <StatusBadge status="funded" />
            </div>
        </>
    );
}

function BusinessVignette({ words }) {
    return (
        <>
            <div className="lp-vignette__a" inert>
                <Card title={words.application} titleAs="p">
                    <OnboardingStepper orientation="vertical" steps={words.steps.map((title, i) => ({ title, done: i < 2 }))} />
                </Card>
            </div>
            <div className="lp-vignette__b" inert>
                <Alert tone="success" title={words.fundedTitle}>
                    {words.fundedBody}
                </Alert>
            </div>
            <div className="lp-vignette__c" inert>
                <RiskGrade grade="B" />
            </div>
        </>
    );
}
