<?php

namespace Database\Seeders\Demo;

use App\Models\LegalAcceptance;
use App\Models\User;
use App\Services\WalletLedger;
use App\Support\Legal\LegalDocuments;

/**
 * UAT tester accounts (PB-46), separate from the demo's characters so testers start clean:
 * verified, KYC current, no requests and no investments. One shared password, PASSWORD, listed
 * in docs/uat/UAT-GUIDE.md and the README.
 *
 * ACCOUNTS-2: account types. Every person is an Individual account with the sides they test
 * switched on, plus SME accounts that only borrow:
 *  - BOTH: Individuals who invest and borrow (MVR 50,000 to pledge, finances on file), for the
 *    "you can't invest in your own request" task;
 *  - INVESTORS: Individuals who only invest (MVR 50,000 to pledge);
 *  - BORROWERS: Individuals who only borrow;
 *  - NEW: verified Individuals with neither side on yet, for the "Start investing" and "Apply
 *    for financing" tasks;
 *  - SMES: businesses, borrowing only.
 *
 * The borrower testers' financial profiles differ on purpose, from strong to weak, so the same
 * UAT task ("apply and check your risk grade") shows different grades: with the v1.0.0 model a
 * MVR 20,000 personal Murabahah over 36 months gives roughly A, B, D and E in that order. PB-67:
 * the SMEs are graded by the business-loan model; a MVR 40,000 growth request gives Lagoon Bites
 * Cafe B and Baa Atoll Reef Fish C, both "Indicative only" (the amount is below MVR 123,360, and
 * fisheries is a sector the model does not assess), and MVR 300,000 gives Lagoon Bites Cafe D
 * with no notice. The guide tells testers this is expected.
 */
final class Testers
{
    public const PASSWORD = 'Uat#2026';

    /** [email, name, address, finances [income, repayments, years, housing, open lines, late payments]] */
    public const BOTH = [
        ['tester1@amanah.test', 'Aishath Ilma', 'hulhumale', [35_000, 2_000, 6, 'own', 3, 0]],
        ['tester2@amanah.test', 'Mohamed Shamin', 'villimale', [26_000, 3_000, 4, 'rent', 2, 0]],
    ];

    /** [email, name] */
    public const INVESTORS = [
        ['tester3@amanah.test', 'Fathimath Sidhna'],
        ['tester4@amanah.test', 'Ahmed Rifau'],
    ];

    /** [email, name, address, finances] */
    public const BORROWERS = [
        ['borrower-tester1@amanah.test', 'Hussain Areef', 'hulhumale', [40_000, 1_000, 9, 'own_with_home_loan', 6, 0]],
        ['borrower-tester2@amanah.test', 'Mariyam Liusha', 'villimale', [30_000, 2_500, 5, 'own', 3, 0]],
        ['borrower-tester3@amanah.test', 'Ibrahim Nashid', 'addu', [22_000, 4_000, 3, 'rent', 2, 0]],
        ['borrower-tester4@amanah.test', 'Aminath Sajeela', 'fuvahmulah', [18_000, 5_500, 2, 'rent', 2, 2]],
    ];

    /** [email, name, address] */
    public const NEW = [
        ['individual-tester1@amanah.test', 'Hawwa Rishma', 'hulhumale'],
        ['individual-tester2@amanah.test', 'Ismail Shafeeq', 'male'],
    ];

    /** [email, name, address, finances, business (with employees and franchise, PB-67)] — both in sectors the Shariah rules allow. */
    public const SMES = [
        ['sme-tester1@amanah.test', 'Ali Fazeel', 'hulhumale', [85_000, 4_000, 8, 'own_with_home_loan', 5, 0],
            ['Lagoon Bites Cafe', 'SP-1201/2018', 'food_and_beverage', 8, 36_000, 950_000, 880_000, 2_500, 6, false]],
        ['sme-tester2@amanah.test', 'Shiham Rasheed', 'eydhafushi', [40_000, 6_000, 3, 'rent', 2, 0],
            ['Baa Atoll Reef Fish', 'SP-1202/2023', 'fisheries', 3, 11_000, 290_000, 300_000, 4_000, 2, false]],
    ];

