<?php

namespace Database\Seeders\Demo;

use App\Models\LegalAcceptance;
use App\Models\User;
use App\Support\Legal\LegalDocuments;

/**
 * The UAT testers' accounts (PB-46, rewritten in PB-70), one shared password, listed in
 * docs/uat/UAT-LOGINS.md. Four testers can work at the same time: tester N uses only the accounts
 * whose email ends in N, and as the administrator decides only what those accounts sent.
 *
 *  - investorN: an Individual who only invests, with money to pledge and nothing invested yet;
 *  - borrowerN: an Individual who invests and borrows: financing completed, being repaid and live;
 *  - smeN: a business: financing completed, a Mudarabah whose next report is due, and a live
 *    request with MVR 3,000 left, which investorN funds;
 *  - newN: an Individual who has only registered, for account setup, uploads and applying;
 *  - returning: accepted only the earlier Privacy Policy and Risk Disclosure;
 *  - admin: an administrator.
 *
 * The accounts and their history are told on the Timeline with everyone else's (Story has their
 * requests). Their finances differ on purpose, so the four testers see different grades.
 */
final class Testers
{
    public const PASSWORD = 'Uat#2026';

    public const ADMIN = 'admin@amanah.test';

    public const RETURNING = 'returning@amanah.test';

    /** What an investor tester can invest with. */
    public const INVESTOR_MVR = 50_000;

    /** What is left to raise on each SME tester's live request. */
    public const LEFT_TO_FUND_MVR = 3_000;

    public const INVESTORS = [
        'investor1' => ['name' => 'Fathimath Sidhna', 'born' => '1992-04-11', 'address' => 'hulhumale'],
        'investor2' => ['name' => 'Ahmed Rifau', 'born' => '1987-02-07', 'address' => 'male'],
        'investor3' => ['name' => 'Hawwa Rishma', 'born' => '1981-07-14', 'address' => 'addu'],
        'investor4' => ['name' => 'Ismail Shafeeq', 'born' => '1979-06-18', 'address' => 'villimale'],
    ];

    /** 'finances' as in People::INDIVIDUALS. */
    public const BORROWERS = [
        'borrower1' => ['name' => 'Aishath Ilma', 'born' => '1990-05-14', 'address' => 'hulhumale', 'finances' => [35_000, 1_500, 8, 'own_with_home_loan', 4, 0]],
        'borrower2' => ['name' => 'Mohamed Shamin', 'born' => '1992-08-23', 'address' => 'villimale', 'finances' => [27_000, 2_500, 6, 'own', 3, 0]],
        'borrower3' => ['name' => 'Ibrahim Nashid', 'born' => '1994-03-09', 'address' => 'addu', 'finances' => [22_000, 2_500, 4, 'rent', 2, 0]],
        'borrower4' => ['name' => 'Aminath Sajeela', 'born' => '1996-10-18', 'address' => 'fuvahmulah', 'finances' => [18_000, 2_200, 3, 'rent', 2, 0]],
    ];

    /** 'owner' and 'business' as in People::SMES. All in sectors the Shariah rules allow; fisheries is a pooled sector. */
    public const SMES = [
        'sme1' => ['name' => 'Ali Fazeel', 'born' => '1984-10-22', 'address' => 'hulhumale', 'owner' => [4_000, 'own_with_home_loan', 4, 0],
            'business' => ['Lagoon Bites Cafe', 'SP-1201/2018', 'food_and_beverage', 8, 48_000, 2_600_000, 2_400_000, 3_000, 6, false]],
        'sme2' => ['name' => 'Shiham Rasheed', 'born' => '1983-12-13', 'address' => 'eydhafushi', 'owner' => [6_000, 'own', 2, 0],
            'business' => ['Baa Atoll Reef Fish', 'SP-1202/2020', 'fisheries', 6, 34_000, 1_900_000, 1_950_000, 4_000, 6, false]],
        'sme3' => ['name' => 'Mariyam Liusha', 'born' => '1986-07-18', 'address' => 'villimale', 'owner' => [3_500, 'rent', 3, 0],
            'business' => ['Faru Stationery', 'SP-1203/2021', 'retail', 5, 30_000, 1_700_000, 1_850_000, 3_500, 5, false]],
        'sme4' => ['name' => 'Hussain Areef', 'born' => '1980-07-17', 'address' => 'addu', 'owner' => [5_000, 'own', 2, 0],
            'business' => ['Addu Speedboat Transfers', 'SP-1204/2019', 'transport', 7, 36_000, 1_800_000, 1_640_000, 2_500, 3, false]],
    ];

    /**
     * Registered only. The UAT guide gives each tester this ID number to type at account setup, so
     * the SAMPLE credit report made for them (demo:make-credit-report --uat) matches.
     */
    public const NEW = [
        'new1' => ['name' => 'Aminath Raaya', 'born' => '1997-03-21', 'national_id' => 'A990101'],
        'new2' => ['name' => 'Mohamed Ziyan', 'born' => '1995-06-15', 'national_id' => 'A990102'],
        'new3' => ['name' => 'Mariyam Eenas', 'born' => '1998-01-30', 'national_id' => 'A990103'],
        'new4' => ['name' => 'Ahmed Layaan', 'born' => '1994-09-08', 'national_id' => 'A990104'],
    ];

    public static function email(string $key): string
    {
        return "{$key}@amanah.test";
    }

    /**
     * Queue the testers' accounts on the Cast's Timeline.
     */
    public static function join(Cast $cast): void
    {
        $tester = fn (string $key, array $person, int $joined, ?int $reviewed = null) => [
            ...$person, 'email' => self::email($key), 'password' => self::PASSWORD, 'joined' => $joined, 'reviewed' => $reviewed,
        ];

        $cast->admin('uat', 'UAT Administrator', self::ADMIN, 8, self::PASSWORD);
        foreach (self::BORROWERS as $key => $person) {
            $cast->borrower($key, [...$tester($key, $person, 350, 25), 'invests' => 200]);
        }
        foreach (self::SMES as $key => $person) {
            $cast->sme($key, $tester($key, $person, 330, 20));
        }
        foreach (self::INVESTORS as $key => $person) {
            $cast->investor($key, $tester($key, $person, 7));
        }
        $cast->investor('returning', $tester('returning', ['name' => 'Shafiu Hameed', 'born' => '1985-08-04', 'address' => 'villimale'], 7));
        foreach (self::NEW as $key => $person) {
            $cast->registerOnly($key, $tester($key, $person, 1));
        }
    }

    /**
     * PB-67: the returning tester accepted the Privacy Policy and Risk Disclosure at 1.0 only, so
     * the first page they open asks them to accept the versions in force. Run once every account
     * has had those recorded (LegalAcceptances::backfill).
     */
    public static function acceptedEarlierVersions(): void
    {
        $user = User::where('email', self::RETURNING)->sole();
        LegalAcceptance::where('user_id', $user->id)->whereIn('document', [LegalDocuments::PRIVACY, LegalDocuments::RISK])->delete();
        foreach ([LegalDocuments::PRIVACY => LegalAcceptance::SOURCE_REGISTRATION, LegalDocuments::RISK => LegalAcceptance::SOURCE_START_INVESTING] as $document => $source) {
            LegalAcceptance::create([
                'user_id' => $user->id, 'document' => $document, 'version' => '1.0', 'ip_address' => null, 'source' => $source,
                'accepted_at' => $document === LegalDocuments::RISK ? $user->investing_enabled_at : $user->created_at,
            ]);
        }
    }
}
