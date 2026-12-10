// Geist Variable (OFL), the only family in design system v2. Figures use its tabular numerals.
import '@fontsource-variable/geist';

import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import AppRoot from './components/AppRoot';
import AuthLayout from './components/AuthLayout';
import PortalLayout from './components/PortalLayout';
import { PLATFORM_NAME } from './lib/brand';
import { CSP_NONCE } from './lib/cspNonce';

// The platform's name (lib/brand.js), after every page title: "Marketplace - Amanah P2P".
const appName = PLATFORM_NAME;

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),

    // Laravel sends a page name such as 'Auth/Login'; load resources/js/pages/Auth/Login.jsx. Page
    // tests (*.test.jsx, PB-32) sit beside their pages and must never be bundled: they import Vitest.
    // The public landing page (PB-64) is the one lazy page: its own chunk, fetched only on `/`, so
    // the portals' bundle doesn't carry it. Every other page stays in the main bundle.
    resolve: (name) => {
        const pages = import.meta.glob(['./pages/**/*.jsx', '!./pages/**/*.test.jsx', '!./pages/Landing.jsx'], { eager: true });
        const lazyPages = import.meta.glob('./pages/Landing.jsx');
        const path = `./pages/${name}.jsx`;
        return pages[path] ?? lazyPages[path]?.();
    },

    // Persistent layouts: Inertia keeps these mounted from one page to the next and only swaps
    // the page inside, so the app shell never re-renders from scratch or animates on a page
    // change (PB-51). AppRoot is outermost on every page (mode, tooltips, toasts). A page passes
    // its title to the layout with `Page.layout = { title: '...' }`.
    layout: (name, page) => {
        // The error pages: inside the portal for someone signed in, the sign-in frame otherwise.
        if (name === 'ErrorPage') {
            return page.props.auth?.user ? [AppRoot, PortalLayout] : [AppRoot, AuthLayout];
        }
        if (name.startsWith('Auth/')) {
            return [AppRoot, AuthLayout];
        }
        if (name === 'Landing' || name.startsWith('Dev/') || name.startsWith('Legal/')) {
            return AppRoot;
        }
        return [AppRoot, PortalLayout];
    },

    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },

    // PB-44: the progress bar's <style> element carries the page's CSP nonce (lib/cspNonce.js).
    nonce: CSP_NONCE,

    progress: {
        // The mode's strong accent, so the bar turns green in Shariah mode with everything else.
        color: 'var(--accent-strong)',
    },
});
