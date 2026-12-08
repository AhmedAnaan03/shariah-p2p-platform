<?php

namespace Tests\Feature\Demo;

use App\Models\Campaign;
use App\Models\KycUpdate;
use App\Models\RiskScore;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Services\KycDocumentStore;
use App\Support\KycReview;
use App\Support\LedgerReconciler;
use Database\Seeders\ScreenshotSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * PB-46: the screenshot and accessibility data is the demo platform, scored by the sample client
 * (no risk service runs there), plus the onboarding accounts scripts/screenshots.mjs signs in as.
 */
class ScreenshotSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_screenshot_data_has_every_account_and_state_the_page_checks_need(): void
    {
        Storage::fake(KycDocumentStore::DISK);
        // PB-69: the SAMPLE credit reports come from the risk service's generator (no Python in CI).
        Process::fake(['*credit_report.generate*' => Process::result('%PDF-1.4 SAMPLE credit report (faked in tests)')]);
        $this->seed(ScreenshotSeeder::class);

        $this->assertSame([], LedgerReconciler::problems());
        $this->assertSame(0, Campaign::whereDoesntHave('currentRiskScore')->count());
        $this->assertSame(0, RiskScore::where('status', '!=', RiskScore::STATUS_SCORED)->count());

        // Every account scripts/screenshots.mjs signs in as.
        foreach (['admin', 'investor', 'shariah-investor', 'hassan.nizam', 'ali.nizar', 'abdulla.rasheed', 'verified-investor', 'onboarding-investor', 'onboarding-borrower', 'ready-borrower', 'sme', 'borrower', 'prohibited-sector-borrower'] as $name) {
            $this->assertTrue(User::where('email', "{$name}@example.com")->exists(), $name);
        }

        // The pages found at run time: a rejected and a repaying request of sme@, the food truck,
        // a Mudarabah report form, a report and a KYC update waiting for review.
        $sme = User::where('email', 'sme@example.com')->sole();
        $this->assertTrue(Campaign::where('borrower_id', $sme->id)->where('status', 'rejected')->exists());
        $this->assertTrue(Campaign::where('borrower_id', $sme->id)->where('status', 'repaying')->exists());
        $this->assertTrue($sme->can('create', Campaign::class));
        foreach (['ali.nizar@example.com', 'sme1@amanah.test'] as $email) {
            $this->assertTrue(Campaign::whereHas('borrower', fn ($q) => $q->where('email', $email))->where('status', 'repaying')->where('contract_type', 'mudarabah')->exists(), $email);
        }
        $this->assertTrue(Campaign::where('status', 'live')->where('title', 'Hydroponic greenhouse')->exists());
        $this->assertSame(1, KycUpdate::where('status', KycUpdate::STATUS_PENDING)->count());
        $this->assertSame(KycReview::UNDER_REVIEW, KycReview::state(User::where('email', 'shariah-investor@example.com')->sole()));

        // The empty dashboard, the onboarding steps and the verification queue.
        $this->assertSame(0, User::where('email', 'verified-investor@example.com')->sole()->pledges()->count());
        $this->assertFalse(User::where('email', 'onboarding-borrower@example.com')->sole()->borrowerProfile->hasFinancialProfile());
        $this->assertGreaterThanOrEqual(4, User::awaitingVerification()->count());

        // PB-32: the request form with both Shariah contracts switched off.
        $cellar = User::where('email', 'prohibited-sector-borrower@example.com')->sole();
        $this->assertTrue($cellar->can('create', Campaign::class));
        $this->assertSame(['murabahah', 'mudarabah'], array_keys(ShariahRuleVersion::current()->unavailableContractsFor($cellar->borrowerProfile)));
    }
}
