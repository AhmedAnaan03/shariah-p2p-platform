<?php

namespace Database\Seeders\Demo;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\InvestorProfile;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Services\KycUpdateService;
use App\Services\VerificationService;
use App\Support\CreditReports;
use App\Support\RiskAcknowledgement;
use Database\Seeders\DemoData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Brings the demo's people (People, Testers) to life on the Timeline (PB-46, PB-70): each one
 * registers, uploads their documents, is verified by an administrator, switches on the sides they
 * use and goes through their periodic KYC reviews, on the days those things happened and through
 * the app's own services. So the audit log, the "verified by" fields, the document dates and the
 * credit reports' dates all agree with each other, as they would on a real platform.
 *
 *   joined             registers at 09:00; details, documents and submission at 18:00
 *   joined - 1         verified by the KYC administrator (VerificationService)
 *   joined - 2         an Individual who borrows applies for financing (KycUpdateService)
 *   joined - 3         the application is approved, which switches borrowing on
 *   every 80 days      a borrower sends a new credit report (an SME its bank statements too),
 *                      approved the next day; the last one 'reviewed' days ago
 *
 * Money never moves here: wallets are topped up by Story, through WalletLedger.
 *
 * Only the people with a documented login have a memorable email (DatabaseSeeder lists them);
 * everyone else is firstname.lastname@example.com, with the same password.
 */
final class Cast
{
    /** Days between a borrower's reviews: inside both the 90-day review and the 90-day credit report limit. */
    private const REVIEW_EVERY = 80;

    /** What the administrator wrote when approving a credit report whose checks needed a look. */
    private const REPORT_NOTES = [
        'name-mismatch' => 'The report has an extra family name. The ID number and date of birth match the ID card.',
        'overdue' => 'One facility is overdue on the report. Accepted for the profile; weigh it again on any request.',
        'undeclared-debt' => 'The report shows more repayments than declared. Asked the owner to explain before any request is approved.',
    ];

    /** @var array<string, int> person key => user id */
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

    /** The person as they are now (at the moment the Timeline is playing). */
    public function get(string $key): User
    {
        return User::findOrFail($this->people[$key] ?? throw new InvalidArgumentException("No demo person \"{$key}\" yet."));
    }

    /**
     * Queue everyone in People, the three administrators and the two accounts that aren't active yet.
     */
    public function create(): void
    {
        // All three have full access; they share out the work so the audit log reads like a team's.
        $this->admin('admin', 'Aminath Nashwa', 'admin@example.com');
        $this->admin('kyc', 'Mohamed Ziyad', 'kyc.admin@example.com');
        $this->admin('shariah', 'Hawwa Sheeza', 'shariah.admin@example.com');

        foreach (People::INVESTORS as $key => $person) {
            $this->investor($key, $person);
        }
        foreach (People::INDIVIDUALS as $key => $person) {
            $this->borrower($key, $person);
        }
        foreach (People::SMES as $key => $person) {
            $this->sme($key, $person);
        }

        // In the verification queue: an Individual who finished account setup two days ago.
        $this->register('shaheema', 'individual', ['name' => 'Fathimath Shaheema', 'born' => '1991-08-16', 'address' => 'addu', 'joined' => 3], verify: false);
        // Registered yesterday, account setup not started.
        $this->registerOnly('nizam', ['name' => 'Hassan Nizam', 'born' => '1997-09-24', 'joined' => 1]);
    }

    public function admin(string $key, string $name, string $email, int $joined = 500, ?string $password = null): void
    {
        $this->timeline->at($this->timeline->daysAgo($joined, '08:30'), "admin {$key}", function () use ($key, $name, $email, $password) {
            $this->people[$key] = User::factory()->admin()->create([
                'name' => $name, 'email' => $email, 'password' => $password ?? $this->password,
                'created_at' => now(), 'email_verified_at' => now(), 'date_of_birth' => null,
            ])->id;
        });
    }

