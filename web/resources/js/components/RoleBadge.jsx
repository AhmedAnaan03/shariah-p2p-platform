import Badge from './Badge';

const ROLES = {
    // ACCOUNTS-1: account types.
    individual: ['user', 'Individual'],
    sme: ['storefront', 'SME'],
    admin: ['shield-check', 'Administrator'],
    // The sides an Individual can switch on.
    investor: ['hand-coins', 'Investor'],
    borrower: ['briefcase', 'Borrower'],
};

/**
 * A person's account type (or a side of an Individual's account), with its icon. Neutral, so it
 * never reads as a status. The prop keeps its name from before account types.
 *
 *   <RoleBadge role="individual" />
 */
export default function RoleBadge({ role, size = 'md' }) {
    const [icon, label] = ROLES[role] ?? ['user', role];

    return (
        <Badge tone="neutral" icon={icon} size={size}>
            {label}
        </Badge>
    );
}
