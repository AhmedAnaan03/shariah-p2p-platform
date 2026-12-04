<?php

namespace App\Support;

use App\Models\KycUpdate;
use App\Models\User;

/**
 * ACCOUNTS-1: what an Individual sees where a side they haven't switched on would be: the
 * "Start investing" or "Apply for financing" screen (the capability middleware renders it on
 * the side's pages) and the matching dashboard tile.
 *
 * Investing switches on at once (the risk acknowledgement is self-declared suitability).
 * Borrowing waits for an administrator to check the finances, because they feed credit
 * decisions. Both need a verified identity first.
 */
final class SideStart
{
    public const TEXT = [
        AccountType::INVEST => [
            'title' => 'Start investing',
            'description' => 'Fund Maldivian businesses and people from your wallet. Read and accept the risks of investing, choose whether to see only Shariah contracts, and you can invest straight away.',
            'action' => 'Start investing',
        ],
        AccountType::BORROW => [
            'title' => 'Apply for financing',
            'description' => 'Raise financing for a personal need. Tell us about your income and commitments and upload your salary slips. An administrator checks them, usually within two working days, and then you can submit financing requests.',
            'action' => 'Apply for financing',
        ],
    ];

    /**
     * @return array{side: string, title: string, description: string, actionLabel: string, actionUrl: ?string, notice: ?array{tone: string, message: string, linkLabel: ?string, linkUrl: ?string}}
     */
    public static function props(User $user, string $side): array
    {
        $text = self::TEXT[$side];
        $notice = self::notice($user, $side);

        return [
            'side' => $side,
            'title' => $text['title'],
            'description' => $text['description'],
            'actionLabel' => $text['action'],
            'actionUrl' => $notice === null ? route($side === AccountType::INVEST ? 'individual.start-investing' : 'individual.apply-for-financing') : null,
            'notice' => $notice,
        ];
    }

    /**
     * Why the side can't be started yet, or null when it can.
     *
     * @return array{tone: string, message: string, linkLabel: ?string, linkUrl: ?string}|null
     */
    public static function notice(User $user, string $side): ?array
    {
        if ($user->status !== 'verified') {
            return [
                'tone' => 'info',
                'message' => $side === AccountType::INVEST
                    ? 'Finish account setup first. An administrator checks your identity before you can start investing.'
                    : 'Finish account setup first. An administrator checks your identity before you can apply for financing.',
                'linkLabel' => 'Go to account setup',
                'linkUrl' => route('individual.onboarding'),
            ];
        }

        if ($side === AccountType::BORROW && ($pending = $user->pendingKycUpdate) !== null) {
            return [
                'tone' => 'info',
                'message' => $pending->kind === KycUpdate::KIND_FINANCING
                    ? 'Your financing application is with an administrator. Borrowing switches on when they approve it, usually within two working days.'
                    : 'You have changes to your details waiting for an administrator. You can apply for financing once they are decided.',
                'linkLabel' => 'Go to Update KYC',
                'linkUrl' => route('individual.kyc.show'),
            ];
        }

        return null;
    }
}