    /**
     * An Individual who only invests, from the day after they are verified.
     *
     * @param  array<string, mixed>  $person  as People::INVESTORS
     */
    public function investor(string $key, array $person): void
    {
        $this->register($key, 'individual', $person);
        $this->startInvesting($key, $person['joined'] - 2, $person['shariah'] ?? false);

        // Reviewed yearly: "Nothing has changed, confirm my details" renews it at once.
        $reviewed = $person['reviewed'] ?? null;
        if ($reviewed !== null && $reviewed < $person['joined'] - 2) {
            $this->timeline->at($this->timeline->daysAgo($reviewed, '11:30'), "review {$key}", function () use ($key) {
                $user = $this->get($key);
                auth()->setUser($user); // the service logs the signed-in user
                try {
                    app(KycUpdateService::class)->confirm($user);
                } finally {
                    auth()->forgetUser();
                }
            });
        }
    }

    /**
     * An Individual who borrows, and also invests if 'invests' says since when.
     *
     * @param  array<string, mixed>  $person  as People::INDIVIDUALS
     */
    public function borrower(string $key, array $person): void
    {
        $joined = $person['joined'];
        $this->register($key, 'individual', $person);

        $this->timeline->at($this->timeline->daysAgo($joined - 2, '19:40'), "{$key} applies for financing", function () use ($key, $person) {
            $user = $this->get($key);
            [$income, $repayments, $years, $housing, $lines, $late] = $person['finances'];
            $finances = DemoData::finances(monthlyIncome: $income, repayments: $repayments, years: $years, housing: $housing, openLines: $lines, late: $late);
            $slip = UploadedFile::fake()->createWithContent('salary-slip.pdf', DemoData::pdf("Salary slip - {$user->name}"));
            app(KycUpdateService::class)->applyForFinancing($user, $finances, $slip, DemoData::creditReportFile($user, finances: $finances));
        });
        $this->approveUpdate($key, $joined - 3, '11:00');

        if (isset($person['invests'])) {
            $this->startInvesting($key, $person['invests']);
        }
        $this->reviews($key, $joined - 3, $person, [KycDocument::TYPE_CREDIT_REPORT]);
    }

    /**
     * A business. Its finances and business figures are given at account setup.
     *
     * @param  array<string, mixed>  $person  as People::SMES
     */
    public function sme(string $key, array $person): void
    {
        $this->register($key, 'sme', $person);
        $this->reviews($key, $person['joined'] - 1, $person, [KycDocument::TYPE_BANK_STATEMENT, KycDocument::TYPE_CREDIT_REPORT]);
    }

    /**
     * Only registered: account setup hasn't been started.
     *
     * @param  array<string, mixed>  $person
     */
    public function registerOnly(string $key, array $person): void
    {
        $this->timeline->at($this->timeline->daysAgo($person['joined'], '09:00'), "{$key} registers", fn () => $this->newAccount($key, 'individual', $person));
    }

    /**
     * "Start investing" (the risk acknowledgement), as SideController does it.
     */
    private function startInvesting(string $key, int $daysAgo, bool $shariahMode = false): void
    {
        $this->timeline->at($this->timeline->daysAgo($daysAgo, '18:10'), "{$key} starts investing", function () use ($key, $shariahMode) {
            $user = $this->get($key);
            $profile = $user->investorProfile()->firstOrNew();
            $profile->risk_acknowledged_at = now();
            $profile->save();
            $user->enableInvesting();
            // PB-65: Shariah mode is the account's own setting, as if chosen with the toggle.
            $user->forceFill(['shariah_mode' => $shariahMode])->save();
            AuditLog::record('investor.risk_acknowledged', $profile, ['text_version' => RiskAcknowledgement::VERSION], $user);
            AuditLog::record('account.investing_enabled', $user, ['shariah_mode' => $shariahMode], $user);
        });
    }

