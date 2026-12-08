<?php

namespace Database\Seeders\Demo;

use App\Models\BorrowerProfile;
use App\Models\InvestorProfile;
use App\Models\KycDocument;
use App\Models\User;
use Database\Seeders\DemoData;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The demo's people (PB-46): invented Maldivian individuals and businesses, every name, ID card
 * number, phone number, salary and business made up. No real person or business is used.
 *
 * Accounts are made the way the earlier seeders made them (verified by the factory, documents
 * approved by DemoData), then dated back to when each person joined. The KYC review date is set
 * to where each account should stand today: current, due soon (14 days or fewer to go) or
 * overdue (borrowers every 90 days, investors every 365). Money never moves here: wallets are
 * topped up on the Timeline, through WalletLedger.
 *
 * Only the people with a documented login have a memorable email (DatabaseSeeder lists them);
 * everyone else is firstname.lastname@example.com, with the same password.
 */
final class Cast
{
    /**
     * Borrowers: [name, email (null: from the name), joined days ago, KYC reviewed days ago,
     * address, finances [income, repayments, years employed, housing, open lines, late payments],
     * business (null for an individual) [name, registration no, sector, years trading, monthly
     * profit, revenue latest year, revenue previous year, monthly commitments, employees (PB-67),
     * part of a franchise (PB-67)], bank statement days old].
     *
     * The finances are chosen for the grade each person's requests should get from the real
     * model (checked against risk-service's v1.0.0 before seeding). The business figures are
     * chosen for a spread of health checks, from 6 of 6 down to 2 of 6. PB-67: an SME's request
     * is graded by the business-loan model (models/sme/v1.0.0) on its sector, years, employees,
     * franchise and amount; the employee counts are chosen (scored against it before seeding)
     * so the requests testers see span grades A to D. The expected grades are in the UAT guide.
     */
    private const BORROWERS = [
        // The presenter's characters (logins in DatabaseSeeder).
        'shiyam' => ['Ahmed Shiyam', 'borrower@example.com', 300, 97, 'male', [28_500, 3_200, 6, 'rent', 2, 0], null, null],
        'zoona' => ['Mariyam Zoona', 'sme@example.com', 280, 80, 'fuvahmulah', [95_000, 18_000, 7, 'own_with_home_loan', 3, 1],
            ['Reef Breeze Guest House', 'SP-0217/2018', 'tourism', 7, 38_000, 1_200_000, 1_260_000, 9_500, 5, false], 25],
        'cellar' => ['Ali Rasheed', 'prohibited-sector-borrower@example.com', 210, 40, 'male', [70_000, 6_000, 6, 'own', 3, 0],
            ['Resort Cellar Supplies', 'SP-0388/2019', 'alcohol_tobacco', 6, 26_000, 980_000, 940_000, 4_000, 5, false], 30],

        // SMEs.
        'nuha' => ['Aishath Nuha', null, 330, 30, 'hulhumale', [60_000, 4_000, 9, 'own', 3, 0],
            ['Hulhumalé Bakes', 'SP-0142/2016', 'food_and_beverage', 9, 30_000, 820_000, 700_000, 2_000, 5, false], 20],
        'nihad' => ['Mohamed Nihad', null, 200, 35, 'male_maafannu', [70_000, 9_000, 8, 'own_with_home_loan', 4, 0],
            ['Island Movers', 'SP-0561/2017', 'transport', 8, 24_000, 690_000, 655_000, 6_000, 6, false], 28],
        'naseer' => ['Ismail Naseer', null, 190, 50, 'addu', [55_000, 7_000, 10, 'own', 3, 0],
            ['Addu Fresh Catch', 'SP-0093/2014', 'fisheries', 11, 21_000, 610_000, 640_000, 5_500, 12, false], 35],
        'waheed' => ['Ibrahim Waheed', null, 170, 45, 'male', [80_000, 2_000, 10, 'own_with_home_loan', 6, 0],
            ['Atoll Cover Brokers', 'SP-0410/2013', 'conventional_finance', 12, 32_000, 900_000, 870_000, 2_000, 4, false], 30],
        'shareef' => ['Ali Shareef', null, 260, 20, 'kulhudhuffushi', [45_000, 3_000, 10, 'own', 2, 0],
            ['Atoll Mart', 'SP-0275/2015', 'retail', 10, 18_000, 540_000, 520_000, 1_500, 8, false], 22],
        'raniya' => ['Aminath Raniya', null, 250, 25, 'thinadhoo', [65_000, 2_500, 8, 'own_with_home_loan', 6, 0],
            ['Thinadhoo Family Pharmacy', 'SP-0333/2017', 'health', 8, 27_000, 760_000, 700_000, 0, 4, false], 18],
        'fayaz' => ['Hassan Fayaz', null, 270, 60, 'maafushi', [40_000, 2_000, 5, 'rent', 2, 0],
            ['Maafushi Kayak and Snorkel Hire', 'SP-0702/2020', 'tourism', 5, 15_000, 380_000, 340_000, 0, 3, false], 40],
        'arif' => ['Mohamed Arif', null, 120, 55, 'kaashidhoo', [30_000, 5_000, 3, 'family_home', 2, 0],
            ['Kaashidhoo Coconut Co.', 'SP-0911/2023', 'manufacturing', 3, 9_000, 260_000, 250_000, 3_000, 2, false], 45],
        'hawwa' => ['Hawwa Nashida', null, 150, 40, 'maafushi', [75_000, 12_000, 6, 'own_with_home_loan', 3, 0],
            ['Reef Dive Supplies', 'SP-0634/2020', 'tourism', 6, 29_000, 870_000, 830_000, 7_000, 2, false], 26],
        'shifa' => ['Shifa Abdulla', null, 110, 30, 'eydhafushi', [85_000, 10_000, 9, 'own', 4, 0],
            ['Sunset View Inn', 'SP-0488/2017', 'tourism', 9, 34_000, 1_050_000, 1_150_000, 9_000, 5, false], 15],
        'faisal' => ['Ahmed Faisal', null, 90, 25, 'naifaru', [35_000, 3_000, 3, 'family_home', 1, 0],
            ['Green Atoll Farms', 'SP-1004/2023', 'agriculture', 3, 12_000, 300_000, 210_000, 2_500, 2, false], 24],
        'leena' => ['Aminath Leena', null, 100, 35, 'villimale', [38_000, 2_000, 5, 'own_with_home_loan', 3, 0],
            ['Bright Minds Tutoring', 'SP-0822/2021', 'education', 5, 14_000, 330_000, 300_000, 1_000, 2, false], 30],
        'zahir' => ['Hussain Zahir', null, 140, 20, 'thinadhoo', [120_000, 22_000, 10, 'own', 5, 0],
            ['Thinadhoo Marine Works', 'SP-0051/2011', 'manufacturing', 15, 45_000, 2_100_000, 2_350_000, 18_000, 5, false], 20],
        'rishfa' => ['Fathimath Rishfa', null, 130, 30, 'addu', [90_000, 8_000, 10, 'own_with_home_loan', 3, 0],
            ['Care Plus Clinic', 'SP-0390/2016', 'health', 10, 40_000, 1_300_000, 1_220_000, 6_000, 12, false], 30],
        'nizar' => ['Ali Nizar', null, 95, 15, 'hulhumale', [95_000, 5_000, 10, 'own', 4, 0],
            ['Maldives Spice Kitchen', 'SP-0517/2016', 'food_and_beverage', 10, 42_000, 1_150_000, 1_000_000, 3_000, 12, false], 12],
        'inaan' => ['Moosa Inaan', null, 80, 20, 'villimale', [50_000, 4_000, 4, 'rent', 2, 0],
            ['Island Events and Sound', 'SP-0950/2022', 'other_services', 4, 16_000, 410_000, 390_000, 2_000, 5, false], 20],
        // The weak one (2 of 6): profit that can't cover the payment, heavy commitments, statements
        // over a quarter old and a seasonal sector; only its two years and steady revenue pass.
        'shazna' => ['Hawwa Shazna', null, 70, 30, 'fuvahmulah', [26_000, 7_500, 1, 'family_home', 3, 2],
            ['Fuvahmulah Fresh Produce', 'SP-1120/2024', 'agriculture', 2, 6_500, 205_000, 210_000, 5_000, 2, false], 120],

        // Individuals.
        'abdulla' => ['Abdulla Rasheed', null, 160, 50, 'eydhafushi', [22_000, 3_500, 10, 'own', 2, 0], null, null],
        'rameez' => ['Yoosuf Rameez', null, 75, 25, 'maafushi', [32_000, 4_500, 4, 'rent', 2, 1], null, null],
        'shaufa' => ['Mariyam Shaufa', null, 60, 20, 'kulhudhuffushi', [18_500, 1_200, 3, 'family_home', 1, 0], null, null],
        'nadha' => ['Aishath Nadha', null, 65, 15, 'hulhumale', [38_000, 1_500, 10, 'own_with_home_loan', 6, 0], null, null],
        'imad' => ['Ibrahim Imad', null, 55, 15, 'male_maafannu', [35_000, 3_500, 9, 'own_with_home_loan', 6, 0], null, null],
        'saaid' => ['Mohamed Saaid', null, 140, 30, 'villimale', [42_000, 0, 10, 'own_with_home_loan', 7, 0], null, null],
        'riza' => ['Ahmed Riza', null, 50, 20, 'addu', [25_000, 6_500, 4, 'rent', 3, 1], null, null],
        'zaha' => ['Fathimath Zaha', null, 40, 10, 'naifaru', [45_000, 0, 10, 'own_with_home_loan', 6, 0], null, null],
    ];

