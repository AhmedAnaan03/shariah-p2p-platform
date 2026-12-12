import { Head, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { Banner } from './Alert';
import Breadcrumbs from './Breadcrumbs';
import Button from './Button';
import KycReviewNotice from './KycReviewNotice';
import { useShariahSwitch } from './ModeSwitch';
import NavRail from './NavRail';
import { navigationFor } from './navigation';
import PageHeader from './PageHeader';
import PageTransition from './PageTransition';
import { useToasts } from './Toast';
import ThemeToggle from './ThemeToggle';
import { useRail } from '../lib/rail';

/**
 * The app shell for every portal page (design system v2, AppShell; README, "Layout"): the
 * floating NavRail on the left, then the content column with the PageHeader on the canvas and
 * the page's tiles below it. One per role, through the role's navigation.
 *
 * Set for portal pages in app.jsx, so Inertia keeps it mounted between pages: the rail and the
 * header never re-render from scratch, only the content inside PageTransition changes. A page
 * gives it its title (and an optional `description`, shown under the title) through
 * `Page.layout = { title: '...' }`, or a function of the page props for a dynamic title. A detail
 * page also passes `breadcrumbs` (PB-54), built from its `back` prop.
 *
 * The shell is a container (`@container/shell`): it responds to its own width, so it works in a
 * phone browser, a tablet, a desktop window or a split view.
 *   - 768 px and up: the 88 px rail, sticky, 32 px from the content; page padding 24 / 40 px.
 *   - Below 768 px: the rail becomes a bottom bar over the content, page padding 16 px, and
 *     112 px of room at the bottom so the bar never covers the last tile.
 */
export default function PortalLayout({ title, description, breadcrumbs, children }) {
    const page = usePage();
    const user = page.props.auth?.user;
    // PB-65: the bell's recent notifications (NotificationFeed).
    const notifications = page.props.notifications;
    const navigation = navigationFor(user?.portal, page.url, { verified: user?.status === 'verified' });
    const shariahSwitch = useShariahSwitch();
    // Links the bottom bar has no room for (all groups after the first, and any item marked
    // `bar: false`) go in the account menu.
    const extraItems = navigation.groups.flatMap((group, index) => group.items.filter((item) => index > 0 || item.bar === false));

    useFlashToasts();
    // PB-65: the rail expanded or collapsed (lib/rail.js), with the "[" shortcut.
    const rail = useRail();

    return (
        <>
            <Head title={title} />
            <a
                href="#main"
                className="sr-only rounded-pill bg-surface px-4 py-2 text-small-strong text-ink shadow-float focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-(--z-tooltip)"
            >
                Skip to content
            </a>

            <div className="@container/shell min-h-dvh">
                <div className="grid min-h-dvh grid-cols-1 content-start px-4 pt-4 pb-28 @bp-md/shell:grid-cols-[auto_minmax(0,1fr)] @bp-md/shell:gap-8 @bp-md/shell:pt-6 @bp-md/shell:pr-10 @bp-md/shell:pb-10 @bp-md/shell:pl-6">
                    <div className="z-(--z-nav) @bp-md/shell:sticky @bp-md/shell:top-6 @bp-md/shell:h-(--rail-height) @bp-md/shell:self-start">
                        <NavRail
                            portal={navigation.portal}
                            groups={navigation.groups}
                            expanded={rail.expanded}
                            onToggle={rail.toggle}
                            footer={(expanded) =>
                                expanded ? (
                                    // PB-65: expanded, the theme switch shows its label too.
                                    <span className="flex items-center justify-between gap-3 px-5">
                                        <span aria-hidden="true" className="text-body text-ink-muted">
                                            Theme
                                        </span>
                                        <ThemeToggle />
                                    </span>
                                ) : (
                                    <ThemeToggle vertical />
                                )
                            }
                        />
                    </div>

                    <div className="min-w-0">
                        <div className="mx-auto w-full max-w-(--content-max)">
                            <PageHeader
                                title={title}
                                subtitle={description}
                                breadcrumb={breadcrumbs && <Breadcrumbs items={breadcrumbs} />}
                                modeSwitch={shariahSwitch}
                                user={user}
                                notifications={notifications}
                                extraItems={extraItems}
                            />

                            <main id="main" tabIndex={-1} className="outline-none">
                                <PageTransition>
                                    <div className="space-y-6">
                                        <AccountStatusNotice user={user} />
                                        {/* PB-62: the periodic KYC review, due soon or overdue. */}
                                        <KycReviewNotice kyc={user?.kyc} url={page.url} />
                                        {children}
                                    </div>
                                </PageTransition>
                            </main>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

/**
 * Shows the message the server flashed with ->with('status', '...') as a success toast, and one
 * flashed with ->with('notice', '...') as an information toast that stays a little longer (PB-31:
 * why a campaign page sent the investor back to the marketplace), once per response. The flash object is new on every full response and kept as-is on a partial reload,
 * so a background poll never shows an old message again.
 */
function useFlashToasts() {
    const { flash } = usePage().props;
    const { push } = useToasts();

    useEffect(() => {
        if (flash?.status) {
            push({ tone: 'success', title: flash.status });
        }
        if (flash?.notice) {
            push({ tone: 'info', title: flash.notice, duration: 8000 });
        }
    }, [flash, push]);
}

/**
 * A standing notice when the account is rejected or suspended: both block everything and ask the
 * user to act. "Pending verification" is not shown here (PB-57): each page it affects says so
 * itself (the onboarding review step, financing requests, the marketplace).
 */
function AccountStatusNotice({ user }) {
    if (user?.status === 'rejected') {
        return (
            <Banner tone="danger" role="note" title="Your verification was not approved">
                <p>Reason: {user.status_reason}</p>
                <p>Fix what the administrator asked for in account setup, then submit your account again from its last step.</p>
            </Banner>
        );
    }

    if (user?.status === 'suspended') {
        return (
            <Banner tone="danger" role="note" title="Your account is suspended">
                {user.status_reason}
            </Banner>
        );
    }

    // PB-69: a date of birth under 18 restricts the account; an older account adds its date of
    // birth; a borrower without a credit report uploads one. Prompts, not errors.
    if (user?.age_restricted) {
        return (
            <Banner tone="danger" role="note" title="Your account is restricted">
                The date of birth on your account is under 18, so you can’t pledge or submit financing requests. An administrator will contact you.
            </Banner>
        );
    }

    if (user?.needs_date_of_birth) {
        return (
            <Banner
                tone="warning"
                role="note"
                title="Add your date of birth"
                action={
                    <Button href="/account/date-of-birth" variant="secondary" size="sm" iconLeft="calendar-blank">
                        Add your date of birth
                    </Button>
                }
            >
                We now ask every account for a date of birth. Until you add it, you can’t pledge or submit financing requests.
            </Banner>
        );
    }

    if (user?.needs_credit_report) {
        return (
            <Banner
                tone="warning"
                role="note"
                title="Upload required"
                action={
                    <Button href={`/${user.portal}/kyc/documents`} variant="secondary" size="sm" iconLeft="upload-simple">
                        Upload your credit report
                    </Button>
                }
            >
                Every borrower now keeps an MMA credit report on their account. Upload yours in Update KYC before you submit a financing request.
            </Banner>
        );
    }

    return null;
}
