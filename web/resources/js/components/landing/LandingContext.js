import { createContext, useContext } from 'react';
import { copyFor } from '../../landing/copy';

/**
 * What every landing section needs (PB-64): the mode, its copy, whether motion is reduced, the
 * signed-in user's portal (null for a guest), and the risk model's measured figures from the
 * committed reports (ModelReports: `gradeBands`, `factorWeights`; null if unavailable). One provider in pages/Landing.jsx; tests render
 * a section inside their own provider to try each mode and reduced motion.
 */
export const LandingContext = createContext({
    mode: 'conventional',
    copy: copyFor('conventional'),
    reduced: false,
    dashboardUrl: null,
    gradeBands: null,
    factorWeights: null,
});

export function useLanding() {
    return useContext(LandingContext);
}

/** The value for the provider. */
export function landingValue({ mode = 'conventional', reduced = false, dashboardUrl = null, gradeBands = null, factorWeights = null } = {}) {
    return { mode, copy: copyFor(mode), reduced: Boolean(reduced), dashboardUrl, gradeBands, factorWeights };
}
