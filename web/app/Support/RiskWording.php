<?php

namespace App\Support;

/**
 * The wording around a risk grade for each contract (PB-26).
 *
 * The model's phrase map (risk-service/ml/phrases.py, saved inside each model version) is
 * written for a loan: "repayment period", "late payments", "existing repayments". That is
 * right for a conventional or Murabahah request, where the borrower owes fixed payments. In a
 * Mudarabah the investors are capital partners and the business owes no fixed repayment
 * (docs/decisions.md, 26 Nov 2026), so the same factors are reworded around the owner and the
 * capital: "financing period", "payment history", "capital return".
 *
 * The rewording happens here, at display time, rather than in the model's phrase map: the
 * model doesn't know or care about contract types, and the phrase map stays exactly as the
 * model version shipped it. Every string a Mudarabah page can show goes through
 * forMudarabah(), and a test runs every string in the committed model's phrase map through it
 * and checks for the banned words.
 */
final class RiskWording
{
    /**
     * Words a Mudarabah's risk wording must never use: they describe a debt, or a fixed return.
     */
    public const MUDARABAH_BANNED = ['owed', 'owe ', 'instalment', 'late', 'repay', 'default', 'interest', 'guarantee'];

    /**
     * Words no Shariah-mode page may use (CLAUDE.md).
     */
    public const SHARIAH_BANNED = ['interest', 'guarantee'];

    /**
     * Whole sentences and labels from the v1.0.0 phrase map that speak of repaying a debt, and
     * what a Mudarabah says instead. Exact matches, so a new model version's wording is never
     * rewritten by accident: anything not listed only has "borrower" changed to "owner", and
     * the test fails if that leaves a banned word.
     */
    private const MUDARABAH = [
        // term_months
        'Repayment period' => 'Financing period',
        'How long the borrower has to repay.' => 'How long the capital is invested for.',
        'The repayment period is long, which leaves more time for things to go wrong.' => 'The financing period is long, which leaves more time for things to go wrong.',
        'The repayment period is short, so there is less time for the borrower\'s position to change.' => 'The financing period is short, so there is less time for the owner\'s position to change.',
        // purpose_group
        'Financing for this purpose was repaid less often in the training data.' => 'Financing for this purpose ran into difficulty more often in the training data.',
        'Financing for this purpose was repaid more often in the training data.' => 'Financing for this purpose ran into difficulty less often in the training data.',
        // repayment_burden
        'Repayment against monthly income' => 'Capital return against monthly income',
        'The monthly repayment compared with the borrower\'s monthly income.' => 'The planned monthly capital return compared with the owner\'s monthly income.',
        'The monthly repayment takes a large share of the borrower\'s monthly income.' => 'The planned monthly capital return is a large share of the owner\'s monthly income.',
        'The monthly repayment takes a small share of the borrower\'s monthly income.' => 'The planned monthly capital return is a small share of the owner\'s monthly income.',
        // dti
        'Existing repayments' => 'Existing financing',
        'The borrower already spends a large share of their income on existing repayments.' => 'The owner already spends a large share of their income on other financing.',
        'The borrower spends little of their income on existing repayments.' => 'The owner spends little of their income on other financing.',
        // home_ownership
        'Borrowers in this housing situation repaid less often in the training data.' => 'Owners in this housing situation ran into difficulty more often in the training data.',
        'Borrowers in this housing situation repaid more often in the training data.' => 'Owners in this housing situation ran into difficulty less often in the training data.',
        // delinq_2yrs: "late" describes a missed fixed payment, so it becomes "payment history".
        'Late payments, past 2 years' => 'Payment history',
        'How many times the borrower was 30 or more days late in the past two years.' => 'How many times the owner fell 30 or more days behind on other financing in the past two years.',
        'The borrower has been 30 or more days late on a repayment in the past two years.' => 'The owner has fallen 30 or more days behind on other financing in the past two years.',
        'The borrower has no repayment 30 or more days late in the past two years.' => 'The owner has not fallen 30 or more days behind on other financing in the past two years.',
    ];

    public static function forMudarabah(string $text): string
    {
        if (isset(self::MUDARABAH[$text])) {
            return self::MUDARABAH[$text];
        }

        return strtr($text, ['Borrowers' => 'Owners', 'borrowers' => 'owners', 'The borrower' => 'The owner', 'the borrower' => 'the owner']);
    }

    /**
     * A label or sentence as a request with this contract should show it.
     */
    public static function for(string $text, bool $mudarabah): string
    {
        return $mudarabah ? self::forMudarabah($text) : $text;
    }

    /**
     * The banned words that occur in $text, for the wording tests.
     *
     * @param  list<string>  $banned
     * @return list<string>
     */
    public static function bannedWordsIn(string $text, array $banned): array
    {
        $lower = mb_strtolower($text);

        return array_values(array_filter($banned, fn (string $word) => str_contains($lower, $word)));
    }
}
