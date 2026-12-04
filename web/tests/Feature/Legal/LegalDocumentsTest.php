<?php

namespace Tests\Feature\Legal;

use App\Models\BorrowerProfile;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ShariahWording;
use Tests\TestCase;

/**
 * PB-65: the legal documents as versioned content, their public pages, and consent: recorded at
 * registration (Terms and Privacy Policy) and at Start investing (Risk Disclosure) with the
 * version, time and IP address; backfilled for accounts that existed before.
 */
class LegalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function pages(): array
    {
        return [
            'TC-65-L01 Terms of Use' => ['/terms', 'Terms of Use', 'Who can use it'],
            'TC-65-L02 Privacy Policy' => ['/privacy', 'Privacy Policy', 'How long we keep it'],
            'TC-65-L03 Risk Disclosure' => ['/risk-disclosure', 'Risk Disclosure', 'Your capital is at risk'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_document_is_public_with_its_version_date_and_contents(string $url, string $title, string $section): void
    {
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Legal/Show')
            ->where('document.title', $title)
            ->where('document.version', '1.0')
            ->where('document.effective', '2026-12-05')
            ->where('document.contents', fn ($contents) => collect($contents)->pluck('title')->contains($section))
            ->where('document.html', fn ($html) => str_contains($html, 'academic prototype') && str_contains($html, '<h2 id='))
            ->has('others', 2));
    }

    public function test_tc_65_l04_every_document_says_it_is_a_prototype_not_reviewed_by_a_lawyer_and_never_promises(): void
    {
        foreach (array_keys(LegalDocuments::CURRENT) as $slug) {
            $text = strip_tags(LegalDocuments::render($slug)['html']);
            $this->assertStringContainsString('academic prototype', $text, $slug);
            $this->assertStringContainsString('not been reviewed by a lawyer', $text, $slug);
            $this->assertDoesNotMatchRegularExpression('/guarantee/i', $text, $slug);
        }
    }

    public function test_tc_65_l05_the_privacy_policy_covers_what_the_code_does(): void
    {
        $text = strip_tags(LegalDocuments::render(LegalDocuments::PRIVACY)['html']);
        foreach ([
            'one-way hash', 'encrypted', 'never receives your name', 'advisory', 'An administrator reviews every request',
            'Investors never see a borrower\'s personal details', 'IP address', 'proof of consent', 'Download my data',
            'Update KYC', 'only essential cookies', 'no tracking', 'landing mode', 'theme',
        ] as $claim) {
            $this->assertStringContainsString($claim, $text, "The Privacy Policy should say: {$claim}");
        }
    }

    public function test_tc_65_l06_registration_requires_consent_and_records_the_versions_time_and_ip(): void
    {
        Carbon::setTestNow('2026-12-05 09:00:00');
        $input = ['name' => 'Aisha Ibrahim', 'email' => 'aisha@example.com', 'password' => 'Secure#2026', 'password_confirmation' => 'Secure#2026', 'account_type' => 'individual'];

        $this->post('/register', $input)->assertSessionHasErrors(['terms' => 'To create an account, agree to the Terms of Use and the Privacy Policy.']);
        $this->assertSame(0, User::count());

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->post('/register', [...$input, 'terms' => '1'])->assertRedirect('/individual');
        $rows = LegalAcceptance::get()->sortBy('document')->values();
        $this->assertSame([['privacy', '1.0', 'registration', '203.0.113.5'], ['terms', '1.0', 'registration', '203.0.113.5']], $rows->map(fn ($r) => [$r->document, $r->version, $r->source, $r->ip_address])->all());
        $this->assertSame('2026-12-05 09:00:00', $rows[0]->accepted_at->toDateTimeString());
    }

    public function test_tc_65_l07_the_registration_page_links_the_documents_it_asks_you_to_agree_to(): void
    {
        $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('legal', fn ($legal) => collect($legal)->pluck('url')->all() === ['/terms', '/privacy']));
    }

    public function test_tc_65_l08_start_investing_records_the_risk_disclosure(): void
    {
        $user = User::factory()->individual()->verified()->create();
        BorrowerProfile::factory()->for($user)->individual()->withoutFinances()->create();

        $this->actingAs($user)->get('/individual/start-investing')->assertInertia(fn (Assert $page) => $page->where('riskDisclosure.version', '1.0'));
        $this->actingAs($user)->post('/individual/start-investing', ['accepted' => true, 'shariah_only' => false])->assertSessionHasNoErrors();

        $row = LegalAcceptance::where('user_id', $user->id)->sole();
        $this->assertSame(['risk_disclosure', '1.0', 'start_investing'], [$row->document, $row->version, $row->source]);
    }

    public function test_tc_65_l09_the_backfill_gives_existing_accounts_a_record_once_marked_as_backfilled(): void
    {
        $older = User::factory()->borrower()->verified()->create(['created_at' => '2026-11-01 08:00:00']);
        $investor = User::factory()->investor()->verified()->create(['investing_enabled_at' => '2026-11-10 08:00:00']);

        LegalAcceptances::backfill();
        LegalAcceptances::backfill(); // runs twice, adds nothing more

        $this->assertSame(2, LegalAcceptance::where('user_id', $older->id)->count());
        $this->assertSame(3, LegalAcceptance::where('user_id', $investor->id)->count());
        $this->assertSame(['backfill'], LegalAcceptance::distinct()->pluck('source')->all());
        $this->assertNull(LegalAcceptance::first()->ip_address);
        $this->assertSame('2026-11-01 08:00:00', LegalAcceptance::where('user_id', $older->id)->first()->accepted_at->toDateTimeString());
        $this->assertSame('2026-11-10 08:00:00', LegalAcceptance::where(['user_id' => $investor->id, 'document' => 'risk_disclosure'])->sole()->accepted_at->toDateTimeString());
    }

    public function test_tc_65_l10_settings_shows_each_document_with_the_version_and_date_accepted(): void
    {
        $user = User::factory()->investor()->verified()->create();
        LegalAcceptances::record($user, ['terms'], 'registration', '203.0.113.5');

        $this->actingAs($user)->get('/individual/settings')->assertInertia(fn (Assert $page) => $page
            ->where('legal.0.slug', 'terms')
            ->where('legal.0.accepted.version', '1.0')
            ->where('legal.0.accepted.current', true)
            ->where('legal.1.accepted', null));
    }

    public function test_tc_65_l11_no_document_says_interest_or_guaranteed_about_shariah_contracts_outside_the_conventional_explanation(): void
    {
        // The Risk Disclosure names conventional interest once, to explain the difference; the
        // Shariah parts and the other documents never promise or guarantee anything.
        $terms = strip_tags(LegalDocuments::render(LegalDocuments::TERMS)['html']);
        $this->assertStringContainsString('never charges or shows interest', $terms);
        $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, str_replace('never charges or shows interest', '', $terms));
    }
}
