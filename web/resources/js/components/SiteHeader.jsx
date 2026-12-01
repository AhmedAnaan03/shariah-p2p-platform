import { Link } from '@inertiajs/react';
import Wordmark from './Wordmark';
import { PLATFORM_NAME } from '../lib/brand';

/**
 * The bar at the top of a public page: the wordmark (home link) and the page's actions,
 * e.g. "Sign in" and "Create an account". Straight on the v2 canvas, like a portal page header.
 */
export default function SiteHeader({ actions }) {
    return (
        <header>
            <div className="mx-auto flex h-20 max-w-(--content-max) items-center justify-between gap-4 px-4 @bp-sm/shell:px-10">
                <Link href="/" aria-label={`${PLATFORM_NAME}, home`} className="rounded-sm">
                    <Wordmark />
                </Link>
                {actions && <div className="flex items-center gap-2">{actions}</div>}
            </div>
        </header>
    );
}
