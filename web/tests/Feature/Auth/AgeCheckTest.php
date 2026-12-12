<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\KycUpdate;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Policies\CampaignPolicy;
use App\Support\Age;
use App\Support\FinancingGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\TestCase;

/**
 * PB-69: the age check. Date of birth replaces the self-declared "I'm 18 or over" box at
 * registration; anyone under 18 on the day, in Malé time, is refused and nothing is kept. It is
 * carried into KYC, corrected only through Update KYC (re-checked for 18+), and checked against
 * the national ID card by the administrator. Accounts from before PB-69 are asked for it, and
 * can't pledge or submit requests until they give it.
 */
class AgeCheckTest extends TestCase
{
    use CreatesOnboardedUsers, RefreshDatabase;

    private const PASSWORD = 'Secure#2026';

    /** @return array<string, string> */
    private static function registration(array $overrides = []): array
    {
        return [
            'name' => 'Aisha Ibrahim', 'email' => 'aisha@example.com', 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD, 'account_type' => 'individual',
            'date_of_birth' => '1990-03-12', 'terms' => '1', ...$overrides,
        ];
    }

    // ---- At registration ---------------------------------------------------------------------

    public function test_tc_69_g01_someone_under_18_is_refused_and_nothing_is_kept(): void
    {
        Carbon::setTestNow('2026-12-07 06:00:00'); // 11:00 in Malé

        $this->from('/register')->post('/register', self::registration(['date_of_birth' => '2010-05-01']))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['date_of_birth' => Age::UNDER_AGE]);