    /**
     * Investors: [name, email (null: from the name), joined days ago, KYC reviewed days ago,
     * address, Shariah-only].
     */
    private const INVESTORS = [
        'ibrahim' => ['Ibrahim Rasheed', 'investor@example.com', 320, 200, 'hulhumale', false],
        'zeena' => ['Zeena Ahmed', 'shariah-investor@example.com', 300, 290, 'male_maafannu', true],
        // The crowd. Lamya is due soon and Imran overdue (investors are reviewed yearly).
        'naail' => ['Naail Hameed', null, 340, 120, 'male', false],
        'shirufa' => ['Shirufa Ali', null, 335, 150, 'addu', false],
        'imran' => ['Imran Mohamed', null, 380, 372, 'fuvahmulah', false],
        'lamya' => ['Lamya Waheed', null, 360, 355, 'hulhumale', false],
        'raufa' => ['Raufa Saeed', null, 330, 90, 'villimale', false],
        'hassan' => ['Hassan Rasheed', null, 325, 60, 'kulhudhuffushi', false],
        'azim' => ['Azim Latheef', null, 310, 100, 'thinadhoo', false],
        'sana' => ['Sana Mohamed', null, 300, 45, 'eydhafushi', false],
    ];

    /**
     * ACCOUNTS-2: borrowers who also invest, => days ago they started investing. Ahmed Shiyam
     * (the presenter's borrower) is a two-sided Individual: one wallet for his pledge, the
     * distributions it pays and his own financing's payments.
     */
    private const TWO_SIDED = [
        'shiyam' => 280,
    ];

