<?php

namespace Tests\Feature\Kyc;

use App\Models\KycUpdate;
use App\Models\User;
use App\Support\KycReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-62: where an account stands in its periodic KYC review, at every boundary. Borrowers are
 * due 90 days after the last verified update or confirmation, investors 365; due soon starts 14
 * days before. Dates are Maldives dates.
 */
class KycReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 10:00 in Malé, 26 Nov 2026.
        Carbon::setTestNow('2026-11-26 05:00:00');
    }

    private function user(string $role, int $daysAgo): User
    {
        return User::factory()->{$role}()->verified()->create(['kyc_reviewed_at' => now()->subDays($daysAgo)]);
    }

    /**
     * @return array<string, array{string, int, string, int}>
     */
    public static function boundaries(): array
    {
        return [
            'TC-62-R01 borrower, reviewed today' => ['borrower', 0, KycReview::CURRENT, 90],
            'TC-62-R02 borrower, 15 days to go' => ['borrower', 75, KycReview::CURRENT, 15],
            'TC-62-R03 borrower, 14 days to go' => ['borrower', 76, KycReview::DUE_SOON, 14],
            'TC-62-R04 borrower, due today' => ['borrower', 90, KycReview::DUE_SOON, 0],
            'TC-62-R05 borrower, one day overdue' => ['borrower', 91, KycReview::OVERDUE, -1],
            'TC-62-R06 investor, 15 days to go' => ['investor', 350, KycReview::CURRENT, 15],
            'TC-62-R07 investor, 14 days to go' => ['investor', 351, KycReview::DUE_SOON, 14],
            'TC-62-R08 investor, due today' => ['investor', 365, KycReview::DUE_SOON, 0],
            'TC-62-R09 investor, one day overdue' => ['investor', 366, KycReview::OVERDUE, -1],
            'TC-62-R10 investor, 100 days (a borrower would be overdue)' => ['investor', 100, KycReview::CURRENT, 265],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_the_review_state_at_each_boundary(string $role, int $daysAgo, string $state, int $daysLeft): void
    {
        $user = $this->user($role, $daysAgo);

        $this->assertSame($state, KycReview::state($user));
        $this->assertSame($daysLeft, KycReview::daysLeft($user));
        $this->assertSame($state === KycReview::OVERDUE, KycReview::blocksNewExposure($user));
    }

    public function test_the_due_date_is_a_maldives_date(): void
    {
        // TC-62-R11: reviewed at 23:30 in Malé on 1 Sep (18:30 UTC) counts from 1 Sep, not 2 Sep.
        $user = User::factory()->borrower()->verified()->create(['kyc_reviewed_at' => Carbon::parse('2026-09-01 18:30:00', 'UTC')]);

        $this->assertSame('2026-11-30', KycReview::dueDate($user)->toDateString());
    }

    public function test_the_periods_come_from_config(): void
    {
        // TC-62-R12
        $user = $this->user('borrower', 40);
        $this->assertSame(KycReview::CURRENT, KycReview::state($user));

        config(['kyc.review_days.borrower' => 30]);
        $this->assertSame(KycReview::OVERDUE, KycReview::state($user));

        config(['kyc.review_days.borrower' => 50, 'kyc.due_soon_days' => 10]);
        $this->assertSame(KycReview::DUE_SOON, KycReview::state($user));
    }

    public function test_a_pending_update_puts_the_review_on_hold_whatever_the_date(): void
    {
        // TC-62-R13 (approved plan, Q3): a slow review never blocks the user.
        $user = $this->user('borrower', 120);
        KycUpdate::factory()->for($user)->create();

        $this->assertSame(KycReview::UNDER_REVIEW, KycReview::state($user->fresh()));
        $this->assertFalse(KycReview::blocksNewExposure($user->fresh()));
    }

    public function test_a_rejected_update_after_the_due_date_is_overdue_at_once_with_no_new_grace(): void
    {
        // TC-62-R14 (approved plan, Q3 addition).
        $user = $this->user('borrower', 95);
        KycUpdate::factory()->for($user)->rejected()->create();

        $this->assertSame(KycReview::OVERDUE, KycReview::state($user->fresh()));
        $this->assertSame(-5, KycReview::daysLeft($user->fresh()));
    }

    public function test_no_review_date_on_record_counts_as_overdue(): void
    {
        // TC-62-R15: with nothing on record, a review is needed.
        $user = User::factory()->borrower()->verified()->create(['kyc_reviewed_at' => null]);

        $this->assertSame(KycReview::OVERDUE, KycReview::state($user));
    }

    /**
     * @return array<string, array{\Closure(): User}>
     */
    public static function notApplicable(): array
    {
        return [
            'TC-62-R16 pending verification' => [fn () => User::factory()->borrower()->create()],
            'TC-62-R17 rejected' => [fn () => User::factory()->borrower()->create(['status' => 'rejected'])],
            'TC-62-R18 suspended' => [fn () => User::factory()->investor()->create(['status' => 'suspended', 'kyc_reviewed_at' => now()->subYears(2)])],
            'TC-62-R19 administrator' => [fn () => User::factory()->admin()->create(['status' => 'verified'])],
        ];
    }

    #[DataProvider('notApplicable')]
    public function test_the_review_only_applies_to_verified_borrowers_and_investors(\Closure $make): void
    {
        $user = $make();

        $this->assertNull(KycReview::state($user));
        $this->assertNull(KycReview::toArray($user));
        $this->assertFalse(KycReview::blocksNewExposure($user));
    }
}
