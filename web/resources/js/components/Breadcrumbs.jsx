import { Link } from '@inertiajs/react';
import Icon from './Icon';

/**
 * Where this page sits (component-api.d.ts, Breadcrumbs; PB-54). The page header shows it above the
 * page title. Each item but the last is a link; the last is the current page.
 *
 *   <Breadcrumbs items={[{ label: 'Campaign review', href: '/admin/campaigns/7?return_to=...' }, { label: 'Ibrahim Waheed' }]} />
 *
 * Links use the back look (TextLink variant="back", REDESIGN-4) without its chevron, since the
 * caret separators already point the way.
 *
 * The first link goes to the page the user came from (the page's `back` prop from
 * App\Support\ReturnUrl), so it returns there with its filters, not to a fixed parent.
 */
export default function Breadcrumbs({ items }) {
    return (
        <nav aria-label="Breadcrumb">
            <ol className="flex min-w-0 items-center gap-1 text-small text-ink-muted">
                {items.map((item, index) => {
                    const last = index === items.length - 1;

                    return (
                        <li key={`${item.label}-${index}`} className="flex min-w-0 items-center gap-1">
                            {index > 0 && <Icon name="caret-right" size={16} className="shrink-0 text-ink-muted" />}
                            {last || !item.href ? (
                                <span aria-current={last ? 'page' : undefined} className="truncate">
                                    {item.label}
                                </span>
                            ) : (
                                <Link href={item.href} className="truncate rounded-xs text-ink-muted transition-colors duration-(--duration-fast) ease-out hover:text-ink focus-visible:text-ink">
                                    {item.label}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
