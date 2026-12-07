<?php

namespace Tests\Feature\Onboarding;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOnboardedUsers;
use Tests\TestCase;

/**
 * PB-58: the financial profile, an onboarding step verified by the administrator with KYC.
 * Monthly income is asked (annual = × 12 for the model). ACCOUNTS-1: an SME's step only; an
 * Individual gives the same figures with "Apply for financing" (FinancingApplicationTest).
 */
class FinancialProfileStepTest extends TestCase
{
    use CreatesOnboardedUsers, RefreshDatabase;

    /**
     * A valid financial profile. Each test changes only what it is about.
     *
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'monthly_income' => '40000',
            'monthly_debt_repayments' => '6000',
            'employment_years' => '7',
            'housing' => 'own_with_home_loan',
            'open_credit_lines' => '3',
            'late_payments_2y' => '1',
            'public_records' => '0',
            // An SME's business figures, asked in the same step (PB-62).
            'monthly_profit' => '20000',
            'revenue_latest_year' => '900000',
            'revenue_previous_year' => '800000',
            'monthly_business_commitments' => '0',
            // The business-loan model's two answers (PB-67).
            'employees' => '6',
            'is_franchise' => false,
        ], $overrides);
    }

    /**
     * An SME at the finance step: details and address saved, finances not yet.
     */
    private function borrowerAtFinances(): User
    {
        $borrower = User::factory()->sme()->create();
        BorrowerProfile::factory()->withoutFinances()->withoutBusinessFigures()->for($borrower)->create();

        return $borrower;
    }

    private function save(User $borrower, array $input)
    {
        return $this->actingAs($borrower)->from('/borrower/onboarding/finances')->put('/borrower/onboarding/finances', $input);
    }

