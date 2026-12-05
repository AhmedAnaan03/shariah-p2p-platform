<?php

namespace Tests\Feature\Account;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\User;
use App\Notifications\BusinessReportDecided;
use App\Notifications\CampaignCompleted;
use App\Notifications\CampaignDecided;
use App\Notifications\CampaignDisbursed;
use App\Notifications\FundingOutcome;
use App\Notifications\KycReviewReminder;
use App\Services\CampaignReviewService;
use App\Support\RiskWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ShariahWording;
use Tests\TestCase;

/**
 * PB-65: the notifications bell. The user's own recent in-app notifications, newest first, unread
 * marked, each opening (and marking read) the page it is about, and "Mark all as read". Only the
 * existing notification types, in their own plain words.
 */
class NotificationFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_tc_65_b01_the_bell_lists_the_users_own_notifications_newest_first_with_unread_marked(): void
    {
        $user = User::factory()->investor()->verified()->create();
        $other = User::factory()->investor()->verified()->create();
        Carbon::setTestNow('2026-12-01 10:00:00');
        $user->notify(new KycReviewReminder(KycReviewReminder::DUE_SOON));
        Carbon::setTestNow('2026-12-02 10:00:00');
        $user->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));
        $other->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));
        $user->notifications()->reorder('created_at')->first()->markAsRead(); // the older one

        $this->actingAs($user)->get('/individual')->assertInertia(fn (Assert $page) => $page
            ->where('notifications.unread', 1)
            ->has('notifications.items', 2)
            ->where('notifications.items.0.message', 'Your KYC review is overdue.')
            ->where('notifications.items.0.unread', true)
            ->where('notifications.items.1.message', 'Your KYC review is due soon.')
            ->where('notifications.items.1.unread', false));
    }

    public function test_tc_65_b02_opening_one_marks_it_read_and_goes_to_the_users_side_of_the_campaign(): void
    {
        $borrower = User::factory()->borrower()->verified()->create();
        $investor = User::factory()->investor()->verified()->create();
        $campaign = Campaign::factory()->for($borrower, 'borrower')->live()->create();
        $borrower->notify(new CampaignDecided($campaign, CampaignReviewService::APPROVE));
        $investor->notify(new FundingOutcome($campaign, FundingOutcome::REFUNDED_INVESTOR, 500_00));

        $mine = $borrower->notifications()->sole();
        $this->actingAs($borrower)->get("/notifications/{$mine->id}")->assertRedirect("/borrower/campaigns/{$campaign->id}");
        $this->assertNotNull($mine->fresh()->read_at);

        $theirs = $investor->notifications()->sole();
        $this->actingAs($investor)->get("/notifications/{$theirs->id}")->assertRedirect("/investor/campaigns/{$campaign->id}");
    }

    public function test_tc_65_b03_a_kyc_notification_opens_update_kyc(): void
    {
        $user = User::factory()->investor()->verified()->create();
        $user->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));

        $this->actingAs($user)->get('/notifications/'.$user->notifications()->sole()->id)->assertRedirect('/individual/kyc');
    }

    public function test_tc_65_b04_someone_elses_notification_is_not_found(): void
    {
        $user = User::factory()->investor()->verified()->create();
        $other = User::factory()->investor()->verified()->create();
        $other->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));
        $theirs = $other->notifications()->sole();

        $this->actingAs($user)->get("/notifications/{$theirs->id}")->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_tc_65_b05_mark_all_as_read_marks_only_the_users_own(): void
    {
        $user = User::factory()->investor()->verified()->create();
        $other = User::factory()->investor()->verified()->create();
        $user->notify(new KycReviewReminder(KycReviewReminder::DUE_SOON));
        $user->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));
        $other->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));

        $this->actingAs($user)->from('/individual')->post('/notifications/read-all')->assertRedirect('/individual');

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_tc_65_b06_a_mudarabahs_messages_follow_the_shariah_and_mudarabah_wording_rules(): void
    {
        $borrower = User::factory()->borrower()->verified()->create();
        $investor = User::factory()->investor()->verified()->create();
        $campaign = Campaign::factory()->mudarabah()->for($borrower, 'borrower')->live()->create();
        $report = new BusinessReport;
        $report->forceFill(['campaign_id' => $campaign->id, 'status' => 'approved'])->id = 1;

        foreach ([
            [$borrower, new CampaignDecided($campaign, CampaignReviewService::APPROVE)],
            [$borrower, new CampaignDisbursed($campaign, CampaignDisbursed::BORROWER, '5 Jan 2027', 1_000_00)],
            [$investor, new CampaignDisbursed($campaign, CampaignDisbursed::INVESTOR, '5 Jan 2027', 100_00, 500_00)],
            [$borrower, new CampaignCompleted($campaign, CampaignCompleted::BORROWER, [])],
            [$investor, new CampaignCompleted($campaign, CampaignCompleted::INVESTOR, [])],
            [$borrower, new BusinessReportDecided($report, BusinessReportDecided::BORROWER)],
            [$investor, new FundingOutcome($campaign, FundingOutcome::REFUNDED_INVESTOR, 500_00)],
        ] as [$to, $notification]) {
            $message = $notification->toArray($to)['message'];
            $this->assertDoesNotMatchRegularExpression(ShariahWording::FORBIDDEN, $message);
            $this->assertSame([], RiskWording::bannedWordsIn($message, RiskWording::MUDARABAH_BANNED), $message);
        }
    }

    public function test_tc_65_b07_guests_have_no_bell_and_cannot_open_notifications(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('notifications', null));
        $this->get('/notifications/abc')->assertRedirect('/login');
        $this->post('/notifications/read-all')->assertRedirect('/login');
    }
}