    /**
     * Registration, account setup and (unless it is still waiting) verification.
     *
     * @param  array<string, mixed>  $person
     */
    private function register(string $key, string $type, array $person, bool $verify = true): void
    {
        $contact = $this->contact($type === 'sme' ? '3' : ($this->serial % 2 ? '9' : '7'));
        $joined = $person['joined'];
        $this->timeline->at($this->timeline->daysAgo($joined, '09:00'), "{$key} registers", fn () => $this->newAccount($key, $type, $person));

        $this->timeline->at($this->timeline->daysAgo($joined, '18:00'), "{$key} submits for verification", function () use ($key, $type, $person, $contact) {
            $user = $this->get($key);
            $this->profile($user, $type, $person, $contact);
            DemoData::documents($user);
            $user = $this->get($key);
            $user->submitForVerification();
            AuditLog::record('user.submitted_for_verification', $user, ['resubmitted_after_rejection' => false], $user);
        });

        if ($verify) {
            $this->timeline->at($this->timeline->daysAgo($joined - 1, '10:00'), "verify {$key}", function () use ($key) {
                $user = app(VerificationService::class)->approve($this->get($key), $this->kycAdmin(), ['date_of_birth_checked' => true]);
                $this->noteReport($user, $user->kycDocuments()->where('document_type', KycDocument::TYPE_CREDIT_REPORT)->first(), $user);
            });
        }
    }

    /**
     * @param  array<string, mixed>  $person
     */
    private function newAccount(string $key, string $type, array $person): void
    {
        $this->people[$key] = User::factory()->{$type}()->create([
            'name' => $person['name'],
            'email' => $person['email'] ?? Str::slug($person['name'], '.').'@example.com',
            'password' => $person['password'] ?? $this->password,
            'created_at' => now(),
            'email_verified_at' => now(),
            'date_of_birth' => $person['born'],
        ])->id;
    }

    /**
     * The details step: who they are and where they live, and for an SME its finances and business.
     *
     * @param  array<string, mixed>  $person
     * @param  array{phone: string, national_id_no: string}  $contact
     */
    private function profile(User $user, string $type, array $person, array $contact): void
    {
        $identity = [...$contact, ...DemoData::address($person['address'])];
        if ($type !== 'sme') {
            BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create($identity);

            return;
        }

        [$repayments, $housing, $lines, $late] = $person['owner'];
        $business = $person['business'];
        BorrowerProfile::factory()->for($user)->create([
            ...$identity,
            ...DemoData::finances(monthlyIncome: (int) round($business[5] / 12), repayments: $repayments, years: min($business[3], 10), housing: $housing, openLines: $lines, late: $late),
            ...self::businessFields($business),
        ]);
    }

    /**
     * The periodic KYC reviews since $since days ago: new documents sent, then approved the next
     * morning. The last one is 'reviewed' days ago, with the person's 'report' problem if any.
     *
     * @param  array<string, mixed>  $person
     * @param  list<string>  $documents
     */
    private function reviews(string $key, int $since, array $person, array $documents): void
    {
        $last = $person['reviewed'] ?? null;
        for ($day = $last; $day !== null && $day < $since - 5; $day += self::REVIEW_EVERY) {
            $variant = $day === $last ? ($person['report'] ?? 'clean') : 'clean';
            $this->timeline->at($this->timeline->daysAgo($day + 1, '17:30'), "{$key} sends review documents", function () use ($key, $documents, $variant) {
                $user = $this->get($key);
                foreach ($documents as $type) {
                    $file = $type === KycDocument::TYPE_CREDIT_REPORT
                        ? DemoData::creditReportFile($user, $variant)
                        : UploadedFile::fake()->createWithContent('bank-statements.pdf', DemoData::pdf("Business bank statements - {$user->name}"));
                    app(KycUpdateService::class)->addDocument($user, $file, $type);
                }
            });
            $this->approveUpdate($key, $day, '11:30', self::REPORT_NOTES[$variant] ?? null);
        }
    }

