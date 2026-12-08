import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

// The page's Inertia hooks, replaced so it renders to a string.
vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ url: '/register', props: {} }),
    useForm: (initial) => ({ data: initial, errors: {}, processing: false, setData: () => {}, post: () => {}, reset: () => {} }),
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const { default: Register } = await import('./Register');

describe('Registration: the documents agreed to', () => {
    it('TC-70-18 shows each document with its own version', () => {
        const html = renderToStaticMarkup(
            <Register
                accountTypes={[{ value: 'individual', label: 'Individual', description: 'For a person.', icon: 'user' }]}
                latestBirthDate="2008-12-09"
                legal={[
                    { slug: 'terms', title: 'Terms of Use', url: '/terms', version: '3.4' },
                    { slug: 'privacy', title: 'Privacy Policy', url: '/privacy', version: '5.6' },
                ]}
            />,
        );
        const text = html.replace(/<[^>]+>/g, '').replaceAll(' (opens in a new tab)', '');

        expect(text).toContain('Read the Terms of Use (version 3.4) and the Privacy Policy (version 5.6).');
    });
});
