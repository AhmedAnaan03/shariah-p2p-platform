<?php

namespace Tests\Feature\Search;

use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\BusinessReportService;
use App\Services\WalletLedger;
use App\Support\Search\SearchPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MakesWallets;
use Tests\Concerns\ShariahWording;
use Tests\TestCase;

/**
 * PB-71: the search's words follow the contract rules (CLAUDE.md; design system, Content rules).
 * In Shariah mode no result, page or label says "interest" or "guaranteed"; a Mudarabah's
 * schedule rows and reports never read as a debt (no instalment, due, owed, late or repayment).
 */
class SearchWordingTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    /** Every word a result shows: its type, label, detail and status words. */
    private function shownText(array $answer): string
    {
        $results = collect($answer['groups'] ?? [])->flatMap(fn (array $group) => [$group['label'], ...$group['results']]);
        if ($answer['exact'] ?? null) {
            $results->push($answer['exact']);
        }

        return $results->map(fn ($result) => is_string($result) ? $result : implode(' | ', array_filter([$result['type'], $result['title'], $result['detail'], $result['status_label']])))->implode("\n");
    }

    public function test_tc_71_w01_a_shariah_mode_user_s_search_never_says_interest_or_guaranteed_and_a_mudarabah_never_reads_as_a_debt(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-11-26 10:00:00');
        [$campaign, [$investor]] = $this->paidOutCampaign('mudarabah', 10_000, 3, [10_000], ['title' => 'Atoll seaweed farm']);
        $investor->forceFill(['shariah_mode' => true])->save();
        $business = $campaign->borrower;
        $business->forceFill(['shariah_mode' => true])->save();
        $this->liveCampaign(20_000, contract: 'murabahah')->forceFill(['title' => 'Atoll water taxi'])->save();
        app(WalletLedger::class)->topUp($business, 2_000_00);
        // A planned date passed with no report, then a report waiting for review.
        Carbon::setTestNow('2026-12-27 10:00:00');
        $report = app(BusinessReportService::class)->submit($business, $campaign, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
        Carbon::setTestNow('2027-02-01 10:00:00');

        $answers = [];
        foreach ([$investor, $business] as $user) {
            foreach (['', 'Atoll', 'wallet', 'pledge', 'shariah', 'top-up', Pledge::where('investor_id', $investor->id)->value('ref')] as $q) {
                $answers[] = $this->actingAs($user)->postJson('/search/suggestions', ['q' => $q])->assertOk()->json();
            }
        }
        $mudarabah = [];
        foreach (RepaymentSchedule::where('campaign_id', $campaign->id)->pluck('ref')->push($report->ref) as $ref) {
            $mudarabah[] = $answer = $this->actingAs($business)->postJson('/search/suggestions', ['q' => $ref])->assertOk()->json();
            $this->assertNotNull($answer['exact'], "{$ref} must be found by its business.");
        }

        foreach ([...$answers, ...$mudarabah] as $answer) {
            $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, $this->shownText($answer));
        }
        foreach ($mudarabah as $answer) {
            $this->assertDoesNotMatchRegularExpression(ShariahWording::DEBT, $this->shownText($answer));
        }
        Carbon::setTestNow();
    }

    public function test_tc_71_w02_every_page_and_action_the_search_offers_a_user_is_worded_for_shariah_mode(): void
    {
        foreach (['investorAndBorrower', 'individual', 'sme'] as $state) {
            $user = User::factory()->{$state}()->verified()->shariahMode()->create();
            foreach (SearchPages::for($user) as $page) {
                $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, $page['title'].' '.$page['detail'].' '.$page['keywords']);
            }
        }
    }
}
