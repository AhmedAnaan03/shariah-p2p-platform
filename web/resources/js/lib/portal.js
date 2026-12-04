import { usePage } from '@inertiajs/react';

/**
 * ACCOUNTS-1: the signed-in user's portal prefix, `individual`, `borrower` (an SME) or `admin`,
 * for links to the pages every portal has (home, wallet, cash flow, Update KYC). The financing
 * pages stay under /borrower and the investing pages under /investor whoever opens them.
 *
 *   const portal = usePortal();   <TextLink href={`/${portal}/wallet`}>
 */
export function usePortal() {
    return usePage().props.auth?.user?.portal ?? 'borrower';
}