    /** @var array<string, User> */
    private array $people = [];

    private string $password;

    /**
     * @param  int  $serial  where the made-up phone and ID numbers start; a seeder adding people
     *                       to an existing demo starts past the ones already used
     */
    public function __construct(private readonly Timeline $timeline, string $password, private int $serial = 0)
    {
        // Hashed once: the model keeps a value that is already a hash.
        $this->password = Hash::make($password);
    }

    public function get(string $key): User
    {
        return $this->people[$key] ?? throw new InvalidArgumentException("No demo person \"{$key}\".");
    }

    /**
     * The days ago each person joined, for when their wallet is first topped up.
     */
    public static function joinedDaysAgo(string $key): int
    {
        return (self::BORROWERS[$key] ?? self::INVESTORS[$key])[2];
    }

    /**
     * ACCOUNTS-2: the borrowers who also invest => days ago they started investing.
     *
     * @return array<string, int>
     */
    public static function twoSided(): array
    {
        return self::TWO_SIDED;
    }

    /**
     * @return list<string>
     */
    public static function investorKeys(): array
    {
        return array_keys(self::INVESTORS);
    }

    public function create(): void
    {
        $this->people['admin'] = $this->user('admin', 'Aminath Nashwa', 'admin@example.com', 400, null);

        foreach (self::BORROWERS as $key => [$name, $email, $joined, $kyc, $address, $finances, $business, $statementAge]) {
            $user = $this->user('borrower', $name, $email, $joined, $kyc);
            $this->borrowerProfile($user, $address, $finances, $business);
            $this->documents($user, $joined, $statementAge);
            $this->people[$key] = $user;
        }

        foreach (self::TWO_SIDED as $key => $since) {
            $this->startInvesting($this->people[$key], $since);
        }

        foreach (self::INVESTORS as $key => [$name, $email, $joined, $kyc, $address, $shariahMode]) {
            $user = $this->user('investor', $name, $email, $joined, $kyc);
            $this->investorProfile($user, $address, $joined, $shariahMode);
            $this->documents($user, $joined, null);
            $this->people[$key] = $user;
        }

        // In the verification queue: finished onboarding two days ago, waiting for an administrator.
        // ACCOUNTS-1: an Individual waiting for identity verification, with nothing switched on yet.
        $pending = User::factory()->individual()->create([
            'name' => 'Fathimath Shaheema', 'email' => 'pending-borrower@example.com', 'password' => $this->password,
            'verification_submitted_at' => $this->timeline->daysAgo(2, '16:20'), 'created_at' => $this->timeline->daysAgo(3, '09:15'),
        ]);
        $this->borrowerProfile($pending, 'addu', [18_000, 0, 2, 'family_home', 0, 0], null);
        DemoData::documents($pending);
        KycDocument::where('user_id', $pending->id)->update(['created_at' => $this->timeline->daysAgo(2, '16:00')]);
        $this->people['shaheema'] = $pending;

        // Registered only: onboarding from the start.
        $this->people['nizam'] = User::factory()->individual()->create([
            'name' => 'Hassan Nizam', 'email' => 'new-investor@example.com', 'password' => $this->password, 'created_at' => $this->timeline->daysAgo(1, '20:05'),
        ]);
    }

