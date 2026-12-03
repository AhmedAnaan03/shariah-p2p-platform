<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Services\WalletLedger;

/**
 * UAT tester accounts (PB-46), separate from the demo's characters so testers start clean:
 * verified, KYC current, no requests and no investments. Investors have MVR 50,000 to pledge.
 * One shared password, PASSWORD, listed in docs/uat/UAT-GUIDE.md and the README.
 *
 * The borrower testers' financial profiles differ on purpose, from strong to weak, so the same
 * UAT task ("apply and check your risk grade") shows different grades: with the v1.0.0 model a
 * MVR 20,000 personal Murabahah over 36 months gives roughly A, B, D and E in that order, and a
 * MVR 40,000 growth request gives the two SMEs B and E. The guide tells testers this is expected.
 */
final class Testers
{
    public const PASSWORD = 'Uat#2026';

    /** [email, name] */
    public const INVESTORS = [
        ['tester1@amanah.test', 'Aishath Ilma'],
        ['tester2@amanah.test', 'Mohamed Shamin'],
        ['tester3@amanah.test', 'Fathimath Sidhna'],
        ['tester4@amanah.test', 'Ahmed Rifau'],
    ];

    /** [email, name, address, finances [income, repayments, years, housing, open lines, late payments]] */
    public const BORROWERS = [
        ['borrower-tester1@amanah.test', 'Hussain Areef', 'hulhumale', [40_000, 1_000, 9, 'own_with_home_loan', 6, 0]],
        ['borrower-tester2@amanah.test', 'Mariyam Liusha', 'villimale', [30_000, 2_500, 5, 'own', 3, 0]],
        ['borrower-tester3@amanah.test', 'Ibrahim Nashid', 'addu', [22_000, 4_000, 3, 'rent', 2, 0]],
        ['borrower-tester4@amanah.test', 'Aminath Sajeela', 'fuvahmulah', [18_000, 5_500, 2, 'rent', 2, 2]],
    ];

    /** [email, name, address, finances, business] — both in sectors the Shariah rules allow. */
    public const SMES = [
        ['sme-tester1@amanah.test', 'Ali Fazeel', 'hulhumale', [85_000, 4_000, 8, 'own_with_home_loan', 5, 0],
            ['Lagoon Bites Cafe', 'SP-1201/2018', 'food_and_beverage', 8, 36_000, 950_000, 880_000, 2_500]],
        ['sme-tester2@amanah.test', 'Shiham Rasheed', 'eydhafushi', [40_000, 6_000, 3, 'rent', 2, 0],
            ['Baa Atoll Reef Fish', 'SP-1202/2023', 'fisheries', 3, 11_000, 290_000, 300_000, 4_000]],
    ];

    public const ADMIN = ['admin-tester@amanah.test', 'UAT Administrator'];

    /**
     * Created after the story, so their ids come last and their wallets hold nothing but the one
     * top-up, made now.
     */
    public static function create(Cast $cast): void
    {
        self::withPassword($cast->user('admin', self::ADMIN[1], self::ADMIN[0], 7, null));

        foreach (self::INVESTORS as [$email, $name]) {
            $user = self::withPassword($cast->user('investor', $name, $email, 7, 7));
            $cast->investorProfile($user, 'hulhumale', 7);
            $cast->documents($user, 7, null);
            app(WalletLedger::class)->topUp($user, 50_000_00);
        }

        foreach ([...self::BORROWERS, ...self::SMES] as $tester) {
            [$email, $name, $address, $finances] = $tester;
            $user = self::withPassword($cast->user('borrower', $name, $email, 7, 7));
            $cast->borrowerProfile($user, $address, $finances, $tester[4] ?? null);
            $cast->documents($user, 7, isset($tester[4]) ? 6 : null);
        }
    }

    private static function withPassword(User $user): User
    {
        $user->forceFill(['password' => self::PASSWORD])->save();

        return $user;
    }
}
