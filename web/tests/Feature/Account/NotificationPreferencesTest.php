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
use App\Notifications\KycUpdateDecided;
use App\Notifications\VerificationDecided;
use App\Support\NotificationPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-65: each notification's via() respects the user's email switch for its category; in-app
 * (database) is always sent; verification and KYC update decisions are always emailed.
 */
class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * [a function making the notification, its category]
     *
     * @return array<string, array{0: callable, 1: string}>
     */
    public static function notifications(): array
    {
        $campaign = fn () => Campaign::factory()->make();

        return [
            'TC-65-N01 request decision' => [fn () => new CampaignDecided($campaign(), 'approve'), NotificationPreferences::REQUESTS],
            'TC-65-N02 KYC reminder' => [fn () => new KycReviewReminder(KycReviewReminder::DUE_SOON), NotificationPreferences::KYC],
            'TC-65-N03 report decision' => [fn () => new BusinessReportDecided(new BusinessReport, BusinessReportDecided::BORROWER), NotificationPreferences::REPORTS],
            'TC-65-N04 paid out, to the borrower' => [fn () => new CampaignDisbursed($campaign(), CampaignDisbursed::BORROWER, '5 Jan 2027', 100_00), NotificationPreferences::PAYMENTS],
            'TC-65-N05 paid out, to an investor' => [fn () => new CampaignDisbursed($campaign(), CampaignDisbursed::INVESTOR, '5 Jan 2027', 100_00, 500_00), NotificationPreferences::INVESTMENTS],
            'TC-65-N06 completed, to the borrower' => [fn () => new CampaignCompleted($campaign(), CampaignCompleted::BORROWER, []), NotificationPreferences::PAYMENTS],
            'TC-65-N07 completed, to an investor' => [fn () => new CampaignCompleted($campaign(), CampaignCompleted::INVESTOR, []), NotificationPreferences::INVESTMENTS],
            'TC-65-N08 funding fell short, to the borrower' => [fn () => new FundingOutcome($campaign(), FundingOutcome::FAILED_BORROWER), NotificationPreferences::PAYMENTS],
            'TC-65-N09 refunded, to an investor' => [fn () => new FundingOutcome($campaign(), FundingOutcome::REFUNDED_INVESTOR, 500_00), NotificationPreferences::INVESTMENTS],
        ];
    }

    #[DataProvider('notifications')]
    public function test_the_email_follows_its_category_switch_and_in_app_is_always_sent(callable $make, string $category): void
    {
        $user = User::factory()->investorAndBorrower()->verified()->create();
        $notification = $make();

        $this->assertSame(['database', 'mail'], $notification->via($user), 'On by default.');

        $user->notification_preferences = [$category => false];
        $this->assertSame(['database'], $notification->via($user));

        // Switching off another category changes nothing here.
        $other = collect(array_keys(NotificationPreferences::CATEGORIES))->first(fn ($key) => $key !== $category);
        $user->notification_preferences = [$other => false];
        $this->assertSame(['database', 'mail'], $notification->via($user));
    }

    public function test_tc_65_n10_verification_and_kyc_update_decisions_are_always_emailed(): void
    {
        $user = User::factory()->investor()->verified()->create();
        $user->notification_preferences = array_fill_keys(array_keys(NotificationPreferences::CATEGORIES), false);

        $this->assertSame(['database', 'mail'], (new VerificationDecided(true, null))->via($user));
        $this->assertSame(['database', 'mail'], (new KycUpdateDecided(true, null, false))->via($user));
    }

    public function test_tc_65_n11_a_switched_off_email_is_not_sent_but_the_in_app_notification_is(): void
    {
        Notification::fake();
        $user = User::factory()->investor()->verified()->create(['notification_preferences' => ['kyc' => false]]);

        $user->notify(new KycReviewReminder(KycReviewReminder::OVERDUE));

        Notification::assertSentTo($user, KycReviewReminder::class, fn ($notification, array $channels) => $channels === ['database']);
    }
}
