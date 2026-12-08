<?php

namespace Tests\Feature\Legal;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\LegalAcceptance;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use App\Support\MudarabahPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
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
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function pages(): array
    {
        return [
            'TC-65-L01 Terms of Use' => ['/terms', 'Terms of Use', 'Who can use it', '1.0', '2026-12-05'],
            // PB-67: the Privacy Policy and Risk Disclosure are at 1.1, for the business-loan model.
            'TC-65-L02 Privacy Policy' => ['/privacy', 'Privacy Policy', 'Credit report checks', '1.2', '2026-12-09'],
            'TC-65-L03 Risk Disclosure' => ['/risk-disclosure', 'Risk Disclosure', 'Your capital is at risk', '1.1', '2026-12-08'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_document_is_public_with_its_version_date_and_contents(string $url, string $title, string $section, string $version, string $effective): void
    {
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Legal/Show')
            ->where('document.title', $title)
            ->where('document.version', $version)
            ->where('document.effective', $effective)
            ->where('document.contents', fn ($contents) => collect($contents)->pluck('title')->contains($section))
            ->where('document.notice.title', 'Amanah P2P is an academic prototype.')
            ->where('document.sections', fn ($sections) => collect($sections)->every(fn ($section) => $section['id'] !== '' && $section['html'] !== ''))
            ->has('documents', 3)
            ->where('documents.0.description', 'How the platform works, and what you agree to'));
    }

    public function test_tc_65_l04_every_document_says_it_is_a_prototype_not_reviewed_by_a_lawyer_and_never_promises(): void
    {
        foreach (array_keys(LegalDocuments::CURRENT) as $slug) {
            $text = LegalDocuments::render($slug)['text'];
            $this->assertStringContainsString('academic prototype', $text, $slug);
            $this->assertStringContainsString('not been reviewed by a lawyer', $text, $slug);
            $this->assertDoesNotMatchRegularExpression('/guarantee/i', $text, $slug);
        }
    }

    public function test_tc_65_l05_the_privacy_policy_covers_what_the_code_does(): void
    {
        $text = LegalDocuments::render(LegalDocuments::PRIVACY)['text'];
        foreach ([
            'one-way hash', 'encrypted', 'never receives your name', 'advisory', 'An administrator reviews every request',
            'Investors never see a borrower\'s personal details', 'IP address', 'proof of consent', 'Download my data',
            'Update KYC', 'no tracking or advertising cookies', 'landing_mode', 'theme_choice', 'Individual borrower',
            'If the prototype were hosted, the hosting and email providers would process data on our behalf.',
            'encrypted with the platform\'s secret key before they are stored',
        ] as $claim) {
            $this->assertStringContainsString($claim, $text, "The Privacy Policy should say: {$claim}");
        }
    }

    public function test_tc_65_l06_registration_requires_consent_and_records_the_versions_time_and_ip(): void
    {
        Carbon::setTestNow('2026-12-05 09:00:00');
        $input = ['name' => 'Aisha Ibrahim', 'email' => 'aisha@example.com', 'password' => 'Secure#2026', 'password_confirmation' => 'Secure#2026', 'account_type' => 'individual', 'date_of_birth' => '1990-03-12'];

        $this->post('/register', $input)->assertSessionHasErrors(['terms' => 'To create an account, agree to the Terms and Privacy Policy.']);
        $this->assertSame(0, User::count());

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->post('/register', [...$input, 'terms' => '1'])->assertRedirect('/individual');
        $rows = LegalAcceptance::get()->sortBy('document')->values();
        $this->assertSame([['privacy', '1.2', 'registration', '203.0.113.5'], ['terms', '1.0', 'registration', '203.0.113.5']], $rows->map(fn ($r) => [$r->document, $r->version, $r->source, $r->ip_address])->all());
        $this->assertSame('2026-12-05 09:00:00', $rows[0]->accepted_at->toDateTimeString());
    }

    public function test_tc_65_l07_the_registration_page_links_the_documents_it_asks_you_to_agree_to(): void
    {
        $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('legal', fn ($legal) => collect($legal)->pluck('url')->all() === ['/terms', '/privacy']));
    }

    public function test_tc_70_19_the_registration_page_is_given_each_documents_version_in_force(): void
    {
        $expected = array_map(fn (string $slug) => LegalDocuments::CURRENT[$slug]['version'], LegalDocuments::AT_REGISTRATION);

        $this->get('/register')->assertInertia(fn (Assert $page) => $page->where('legal', fn ($legal) => collect($legal)->pluck('version')->all() === $expected));
    }

    /** @return array<string, array{string, string}> */
    public static function newAccounts(): array
    {
        return ['Individual' => ['individual', '/individual'], 'SME' => ['sme', '/borrower']];
    }

    #[DataProvider('newAccounts')]
    public function test_tc_70_20_a_new_registration_records_the_versions_in_force_and_is_not_asked_to_accept_them_again(string $type, string $portal): void
    {
        $this->post('/register', [
            'name' => 'Aisha Ibrahim', 'email' => 'aisha@example.com', 'password' => 'Secure#2026', 'password_confirmation' => 'Secure#2026',
            'account_type' => $type, 'date_of_birth' => '1990-03-12', 'terms' => '1',
        ])->assertRedirect($portal);
        $user = User::sole();

        $current = fn (array $slugs) => collect($slugs)->mapWithKeys(fn (string $slug) => [$slug => LegalDocuments::CURRENT[$slug]['version']])->sortKeys()->all();
        $recorded = fn () => LegalAcceptance::where('user_id', $user->id)->pluck('version', 'document')->sortKeys()->all();
        $this->assertSame($current(LegalDocuments::AT_REGISTRATION), $recorded());
        $this->assertSame([], LegalAcceptances::outdated($user));
        $this->get($portal)->assertOk(); // not sent to /legal/accept

        // The third document, the Risk Disclosure, is accepted when an Individual starts investing.
        if ($type === 'individual') {
            $user->forceFill(['status' => 'verified'])->save();
            BorrowerProfile::factory()->for($user)->individual()->withoutFinances()->create();
            $this->actingAs($user->fresh())->post('/individual/start-investing', ['accepted' => true])->assertSessionHasNoErrors();
            $this->assertSame($current(array_keys(LegalDocuments::CURRENT)), $recorded());
            $this->get($portal)->assertOk();
        }
    }

    public function test_tc_65_l08_start_investing_records_the_risk_disclosure(): void
    {
        $user = User::factory()->individual()->verified()->create();
        BorrowerProfile::factory()->for($user)->individual()->withoutFinances()->create();

        $this->actingAs($user)->get('/individual/start-investing')->assertInertia(fn (Assert $page) => $page->where('riskDisclosure.version', '1.1'));
        $this->actingAs($user)->post('/individual/start-investing', ['accepted' => true])->assertSessionHasNoErrors();

        $row = LegalAcceptance::where('user_id', $user->id)->sole();
        $this->assertSame(['risk_disclosure', '1.1', 'start_investing'], [$row->document, $row->version, $row->source]);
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

    public function test_tc_65_l11_interest_is_only_ever_named_for_conventional_financing(): void
    {
        // PB-65 review: "interest" only appears in a sentence about conventional financing, or to
        // say Murabahah and Mudarabah never involve it; nothing is ever "guaranteed".
        foreach (array_keys(LegalDocuments::all()) as $slug) {
            $text = LegalDocuments::render($slug)['text'];
            $this->assertDoesNotMatchRegularExpression('/\bguaranteed\b/i', $text, $slug);
            foreach (preg_split('/(?<=[.!?:])\s+/', $text) as $sentence) {
                if (preg_match('/\binterest\b/i', $sentence)) {
                    $this->assertMatchesRegularExpression('/conventional|never involve interest/i', $sentence, "{$slug}: {$sentence}");
                }
            }
        }
        $this->assertStringContainsString('Murabahah and Mudarabah contracts never involve interest.', LegalDocuments::render(LegalDocuments::TERMS)['text']);
    }

    // ---- PB-65 review, item 3: the corrections, each checked against the code -----------------------

    public function test_tc_65_l12_shariah_mode_is_described_as_the_users_own_view(): void
    {
        $terms = LegalDocuments::render(LegalDocuments::TERMS)['text'];

        $this->assertStringContainsString('Shariah mode is a view you choose', $terms);
        $this->assertStringContainsString('a new financing request can only use one of those two contracts', $terms);
        $this->assertStringContainsString('Contracts you already have keep their own terms', $terms);
        $this->assertStringNotContainsString('never charges or shows interest', $terms);
        $this->assertStringNotContainsString('It allows only Murabahah and Mudarabah contracts', $terms);
    }

    public function test_tc_65_l13_sector_screening_is_for_sme_requests_only_as_in_the_rules(): void
    {
        foreach ([LegalDocuments::TERMS, LegalDocuments::RISK] as $slug) {
            $this->assertMatchesRegularExpression('/Individuals have no business sector/', LegalDocuments::render($slug)['text'], $slug);
        }
        // The code: ShariahRuleVersion::refusalFor checks the sector only for an SME.
        $rules = ShariahRuleVersion::current();
        $individual = BorrowerProfile::factory()->individual()->make();
        $this->assertNull($rules->refusalFor('murabahah', $individual));
    }

    public function test_tc_65_l14_mudarabah_losses_negligence_and_restoration_are_described_as_the_settlement_does_them(): void
    {
        foreach ([LegalDocuments::TERMS, LegalDocuments::RISK] as $slug) {
            $text = LegalDocuments::render($slug)['text'];
            $this->assertStringContainsString('negligence or misconduct', $text, $slug);
            $this->assertStringContainsString('the business is liable for it instead', $text, $slug);
            $this->assertMatchesRegularExpression('/first restores .*earlier genuine losses|first restores any genuine losses/', $text, $slug);
        }
        $this->assertStringContainsString('A profit first restores any genuine losses the investors bore earlier', MudarabahPresenter::RULES_NOTE);
    }

    public function test_tc_65_l15_the_longest_term_matches_the_tenures_the_form_allows(): void
    {
        $years = intdiv(max(Campaign::TENURES), 12);
        $this->assertSame(5, $years);
        $this->assertStringContainsString('up to five years', LegalDocuments::render(LegalDocuments::RISK)['text']);
    }

    public function test_tc_65_l16_the_age_requirement_is_in_the_terms_and_checked_by_date_of_birth(): void
    {
        // PB-69: the Terms keep their 18+ clause; the form asks for the date of birth instead of
        // a self-declared box, and the consent box is only about the documents.
        $this->assertStringContainsString('You must be 18 or over to register.', LegalDocuments::render(LegalDocuments::TERMS)['text']);
        $page = file_get_contents(resource_path('js/pages/Auth/Register.jsx'));
        $this->assertStringContainsString('I agree to the Terms and Privacy Policy', $page);
        $this->assertStringContainsString('id="date_of_birth"', $page);
        $this->assertStringNotContainsString('18 or over and agree', $page);
    }

    public function test_tc_65_l17_the_terms_and_privacy_policy_describe_the_reacceptance_that_is_built(): void
    {
        foreach ([LegalDocuments::TERMS, LegalDocuments::PRIVACY] as $slug) {
            $this->assertStringContainsString('the next page you open asks you to accept the new one before you carry on', LegalDocuments::render($slug)['text'], $slug);
        }
    }

    public function test_tc_65_l18_the_at_a_glance_summaries_are_on_the_privacy_policy_and_risk_disclosure_only(): void
    {
        $this->assertSame([], LegalDocuments::render(LegalDocuments::TERMS)['glance']);
        foreach ([LegalDocuments::PRIVACY, LegalDocuments::RISK] as $slug) {
            $document = LegalDocuments::render($slug);
            $this->assertGreaterThanOrEqual(4, count($document['glance']), $slug);
            $this->assertLessThanOrEqual(5, count($document['glance']), $slug);
            $this->assertNotContains('at-a-glance', array_column($document['contents'], 'id'), 'The summary is not a section of the document.');
        }
    }

    public function test_tc_65_l19_what_the_privacy_policy_says_investors_see_matches_the_investor_campaign_page(): void
    {
        $privacy = LegalDocuments::render(LegalDocuments::PRIVACY)['text'];
        $investor = User::factory()->investor()->verified()->create();
        InvestorProfile::factory()->for($investor)->create(['risk_acknowledged_at' => now()]);

        // An individual borrower: shown as "Individual borrower", never by name.
        $individual = BorrowerProfile::factory()->individual()->create();
        $individual->user->forceFill(['name' => 'Aishath Nuha'])->save();
        $campaign = Campaign::factory()->murabahah()->live()->for($individual->user, 'borrower')->create();
        $props = $this->actingAs($investor)->get("/investor/campaigns/{$campaign->id}")->assertOk()->viewData('page')['props'];
        $json = json_encode($props['campaign']).json_encode($props['repaymentHistory']).json_encode($props['risk']);
        $this->assertStringNotContainsString('Aishath Nuha', $json);
        $this->assertSame('Individual borrower', $props['campaign']['sector_label']);
        $this->assertNull($props['campaign']['borrower']['business_name']);
        $this->assertStringContainsString('An individual borrower is shown as "Individual borrower".', $privacy);

        // An SME: business name, sector and years operating; the health check without figures.
        $sme = BorrowerProfile::factory()->create(['business_name' => 'Lagoon Bites Cafe', 'years_operating' => 6]);
        $campaign = Campaign::factory()->mudarabah()->live()->for($sme->user, 'borrower')->create();
        $props = $this->actingAs($investor)->get("/investor/campaigns/{$campaign->id}")->assertOk()->viewData('page')['props'];
        $this->assertSame('Lagoon Bites Cafe', $props['campaign']['borrower']['business_name']);
        $this->assertSame(6, $props['campaign']['borrower']['years_operating']);
        $this->assertNotNull($props['campaign']['borrower']['sector_label']);
        $this->assertStringNotContainsString($sme->user->name, json_encode($props['campaign']));
        $this->assertStringContainsString('For an SME, investors also see the business name, sector and years operating, and the business health check as plain sentences, without the figures behind it.', $privacy);

        // Every field the page sends about the request is one the policy names.
        foreach (['title', 'purpose_label', 'description', 'business_background', 'amount_requested', 'tenure_months', 'contract_label', 'terms', 'projected_return', 'raised', 'investors', 'funding_deadline', 'grade'] as $field) {
            $this->assertArrayHasKey($field, $props['campaign']);
        }
        foreach (['title, purpose and description', 'business background you wrote', 'the amount, term, contract and its terms', 'the expected return', 'how much has been pledged and by how many investors', 'the funding deadline', 'the risk grade with the general groups of factors', 'your repayment record on this platform'] as $claim) {
            $this->assertStringContainsString($claim, $privacy);
        }
    }
}
