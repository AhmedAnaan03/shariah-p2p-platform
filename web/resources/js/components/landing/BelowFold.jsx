import Audiences from './Audiences';
import { Closing, Faq, LandingFooter } from './Closing';
import ContractDeck from './ContractDeck';
import HowItWorks from './HowItWorks';
import ModeSection from './ModeSection';
import RiskSection from './RiskSection';
import TrustTiles from './TrustTiles';

/**
 * Every landing section below the hero (PB-64; "Two modes" first since PB-67), in one lazily
 * loaded chunk: pages/Landing.jsx imports this module with React.lazy, prefetches it as soon as
 * the browser is idle, and loads it at once when a section link is followed. The footer is exported separately so it can sit
 * outside <main> as the page's contentinfo landmark (same chunk).
 */
export default function BelowFold({ onModeChange }) {
    return (
        <>
            <ModeSection onModeChange={onModeChange} />
            <HowItWorks />
            <ContractDeck onModeChange={onModeChange} />
            <RiskSection />
            <Audiences />
            <TrustTiles />
            <Faq />
            <Closing />
        </>
    );
}

export { LandingFooter };