    /**
     * A verified borrower, investor or administrator, joined $joined days ago and last reviewed
     * $kyc days ago (null for an administrator, who has no periodic review).
     */
    public function user(string $role, string $name, ?string $email, int $joined, ?int $kyc): User
    {
        // ACCOUNTS-1: the factory state names the side switched on ('borrower', 'investor'); it
        // was switched on when the account was verified.
        $enabled = $this->timeline->daysAgo($joined - 1, '10:00');

        $borrows = in_array($role, ['borrower', 'investorAndBorrower'], true);
        $invests = in_array($role, ['investor', 'investorAndBorrower'], true);

        return User::factory()->{$role}()->create([
            'name' => $name,
            'email' => $email ?? Str::slug($name, '.').'@example.com',
            'password' => $this->password,
            'status' => 'verified',
            'kyc_reviewed_at' => $kyc === null ? null : $this->timeline->daysAgo($kyc, '11:30'),
            'verification_submitted_at' => $this->timeline->daysAgo($joined, '18:00'),
            'created_at' => $this->timeline->daysAgo($joined, '09:00'),
            // PB-69: every demo person is an adult, with the same date of birth on each reset,
            // so the generated credit report made for them matches.
            'date_of_birth' => self::dateOfBirth($name),
            ...($borrows ? ['borrowing_enabled_at' => $enabled] : []),
            ...($invests ? ['investing_enabled_at' => $enabled] : []),
        ]);
    }

    /**
     * PB-69: a fixed adult date of birth for a demo person, worked out from their name: between
     * 1966 and 1999 (27 to 60 years old in 2026), the same on every reset.
     */
    public static function dateOfBirth(string $name): string
    {
        $seed = crc32($name);

        return sprintf('%d-%02d-%02d', 1966 + $seed % 34, 1 + intdiv($seed, 34) % 12, 1 + intdiv($seed, 408) % 28);
    }

