<?php

namespace App\Support\Search;

use App\Models\User;

/**
 * The pages and actions the global search offers (PB-71): what the portal's rail and account menu
 * link to (resources/js/components/navigation.js, PageHeader's account menu), each only for a
 * user whose routes let them open it:
 *
 *   - the investing pages (/investor/...) are behind capability:invest, the financing pages
 *     (/borrower/campaigns...) behind capability:borrow;
 *   - "Start investing" and "Apply for financing" are for an Individual with that side off
 *     (once it is on, those pages just redirect);
 *   - Update KYC once verified, Account setup before (KycController::unlessVerified).
 *
 * The first QUICK_LINKS of a portal's list are the quick links the empty palette shows.
 */
final class SearchPages
{
    public const QUICK_LINKS = 6;

    /**
     * The pages matching $text, or the quick links for an empty $text.
     *
     * @return list<array<string, mixed>>
     */
    public static function find(User $user, string $text, int $limit): array
    {
        $needle = mb_strtolower(trim($text));
        $pages = self::for($user);
        if ($needle === '') {
            $pages = array_slice($pages, 0, self::QUICK_LINKS);
        } else {
            $pages = array_values(array_filter($pages, fn (array $page) => str_contains(mb_strtolower($page['title'].' '.$page['keywords']), $needle)));
        }

        return array_map(fn (array $page) => SearchResult::make(GlobalSearch::PAGES, null, 'Page', $page['title'], $page['detail'], $page['url']), array_slice($pages, 0, $limit));
    }

    /**
     * Every page this user can open, main pages first.
     *
     * @return list<array{title: string, detail: string, url: string, keywords: string}>
     */
    public static function for(User $user): array
    {
        if ($user->isAdmin()) {
            return [
                self::page('Overview', 'The platform at a glance', '/admin', 'dashboard home'),
                self::page('Verifications', 'Accounts waiting for review', '/admin/verifications', 'kyc applicants queue'),
                self::page('Campaigns', 'Requests and campaigns', '/admin/campaigns', 'financing requests review'),
                self::page('Users', 'Every account', '/admin/users', 'people accounts suspend'),
                self::page('Payments', 'Late instalments and reports', '/admin/payments', 'repayments oversight'),
                self::page('Audit log', 'Everything that happened', '/admin/audit-log', 'history entries'),
                self::page('KYC updates', 'Changes to verified details', '/admin/kyc-updates', 'kyc review'),
                self::page('Business reports', 'Mudarabah period reports', '/admin/reports', 'mudarabah reports'),
                self::page('Shariah rules', 'Contracts and sectors allowed', '/admin/shariah-rules', 'shariah screening sectors'),
                self::page('Settings', 'Your account settings', '/admin/settings', 'password theme preferences'),
            ];
        }

        $portal = $user->portalPrefix();
        $individual = $user->isIndividual();
        $verified = $user->status === 'verified';

        return array_values(array_filter([
            self::page('Overview', 'Your dashboard', "/{$portal}", 'dashboard home'),
            $user->canInvest() ? self::page('Marketplace', 'Campaigns open for pledges', '/investor/campaigns', 'invest campaigns browse') : null,
            self::page('Wallet', 'Your balance and transactions', "/{$portal}/wallet", 'money top-up withdraw balance'),
            $user->canBorrow() ? self::page('Financing requests', 'Your requests and campaigns', '/borrower/campaigns', 'financing borrow requests') : null,
            $user->canInvest() ? self::page('Investments', 'Campaigns you pledged to', '/investor/investments', 'pledges portfolio') : null,
            self::page('Cash flow', 'Money in and out by day', "/{$portal}/cash-flow", 'calendar schedule'),
            $verified
                ? self::page('Update KYC', 'Your verified details', "/{$portal}/kyc", 'kyc profile documents details')
                : self::page('Account setup', 'Finish verifying your account', "/{$portal}/onboarding", 'kyc profile documents verification'),
            $individual ? self::page('History', 'All your activity', '/individual/history', 'activity') : null,
            $user->canBorrow() ? self::page('New financing request', 'Ask for financing', '/borrower/campaigns/create', 'apply borrow request') : null,
            $individual && ! $user->canInvest() ? self::page('Start investing', 'Switch investing on', '/individual/start-investing', 'invest') : null,
            $individual && ! $user->canBorrow() ? self::page('Apply for financing', 'Switch borrowing on', '/individual/apply-for-financing', 'borrow financing') : null,
            self::page('Settings', 'Your account settings', "/{$portal}/settings", 'password theme notifications preferences'),
            self::page('Shariah mode', 'Show only Shariah contracts', "/{$portal}/settings#shariah_mode", 'murabahah mudarabah islamic'),
            self::page('Terms of Use', 'The platform’s terms', '/terms', 'legal terms'),
            self::page('Privacy Policy', 'How your data is used', '/privacy', 'legal privacy data'),
            self::page('Risk Disclosure', 'The risks of this platform', '/risk-disclosure', 'legal risk'),
        ]));
    }

    /** @return array{title: string, detail: string, url: string, keywords: string} */
    private static function page(string $title, string $detail, string $url, string $keywords): array
    {
        return ['title' => $title, 'detail' => $detail, 'url' => $url, 'keywords' => $keywords];
    }
}