    public const ADMIN = ['admin-tester@amanah.test', 'UAT Administrator'];

    /**
     * PB-67: an investor who accepted the Privacy Policy and Risk Disclosure at 1.0 only, so the
     * first page they open asks them to accept 1.1 (the "updated documents" UAT task). Every
     * other account has accepted the versions in force.
     */
    public const RETURNING = ['returning-tester@amanah.test', 'Shafiu Hameed'];

    /** What a tester can invest with. */
    public const TOP_UP_CENTS = 50_000_00;

    /**
     * Created after the story, so their ids come last and their wallets hold nothing but the one
     * top-up, made now.
     */
    public static function create(Cast $cast): void
    {
        self::withPassword($cast->user('admin', self::ADMIN[1], self::ADMIN[0], 7, null));

        foreach (self::BOTH as [$email, $name, $address, $finances]) {
            $user = self::withPassword($cast->user('investorAndBorrower', $name, $email, 7, 7));
            $cast->borrowerProfile($user, $address, $finances, null);
            $cast->investorProfile($user, $address, 7);
            $cast->documents($user, 7, null);
            app(WalletLedger::class)->topUp($user, self::TOP_UP_CENTS);
        }

        foreach (self::INVESTORS as [$email, $name]) {
            $user = self::withPassword($cast->user('investor', $name, $email, 7, 7));
            $cast->investorProfile($user, 'hulhumale', 7);
            $cast->documents($user, 7, null);
            app(WalletLedger::class)->topUp($user, self::TOP_UP_CENTS);
        }

        foreach ([...self::BORROWERS, ...self::SMES] as $tester) {
            [$email, $name, $address, $finances] = $tester;
            $user = self::withPassword($cast->user('borrower', $name, $email, 7, 7));
            $cast->borrowerProfile($user, $address, $finances, $tester[4] ?? null);
            $cast->documents($user, 7, isset($tester[4]) ? 6 : null);
        }

        foreach (self::NEW as [$email, $name, $address]) {
            $user = self::withPassword($cast->user('individual', $name, $email, 7, 7));
            $cast->identityProfile($user, $address);
            $cast->documents($user, 7, null);
        }
    }

    /**
     * The returning tester, created after every other account has had the documents in force
     * recorded (LegalAcceptances::backfill), with acceptances of the earlier versions only: the
     * Terms of Use as in force (still 1.0), the Privacy Policy and Risk Disclosure at 1.0.
     */
    public static function createReturning(Cast $cast): void
    {
        $user = self::withPassword($cast->user('investor', self::RETURNING[1], self::RETURNING[0], 7, 7));
        $cast->investorProfile($user, 'villimale', 7);
        $cast->documents($user, 7, null);
        app(WalletLedger::class)->topUp($user, self::TOP_UP_CENTS);

        $versions = [LegalDocuments::TERMS => LegalDocuments::version(LegalDocuments::TERMS), LegalDocuments::PRIVACY => '1.0', LegalDocuments::RISK => '1.0'];
        foreach ($versions as $slug => $version) {
            LegalAcceptance::create([
                'user_id' => $user->id, 'document' => $slug, 'version' => $version,
                'accepted_at' => $slug === LegalDocuments::RISK ? $user->investing_enabled_at : $user->created_at,
                'ip_address' => null, 'source' => $slug === LegalDocuments::RISK ? LegalAcceptance::SOURCE_START_INVESTING : LegalAcceptance::SOURCE_REGISTRATION,
            ]);
        }
    }

    private static function withPassword(User $user): User
    {
        $user->forceFill(['password' => self::PASSWORD])->save();

        return $user;
    }
}