        $this->assertSame(0, User::count());
        $this->assertSame(0, LegalAcceptance::count());
        $this->assertSame(0, AuditLog::count());
        // Not even the old input: the refused date isn't flashed into the session.
        $this->assertArrayNotHasKey('date_of_birth', session()->getOldInput());
        $this->assertSame('Aisha Ibrahim', session()->getOldInput('name'));
    }

    /**
     * [now in UTC, date of birth, accepted]. 2026-12-07 19:00 UTC is already 8 Dec in Malé
     * (UTC+5), so someone born on 8 Dec 2008 turns 18 then, while it is still 7 Dec on the server.
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function birthdays(): array
    {
        return [
            'TC-69-G02 18th birthday today in Malé (still yesterday in UTC)' => ['2026-12-07 19:00:00', '2008-12-08', true],
            'TC-69-G03 18th birthday tomorrow in Malé' => ['2026-12-07 19:00:00', '2008-12-09', false],
            'TC-69-G04 one minute before midnight in Malé' => ['2026-12-07 18:59:00', '2008-12-08', false],
            'TC-69-G05 18 and a day' => ['2026-12-07 06:00:00', '2008-12-06', true],
            'TC-69-G06 born 29 Feb, on 28 Feb of the 18th year' => ['2026-02-28 06:00:00', '2008-02-29', false],
            'TC-69-G07 born 29 Feb, on 1 Mar of the 18th year' => ['2026-03-01 06:00:00', '2008-02-29', true],
        ];
    }

    #[DataProvider('birthdays')]
    public function test_the_day_someone_turns_18_is_worked_out_in_male_time(string $now, string $dateOfBirth, bool $accepted): void
    {
        Carbon::setTestNow($now);

        $response = $this->from('/register')->post('/register', self::registration(['date_of_birth' => $dateOfBirth]));

        if ($accepted) {
            $response->assertSessionHasNoErrors();
            $this->assertSame($dateOfBirth, User::sole()->date_of_birth);
        } else {
            $response->assertSessionHasErrors(['date_of_birth' => Age::UNDER_AGE]);
            $this->assertSame(0, User::count());
        }
    }

    /** @return array<string, array{mixed, string}> */
    public static function invalidDates(): array
    {
        return [
            'TC-69-G08 blank' => ['', 'Enter your date of birth.'],
            'TC-69-G09 not a date' => ['12/03/1990', 'Enter your date of birth as a full date, like 12 March 1990.'],
            'TC-69-G10 impossible date' => ['1990-02-30', 'Enter your date of birth as a full date, like 12 March 1990.'],
            'TC-69-G11 before 1900' => ['1899-12-31', 'Enter your date of birth as a full date, like 12 March 1990.'],
            'TC-69-G12 in the future' => ['2030-01-01', Age::UNDER_AGE],
        ];
    }

    #[DataProvider('invalidDates')]
    public function test_a_missing_or_invalid_date_of_birth_is_refused(mixed $value, string $message): void
    {
        $this->post('/register', self::registration(['date_of_birth' => $value]))->assertSessionHasErrors(['date_of_birth' => $message]);
        $this->assertSame(0, User::count());
    }

    public function test_tc_69_g13_an_sme_is_asked_for_the_registering_owners_date_of_birth_too(): void
    {
        $this->post('/register', self::registration(['account_type' => 'sme', 'date_of_birth' => '']))
            ->assertSessionHasErrors(['date_of_birth' => 'Enter your date of birth.']);
        $this->post('/register', self::registration(['account_type' => 'sme', 'date_of_birth' => '1984-01-15']))->assertSessionHasNoErrors();

        $this->assertSame('1984-01-15', User::sole()->date_of_birth);
    }

    public function test_tc_69_g14_the_date_is_stored_encrypted_and_carried_into_kyc_read_only(): void
    {
        $this->post('/register', self::registration());
        $user = User::sole();

        $raw = DB::table('users')->where('id', $user->id)->value('date_of_birth');
        $this->assertStringNotContainsString('1990', $raw);
        $this->assertSame('1990-03-12', $user->date_of_birth);
        // Kept out of page props unless a page asks for it.
        $this->assertArrayNotHasKey('date_of_birth', $user->toArray());

        $this->actingAs($user)->get('/individual/onboarding/profile')
            ->assertInertia(fn (Assert $page) => $page->component('Onboarding/Profile')->where('dateOfBirth', '1990-03-12'));
        // The wizard's details step doesn't take it: it is set at registration.
        $this->actingAs($user)->put('/individual/onboarding/profile', ['phone' => '7771234', 'national_id_no' => 'A990001', 'date_of_birth' => '1970-01-01']);
        $this->assertSame('1990-03-12', $user->fresh()->date_of_birth);
    }

    public function test_tc_69_g15_the_registration_page_asks_for_it_instead_of_the_self_declared_box(): void
    {
        Carbon::setTestNow('2026-12-07 19:30:00'); // 8 Dec in Malé

        $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('latestBirthDate', '2008-12-08'));
        $page = file_get_contents(resource_path('js/pages/Auth/Register.jsx'));
        $this->assertStringContainsString('type="date"', $page);
        $this->assertStringContainsString('I agree to the Terms and Privacy Policy', $page);
    }

    // ---- Update KYC ----------------------------------------------------------------------------

    private function verifiedIndividual(string $dateOfBirth = '1990-03-12'): User
    {
        $user = User::factory()->investor()->verified()->create(['date_of_birth' => $dateOfBirth]);
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create(['phone' => '+9607771234', 'national_id_no' => 'A990001']);
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);

        return $user->fresh();
    }

    public function test_tc_69_g16_a_correction_in_update_kyc_is_checked_for_18_plus_again(): void
    {
        Carbon::setTestNow('2026-12-07 06:00:00');
        $user = $this->verifiedIndividual();

        $this->actingAs($user)->from('/individual/kyc/details')
            ->put('/individual/kyc/details', ['phone' => '7771234', 'national_id_no' => 'A990001', 'date_of_birth' => '2009-01-01'])
            ->assertSessionHasErrors(['date_of_birth' => Age::UNDER_AGE]);
        $this->assertSame(0, KycUpdate::count());
        $this->assertSame('1990-03-12', $user->fresh()->date_of_birth);
    }

    public function test_tc_69_g17_a_correction_waits_for_the_admin_who_sees_it_and_ticks_the_check(): void
    {
        Notification::fake();
        $user = $this->verifiedIndividual();
        $admin = User::factory()->admin()->create();

        $this->actingAs($user)->put('/individual/kyc/details', ['phone' => '7771234', 'national_id_no' => 'A990001', 'date_of_birth' => '1990-03-21'])
            ->assertSessionHasNoErrors();
        $update = KycUpdate::sole();
        $this->assertSame(['old' => '1990-03-12', 'new' => '1990-03-21'], $update->changeList()['date_of_birth']);
        $this->assertSame('1990-03-12', $user->fresh()->date_of_birth, 'Unchanged until approved.');

        $this->actingAs($admin)->get("/admin/kyc-updates/{$update->id}")
            ->assertInertia(fn (Assert $page) => $page->where('changes', fn ($changes) => collect($changes)->contains(
                fn ($change) => $change['label'] === 'Date of birth' && $change['old'] === '12 Mar 1990' && $change['new'] === '21 Mar 1990')));

        $this->actingAs($admin)->post("/admin/kyc-updates/{$update->id}/decision", ['decision' => 'approve'])
            ->assertSessionHasErrors(['dob_matches']);
        $this->actingAs($admin)->post("/admin/kyc-updates/{$update->id}/decision", ['decision' => 'approve', 'dob_matches' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('1990-03-21', $user->fresh()->date_of_birth);
        $this->assertTrue(AuditLog::where('action', 'kyc.update_approved')->sole()->details['date_of_birth_checked']);
    }

    // ---- The administrator's check -------------------------------------------------------------

    public function test_tc_69_g18_approving_an_account_needs_the_date_of_birth_matches_id_tick(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $applicant = $this->onboardedBorrower(['date_of_birth' => '1991-07-04']);

        $this->actingAs($admin)->get("/admin/verifications/{$applicant->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('applicant.date_of_birth', '4 Jul 1991')
                ->where('profile', fn ($profile) => collect($profile)->pluck('value', 'label')['Date of birth'] === '4 Jul 1991'));

        $this->actingAs($admin)->post("/admin/verifications/{$applicant->id}/decision", ['decision' => 'approve'])
            ->assertSessionHasErrors(['dob_matches' => 'Compare the date of birth with the national ID card, then tick “Date of birth matches ID” to approve.']);
        $this->assertSame('pending_verification', $applicant->fresh()->status);

        $this->actingAs($admin)->post("/admin/verifications/{$applicant->id}/decision", ['decision' => 'approve', 'dob_matches' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('verified', $applicant->fresh()->status);
        // A rejection doesn't need it.
        $other = $this->onboardedBorrower();
        $this->actingAs($admin)->post("/admin/verifications/{$other->id}/decision", ['decision' => 'reject', 'reason' => 'The ID card photo is blurred.'])->assertSessionHasNoErrors();
    }

    public function test_tc_69_g19_an_account_without_a_date_of_birth_cant_be_approved(): void
    {
        $admin = User::factory()->admin()->create();
        $applicant = $this->onboardedBorrower(['date_of_birth' => null]);

        $this->actingAs($admin)->post("/admin/verifications/{$applicant->id}/decision", ['decision' => 'approve', 'dob_matches' => '1'])
            ->assertSessionHasErrors(['decision' => 'This account can\'t be approved yet: it has no date of birth to check against the ID card.']);
    }

    // ---- Accounts from before PB-69 ------------------------------------------------------------

    public function test_tc_69_g20_an_older_account_without_a_date_of_birth_cant_pledge_or_submit_until_it_adds_one(): void
    {
        $investor = $this->verifiedIndividual();
        $investor->forceFill(['date_of_birth' => null])->save();
        $borrower = User::factory()->borrower()->verified()->create(['date_of_birth' => null]);
        BorrowerProfile::factory()->individual()->for($borrower)->create();
        $campaign = Campaign::factory()->live()->create();

        $pledge = Gate::forUser($investor->fresh())->inspect('pledge', $campaign);
        $this->assertSame(CampaignPolicy::NEEDS_DATE_OF_BIRTH, $pledge->code());
        $request = Gate::forUser($borrower->fresh())->inspect('create', Campaign::class);
        $this->assertSame(FinancingGate::DATE_OF_BIRTH_MISSING, $request->code());
        $this->assertStringStartsWith('Your date of birth is missing.', $request->message());

        $this->actingAs($borrower)->get('/borrower/campaigns/create')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.needs_date_of_birth', true)
                ->where('blocked.action.href', route('account.date-of-birth')));
        $this->actingAs($investor)->get("/investor/campaigns/{$campaign->id}")
            ->assertInertia(fn (Assert $page) => $page->where('pledge.actionUrl', route('account.date-of-birth'))->where('pledge.actionLabel', 'Add your date of birth'));
    }

    public function test_tc_69_g21_administrators_are_exempt(): void
    {
        $admin = User::factory()->admin()->create(['date_of_birth' => null]);

        $this->assertFalse($admin->needsDateOfBirth());
        $this->actingAs($admin)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('auth.user.needs_date_of_birth', false));
    }

    public function test_tc_69_g22_adding_an_adult_date_of_birth_lifts_the_gate_and_keeps_the_date_out_of_the_log(): void
    {
        Carbon::setTestNow('2026-12-07 06:00:00');
        $investor = $this->verifiedIndividual();
        $investor->forceFill(['date_of_birth' => null])->save();

        $this->actingAs($investor)->get('/account/date-of-birth')->assertInertia(fn (Assert $page) => $page->component('Account/DateOfBirth'));
        $this->actingAs($investor)->post('/account/date-of-birth', ['date_of_birth' => '1988-05-20'])
            ->assertRedirect('/individual')->assertSessionHas('status', 'Thank you. Your date of birth has been added.');

        $investor->refresh();
        $this->assertSame('1988-05-20', $investor->date_of_birth);
        $this->assertFalse($investor->needsDateOfBirth());
        $entry = AuditLog::where('action', 'account.date_of_birth_added')->sole();
        $this->assertSame(['adult' => true], $entry->details);
        // Asked once: corrections go through Update KYC.
        $this->actingAs($investor)->get('/account/date-of-birth')->assertRedirect('/individual');
        $this->actingAs($investor)->post('/account/date-of-birth', ['date_of_birth' => '1970-01-01'])->assertForbidden();
    }

    public function test_tc_69_g23_a_date_under_18_restricts_the_account_and_flags_it_to_administrators(): void
    {
        Carbon::setTestNow('2026-12-07 06:00:00');
        $investor = $this->verifiedIndividual();
        $investor->forceFill(['date_of_birth' => null])->save();
        $campaign = Campaign::factory()->live()->create();

        $this->actingAs($investor)->post('/account/date-of-birth', ['date_of_birth' => '2010-02-02'])->assertRedirect('/individual');

        $investor->refresh();
        $this->assertTrue($investor->isAgeRestricted());
        $this->assertSame(CampaignPolicy::AGE_RESTRICTED, Gate::forUser($investor)->inspect('pledge', $campaign)->message());
        $this->assertSame(['adult' => false], AuditLog::where('action', 'account.date_of_birth_added')->sole()->details);
        $this->assertSame(1, AuditLog::where('action', 'account.age_restricted')->count());
        $this->actingAs($investor)->get('/individual')->assertInertia(fn (Assert $page) => $page->where('auth.user.age_restricted', true));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/users')
            ->assertInertia(fn (Assert $page) => $page->where('users.data', fn ($rows) => collect($rows)->firstWhere('id', $investor->id)['age_restricted_at'] !== null));
    }

    // ---- The rule itself -----------------------------------------------------------------------

    public function test_tc_69_g24_the_rule_on_a_given_day(): void
    {
        $on = CarbonImmutable::parse('2026-12-08', Age::TIMEZONE);

        $this->assertSame('2008-12-08', Age::latestAdultBirthDate($on));
        $this->assertTrue(Age::isAdult('2008-12-08', $on));
        $this->assertFalse(Age::isAdult('2008-12-09', $on));
        $this->assertSame('8 Dec 2008', Age::display('2008-12-08'));
        $this->assertNull(Age::display(null));
    }
}
