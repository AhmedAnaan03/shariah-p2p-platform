<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\AccountType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state: an Individual with borrowing on, pending verification
     * (what a "borrower" was before account types, ACCOUNTS-1).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_type' => AccountType::INDIVIDUAL,
            'borrowing_enabled_at' => now(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => 'pending_verification',
            'remember_token' => Str::random(10),
            // PB-69: every customer gives a date of birth at registration (18 or over).
            'date_of_birth' => fake()->dateTimeBetween('-60 years', '-21 years')->format('Y-m-d'),
        ];
    }

    /**
     * ACCOUNTS-1: an Individual with neither side switched on yet.
     */
    public function individual(): static
    {
        return $this->state(fn () => ['account_type' => AccountType::INDIVIDUAL, 'investing_enabled_at' => null, 'borrowing_enabled_at' => null]);
    }

    /**
     * An Individual with borrowing on (only). A BorrowerProfile made for the user with the SME
     * type turns the account into an SME (BorrowerProfileFactory), so tests written before
     * account types keep meaning what they did.
     */
    public function borrower(): static
    {
        return $this->state(fn () => ['account_type' => AccountType::INDIVIDUAL, 'investing_enabled_at' => null, 'borrowing_enabled_at' => now()]);
    }

    /**
     * An Individual with investing on (only).
     */
    public function investor(): static
    {
        return $this->state(fn () => ['account_type' => AccountType::INDIVIDUAL, 'investing_enabled_at' => now(), 'borrowing_enabled_at' => null]);
    }

    /**
     * An Individual with both sides on.
     */
    public function investorAndBorrower(): static
    {
        return $this->state(fn () => ['account_type' => AccountType::INDIVIDUAL, 'investing_enabled_at' => now(), 'borrowing_enabled_at' => now()]);
    }

    /**
     * An SME: a borrowing account from sign-up.
     */
    public function sme(): static
    {
        return $this->state(fn () => ['account_type' => AccountType::SME, 'investing_enabled_at' => null, 'borrowing_enabled_at' => now()]);
    }

    public function admin(): static
    {
        return $this->state(fn () => ['account_type' => AccountType::ADMIN, 'investing_enabled_at' => null, 'borrowing_enabled_at' => null, 'status' => 'verified']);
    }

    /**
     * An account an administrator has approved.
     */
    public function verified(): static
    {
        // PB-62: verified now, so the periodic review is current.
        return $this->state(fn () => ['status' => 'verified', 'kyc_reviewed_at' => now()]);
    }

    /**
     * PB-65: Shariah mode switched on (or off) with the toggle.
     */
    public function shariahMode(bool $on = true): static
    {
        return $this->state(fn () => ['shariah_mode' => $on]);
    }

    /**
     * PB-62: the details were last verified or confirmed this many days ago. With the default
     * periods an account with borrowing on is overdue after 90 days, any other after 365.
     */
    public function kycReviewedDaysAgo(int $days): static
    {
        return $this->state(fn () => ['kyc_reviewed_at' => now()->subDays($days)]);
    }

    /**
     * A pending account the user has submitted for verification at the end of onboarding (PB-53).
     */
    public function submitted(): static
    {
        return $this->state(fn () => ['verification_submitted_at' => now()]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