    private function approveUpdate(string $key, int $daysAgo, string $time, ?string $note = null): void
    {
        $this->timeline->at($this->timeline->daysAgo($daysAgo, $time), "approve {$key}'s update", function () use ($key, $note) {
            $update = KycUpdate::where('user_id', $this->people[$key])->where('status', KycUpdate::STATUS_PENDING)->sole();
            $update = app(KycUpdateService::class)->approve($update, $this->kycAdmin());
            $this->noteReport($update->user, KycDocument::whereKey($update->documentIds())->where('document_type', KycDocument::TYPE_CREDIT_REPORT)->first(), $update, $note);
        });
    }

    /**
     * The note an administrator has to give when a credit report's checks didn't all pass.
     */
    private function noteReport(User $user, ?KycDocument $report, Model $approved, ?string $note = null): void
    {
        $check = $report?->creditReportCheck;
        if (CreditReports::needsNote($check)) {
            CreditReports::recordOverride($check, $approved, $this->kycAdmin(), $note ?? 'Compared with the ID card and the details on file by hand.');
        }
    }

    /** The KYC administrator, or (a seeder adding people to a finished demo) any of them. */
    private function kycAdmin(): User
    {
        return isset($this->people['kyc']) ? $this->get('kyc') : User::where('email', 'kyc.admin@example.com')->sole();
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

    /**
     * @param  array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: int, 7: int, 8: int, 9: bool}  $business
     * @return array<string, mixed>
     */
    private static function businessFields(array $business): array
    {
        return [
            'business_name' => $business[0], 'business_registration_no' => $business[1], 'sector' => $business[2], 'years_operating' => $business[3],
            'monthly_profit' => $business[4], 'revenue_latest_year' => $business[5], 'revenue_previous_year' => $business[6], 'monthly_business_commitments' => $business[7],
            'employees' => $business[8], 'is_franchise' => $business[9],
        ];
    }

    // ------------------------------------------------------------------------------------------
    // Shortcuts for ScreenshotSeeder's extra accounts, which only need to look right on a page:
    // made in one go, already verified, with no history of their own.
    // ------------------------------------------------------------------------------------------

    /**
     * A verified borrower, investor or neither, joined $joined days ago, last reviewed $kyc days ago.
     */
    public function user(string $role, string $name, string $email, int $joined, ?int $kyc): User
    {
        $enabled = $this->timeline->daysAgo($joined - 1, '10:00');

        return User::factory()->{$role}()->create([
            'name' => $name,
            'email' => $email,
            'password' => $this->password,
            'status' => 'verified',
            'kyc_reviewed_at' => $kyc === null ? null : $this->timeline->daysAgo($kyc, '11:30'),
            'verification_submitted_at' => $this->timeline->daysAgo($joined, '18:00'),
            'created_at' => $this->timeline->daysAgo($joined, '09:00'),
            'date_of_birth' => '1990-06-15',
            ...($role === 'borrower' ? ['borrowing_enabled_at' => $enabled] : []),
            ...($role === 'investor' ? ['investing_enabled_at' => $enabled] : []),
        ]);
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
            ...($business === null ? [] : self::businessFields($business)),
        ]);
        // ACCOUNTS-1: an SME profile makes the account an SME (BorrowerProfileFactory); read it
        // back so the caller's $user has the right document slots from here on.
        $user->refresh();

        return $profile;
    }

    public function investorProfile(User $user, string $address, int $joined): InvestorProfile
    {
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create([...$this->contact('9'), ...DemoData::address($address)]);

        return InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => $this->timeline->daysAgo($joined, '18:10')]);
    }

    /** Every document slot filled and approved, dated to when they joined. */
    public function documents(User $user, int $joined): void
    {
        DemoData::documents($user, 'approved');
        KycDocument::where('user_id', $user->id)->update([
            'created_at' => $this->timeline->daysAgo($joined, '17:40'),
            'reviewed_at' => $this->timeline->daysAgo($joined - 1, '10:00'),
        ]);
    }
}
