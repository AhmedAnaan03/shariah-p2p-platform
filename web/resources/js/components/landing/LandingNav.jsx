import { REGISTER_INVESTOR } from '../../landing/copy';
import Button from '../Button';
import ThemeToggle from '../ThemeToggle';
import { useLanding } from './LandingContext';

/**
 * The landing page's floating header (PB-64): the name, the section links, the theme toggle and
 * the call to action. A guest sees "Sign in" and "Start investing"; a signed-in user sees "Go to
 * dashboard" (their own portal) instead. On phones the section links and "Start investing" fold
 * away (the hero's buttons are right below), leaving the toggle and "Sign in".
 *
 * `onSection(hash)` loads the sections below the fold first if they aren't yet (they are a lazy
 * chunk), then scrolls to the anchor.
 */
export default function LandingNav({ onSection }) {
    const { copy, dashboardUrl } = useLanding();
    const nav = copy.nav;

    function follow(event, href) {
        if (!onSection) return;
        event.preventDefault();
        onSection(href);
    }

    return (
        <header className="sticky top-4 z-20 flex justify-center px-4 pt-4 max-md:top-2 max-md:px-2 max-md:pt-2">
            <nav aria-label={nav.label} data-flood className="lp-nav flex w-full max-w-270 items-center gap-2 py-2 pr-2 pl-5.5">
                <a href="#top" aria-label={nav.home} className="lp-logo mr-auto" onClick={(event) => follow(event, '#top')}>
                    amanah<span>.</span>
                </a>
                <ul className="mr-2 flex gap-1 max-md:hidden" role="list">
                    {nav.links.map((link) => (
                        <li key={link.href}>
                            <a href={link.href} className="lp-nav__link inline-flex" onClick={(event) => follow(event, link.href)}>
                                {link.label}
                            </a>
                        </li>
                    ))}
                </ul>
                <ThemeToggle />
                {dashboardUrl ? (
                    <Button href={dashboardUrl} size="sm" iconRight="arrow-right">
                        {nav.dashboard}
                    </Button>
                ) : (
                    <>
                        <Button href="/login" variant="ghost" size="sm">
                            {nav.signIn}
                        </Button>
                        <span className="max-md:hidden">
                            <Button href={REGISTER_INVESTOR} size="sm">
                                {nav.startInvesting}
                            </Button>
                        </span>
                    </>
                )}
            </nav>
        </header>
    );
}
