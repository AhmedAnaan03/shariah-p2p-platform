<?php

namespace Database\Seeders;

use App\Models\BorrowerProfile;
use App\Models\InvestorProfile;
use App\Models\User;
use App\Services\RiskServiceClient;
use Database\Seeders\Demo\Cast;
use Database\Seeders\Demo\SampleRiskClient;
use Database\Seeders\Demo\Timeline;
use Illuminate\Database\Seeder;

/**
 * The rendered-page checks and report screenshots (PB-51; PB-46 keeps it in step with the
 * demo): the same demo platform as DatabaseSeeder, so the screenshots show what UAT testers and
 * the video see, plus the accounts part-way through onboarding that only the screenshots need.
 *
 * Only for `npm run screenshots` / `npm run check:a11y`, which run it on their own throwaway
 * database (shariah_p2p_screenshots), never on the development or test database. No risk service
 * runs there, so requests are scored by SampleRiskClient (a fixed rule in the model's answer
 * shape, not the model). Password for all: DatabaseSeeder::DEMO_PASSWORD.
 *
 * Accounts scripts/screenshots.mjs signs in as: the demo's admin@, investor@,
 * shariah-investor@ (a KYC update waiting), sme@ (requests in every state), borrower@ (two
 * Mudarabah, one with a report due), prohibited-sector-borrower@ and new-investor@; and from
 * here onboarding-borrower@, ready-borrower@, onboarding-investor@ and verified-investor@.
 */
class ScreenshotSeeder extends Seeder
{
    public function run(): void
    {
        app()->instance(RiskServiceClient::class, new SampleRiskClient);
        $this->call(DatabaseSeeder::class);

        $cast = new Cast(new Timeline, DatabaseSeeder::DEMO_PASSWORD, serial: 800);
        $password = User::where('email', 'admin@example.com')->value('password');
        $account = fn (string $role, string $name, string $email, array $attributes = []) => User::factory()->{$role}()->create(['name' => $name, 'email' => $email, 'password' => $password, ...$attributes]);

        // SME borrower part-way through onboarding: details saved, address and finances not yet,
        // the ID card and registration certificate already uploaded.
        $partway = $account('borrower', 'Hassan Shaheed', 'onboarding-borrower@example.com');
        BorrowerProfile::factory()->withoutAddress()->withoutFinances()->withoutBusinessFigures()->for($partway)->create([
            'phone' => '+960 7145734', 'national_id_no' => 'A964034',
            'business_name' => 'Coral Cove Trading', 'business_registration_no' => 'C-0412/2021',
            'sector' => 'fisheries', 'years_operating' => 6,
        ]);
        DemoData::documents($partway, except: ['proof_of_address', 'financial_statement', 'bank_statement']);

        // Individual borrower who has finished every step but not yet submitted: the review step.
        $ready = $account('borrower', 'Aminath Shiuna', 'ready-borrower@example.com');
        $cast->borrowerProfile($ready, 'male_maafannu', [22_000, 2_500, 4, 'rent', 1, 0], null);
        DemoData::documents($ready);

        // Investor at the documents step: details and address saved, nothing uploaded yet.
        $onboarding = $account('investor', 'Mohamed Rilwan', 'onboarding-investor@example.com');
        InvestorProfile::factory()->for($onboarding)->create(['phone' => '+960 9775310', 'national_id_no' => 'A530177', ...DemoData::address('addu')]);

        // A verified investor with nothing invested and an empty wallet, for the empty dashboard.
        $fresh = $cast->user('investor', 'Mariyam Shifa', 'verified-investor@example.com', 1, 1);
        $cast->investorProfile($fresh, 'hulhumale', 1);
        $cast->documents($fresh, 1, null);

        // More of the verification queue: three complete, submitted accounts, and one incomplete.
        foreach ([['Mariyam Shifza', 'investor', 5, 'kulhudhuffushi'], ['Ahmed Saleem', 'borrower', 4, 'male'], ['Fathimath Zaha Ali', 'investor', 1, 'fuvahmulah']] as $i => [$name, $role, $daysAgo, $address]) {
            $user = $account($role, $name, "queue-{$i}@example.com", ['verification_submitted_at' => now()->subDays($daysAgo), 'created_at' => now()->subDays($daysAgo + 1)]);
            $role === 'borrower'
                ? $cast->borrowerProfile($user, $address, [31_000, 4_000, 8, 'own', 2, 0], null)
                : InvestorProfile::factory()->for($user)->create([...DemoData::address($address), 'phone' => '+960 96'.(10_000 + $i), 'national_id_no' => 'A7'.(10_000 + $i), 'risk_acknowledged_at' => now()->subDays($daysAgo)]);
            DemoData::documents($user);
        }
        $account('borrower', 'Still Registering', 'still-registering@example.com');
    }
}