    /**
     * @param  array{0: int, 1: int, 2: int, 3: string, 4: int, 5: int}  $finances
     * @param  array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: int, 7: int, 8: int, 9: bool}|null  $business
     */
    public function borrowerProfile(User $user, string $address, array $finances, ?array $business): BorrowerProfile
    {
        [$income, $repayments, $years, $housing, $lines, $late] = $finances;
        $factory = $business === null ? BorrowerProfile::factory()->individual() : BorrowerProfile::factory();

        $profile = $factory->for($user)->create([
            ...$this->contact('7'),
            ...DemoData::address($address),
            ...DemoData::finances(monthlyIncome: $income, repayments: $repayments, years: $years, housing: $housing, openLines: $lines, late: $late),
            ...($business === null ? [] : [
                'business_name' => $business[0], 'business_registration_no' => $business[1], 'sector' => $business[2], 'years_operating' => $business[3],
                'monthly_profit' => $business[4], 'revenue_latest_year' => $business[5], 'revenue_previous_year' => $business[6], 'monthly_business_commitments' => $business[7],
                'employees' => $business[8], 'is_franchise' => $business[9],
            ]),
        ]);
        // ACCOUNTS-1: an SME profile makes the account an SME (BorrowerProfileFactory); read it
        // back so the caller's $user has the right document slots from here on.
        $user->refresh();

        return $profile;
    }

    /**
     * ACCOUNTS-1: an Individual's identity lives on the borrower profile (with no finances until
     * they apply for financing); the investor profile holds only the investing side.
     */
    public function investorProfile(User $user, string $address, int $joined, bool $shariahMode = false): InvestorProfile
    {
        if ($user->borrowerProfile()->doesntExist()) {
            $this->identityProfile($user, $address);
        }
        // PB-65: Shariah mode is the account's own setting, as if chosen with the toggle.
        $user->forceFill(['shariah_mode' => $shariahMode])->save();

        return InvestorProfile::factory()->for($user)->create([
            'risk_acknowledged_at' => $this->timeline->daysAgo($joined, '18:10'),
        ]);
    }

    /**
     * ACCOUNTS-2: an Individual's identity only (details and address, no finances), for an
     * account verified with neither side switched on yet.
     */
    public function identityProfile(User $user, string $address): BorrowerProfile
    {
        return BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create([
            ...$this->contact('9'),
            ...DemoData::address($address),
        ]);
    }

    /**
     * ACCOUNTS-2: a borrower who also invests: "Start investing" (the risk acknowledgement)
     * accepted $daysAgo days ago, which switched investing on then.
     */
    public function startInvesting(User $user, int $daysAgo): InvestorProfile
    {
        $profile = InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => $this->timeline->daysAgo($daysAgo, '18:10')]);
        $user->forceFill(['investing_enabled_at' => $this->timeline->daysAgo($daysAgo, '18:10')])->save();

        return $profile;
    }

    /**
     * Every document slot filled and approved, dated to onboarding. An SME's bank statements
     * are dated $statementAge days ago: a recent quarterly upload, or (over 90 days) out of date,
     * which the health check flags.
     */
    public function documents(User $user, int $joined, ?int $statementAge): void
    {
        DemoData::documents($user, 'approved');
        KycDocument::where('user_id', $user->id)->update([
            'created_at' => $this->timeline->daysAgo($joined, '17:40'),
            'reviewed_at' => $this->timeline->daysAgo($joined - 1, '10:00'),
        ]);
        if ($statementAge !== null) {
            KycDocument::where('user_id', $user->id)->where('document_type', KycDocument::TYPE_BANK_STATEMENT)->update([
                'created_at' => $this->timeline->daysAgo($statementAge, '17:40'),
                'reviewed_at' => $this->timeline->daysAgo(max($statementAge - 1, 1), '10:00'),
            ]);
        }
    }

    /**
     * A phone number and ID card number made up from a counter, so every run gives the same ones.
     *
     * @return array{phone: string, national_id_no: string}
     */
    private function contact(string $prefix): array
    {
        $n = ++$this->serial;

        return [
            'phone' => "+960 {$prefix}".str_pad((string) (310_000 + $n * 7_919 % 680_000), 6, '0', STR_PAD_LEFT),
            // PB-69: in the fictional A99xxxx range, like the SAMPLE credit reports made for them.
            'national_id_no' => 'A99'.str_pad((string) (1_000 + $n * 37 % 9_000), 4, '0', STR_PAD_LEFT),
        ];
    }
}
