<?php

namespace App\Support;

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
    /** The financing states that stop an Individual applying now (the others leave the button). */
    private const BORROW_NOTICES = [FinancingGate::NOT_VERIFIED, FinancingGate::VERIFICATION_PENDING, FinancingGate::APPLICATION_PENDING, FinancingGate::KYC_CHANGE_PENDING];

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
    public static function props(User $user, string $side, bool $screen = false): array
    {
        $text = self::TEXT[$side];
        $notice = self::notice($user, $side);
        // fix/financing-gate: after a rejected application the card says so, with the reason, and
        // its button applies again. On the screen shown in place of a financing page ($screen), it
        // starts by saying borrowing isn't switched on; the Overview tile keeps the invitation.
        $block = $side === AccountType::BORROW && ! $user->canBorrow() ? FinancingGate::check($user) : null;
        $state = $block['state'] ?? null;
        $named = $state === FinancingGate::APPLICATION_REJECTED || ($screen && $state === FinancingGate::BORROWING_OFF);

        return [
            'side' => $side,
            'title' => $text['title'],
            'description' => $named ? $block['message'] : $text['description'],
            'actionLabel' => $named ? $block['action']['label'] : $text['action'],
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
        // fix/financing-gate: the financing side's reasons come from FinancingGate, so this
        // screen, the request list and the new-request page name the same step.
        if ($side === AccountType::BORROW) {
            $block = $user->canBorrow() ? null : FinancingGate::check($user);
            if ($block === null || ! in_array($block['state'], self::BORROW_NOTICES, true)) {
                return null;
            }

            return ['tone' => 'info', 'message' => $block['message'], 'linkLabel' => $block['action']['label'], 'linkUrl' => $block['action']['href']];
        }

        if ($user->status !== 'verified') {
            return [
                'tone' => 'info',
                'message' => 'Finish account setup first. An administrator checks your identity before you can start investing.',
                'linkLabel' => 'Go to account setup',
                'linkUrl' => route('individual.onboarding'),
            ];
        }

        return null;
    }
}
