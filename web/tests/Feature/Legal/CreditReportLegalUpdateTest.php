<?php

namespace Tests\Feature\Legal;

use App\Models\LegalAcceptance;
use App\Models\User;
use App\Support\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PB-69: the Privacy Policy is published as 1.2, describing the date of birth and age check and
 * the automatic credit report checks. Anyone who accepted an earlier version accepts 1.2 first.
 */
class CreditReportLegalUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc_69_l01_the_policy_describes_the_age_check_and_what_is_kept_from_a_credit_report(): void
    {
        $text = LegalDocuments::render(LegalDocuments::PRIVACY)['text'];

        foreach (['date of birth', '18 or over', 'no account is created', 'MMA Self Inquiry Consumer Credit Report', '24-month payment history',
            'not your address, phone number, employer, lenders’ names or account numbers', 'nothing is approved or refused automatically',
            'can’t confirm the report was issued by MMA'] as $phrase) {
            $this->assertStringContainsString($phrase, str_replace("'", '’', $text), $phrase);
        }
        $this->assertDoesNotMatchRegularExpression('/\b(interest|guaranteed)\b/i', $text);
    }

    public function test_tc_69_l02_someone_who_accepted_1_1_is_asked_to_accept_1_2(): void
    {
        $user = User::factory()->investor()->verified()->create();
        foreach ([LegalDocuments::TERMS => '1.0', LegalDocuments::PRIVACY => '1.1', LegalDocuments::RISK => '1.1'] as $document => $version) {
            LegalAcceptance::create(['user_id' => $user->id, 'document' => $document, 'version' => $version, 'accepted_at' => now(), 'source' => LegalAcceptance::SOURCE_REGISTRATION]);
        }

        $this->actingAs($user)->get('/individual')->assertRedirect('/legal/accept');
        $this->actingAs($user)->get('/legal/accept')->assertInertia(fn (Assert $page) => $page->has('documents', 1)->where('documents.0.version', '1.2'));
    }
}
