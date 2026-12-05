<?php

namespace Tests\Feature\Individual;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\InvestorProfile;
use App\Models\User;
use App\Support\RiskAcknowledgement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ACCOUNTS-1, "Start investing": a verified Individual accepts the risk acknowledgement (PB-10's
 * text, an onboarding step from PB-53 until now) and chooses Shariah-only, and investing switches
 * on at once. It is self-declared suitability, so no administrator checks it.
 */
class StartInvestingTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedIndividual(array $attributes = []): User
    {
        $user = User::factory()->individual()->verified()->create($attributes);
        BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create();

        return $user;
    }

    public function test_the_page_shows_the_acknowledgement_text_from_the_server(): void
    {
        $this->actingAs($this->verifiedIndividual())->get('/individual/start-investing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Individual/StartInvesting')
                ->where('acknowledgement.version', RiskAcknowledgement::VERSION)
                ->where('acknowledgement.title', 'Before you invest: understand the risks')
                ->has('acknowledgement.points', count(RiskAcknowledgement::POINTS))
                ->where('shariahMode', false)
                ->where('submitUrl', route('individual.start-investing.store'))
            );
    }

    public function test_the_text_explains_capital_at_risk_in_plain_language(): void
    {
        $text = collect(RiskAcknowledgement::POINTS)
            ->map(fn (array $point) => $point['title'].' '.$point['text'])
            ->implode(' ').' '.RiskAcknowledgement::CONFIRMATION;

        // The facts an investor must be told.
        $this->assertStringContainsString('lose some or all of the money', $text);
        $this->assertStringContainsString('Your returns could be lower than expected, or you could receive nothing.', $text);
        $this->assertStringContainsString('cannot take your pledge back', $text);
        $this->assertStringContainsString('not covered by any government or deposit guarantee scheme', $text);
        $this->assertStringContainsString('afford to lose', $text);

        // Shariah wording (PB-53): never presents returns as guaranteed or as interest, since
        // Shariah-only investors see this page in Shariah mode.
        $this->assertDoesNotMatchRegularExpression('/\bguaranteed\b/i', $text);

        // Plain language: no financial jargon that needs a definition.
        foreach (['capital impairment', 'illiquid', 'principal', 'counterparty', 'default risk', 'interest'] as $jargon) {
            $this->assertStringNotContainsStringIgnoringCase($jargon, $text, "Avoid the term '{$jargon}'.");
        }

        // Short sentences: none over 30 words.
        foreach (preg_split('/(?<=[.!?])\s+/', $text) as $sentence) {
            $this->assertLessThanOrEqual(30, str_word_count($sentence), "Too long: {$sentence}");
        }
    }

    public function test_accepting_switches_investing_on_at_once_and_writes_the_audit_entries(): void
    {
        Carbon::setTestNow('2026-12-04 10:30:00');
        $individual = $this->verifiedIndividual();

        $this->actingAs($individual)->post('/individual/start-investing', ['accepted' => '1'])
            ->assertRedirect('/investor/campaigns')
            ->assertSessionHas('status', 'Investing is switched on. You can invest in any open campaign from your wallet.');

        $individual->refresh();
        $this->assertTrue($individual->canInvest());
        $this->assertTrue($individual->investing_enabled_at->equalTo('2026-12-04 10:30:00'));
        $this->assertFalse($individual->canBorrow(), 'The other side stays as it was.');
        $profile = $individual->investorProfile;
        $this->assertTrue($profile->risk_acknowledged_at->equalTo('2026-12-04 10:30:00'));
        $this->assertFalse($individual->shariah_mode, 'Starting to invest never changes the mode (PB-65).');

        [$acknowledged, $enabled] = AuditLog::orderBy('id')->get()->all();
        $this->assertSame('investor.risk_acknowledged', $acknowledged->action);
        $this->assertSame(InvestorProfile::class, $acknowledged->subject_type);
        $this->assertSame(['text_version' => RiskAcknowledgement::VERSION], $acknowledged->details);
        $this->assertSame('account.investing_enabled', $enabled->action);
        $this->assertSame($individual->id, $enabled->actor_id);
        $this->assertSame(['shariah_mode' => false], $enabled->details);
    }

    /**
     * TC-A1-S01..04: [input] the box not ticked.
     *
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function notAccepted(): array
    {
        return [
            'box not ticked (field missing)' => [[]],
            'box sent empty' => [['accepted' => '']],
            'false' => [['accepted' => '0']],
            'no' => [['accepted' => 'no']],
        ];
    }

    #[DataProvider('notAccepted')]
    public function test_the_box_must_be_ticked_and_nothing_is_switched_on_otherwise(array $input): void
    {
        $individual = $this->verifiedIndividual();

        $this->actingAs($individual)->from('/individual/start-investing')
            ->post('/individual/start-investing', $input)
            ->assertRedirect('/individual/start-investing')
            ->assertSessionHasErrors(['accepted' => 'Tick the box to confirm you have read and understood the risks.']);

        $this->assertFalse($individual->fresh()->canInvest());
        $this->assertNull($individual->fresh()->investorProfile);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_starting_again_keeps_the_first_dates_and_logs_once(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $individual = $this->verifiedIndividual();
        $this->actingAs($individual)->post('/individual/start-investing', ['accepted' => '1']);

        Carbon::setTestNow('2026-12-04 09:00:00');
        $this->actingAs($individual->fresh())->post('/individual/start-investing', ['accepted' => '1']);

        $this->assertTrue($individual->fresh()->investing_enabled_at->equalTo('2026-12-01 09:00:00'));
        $this->assertSame(2, AuditLog::count());
    }

    public function test_once_investing_is_on_the_page_goes_to_the_marketplace(): void
    {
        $investor = User::factory()->investor()->verified()->create();

        $this->actingAs($investor)->get('/individual/start-investing')->assertRedirect('/investor/campaigns');
    }

    public function test_an_individual_not_verified_yet_is_told_to_finish_account_setup_and_cannot_start(): void
    {
        $pending = User::factory()->individual()->create();

        $this->actingAs($pending)->get('/individual/start-investing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Individual/SideLocked')
                ->where('side', 'invest')
                ->where('actionUrl', null)
                ->where('notice.linkUrl', route('individual.onboarding'))
            );
        $this->actingAs($pending)->post('/individual/start-investing', ['accepted' => '1'])->assertForbidden();
        $this->assertFalse($pending->fresh()->canInvest());
    }

    public function test_the_old_acknowledgement_address_opens_start_investing(): void
    {
        $this->actingAs($this->verifiedIndividual())->get('/investor/acknowledgement')->assertRedirect('/individual/start-investing');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function otherAccounts(): array
    {
        return ['an SME' => ['sme'], 'an administrator' => ['admin']];
    }

    #[DataProvider('otherAccounts')]
    public function test_only_an_individual_can_start_investing(string $state): void
    {
        $user = User::factory()->{$state}()->verified()->create();

        $this->actingAs($user)->get('/individual/start-investing')->assertForbidden();
        $this->actingAs($user)->post('/individual/start-investing', ['accepted' => '1'])->assertForbidden();
        $this->assertFalse($user->fresh()->canInvest());
    }
}
