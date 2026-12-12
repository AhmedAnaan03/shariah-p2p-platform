<?php

namespace Tests\Feature\Onboarding;

use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\User;
use App\Policies\CampaignPolicy;
use App\Services\KycUpdateService;
use App\Support\BusinessHealthInput;
use App\Support\CampaignPresenter;
use App\Support\DataExport;
use App\Support\FinancingGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-67: an SME's number of employees and whether it is a franchise, which the business-loan
 * model scores. Asked with the business figures in onboarding and Update KYC, checked by an
 * administrator, exported, and snapshotted with each request. An SME that registered before
 * PB-67 is asked for them before its next request.
 */
class SmeModelFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 05:00:00');
        Notification::fake();
    }

    private function smeAtFinances(): User
    {
        $sme = User::factory()->sme()->create();
        BorrowerProfile::factory()->withoutFinances()->withoutBusinessFigures()->for($sme)->create();

        return $sme;
    }

    /**
     * @return array<string, mixed>
     */
    private function finances(array $change = []): array
    {
        return [
            'monthly_income' => '40000', 'monthly_debt_repayments' => '0', 'employment_years' => '5', 'housing' => 'rent',
            'open_credit_lines' => '1', 'late_payments_2y' => '0', 'public_records' => '0',
            'monthly_profit' => '20000', 'revenue_latest_year' => '900000', 'revenue_previous_year' => '800000', 'monthly_business_commitments' => '0',
            'employees' => '12', 'is_franchise' => true, ...$change,
        ];
    }

    private function verifiedSme(array $profile = []): User
    {
        $sme = User::factory()->sme()->verified()->kycReviewedDaysAgo(30)->create();
        BorrowerProfile::factory()->for($sme)->create(['sector' => 'retail', 'employees' => 5, 'is_franchise' => false, ...$profile]);

        return $sme->fresh();
    }

    // ---- Onboarding ---------------------------------------------------------------------------

    public function test_tc_67_f01_the_answers_are_saved_with_the_business_figures(): void
    {
        $sme = $this->smeAtFinances();

        $this->actingAs($sme)->put('/borrower/onboarding/finances', $this->finances())->assertSessionHasNoErrors();

        $profile = $sme->fresh()->borrowerProfile;
        $this->assertSame([12, true], [$profile->employees, $profile->is_franchise]);
        $this->assertTrue($profile->hasBusinessFigures());
    }

    /**
     * Blank and invalid answers: [change, field, message].
     *
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidAnswers(): array
    {
        $employees = 'Enter how many people the business employs, as a whole number from 0 to 1,000. Enter 0 if you run it alone.';
        $franchise = 'Choose whether the business is part of a franchise.';

        return [
            'TC-67-F02 employees blank' => [['employees' => ''], 'employees', $employees],
            'TC-67-F03 employees negative' => [['employees' => '-1'], 'employees', $employees],
            'TC-67-F04 employees 1.5' => [['employees' => '1.5'], 'employees', $employees],
            'TC-67-F05 employees 1001' => [['employees' => '1001'], 'employees', $employees],
            'TC-67-F06 employees in words' => [['employees' => 'twelve'], 'employees', $employees],
            'TC-67-F07 franchise blank' => [['is_franchise' => ''], 'is_franchise', $franchise],
            'TC-67-F08 franchise not yes or no' => [['is_franchise' => 'maybe'], 'is_franchise', $franchise],
        ];
    }

    #[DataProvider('invalidAnswers')]
    public function test_a_blank_or_invalid_answer_is_refused_with_a_clear_message(array $change, string $field, string $message): void
    {
        $sme = $this->smeAtFinances();

        $this->actingAs($sme)->from('/borrower/onboarding/finances')->put('/borrower/onboarding/finances', $this->finances($change))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertNull($sme->fresh()->borrowerProfile->employees, 'Nothing is saved.');
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: int, 2: bool}>
     */
    public static function boundaryAnswers(): array
    {
        return [
            'TC-67-F09 no employees, not a franchise' => [['employees' => '0', 'is_franchise' => false], 0, false],
            'TC-67-F10 the most employees allowed' => [['employees' => '1000'], 1000, true],
            'TC-67-F11 franchise sent as 0 or 1' => [['is_franchise' => '0'], 12, false],
        ];
    }

    #[DataProvider('boundaryAnswers')]
    public function test_boundary_answers_are_accepted(array $change, int $employees, bool $franchise): void
    {
        $sme = $this->smeAtFinances();

        $this->actingAs($sme)->put('/borrower/onboarding/finances', $this->finances($change))->assertSessionHasNoErrors();

        $profile = $sme->fresh()->borrowerProfile;
        $this->assertSame([$employees, $franchise], [$profile->employees, $profile->is_franchise]);
    }

    public function test_tc_67_f12_the_administrator_sees_the_answers_on_the_verification_record(): void
    {
        $sme = $this->verifiedSme(['employees' => 1, 'is_franchise' => true]);

        $this->actingAs(User::factory()->admin()->create())->get("/admin/verifications/{$sme->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('profile', fn ($rows) => collect($rows)->pluck('value', 'label')->only(['Number of employees', 'Part of a franchise'])->all() === [
                    'Number of employees' => '1 employee',
                    'Part of a franchise' => 'Yes',
                ]));
    }

    // ---- Update KYC ---------------------------------------------------------------------------

    public function test_tc_67_k01_a_change_is_shown_to_the_administrator_before_and_after(): void
    {
        $sme = $this->verifiedSme();

        $this->actingAs($sme)->put('/borrower/kyc/business', [
            'monthly_profit' => (string) $sme->borrowerProfile->monthly_profit,
            'revenue_latest_year' => (string) $sme->borrowerProfile->revenue_latest_year,
            'revenue_previous_year' => (string) $sme->borrowerProfile->revenue_previous_year,
            'monthly_business_commitments' => (string) $sme->borrowerProfile->monthly_business_commitments,
            'employees' => '0', 'is_franchise' => true,
        ])->assertSessionHasNoErrors();

        $update = KycUpdate::sole();
        $this->actingAs(User::factory()->admin()->create())->get("/admin/kyc-updates/{$update->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('changes', [
                    ['field' => 'employees', 'label' => 'Number of employees', 'old' => '5 employees', 'new' => 'No employees', 'mono' => true],
                    ['field' => 'is_franchise', 'label' => 'Part of a franchise', 'old' => 'No', 'new' => 'Yes', 'mono' => false],
                ]));

        $this->assertSame(5, $sme->fresh()->borrowerProfile->employees, 'The verified answer stays until approved.');
    }

    public function test_tc_67_k02_the_business_section_lists_the_answers(): void
    {
        $sme = $this->verifiedSme(['employees' => 3, 'is_franchise' => false]);

        $this->actingAs($sme)->get('/borrower/kyc')->assertInertia(fn (Assert $page) => $page
            ->where('sections', fn ($sections) => collect(collect($sections)->firstWhere('key', 'business')['rows'])->pluck('value', 'label')->only(['Number of employees', 'Part of a franchise'])->all() === [
                'Number of employees' => '3 employees',
                'Part of a franchise' => 'No',
            ]));
    }

    public function test_tc_67_k03_an_sme_registered_before_pb_67_is_refused_a_request_until_it_answers(): void
    {
        $sme = $this->verifiedSme(['employees' => null, 'is_franchise' => null]);

        $response = (new CampaignPolicy)->create($sme);

        $this->assertFalse($response->allowed());
        $this->assertSame(CampaignPolicy::NO_BUSINESS_FIGURES, $response->message());
        $this->assertSame(FinancingGate::BUSINESS_FIGURES_MISSING, $response->code());
        $this->assertStringContainsString('number of employees', $response->message());
    }

    public function test_tc_67_k04_an_individual_is_never_asked(): void
    {
        $profile = BorrowerProfile::factory()->individual()->create();

        $this->assertTrue($profile->hasBusinessFigures());
        $this->assertNull($profile->employees);
    }

    // ---- Snapshot and export --------------------------------------------------------------------

    public function test_tc_67_s01_the_request_keeps_the_answers_given_when_it_was_submitted(): void
    {
        $sme = $this->verifiedSme(['employees' => 9, 'is_franchise' => true]);
        $campaign = Campaign::factory()->for($sme, 'borrower')->submitted()->create();
        $campaign->setRelation('borrower', $sme);
        $campaign->businessDetails()->create(BusinessHealthInput::snapshot($campaign, $sme->borrowerProfile));

        $sme->borrowerProfile->update(['employees' => 50, 'is_franchise' => false]);

        $details = $campaign->fresh()->businessDetails;
        $this->assertSame([9, true], [$details->employees, $details->is_franchise]);
        $rows = collect(CampaignPresenter::businessDetails($campaign->fresh()))->pluck('value', 'label');
        $this->assertSame('9 employees', $rows['Employees (from the profile)']);
        $this->assertSame('Yes', $rows['Part of a franchise (from the profile)']);
    }

    public function test_tc_67_s02_an_approved_change_refreshes_a_request_awaiting_review(): void
    {
        $sme = $this->verifiedSme(['employees' => 9]);
        $campaign = Campaign::factory()->for($sme, 'borrower')->submitted()->create();
        $campaign->setRelation('borrower', $sme);
        $campaign->businessDetails()->create(BusinessHealthInput::snapshot($campaign, $sme->borrowerProfile));

        $kyc = app(KycUpdateService::class);
        $kyc->propose($sme, 'business', [...$sme->borrowerProfile->businessFigures(), 'employees' => 20]);
        $kyc->approve($sme->fresh()->pendingKycUpdate, User::factory()->admin()->create());

        $this->assertSame(20, $campaign->fresh()->businessDetails->employees);
    }

    public function test_tc_67_e01_the_data_export_holds_the_answers(): void
    {
        $sme = $this->verifiedSme(['employees' => 7, 'is_franchise' => true]);

        $data = DataExport::for($sme);

        $this->assertSame(7, $data['profile']['employees']);
        $this->assertTrue($data['profile']['is_franchise']);
    }
}
