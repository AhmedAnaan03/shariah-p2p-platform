// Geist Variable (OFL), the only family in design system v2. Figures use its tabular numerals.
import '@fontsource-variable/geist';

import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import AppRoot from './components/AppRoot';
import AuthLayout from './components/AuthLayout';
import PortalLayout from './components/PortalLayout';
import { PLATFORM_NAME } from './lib/brand';

// The platform's name (lib/brand.js), after every page title: "Marketplace - Amanah P2P".
const appName = PLATFORM_NAME;

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),

    // Laravel sends a page name such as 'Welcome'; load resources/js/pages/Welcome.jsx. Page
    // tests (*.test.jsx, PB-32) sit beside their pages and must never be bundled: they import Vitest.
    resolve: (name) => {
        const pages = import.meta.glob(['./pages/**/*.jsx', '!./pages/**/*.test.jsx'], { eager: true });
        return pages[`./pages/${name}.jsx`];
    },

    // Persistent layouts: Inertia keeps these mounted from one page to the next and only swaps
    // the page inside, so the app shell never re-renders from scratch or animates on a page
    // change (PB-51). AppRoot is outermost on every page (mode, tooltips, toasts). A page passes
    // its title to the layout with `Page.layout = { title: '...' }`.
    layout: (name) => {
        if (name.startsWith('Auth/')) {
            return [AppRoot, AuthLayout];
        }
        if (name === 'Welcome' || name.startsWith('Dev/')) {
            return AppRoot;
        }
        return [AppRoot, PortalLayout];
    },

    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },

    progress: {
        // The mode's strong accent, so the bar turns green in Shariah mode with everything else.
        color: 'var(--accent-strong)',
    },
});
