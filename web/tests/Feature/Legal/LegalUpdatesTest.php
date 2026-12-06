<?php

namespace Tests\Feature\Legal;

use App\Models\LegalAcceptance;
use App\Models\User;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PB-65 review, item 3: the Terms and the Privacy Policy say users are asked to accept a new
 * version. RequireCurrentLegalAcceptance does that: a user who accepted an earlier version of a
 * document is sent to "We've updated our documents" on their next page, and every other page waits
 * until they accept; acceptance is recorded in legal_acceptances (source `update`).
 */
class LegalUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        LegalDocuments::reset();

        parent::tearDown();
    }

    private function userWhoAcceptedVersionOne(string $state = 'individual'): User
    {
        $user = User::factory()->{$state}()->verified()->create();
        LegalAcceptances::record($user, LegalDocuments::AT_REGISTRATION, LegalAcceptance::SOURCE_REGISTRATION, '203.0.113.5');

        return $user;
    }

    private static function newTerms(): void
    {
        LegalDocuments::publishForTesting([LegalDocuments::TERMS => ['version' => '1.1', 'effective' => '2027-01-05']]);
    }

    public function test_tc_65_l01_with_every_version_accepted_pages_open_as_usual(): void
    {
        $this->actingAs($this->userWhoAcceptedVersionOne())->get('/individual')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Individual/Portal'));
    }

    public function test_tc_65_l02_a_newer_version_sends_the_user_to_the_accept_screen_from_any_page(): void
    {
        $user = $this->userWhoAcceptedVersionOne();
        self::newTerms();

        foreach (['/individual', '/individual/wallet', '/individual/settings'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect('/legal/accept');
        }
        // A form is refused too, and not remembered as a page to return to.
        $this->actingAs($user)->patch('/account/appearance', ['sidebar' => 'expanded'])->assertRedirect('/legal/accept');
        $this->assertSame('collapsed', $user->fresh()->sidebar);
    }

    public function test_tc_65_l03_the_screen_lists_only_the_outdated_documents_with_links(): void
    {
        $user = $this->userWhoAcceptedVersionOne();
        self::newTerms();

        $this->actingAs($user)->get('/legal/accept')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/AcceptLegalUpdates')
            ->has('documents', 1)
            ->where('documents.0', ['slug' => 'terms', 'title' => 'Terms of Use', 'url' => '/terms', 'version' => '1.1', 'effective' => '2027-01-05']));
    }

    public function test_tc_65_l04_the_documents_and_sign_out_stay_open_while_acceptance_is_pending(): void
    {
        $user = $this->userWhoAcceptedVersionOne();
        self::newTerms();

        $this->actingAs($user)->get('/privacy')->assertOk();
        $this->actingAs($user)->get('/risk-disclosure')->assertOk();
        $this->actingAs($user)->post('/logout')->assertRedirect();
        $this->assertGuest();
    }

    public function test_tc_65_l05_accepting_records_the_new_version_and_goes_on_to_the_page_they_were_opening(): void
    {
        $user = $this->userWhoAcceptedVersionOne();
        self::newTerms();

        $this->actingAs($user)->get('/individual/wallet')->assertRedirect('/legal/accept');
        $this->actingAs($user)->post('/legal/accept', [], ['REMOTE_ADDR' => '198.51.100.7'])
            ->assertRedirect('/individual/wallet')
            ->assertSessionHas('status', 'Thank you. You have accepted the updated documents.');

        $row = LegalAcceptance::where(['user_id' => $user->id, 'document' => 'terms', 'version' => '1.1'])->sole();
        $this->assertSame('update', $row->source);
        $this->assertSame('198.51.100.7', $row->ip_address);
        $this->assertSame(1, LegalAcceptance::where(['user_id' => $user->id, 'document' => 'terms', 'version' => '1.0'])->count(), 'The earlier acceptance is kept.');
        $this->actingAs($user)->get('/individual/wallet')->assertOk();
        $this->actingAs($user)->get('/legal/accept')->assertRedirect('/individual');
    }

    public function test_tc_65_l06_a_document_never_accepted_is_not_asked_for(): void
    {
        // The Risk Disclosure is accepted at Start investing; a new version doesn't stop someone
        // who never invested.
        $user = $this->userWhoAcceptedVersionOne();
        LegalDocuments::publishForTesting([LegalDocuments::RISK => ['version' => '1.1', 'effective' => '2027-01-05']]);

        $this->actingAs($user)->get('/individual')->assertOk();
        $this->assertSame([], LegalAcceptances::outdated($user));
    }

    public function test_tc_65_l07_an_investor_is_asked_for_a_new_risk_disclosure(): void
    {
        $user = $this->userWhoAcceptedVersionOne('investor');
        LegalAcceptances::record($user, [LegalDocuments::RISK], LegalAcceptance::SOURCE_START_INVESTING, null);
        LegalDocuments::publishForTesting([LegalDocuments::RISK => ['version' => '1.2', 'effective' => '2027-01-05']]);

        $this->assertSame([LegalDocuments::RISK], LegalAcceptances::outdated($user));
        $this->actingAs($user)->get('/investor/campaigns')->assertRedirect('/legal/accept');
    }

    public function test_tc_65_l08_administrators_and_smes_are_asked_too_and_guests_are_not(): void
    {
        $admin = $this->userWhoAcceptedVersionOne('admin');
        $sme = $this->userWhoAcceptedVersionOne('sme');
        self::newTerms();

        $this->actingAs($admin)->get('/admin')->assertRedirect('/legal/accept');
        $this->actingAs($sme)->get('/borrower')->assertRedirect('/legal/accept');
        auth()->logout();
        $this->get('/login')->assertOk();
    }
}