    public function test_the_finance_step_comes_after_the_address_and_asks_for_monthly_income(): void
    {
        $borrower = $this->borrowerAtFinances();

        $this->actingAs($borrower)->get('/borrower/onboarding')->assertRedirect('/borrower/onboarding/finances');
        $this->actingAs($borrower)->get('/borrower/onboarding/finances')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Finances')
                ->where('finances.monthly_income', '')
                ->where('isSme', true)
                ->has('housing', 4)
                ->has('employmentYears', 11)
                ->where('wizard.steps.2.key', 'finances')
            );
    }

    public function test_a_valid_profile_is_saved_and_the_wizard_moves_on(): void
    {
        $borrower = $this->borrowerAtFinances();

        $this->save($borrower, $this->input(['monthly_income' => '40,000.50']))
            ->assertRedirect('/borrower/onboarding/documents')
            ->assertSessionHas('status', 'Your financial profile has been saved.');

        $profile = $borrower->fresh()->borrowerProfile;
        $this->assertSame('40000.50', $profile->monthly_income, 'Separators typed by hand are removed.');
        $this->assertSame('6000.00', $profile->monthly_debt_repayments);
        $this->assertSame(7, $profile->employment_years);
        $this->assertSame('own_with_home_loan', $profile->housing);
        $this->assertSame([3, 1, 0], [$profile->open_credit_lines, $profile->late_payments_2y, $profile->public_records]);
        $this->assertTrue($profile->hasFinancialProfile());
    }

    /**
     * Blank and invalid inputs: [changed input, field, expected message].
     *
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidInputs(): array
    {
        $count = 'Enter a whole number from 0 to 99. Enter 0 if none.';
        $employment = 'Choose how long you have been in your job or running the business.';

        return [
            'income blank' => [['monthly_income' => ''], 'monthly_income', 'Enter your monthly income before tax.'],
            'income zero' => [['monthly_income' => '0'], 'monthly_income', 'Your monthly income must be more than 0.'],
            'income negative' => [['monthly_income' => '-100'], 'monthly_income', 'Your monthly income must be more than 0.'],
            'income in words' => [['monthly_income' => 'a lot'], 'monthly_income', 'Enter your monthly income as a number, like 40000.'],
            'income with 3 decimals' => [['monthly_income' => '1000.555'], 'monthly_income', 'Enter your monthly income with at most 2 decimal places.'],
            'income too large' => [['monthly_income' => '10000001'], 'monthly_income', 'Check your monthly income: it must be MVR 10,000,000 or less.'],
            'repayments blank' => [['monthly_debt_repayments' => ''], 'monthly_debt_repayments', 'Enter what you repay each month on existing loans and cards. Enter 0 if nothing.'],
            'repayments negative' => [['monthly_debt_repayments' => '-50'], 'monthly_debt_repayments', 'Monthly repayments can\'t be negative. Enter 0 if nothing.'],
            'employment blank' => [['employment_years' => ''], 'employment_years', $employment],
            'employment 11 years' => [['employment_years' => '11'], 'employment_years', $employment],
            'housing blank' => [['housing' => ''], 'housing', 'Choose your housing situation.'],
            'housing not offered' => [['housing' => 'castle'], 'housing', 'Choose your housing situation from the list.'],
            'open credit lines blank' => [['open_credit_lines' => ''], 'open_credit_lines', 'Enter how many loans, financing facilities and credit cards you have open. Enter 0 if none.'],
            'open credit lines 1.5' => [['open_credit_lines' => '1.5'], 'open_credit_lines', $count],
            'late payments 100' => [['late_payments_2y' => '100'], 'late_payments_2y', $count],
            'public records text' => [['public_records' => 'none'], 'public_records', $count],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_refused_with_a_clear_message(array $change, string $field, string $message): void
    {
        $borrower = $this->borrowerAtFinances();

        $this->save($borrower, $this->input($change))
            ->assertRedirect('/borrower/onboarding/finances')
            ->assertSessionHasErrors([$field => $message]);

        $this->assertNull($borrower->fresh()->borrowerProfile->monthly_income, 'Nothing is saved.');
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function boundaries(): array
    {
        return [
            'smallest income' => [['monthly_income' => '0.01']],
            'largest income' => [['monthly_income' => '10000000']],
            'no repayments' => [['monthly_debt_repayments' => '0']],
            'less than a year' => [['employment_years' => '0']],
            'ten years or more' => [['employment_years' => '10']],
            'family home' => [['housing' => 'family_home']],
            'counts at 0' => [['open_credit_lines' => '0', 'late_payments_2y' => '0', 'public_records' => '0']],
            'counts at 99' => [['open_credit_lines' => '99', 'late_payments_2y' => '99', 'public_records' => '99']],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_boundary_values_are_accepted(array $change): void
    {
        $this->save($this->borrowerAtFinances(), $this->input($change))->assertSessionHasNoErrors();
    }

    public function test_without_a_financial_profile_the_account_cannot_be_submitted(): void
    {
        $borrower = $this->borrowerAtFinances();
        $this->fillSlots($borrower);

        $this->actingAs($borrower)->post('/borrower/onboarding/submit')->assertRedirect('/borrower/onboarding/finances');
        $this->assertNull($borrower->fresh()->verification_submitted_at);
    }

    public function test_a_verified_borrower_changes_it_in_update_kyc_not_here(): void
    {
        // PB-62 replaces PB-58's rule (a change sent the whole account back to pending): the
        // finance step locks like the others, and changes go to Update KYC as a reviewed update.
        $borrower = $this->onboardedBorrower(['status' => 'verified', 'kyc_reviewed_at' => now()], sme: true);
        // Compared with the value before, not with 55000: the factory's random income is
        // sometimes exactly 55,000, which made this test fail about once in 106 runs.
        $before = $borrower->borrowerProfile->monthly_income;

        $this->actingAs($borrower)->get('/borrower/onboarding/finances')->assertRedirect('/borrower/kyc');
        $this->save($borrower, $this->input(['monthly_income' => (string) ((int) $before + 1000)]))->assertForbidden();

        $borrower->refresh();
        $this->assertSame('verified', $borrower->status);
        $this->assertSame($before, $borrower->borrowerProfile->monthly_income);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_a_verified_borrower_still_cannot_change_their_other_details(): void
    {
        $borrower = $this->onboardedBorrower(['status' => 'verified', 'kyc_reviewed_at' => now()], sme: true);

        $this->actingAs($borrower)->get('/borrower/onboarding/profile')->assertRedirect('/borrower/kyc');
        $this->actingAs($borrower)->put('/borrower/onboarding/profile', [])->assertForbidden();
    }

    public function test_a_rejected_borrower_stays_rejected_until_they_submit_again(): void
    {
        $borrower = $this->onboardedBorrower(['status' => 'rejected', 'status_reason' => 'Financial statement unreadable.'], sme: true);

        $this->save($borrower, $this->input(['monthly_income' => '30000']))->assertSessionHasNoErrors();

        $this->assertSame('rejected', $borrower->fresh()->status);
    }

    public function test_a_suspended_borrower_cannot_change_it(): void
    {
        $borrower = $this->onboardedBorrower(['status' => 'suspended'], sme: true);
        $income = $borrower->borrowerProfile->monthly_income;

        // PB-43: a suspended account is signed out before the request reaches the step.
        $this->save($borrower, $this->input(['monthly_income' => '30000']))->assertRedirect('/login');
        $this->assertGuest();
        $this->assertEquals($income, $borrower->borrowerProfile->fresh()->monthly_income);
    }

    public function test_the_administrator_sees_the_financial_profile_on_the_verification_record(): void
    {
        $borrower = $this->onboardedBorrower(sme: true);
        $borrower->borrowerProfile->update(['monthly_income' => 25_000]);

        $this->actingAs(User::factory()->admin()->create())->get("/admin/verifications/{$borrower->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('profile', fn ($rows) => collect($rows)->pluck('value', 'label')->only(['Monthly income', 'Annual income (monthly × 12)'])->all() === [
                    'Monthly income' => 'MVR 25,000.00',
                    'Annual income (monthly × 12)' => 'MVR 300,000.00',
                ])
                ->where('profile', fn ($rows) => collect($rows)->pluck('label')->contains('Repayments 30 or more days late in the past 2 years'))
            );
    }

    public function test_an_individuals_wizard_has_no_finance_step(): void
    {
        // ACCOUNTS-1: an Individual is verified on identity only.
        $this->actingAs(User::factory()->individual()->create())->get('/individual/onboarding/finances')->assertNotFound();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function otherAccounts(): array
    {
        return ['an Individual' => ['borrower'], 'admin' => ['admin']];
    }

    #[DataProvider('otherAccounts')]
    public function test_only_an_sme_has_the_finance_step(string $state): void
    {
        $user = User::factory()->{$state}()->create();

        $this->actingAs($user)->put('/borrower/onboarding/finances', $this->input())->assertForbidden();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->put('/borrower/onboarding/finances', $this->input())->assertRedirect('/login');
    }
}
