<?php

namespace Tests\Feature\Kyc;

use App\Models\AuditLog;
use App\Models\BorrowerProfile;
use App\Models\InvestorProfile;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Notifications\KycUpdateDecided;
use App\Services\KycDocumentStore;
use App\Services\KycUpdateService;
use App\Support\KycFields;
use App\Support\KycReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\MakesKycFiles;
use Tests\TestCase;

/**
 * PB-62 review fix: approving an investor's KYC update crashed (InvestorProfile has no isSme()).
 * Every kind of account, approved and rejected, through the admin's decision route; and a
 * failure part-way through an approval leaves nothing changed.
 */
class KycDecisionTest extends TestCase
{
    use MakesKycFiles, RefreshDatabase;

    private const REVIEWED_DAYS_AGO = 80;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 05:00:00');
        Storage::fake(KycDocumentStore::DISK);
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    /**
     * An account of this kind with one pending update: its address changed and a new proof of
     * address, plus for an SME (optionally) its bank statements.
     */
    private function accountWithUpdate(string $kind, bool $statements = false): User
    {
        $role = $kind === 'investor' ? 'investor' : 'borrower';
        $user = User::factory()->{$role}()->verified()->kycReviewedDaysAgo(self::REVIEWED_DAYS_AGO)->create();
        $profile = ['address_house' => 'H. Old House', 'phone' => '+9607771234'];
        match ($kind) {
            // ACCOUNTS-1: an Individual's identity is on the borrower profile whichever sides they use.
            'investor' => [
                BorrowerProfile::factory()->individual()->withoutFinances()->for($user)->create($profile),
                InvestorProfile::factory()->for($user)->create(['risk_acknowledged_at' => now()]),
            ],
            'individual' => BorrowerProfile::factory()->individual()->for($user)->create($profile),
            'sme' => BorrowerProfile::factory()->for($user)->create($profile),
        };
        KycDocument::factory()->ofType('proof_of_address')->for($user)->create(['status' => 'approved', 'original_name' => 'old-bill.pdf']);

        $user = $user->fresh();
        $kyc = app(KycUpdateService::class);
        $kyc->propose($user, KycFields::ADDRESS, ['address_house' => 'H. New House']);
        $kyc->addDocument($user, $this->pdfFile('new-bill.pdf'), 'proof_of_address');
        if ($statements) {
            $kyc->addDocument($user, $this->pdfFile('statements.pdf'), KycDocument::TYPE_BANK_STATEMENT);
        }

        return $user->fresh();
    }

    private function decide(User $user, string $decision, ?string $reason = null)
    {
        $update = $user->pendingKycUpdate;

        return $this->actingAs($this->admin)->post("/admin/kyc-updates/{$update->id}/decision", array_filter(['decision' => $decision, 'reason' => $reason]));
    }

    private static function profile(User $user): BorrowerProfile
    {
        return KycFields::profile($user->fresh());
    }

    /**
     * [kind, with SME statements, review renews on approval]
     *
     * @return array<string, array{string, bool, bool}>
     */
    public static function accounts(): array
    {
        return [
            'TC-62-X01 investor (never needs statements)' => ['investor', false, true],
            'TC-62-X02 individual borrower' => ['individual', false, true],
            'TC-62-X03 SME with this quarter’s statements' => ['sme', true, true],
            'TC-62-X04 SME without statements' => ['sme', false, false],
        ];
    }

