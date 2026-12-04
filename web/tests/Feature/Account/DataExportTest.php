<?php

namespace Tests\Feature\Account;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\InvestorProfile;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\PledgeService;
use App\Services\WalletLedger;
use App\Support\Legal\LegalAcceptances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-65: Download my data, the right of access. The password first (password.confirm), no-cache
 * headers, rate-limited, and strictly the signed-in user's own records: nothing of anyone else's
 * ever appears, and the contents are never logged.
 */
class DataExportTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    /** A two-sided Individual with a profile, a document, a request, a pledge and wallet entries. */
    private function owner(): User
    {
        $user = User::factory()->investorAndBorrower()->verified()->create(['name' => 'Aishath Owner', 'email' => 'owner@example.com']);
        BorrowerProfile::factory()->for($user)->individual()->create(['national_id_no' => 'A111111', 'phone' => '+960 7771111']);
        InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]);
        KycDocument::factory()->for($user)->ofType('national_id')->create(['original_name' => 'my-id.pdf']);
        Campaign::factory()->for($user, 'borrower')->create(['title' => 'My own request']);
        app(WalletLedger::class)->topUp($user, 2_000_00);
        app(PledgeService::class)->pledge($user->fresh(), $this->liveCampaign(10_000), 500_00);
        LegalAcceptances::record($user, ['terms', 'privacy'], 'registration', '203.0.113.7');

        return $user->fresh();
    }

    /** Someone else, with data of every kind the export covers. */
    private function stranger(): User
    {
        $other = User::factory()->investorAndBorrower()->verified()->create(['name' => 'Hassan Stranger', 'email' => 'stranger@example.com']);
        BorrowerProfile::factory()->for($other)->individual()->create(['national_id_no' => 'A999999', 'phone' => '+960 7779999']);
        KycDocument::factory()->for($other)->ofType('national_id')->create(['original_name' => 'stranger-id.pdf']);
        Campaign::factory()->for($other, 'borrower')->create(['title' => 'Stranger request']);
        app(WalletLedger::class)->topUp($other, 7_777_00);
        LegalAcceptances::record($other, ['terms'], 'registration', '198.51.100.9');

        return $other;
    }

    public function test_tc_65_e01_the_password_is_asked_first_then_settings_starts_the_download(): void
    {
        $user = $this->owner();

        $this->actingAs($user)->get('/account/data-export')->assertRedirect('/confirm-password');
        $this->actingAs($user)->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors(['password' => 'Your password is incorrect.']);
        $this->actingAs($user)->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect('/individual/settings')->assertSessionHas('download', route('account.data-export'));
        // Confirmed: the download itself.
        $this->actingAs($user)->get('/account/data-export')->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public function test_tc_65_e02_the_file_holds_the_users_own_records_and_is_not_cached(): void
    {
        $user = $this->owner();
        $this->stranger();

        $response = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/account/data-export')->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertStringContainsString('attachment; filename="amanah-p2p-my-data-aishath-owner-', $response->headers->get('Content-Disposition'));

        $data = json_decode($response->getContent(), true);
        $this->assertSame('owner@example.com', $data['account']['email']);
        $this->assertSame('A111111', $data['profile']['national_id_no'], 'The user\'s own ID number, decrypted.');
        $this->assertSame(['my-id.pdf'], array_column($data['documents'], 'file_name'));
        $this->assertSame(['My own request'], array_column($data['financing_requests'], 'title'));
        $this->assertCount(1, $data['pledges']);
        $this->assertSame(['Top-up', 'Pledge'], array_column($data['wallet_transactions'], 'type'));
        $this->assertSame('203.0.113.7', $data['legal_acceptances'][0]['ip_address']);
    }

    public function test_tc_65_e03_nothing_of_another_user_ever_appears(): void
    {
        $user = $this->owner();
        $this->stranger();

        $json = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/account/data-export')->getContent();
        foreach (['Hassan Stranger', 'stranger@example.com', 'A999999', '7779999', 'stranger-id.pdf', 'Stranger request', '7777.00', '198.51.100.9'] as $theirs) {
            $this->assertStringNotContainsString($theirs, $json, "Another user's {$theirs} leaked into the export.");
        }
        // Never the file paths on the private disk either.
        $this->assertStringNotContainsString('storage_path', $json);
        $this->assertStringNotContainsString('kyc/', $json);
    }

    public function test_tc_65_e04_the_contents_are_never_logged_and_the_audit_log_records_only_that_it_happened(): void
    {
        $user = $this->owner();
        Log::spy();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/account/data-export')->assertOk();

        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
        $entry = AuditLog::where('action', 'account.data_exported')->sole();
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertNull($entry->details);
    }

    public function test_tc_65_e05_it_is_rate_limited_to_three_an_hour(): void
    {
        $user = $this->owner();
        RateLimiter::clear('data-export:'.$user->id);

        foreach (range(1, 3) as $i) {
            $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/account/data-export')->assertOk();
        }
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/account/data-export')->assertStatus(429);
    }

    public function test_tc_65_e06_guests_are_sent_to_sign_in(): void
    {
        $this->get('/account/data-export')->assertRedirect('/login');
    }
}
