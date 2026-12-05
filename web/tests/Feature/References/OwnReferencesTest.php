<?php

namespace Tests\Feature\References;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Models\VerificationDecision;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Notifications\CampaignDisbursed;
use App\Notifications\FundingOutcome;
use App\Services\BusinessReportService;
use App\Services\WalletLedger;
use App\Support\Reference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-68: users see references for their own records only. Every reference-shaped string in each
 * of a user's pages (and their data export and notifications) must be one of their own: their
 * account, their requests, schedule rows and reports, their pledges, their KYC updates and
 * verification decisions, and the transfers on their own wallet. An investor never sees a
 * campaign's reference, the borrower's, or another investor's.
 */
class OwnReferencesTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    private const ANY_REF = '/\b(?:USR|CMP|PLG|TXN|INS|RPT|KYC|VER|NTE|AUD)-[0-9A-HJKMNP-TV-Z]{6}\b/';

    private Campaign $campaign;

    /** @var list<User> */
    private array $investors;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('kyc');
        Carbon::setTestNow('2026-11-26 10:00:00');
        // A paid-out Mudarabah with two investors, a submitted business report, and top-ups.
        [$this->campaign, $this->investors] = $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000]);
        app(WalletLedger::class)->topUp($this->campaign->borrower, 2_000_00);
        Carbon::setTestNow('2026-12-26 10:00:00');
        app(BusinessReportService::class)->submit($this->campaign->borrower, $this->campaign, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
    }

    /**
     * Every reference that belongs to the user.
     *
     * @return list<string>
     */
    private static function own(User $user): array
    {
        $campaigns = Campaign::where('borrower_id', $user->id)->pluck('id');
        $account = WalletAccount::where('user_id', $user->id)->value('id');

        return array_values(array_filter([
            User::whereKey($user->id)->value('ref'),
            ...Campaign::whereIn('id', $campaigns)->pluck('ref'),
            ...RepaymentSchedule::whereIn('campaign_id', $campaigns)->pluck('ref'),
            ...BusinessReport::whereIn('campaign_id', $campaigns)->pluck('ref'),
            ...Pledge::where('investor_id', $user->id)->pluck('ref'),
            ...KycUpdate::where('user_id', $user->id)->pluck('ref'),
            ...VerificationDecision::where('user_id', $user->id)->pluck('ref'),
            ...WalletTransaction::where('wallet_account_id', $account)->pluck('transfer_ref'),
        ]));
    }

    /** @return list<string> */
    private static function refsIn(string $text): array
    {
        preg_match_all(self::ANY_REF, $text, $matches);

        return array_values(array_unique($matches[0]));
    }

    private static function pageJson(TestResponse $response): string
    {
        return json_encode($response->assertOk()->viewData('page'), JSON_THROW_ON_ERROR);
    }

    private function assertOnlyOwn(User $user, string $text, string $where): array
    {
        $found = self::refsIn($text);
        $foreign = array_diff($found, self::own($user));
        $this->assertSame([], array_values($foreign), "{$where} shows references that aren't the user's own.");

        return $found;
    }

    public function test_tc_68_o01_an_investor_sees_only_their_own_references(): void
    {
        [$investor, $other] = $this->investors;
        $pages = ['/investor/investments', '/individual/wallet', '/individual/history', '/individual', '/investor/campaigns', "/investor/campaigns/{$this->campaign->id}"];

        $seen = [];
        foreach ($pages as $page) {
            $seen = [...$seen, ...$this->assertOnlyOwn($investor, self::pageJson($this->actingAs($investor)->get($page)), $page)];
        }

        // Their own pledge and transfers do show; the campaign's and the other investor's never.
        $this->assertContains(Pledge::where('investor_id', $investor->id)->value('ref'), $seen);
        $this->assertContains(WalletTransaction::where('type', WalletTransaction::TOP_UP)->where('wallet_account_id', WalletAccount::where('user_id', $investor->id)->value('id'))->value('transfer_ref'), $seen);
        $this->assertNotContains($this->campaign->ref, $seen);
        $this->assertNotContains(Pledge::where('investor_id', $other->id)->value('ref'), $seen);
    }

    public function test_tc_68_o02_a_borrower_sees_only_their_own_references(): void
    {
        $borrower = $this->campaign->borrower;
        // The fixture's borrower is an Individual: its wallet, history and dashboard are under /individual.
        $pages = ['/borrower/campaigns', "/borrower/campaigns/{$this->campaign->id}", '/individual/wallet', '/individual/history', '/individual'];

        $seen = [];
        foreach ($pages as $page) {
            $seen = [...$seen, ...$this->assertOnlyOwn($borrower, self::pageJson($this->actingAs($borrower)->get($page)), $page)];
        }

        // Their request and its schedule rows show; no investor's pledge does.
        $this->assertContains($this->campaign->ref, $seen);
        $this->assertContains(RepaymentSchedule::where('campaign_id', $this->campaign->id)->orderBy('instalment_no')->value('ref'), $seen);
        foreach (Pledge::pluck('ref') as $pledge) {
            $this->assertNotContains($pledge, $seen);
        }
    }

    public function test_tc_68_o03_the_data_export_carries_only_the_users_own_references(): void
    {
        foreach ([$this->investors[0], $this->campaign->borrower] as $user) {
            $export = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->unix()])->get('/account/data-export')->assertOk()->getContent();
            $found = $this->assertOnlyOwn($user, $export, "{$user->email}'s data export");
            $this->assertContains(User::whereKey($user->id)->value('ref'), $found);
        }
    }

    public function test_tc_68_o04_notifications_name_the_recipients_own_references(): void
    {
        [$investor] = $this->investors;
        $borrower = $this->campaign->borrower;
        $pledge = Pledge::where('investor_id', $investor->id)->value('ref');

        $toInvestor = new CampaignDisbursed($this->campaign, CampaignDisbursed::INVESTOR, '26 Dec 2026', 1, 2);
        $this->assertSame([$pledge], $toInvestor->toArray($investor)['refs']);
        $this->assertContains("Reference: {$pledge}", $toInvestor->toMail($investor)->outroLines);

        $toBorrower = new FundingOutcome($this->campaign, FundingOutcome::FAILED_BORROWER);
        $this->assertSame([$this->campaign->ref], $toBorrower->toArray($borrower)['refs']);
        $this->assertSame([$pledge], (new FundingOutcome($this->campaign, FundingOutcome::REFUNDED_INVESTOR, 1))->toArray($investor)['refs']);

        // And every reference the real notifications stored is the recipient's own.
        foreach ([$investor, $borrower] as $user) {
            $this->assertOnlyOwn($user, json_encode($user->notifications()->pluck('data')), "{$user->email}'s notifications");
        }
        $this->assertTrue(Reference::isValid($pledge));
    }
}
