<?php

namespace App\Models;

use App\Models\Concerns\HasReference;
use App\Support\AccountType;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\NotificationPreferences;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// account_type, the capability dates and status are deliberately NOT fillable: a registration
// form must not be able to make someone an admin, switch a side on or mark them verified by
// adding a field to the request. Nor are theme and theme_system_at_choice (PB-55, PB-57): only
// the theme route sets them.
#[Fillable(['name', 'email', 'password'])]
// PB-69: date_of_birth is personal data, kept out of page props unless a page asks for it.
#[Hidden(['password', 'remember_token', 'date_of_birth'])]
class User extends Authenticatable
{
    use HasReference;

    /** PB-68: e.g. USR-7K2Q9D. */
    public const REFERENCE_PREFIX = 'USR';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * In-memory default, matching the column default, so a new User reports its status
     * before it is reloaded from the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending_verification',
    ];

    /**
     * The themes the switch chooses between (PB-55, a two-way switch since PB-57). With no
     * choice (theme NULL) the interface follows the device. theme_system_at_choice records the
     * device's setting when the choice was made: the choice is kept until the device changes.
     */
    public const THEMES = ['light', 'dark'];

    /**
     * ACCOUNTS-1: signup_intent for an Individual who registered from the landing page's "Apply
     * for financing". Once verified, their first visit to the portal opens that step.
     */
    public const INTENT_FINANCING = 'financing';

    /** PB-65: Reduce motion in Settings: follow the device, or always on or off. */
    public const REDUCE_MOTION = ['system', 'on', 'off'];

    /** PB-65: the rail's default on desktop. */
    public const SIDEBAR = ['collapsed', 'expanded'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'verification_submitted_at' => 'datetime',
            // PB-62: the periodic KYC review (App\Support\KycReview).
            'kyc_reviewed_at' => 'datetime',
            'kyc_due_soon_notified_at' => 'datetime',
            'kyc_overdue_notified_at' => 'datetime',
            // ACCOUNTS-1: when each side was switched on (NULL: off).
            'investing_enabled_at' => 'datetime',
            'borrowing_enabled_at' => 'datetime',
            // PB-65: email on/off per notification category (NotificationPreferences).
            'notification_preferences' => 'array',
            // PB-65: Shariah mode, changed only by the toggle (PlatformMode).
            'shariah_mode' => 'boolean',
            // PB-43: suspended or closed by an administrator (App\Services\AccountSuspension).
            'suspended_at' => 'datetime',
            'closed_at' => 'datetime',
            // PB-69: encrypted like the national ID number; a YYYY-MM-DD string once decrypted.
            'date_of_birth' => 'encrypted',
            'age_restricted_at' => 'datetime',
        ];
    }

    /** PB-65: the legal document versions this user accepted. */
    public function legalAcceptances(): HasMany
    {
        return $this->hasMany(LegalAcceptance::class);
    }

    /**
     * PB-65: whether this user's pages are in Shariah mode. One setting per user, changed only by
     * the toggle (pre-set once from the landing page's choice at sign-up). Administrators are always
     * conventional: their pages show both kinds of contract side by side.
     */
    public function shariahMode(): bool
    {
        return ! $this->isAdmin() && (bool) $this->shariah_mode;
    }

    /** PB-65: whether this user wants emails of a notification category (in-app is always on). */
    public function wantsEmail(string $category): bool
    {
        return NotificationPreferences::wantsEmail($this, $category);
    }

    public function isIndividual(): bool
    {
        return $this->account_type === AccountType::INDIVIDUAL;
    }

    public function isSme(): bool
    {
        return $this->account_type === AccountType::SME;
    }

    public function isAdmin(): bool
    {
        return $this->account_type === AccountType::ADMIN;
    }

    /**
     * ACCOUNTS-1: whether investing is switched on. An Individual switches it on with "Start
     * investing" (the risk acknowledgement), which takes effect at once.
     */
    public function canInvest(): bool
    {
        return $this->investing_enabled_at !== null && AccountType::allows($this->account_type, AccountType::INVEST);
    }

    /**
     * ACCOUNTS-1: whether borrowing is switched on. An SME has it from sign-up; an Individual
     * once an administrator approves their financing application (their finances).
     */
    public function canBorrow(): bool
    {
        return $this->borrowing_enabled_at !== null && AccountType::allows($this->account_type, AccountType::BORROW);
    }

    /**
     * Whether a side ($side is AccountType::INVEST or AccountType::BORROW) is switched on.
     */
    public function hasCapability(string $side): bool
    {
        return $side === AccountType::INVEST ? $this->canInvest() : $this->canBorrow();
    }

    /**
     * PB-69: an account made before date of birth was asked at registration, which has to add
     * one before it can pledge or submit a financing request. Administrators are exempt.
     */
    public function needsDateOfBirth(): bool
    {
        return ! $this->isAdmin() && blank($this->date_of_birth);
    }

    /**
     * PB-69: a date of birth added later showed the account holder is under 18. The account
     * can't pledge or submit requests, and administrators see it flagged.
     */
    public function isAgeRestricted(): bool
    {
        return $this->age_restricted_at !== null;
    }

    /**
     * Switch investing on (Start investing). Not mass-assignable; the caller saves.
     */
    public function enableInvesting(): void
    {
        $this->investing_enabled_at ??= now();
    }

    /**
     * Switch borrowing on (an approved financing application). Not mass-assignable; the caller saves.
     */
    public function enableBorrowing(): void
    {
        $this->borrowing_enabled_at ??= now();
    }

    /**
     * ACCOUNTS-1: whether any instalment of the user's own financing is overdue: unpaid (due or
     * marked late) with a due date before today in the Maldives. A Mudarabah's planned capital
     * return is never late (PB-35), so it never counts. Blocks new pledges, never repayments.
     */
    public function hasOverdueInstalments(): bool
    {
        if (! $this->canBorrow()) {
            return false;
        }

        return RepaymentSchedule::query()
            ->whereIn('status', ['due', 'late'])
            ->whereDate('due_date', '<', CarbonImmutable::now(Campaign::LOCAL_TIMEZONE)->toDateString())
            ->whereHas('campaign', fn (Builder $campaigns) => $campaigns->where('borrower_id', $this->id)
                ->where('contract_type', '!=', Campaign::CONTRACT_MUDARABAH))
            ->exists();
    }

    /**
     * Whether an administrator still has to verify this account.
     */
    /** PB-43: suspended or closed by an administrator: can't sign in. */
    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /** PB-43: closed at the user's request (a suspension that says so). */
    public function isClosed(): bool
    {
        return $this->isSuspended() && $this->closed_at !== null;
    }

    public function isPending(): bool
    {
        return $this->status === 'pending_verification';
    }

    /**
     * Whether the user may still change their profile and upload documents. Allowed while the
     * account waits for review or after a rejection (to fix it). Locked once verified, so what
     * the administrator checked can't be changed afterwards, and while suspended.
     */
    public function canEditVerificationDetails(): bool
    {
        return in_array($this->status, ['pending_verification', 'rejected'], true);
    }

    /**
     * Individuals and SMEs still waiting for verification, with everything the
     * VerificationChecklist needs loaded. Usage: User::awaitingVerification()->get().
     */
    #[Scope]
    protected function awaitingVerification(Builder $query): void
    {
        $query->where('status', 'pending_verification')
            ->customers()
            ->with(['borrowerProfile', 'investorProfile', 'kycDocuments'])
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * Individuals and SMEs: everyone but administrators.
     */
    #[Scope]
    protected function customers(Builder $query): void
    {
        $query->whereIn('account_type', AccountType::SELF_REGISTER);
    }

    /**
     * The last step of the onboarding wizard (PB-53): send the account for verification. After
     * a rejection this also puts it back in the review queue and clears the old reason; editing
     * a rejected account's details no longer does that on its own, the user submits again once
     * they have fixed everything.
     */
    public function submitForVerification(): void
    {
        // status, status_reason and verification_submitted_at are not mass-assignable.
        if ($this->status === 'rejected') {
            $this->status = 'pending_verification';
            $this->status_reason = null;
        }

        $this->verification_submitted_at = now();
        $this->save();
    }

    /**
     * The route (and route-name) prefix of this user's portal: individual, borrower (an SME) or
     * admin. The account type decides it; every account has exactly one portal.
     */
    public function portalPrefix(): string
    {
        return AccountType::portal($this->account_type);
    }

    /**
     * The name of the route for this user's portal: individual.portal, borrower.portal or
     * admin.portal.
     */
    public function portalRoute(): string
    {
        return $this->portalPrefix().'.portal';
    }

    /**
     * ACCOUNTS-1: the profile holding the account's identity (phone, national ID, address): the
     * borrower profile, for an Individual and an SME alike. A pragmatic compromise (decisions.md,
     * 4 Dec): a separate personal_profiles table would be the cleaner design.
     */
    public function identityProfile(): ?BorrowerProfile
    {
        return $this->isAdmin() ? null : $this->borrowerProfile;
    }

    /**
     * The account holder's profile: identity, an Individual's borrowing finances (empty until
     * they apply for financing) and an SME's business details and figures.
     */
    public function borrowerProfile(): HasOne
    {
        return $this->hasOne(BorrowerProfile::class);
    }

    /**
     * The investing side only: the Shariah mode preference and the risk acknowledgement.
     * Created by "Start investing".
     */
    public function investorProfile(): HasOne
    {
        return $this->hasOne(InvestorProfile::class);
    }

    /**
     * The user's identity documents (national ID, business registration, ...), the ones
     * account verification is about. A credit report attached to a financing request (PB-14)
     * is also a kyc_documents row, but it belongs to that request (Campaign::creditReport) and
     * is decided with the request, so it is left out here, and so is any upload a newer one has
     * replaced. Every verification query (the checklist, the admin review page, the decision)
     * goes through this relation.
     */
    public function kycDocuments(): HasMany
    {
        // Only the current document in each slot (PB-53): a replaced upload is kept, with its
        // file, but no longer counts or shows.
        // PB-62: nor does a document still waiting with a KYC update; the verified one is
        // current until an administrator approves the update.
        return $this->hasMany(KycDocument::class)->whereNull('campaign_id')->whereNull('replaced_at')->whereNull('kyc_update_id');
    }

    /**
     * Campaigns this user raised as a borrower.
     */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class, 'borrower_id');
    }

    /**
     * Pledges this user made as an investor.
     */
    public function pledges(): HasMany
    {
        return $this->hasMany(Pledge::class, 'investor_id');
    }

    /**
     * PB-62: every KYC update the user has sent, newest first.
     */
    public function kycUpdates(): HasMany
    {
        return $this->hasMany(KycUpdate::class)->latest('id');
    }

    /**
     * PB-62: the update waiting for an administrator, if any. There is at most one (a unique
     * index on kyc_updates.pending_user_id).
     */
    public function pendingKycUpdate(): HasOne
    {
        return $this->hasOne(KycUpdate::class)->where('status', KycUpdate::STATUS_PENDING);
    }

    /**
     * PB-62: renew the periodic review from now, and clear the reminders sent for the last one.
     * Not mass-assignable: only approving a verification or a KYC update, or the user's own
     * confirmation, renews it. The caller saves.
     */
    public function renewKycReview(): void
    {
        $this->kyc_reviewed_at = now();
        $this->kyc_due_soon_notified_at = null;
        $this->kyc_overdue_notified_at = null;
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(WalletAccount::class);
    }

    /**
     * Audit entries for actions this user performed.
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }
}