    #[DataProvider('accounts')]
    public function test_approving_applies_the_update_for_every_kind_of_account(string $kind, bool $statements, bool $renews): void
    {
        $user = $this->accountWithUpdate($kind, $statements);
        $update = $user->pendingKycUpdate;

        $this->actingAs($this->admin)->get("/admin/kyc-updates/{$update->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('renewsReview', $renews));
        $this->decide($user, 'approve')->assertRedirect('/admin/kyc-updates')->assertSessionHasNoErrors();

        $user = $user->fresh();
        $this->assertSame(KycUpdate::STATUS_APPROVED, $update->fresh()->status);
        $this->assertSame('H. New House', self::profile($user)->address_house);
        $this->assertSame('new-bill.pdf', $user->kycDocuments()->where('document_type', 'proof_of_address')->sole()->original_name);
        $this->assertSame($statements, $user->kycDocuments()->where('document_type', KycDocument::TYPE_BANK_STATEMENT)->exists());
        $this->assertSame($renews, $user->kyc_reviewed_at->equalTo(now()), 'Renewed today?');
        $this->assertSame($renews ? KycReview::CURRENT : KycReview::DUE_SOON, KycReview::state($user));
        Notification::assertSentTo($user, KycUpdateDecided::class, fn (KycUpdateDecided $n) => $n->approved && $n->reviewRenewed === $renews);
    }

    /**
     * $renewsOnApproval comes with the shared data set; a rejection never renews, whatever it says.
     */
    #[DataProvider('accounts')]
    public function test_rejecting_leaves_every_kind_of_account_as_it_was(string $kind, bool $statements, bool $renewsOnApproval): void
    {
        $user = $this->accountWithUpdate($kind, $statements);
        $reviewedAt = $user->kyc_reviewed_at;
        $update = $user->pendingKycUpdate;

        $this->decide($user, 'reject', 'The new bill is for a different address.')->assertRedirect('/admin/kyc-updates');

        $user = $user->fresh();
        $this->assertSame(KycUpdate::STATUS_REJECTED, $update->fresh()->status);
        $this->assertSame('H. Old House', self::profile($user)->address_house);
        $this->assertSame('old-bill.pdf', $user->kycDocuments()->where('document_type', 'proof_of_address')->sole()->original_name);
        $this->assertFalse($user->kycDocuments()->where('document_type', KycDocument::TYPE_BANK_STATEMENT)->exists());
        $this->assertSame(['rejected'], KycDocument::whereIn('id', $update->documentIds())->pluck('status')->unique()->values()->all());
        $this->assertTrue($user->kyc_reviewed_at->equalTo($reviewedAt));
        Notification::assertSentTo($user, KycUpdateDecided::class, fn (KycUpdateDecided $n) => ! $n->approved);
    }

    #[DataProvider('accounts')]
    public function test_a_failure_part_way_through_an_approval_leaves_nothing_changed(string $kind, bool $statements, bool $renewsOnApproval): void
    {
        // TC-62-X05: the update is saved as approved last but one, after the profile, the
        // documents and the review date have all been written. Failing there must undo them all.
        $user = $this->accountWithUpdate($kind, $statements);
        $reviewedAt = $user->kyc_reviewed_at;
        $update = $user->pendingKycUpdate;
        Event::listen('eloquent.saving: '.KycUpdate::class, function (KycUpdate $saving) {
            if ($saving->status === KycUpdate::STATUS_APPROVED) {
                throw new RuntimeException('Simulated failure while saving the decision.');
            }
        });

        $this->decide($user, 'approve')->assertServerError();

        $user = $user->fresh();
        $this->assertSame(KycUpdate::STATUS_PENDING, $update->fresh()->status);
        $this->assertNull($update->fresh()->reviewed_by);
        $this->assertSame('H. Old House', self::profile($user)->address_house);
        $this->assertSame('old-bill.pdf', $user->kycDocuments()->where('document_type', 'proof_of_address')->sole()->original_name);
        $this->assertSame(['pending'], KycDocument::whereIn('id', $update->documentIds())->whereNull('replaced_at')->pluck('status')->unique()->values()->all());
        $this->assertSame([$update->id], KycDocument::whereIn('id', $update->documentIds())->whereNull('replaced_at')->pluck('kyc_update_id')->unique()->values()->all());
        $this->assertTrue($user->kyc_reviewed_at->equalTo($reviewedAt));
        $this->assertSame(0, AuditLog::where('action', 'kyc.update_approved')->count());
        Notification::assertNothingSent();

        // And once whatever failed is gone, the same update can still be approved.
        Event::forget('eloquent.saving: '.KycUpdate::class);
        $this->decide($user, 'approve')->assertRedirect('/admin/kyc-updates');
        $this->assertSame(KycUpdate::STATUS_APPROVED, $update->fresh()->status);
    }

    public function test_the_renewal_rule_works_from_the_user_for_every_role(): void
    {
        // TC-62-X06: unit check of the one rule the service and the admin page share.
        $investor = User::factory()->investor()->verified()->create();
        InvestorProfile::factory()->for($investor)->create();
        $sme = BorrowerProfile::factory()->create()->user;

        $this->assertTrue(KycUpdateService::renewsReview($investor, []));
        $this->assertTrue(KycUpdateService::renewsReview($investor, ['proof_of_address']));
        $this->assertFalse(KycUpdateService::renewsReview($sme, ['proof_of_address']));
        $this->assertTrue(KycUpdateService::renewsReview($sme, [KycDocument::TYPE_BANK_STATEMENT]));
    }
}
