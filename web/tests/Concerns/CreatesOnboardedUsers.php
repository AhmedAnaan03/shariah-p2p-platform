<?php

namespace Tests\Concerns;

use App\Models\BorrowerProfile;
use App\Models\KycDocument;
use App\Models\User;
use App\Support\DocumentSlots;

/**
 * Individuals and SMEs at a given point of the onboarding wizard (PB-53), for tests that need an
 * account the admin can review without walking through every step.
 *
 * ACCOUNTS-1: an Individual's wizard is their identity only, and neither side is switched on until
 * after verification. onboardedBorrower() and onboardedInvestor() keep their names from before
 * account types: both make an Individual (or, with $sme, an SME).
 */
trait CreatesOnboardedUsers
{
    /**
     * An account that has finished every step: details, address, every document slot filled,
     * and (unless $submitted is false) submitted for verification. An Individual by default, an
     * SME (with its finances and business figures) with $sme.
     *
     * @param  array<string, mixed>  $attributes  for the user
     */
    protected function onboardedBorrower(array $attributes = [], bool $sme = false, bool $submitted = true): User
    {
        $factory = $sme ? User::factory()->sme() : User::factory()->individual();
        $user = ($submitted ? $factory->submitted() : $factory)->create($attributes);
        ($sme ? BorrowerProfile::factory() : BorrowerProfile::factory()->individual()->withoutFinances())->for($user)->create();

        return $this->fillSlots($user);
    }

    /**
     * An Individual who has finished every step (the same as onboardedBorrower() without $sme).
     *
     * @param  array<string, mixed>  $attributes  for the user
     */
    protected function onboardedInvestor(array $attributes = [], bool $submitted = true): User
    {
        return $this->onboardedBorrower($attributes, false, $submitted);
    }

    /**
     * One pending document in each slot verification checks, except the types in $except.
     *
     * @param  list<string>  $except
     */
    protected function fillSlots(User $user, array $except = []): User
    {
        $user->unsetRelations();

        foreach (array_diff(DocumentSlots::verificationTypesFor($user), $except) as $type) {
            KycDocument::factory()->for($user)->ofType($type)->create(['original_name' => "{$type}.pdf"]);
        }

        return $user->unsetRelations();
    }
}
