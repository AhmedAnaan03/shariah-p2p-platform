import Logo from './Logo';

/**
 * The bar at the top of a public page: the logo, "a. Amanah P2P" (home link), and the page's actions,
 * e.g. "Sign in" and "Create an account". Straight on the v2 canvas, like a portal page header.
 */
export default function SiteHeader({ actions }) {
    return (
        <header>
            <div className="mx-auto flex h-20 max-w-(--content-max) items-center justify-between gap-4 px-4 @bp-sm/shell:px-10">
                <Logo wordmark />
                {actions && <div className="flex items-center gap-2">{actions}</div>}
            </div>
        </header>
    );
}
