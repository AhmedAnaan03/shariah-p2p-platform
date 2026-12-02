import Alert from '../Alert';
import Card from '../Card';
import Icon from '../Icon';
import OnboardingStepper from '../OnboardingStepper';
import ProgressBar from '../ProgressBar';
import StatCard from '../StatCard';
import { useLanding } from './LandingContext';
import Reveal, { SectionHeading } from './Reveal';

/** The investor vignette's example figure (PB-64): fixed, the same in every mode and on every render. */
export const EARNED_SAMPLE = 18412.75;

/**
 * "Who it's for" (PB-64): one glass column for investors and one for businesses, each with a
 * small vignette of two real product tiles and four plain points. The investor's tile is named
 * by mode ("Interest earned" or "Profit earned"). The vignettes are one image each to assistive
 * technology, with an "Example tiles" text alternative, and their tiles are inert.
 */
export default function Audiences() {
    const { copy } = useLanding();
    const audiences = copy.audiences;

    return (
        <section aria-labelledby="lp-audiences-title" className="lp-section relative">
            <div className="mx-auto w-full max-w-310 px-8 max-md:px-5">
                <SectionHeading id="lp-audiences-title" eyebrow={audiences.eyebrow} title={audiences.title} />

                <div className="mt-20 grid grid-cols-2 gap-7 max-md:mt-12 max-md:grid-cols-1">
                    <Column words={audiences.investors} vignette={<InvestorVignette words={audiences.investors.vignette} />} />
                    <Column words={audiences.businesses} vignette={<BusinessVignette words={audiences.businesses.vignette} />} delay={0.06} />
                </div>
            </div>
        </section>
    );
}

function Column({ words, vignette, delay = 0 }) {
    return (
        <Reveal data-flood delay={delay} className="lp-glass p-12 max-md:p-7">
            <div role="img" aria-label={words.vignetteLabel} className="lp-vignette">
                <div className="lp-vignette__glow" />
                {vignette}
            </div>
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
        </>
    );
}
