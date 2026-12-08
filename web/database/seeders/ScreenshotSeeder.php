<?php

namespace Database\Seeders;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\RiskNote;
use App\Models\User;
use App\Services\RiskServiceClient;
use App\Support\Legal\LegalAcceptances;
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
 * shariah-investor@ (a KYC update waiting), sme@ (requests in every state), borrower@ (invests and
 * borrows), ali.nizar@ (a Mudarabah with reports), prohibited-sector-borrower@, hassan.nizam@
 * (registered only) and sme1@amanah.test (a Mudarabah report due); and from here
 * onboarding-borrower@, sme-finances@, sme-documents@, ready-borrower@, onboarding-investor@,
 * verified-investor@ and verified-individual@.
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
        $partway = $account('sme', 'Hassan Shaheed', 'onboarding-borrower@example.com');
        BorrowerProfile::factory()->withoutAddress()->withoutFinances()->withoutBusinessFigures()->for($partway)->create([
            'phone' => '+960 7145734', 'national_id_no' => 'A994034',
            'business_name' => 'Coral Cove Trading', 'business_registration_no' => 'C-0412/2021',
            'sector' => 'fisheries', 'years_operating' => 6,
        ]);
        DemoData::documents($partway, except: ['proof_of_address', 'financial_statement', 'bank_statement']);

        // ACCOUNTS-1: an SME at the finance step (details and address saved).
        $smeFinances = $account('sme', 'Ibrahim Faisal', 'sme-finances@example.com');
        BorrowerProfile::factory()->withoutFinances()->withoutBusinessFigures()->for($smeFinances)->create([
            ...DemoData::address('male'), 'phone' => '+960 7145990', 'national_id_no' => 'A994099',
            'business_name' => 'Faisal Hardware', 'business_registration_no' => 'C-0533/2020', 'sector' => 'retail', 'years_operating' => 4,
        ]);

        // ACCOUNTS-1: a verified Individual with neither side switched on yet, for "Start
        // investing", "Apply for financing" and the screens a side that is off shows.
        $verifiedIndividual = $cast->user('individual', 'Hawwa Nadhee', 'verified-individual@example.com', 2, 2);
        BorrowerProfile::factory()->individual()->withoutFinances()->for($verifiedIndividual)->create([...DemoData::address('hulhumale'), 'phone' => '+960 9775411', 'national_id_no' => 'A990211']);
        $cast->documents($verifiedIndividual, 2);

        // Individual who has finished every step but not yet submitted: the review step.
        $ready = $account('individual', 'Aminath Shiuna', 'ready-borrower@example.com');
        $cast->borrowerProfile($ready, 'male_maafannu', [22_000, 2_500, 4, 'rent', 1, 0], null);
        DemoData::documents($ready);

        // Individual at the documents step: details and address saved, nothing uploaded yet.
        $onboarding = $account('individual', 'Mohamed Rilwan', 'onboarding-investor@example.com');
        BorrowerProfile::factory()->individual()->withoutFinances()->for($onboarding)->create(['phone' => '+960 9775310', 'national_id_no' => 'A990177', ...DemoData::address('addu')]);

        // A verified investor with nothing invested and an empty wallet, for the empty dashboard.
        $fresh = $cast->user('investor', 'Mariyam Shifa', 'verified-investor@example.com', 1, 1);
        $cast->investorProfile($fresh, 'hulhumale', 1);
        $cast->documents($fresh, 1);

        // PB-69: an account from before dates of birth were asked, for the page that asks once.
        $older = $cast->user('investor', 'Ahmed Zuhair', 'no-date-of-birth@example.com', 40, 39);
        $cast->investorProfile($older, 'hulhumale', 40);
        $cast->documents($older, 40);
        $older->forceFill(['date_of_birth' => null])->save();

        // More of the verification queue: three complete, submitted accounts, and one incomplete.
        // ACCOUNTS-1: Individuals (identity only) and an SME.
        foreach ([['Mariyam Shifza', 'individual', 5, 'kulhudhuffushi'], ['Ahmed Saleem', 'sme', 4, 'male'], ['Fathimath Zaha Ali', 'individual', 1, 'fuvahmulah']] as $i => [$name, $type, $daysAgo, $address]) {
            $user = $account($type, $name, "queue-{$i}@example.com", ['verification_submitted_at' => now()->subDays($daysAgo), 'created_at' => now()->subDays($daysAgo + 1)]);
            $type === 'sme'
                ? $cast->borrowerProfile($user, $address, [31_000, 4_000, 8, 'own', 2, 0], ['Saleem Traders', 'SP-0911/2020', 'retail', 5, 12_000, 400_000, 380_000, 1_000, 3, false])
                : BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create([...DemoData::address($address), 'phone' => '+960 96'.(10_000 + $i), 'national_id_no' => 'A99'.(1_000 + $i)]);
            DemoData::documents($user);
        }
        $account('individual', 'Still Registering', 'still-registering@example.com');

        // PB-69: an SME at the documents step, its slots (credit report included) still empty,
        // for the upload slot in an SME's account setup.
        $smeDocuments = $account('sme', 'Hassan Rasheed', 'sme-documents@example.com');
        $cast->borrowerProfile($smeDocuments, 'addu', [28_000, 3_000, 6, 'own', 1, 0], ['Rasheed Fisheries', 'C-0712/2019', 'fisheries', 7, 9_000, 300_000, 260_000, 500, 2, false]);

        // PB-65: the accounts added here get their legal acceptance records too.
        LegalAcceptances::backfill();

        // PB-27: a reviewer note on the request the admin review check opens (the oldest one
        // waiting), so the notes list is checked as well as the empty state.
        $waiting = Campaign::where('status', Campaign::STATUS_SUBMITTED)->oldest('submitted_at')->oldest('id')->first();
        if ($waiting !== null) {
            $note = new RiskNote;
            $note->body = "Checked the bank statements against the declared income: they match.\nThe credit report shows one late payment in 2025, already settled.";
            $note->campaign()->associate($waiting);
            $note->riskScore()->associate($waiting->currentRiskScore);
            $note->author()->associate(User::where('account_type', 'admin')->orderBy('id')->firstOrFail());
            $note->save();
        }
    }
}
