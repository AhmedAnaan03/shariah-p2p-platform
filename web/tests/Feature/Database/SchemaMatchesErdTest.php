<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Compares the migrated MySQL schema with docs/erd.md: every column, whether it may be
 * NULL, every foreign key and every CHECK constraint.
 */
class SchemaMatchesErdTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Each table's columns from docs/erd.md. true = nullable, false = NOT NULL.
     * Laravel's timestamps() creates nullable created_at/updated_at; the append-only tables
     * have a NOT NULL created_at and no updated_at.
     */
    private const ERD = [
        'users' => [
            // ACCOUNTS-1: the account type and the dates each side was switched on replace the
            // role; ACCOUNTS-2 dropped role_id and the roles table.
            'id' => false, 'ref' => false, 'name' => false, 'email' => false,
            // PB-69: date of birth (encrypted) and the under-18 restriction.
            'date_of_birth' => true, 'age_restricted_at' => true,
            'account_type' => false, 'investing_enabled_at' => true, 'borrowing_enabled_at' => true, 'signup_intent' => true,
            'email_verified_at' => true, 'password' => false, 'status' => false,
            'status_reason' => true, 'theme' => true, 'theme_system_at_choice' => true,
            // PB-43: suspension and closure.
            'suspended_at' => true, 'status_before_suspension' => true, 'closed_at' => true,
            // PB-65: the Settings page's stored choices.
            'reduce_motion' => false, 'sidebar' => false, 'notification_preferences' => true, 'shariah_mode' => false, 'verification_submitted_at' => true, 'remember_token' => true,
            // PB-62: the periodic KYC review and its reminders.
            'kyc_reviewed_at' => true, 'kyc_due_soon_notified_at' => true, 'kyc_overdue_notified_at' => true,
            'created_at' => true, 'updated_at' => true,
        ],
        'borrower_profiles' => [
            'id' => false, 'user_id' => false, 'borrower_type' => false, 'phone' => false,
            'national_id_no' => false, 'address_house' => true, 'address_road' => true,
            'island_id' => true, 'postcode' => true, 'business_name' => true,
            'business_registration_no' => true, 'sector' => true, 'years_operating' => true,
            'monthly_income' => true, 'monthly_debt_repayments' => true, 'employment_years' => true,
            'housing' => true, 'open_credit_lines' => true, 'late_payments_2y' => true,
            'public_records' => true,
            // PB-62: an SME's business figures, NULL for an individual.
            'monthly_profit' => true, 'revenue_latest_year' => true, 'revenue_previous_year' => true, 'monthly_business_commitments' => true,
            // PB-67: the business-loan model's two answers, NULL for an individual.
            'employees' => true, 'is_franchise' => true,
            'created_at' => true, 'updated_at' => true,
        ],
        'kyc_updates' => [
            'id' => false, 'ref' => false, 'user_id' => false, 'kind' => false, 'status' => false, 'pending_user_id' => true,
            'proposed_changes' => true, 'document_ids' => true, 'submitted_at' => false, 'reviewed_by' => true,
            'reviewed_at' => true, 'reason' => true, 'created_at' => true, 'updated_at' => true,
        ],
        'investor_profiles' => [
            // ACCOUNTS-1: the identity columns are kept but no longer read (identity is on the
            // borrower profile for every account), so they are nullable now.
            'id' => false, 'user_id' => false, 'phone' => true, 'national_id_no' => true,
            'address_house' => true, 'address_road' => true, 'island_id' => true, 'postcode' => true,
            'risk_acknowledged_at' => true,
            'created_at' => true, 'updated_at' => true,
        ],
        'kyc_documents' => [
            'id' => false, 'user_id' => false, 'campaign_id' => true, 'kyc_update_id' => true, 'document_type' => false, 'original_name' => false,
            'storage_path' => false, 'mime_type' => false, 'size_bytes' => false, 'status' => false,
            'reviewed_by' => true, 'reviewed_at' => true, 'rejection_reason' => true,
            'replaced_at' => true, 'current_slot' => true,
            'created_at' => true, 'updated_at' => true,
        ],
        'atolls' => [
            'id' => false, 'code' => false, 'name' => false, 'sort_order' => false,
            'created_at' => true, 'updated_at' => true,
        ],
        'islands' => [
            'id' => false, 'atoll_id' => false, 'name' => false,
            'created_at' => true, 'updated_at' => true,
        ],
        'campaigns' => [
            'id' => false, 'ref' => false, 'borrower_id' => false, 'title' => false, 'purpose' => false,
            // PB-69: the profile credit report the request was submitted with.
            'credit_report_document_id' => true,
            'description' => false, 'business_background' => true, 'amount_requested' => false,
            'tenure_months' => false, 'contract_type' => false, 'interest_rate_percent' => true,
            'markup_amount' => true, 'asset_description' => true,
            'investor_profit_share_percent' => true, 'status' => false, 'status_reason' => true,
            'funding_deadline' => true, 'submitted_at' => true, 'approved_at' => true,
            'funded_at' => true, 'disbursed_at' => true, 'completed_at' => true, 'created_at' => true, 'updated_at' => true,
            // PB-32: the Shariah rules a Shariah request was checked against.
            'shariah_rule_version_id' => true,
        ],
        // PB-32: append-only versions of the Shariah rules.
        'shariah_rule_versions' => [
            'id' => false, 'version' => false, 'prohibited_sectors' => false, 'allowed_contracts' => false,
            'reason' => false, 'created_by' => true, 'created_at' => false,
        ],
        // PB-27: append-only administrators' notes on a risk assessment.
        'verification_decisions' => [
            'id' => false, 'ref' => false, 'user_id' => false, 'admin_id' => true, 'decision' => false,
            'reason' => true, 'audit_log_id' => true, 'created_at' => false,
        ],
        'risk_notes' => [
            'id' => false, 'ref' => false, 'campaign_id' => false, 'risk_score_id' => true, 'author_id' => false,
            'body' => false, 'created_at' => false,
        ],
        'campaign_financials' => [
            'id' => false, 'campaign_id' => false, 'monthly_income' => false,
            'monthly_debt_repayments' => false, 'platform_monthly_commitments' => false, 'employment_years' => false, 'housing' => false,
            'open_credit_lines' => false, 'late_payments_2y' => false, 'public_records' => false,
            'created_at' => true, 'updated_at' => true,
        ],
        'campaign_business_details' => [
            'id' => false, 'campaign_id' => false, 'monthly_profit' => false,
            'revenue_latest_year' => false, 'revenue_previous_year' => false,
            'monthly_business_commitments' => false, 'years_trading' => false, 'sector' => false,
            // PB-67: snapshots of the profile's answers; NULL on requests from before PB-67.
            'employees' => true, 'is_franchise' => true,
            // PB-62: what the check used besides the profile, and its result.
            'platform_monthly_commitments' => true, 'monthly_payment' => true, 'bank_statement_id' => true,
            'result' => true, 'assessed_at' => true,
            'created_at' => true, 'updated_at' => true,
        ],
        'pledges' => [
            'id' => false, 'ref' => false, 'campaign_id' => false, 'investor_id' => false, 'amount' => false,
            'status' => false, 'created_at' => true, 'updated_at' => true,
        ],
        'wallet_accounts' => [
            'id' => false, 'type' => false, 'user_id' => true, 'campaign_id' => true,
            'singleton' => true, // PB-18: 1 for the one external account
            'created_at' => true, 'updated_at' => true,
        ],
        'wallet_transactions' => [
            'id' => false, 'wallet_account_id' => false, 'wallet_type' => false, 'transfer_ref' => false, 'type' => false,
            'direction' => false, 'amount' => false, 'balance_after' => false, 'pledge_id' => true,
            'repayment_id' => true, 'business_report_id' => true, 'description' => true, 'created_at' => false,
        ],
        'repayment_schedules' => [
            'id' => false, 'ref' => false, 'campaign_id' => false, 'instalment_no' => false, 'due_date' => false,
            'capital_due' => false, 'return_due' => true, 'status' => false, 'paid_at' => true,
            // PB-39: which payment reminders went out.
            'due_soon_reminded_at' => true, 'due_reminded_at' => true,
            'created_at' => true, 'updated_at' => true,
        ],
        'repayments' => [
            'id' => false, 'repayment_schedule_id' => false, 'amount' => false,
            'capital_amount' => false, 'return_amount' => false, 'kind' => false, 'paid_at' => false,
            'created_at' => true, 'updated_at' => true,
        ],
        // PB-29: a Mudarabah business's period report; the outcome columns are NULL until approved.
        'business_reports' => [
            'id' => false, 'ref' => false, 'campaign_id' => false, 'repayment_schedule_id' => false, 'submitted_by' => false,
            'revenue' => false, 'costs' => false, 'profit' => false, 'capital_returned' => false,
            'kyc_document_id' => true, 'status' => false, 'open_slot' => true, 'loss_cause' => true, 'decision_reason' => true,
            'loss_restored' => true, 'investors_profit' => true, 'business_profit' => true, 'loss_borne' => true,
            'business_liable_loss' => true, 'submitted_at' => false, 'reviewed_by' => true, 'reviewed_at' => true,
            'created_at' => true, 'updated_at' => true,
        ],
        // PB-36, PB-29: each investor's share of a repayment or report. Append-only.
        'investor_payouts' => [
            'id' => false, 'campaign_id' => false, 'investor_id' => false, 'pledge_id' => false,
            'repayment_id' => true, 'business_report_id' => true, 'capital_amount' => false,
            'loss_restored_amount' => false, 'return_amount' => false, 'loss_amount' => false,
            'transfer_ref' => true, 'created_at' => false,
        ],
        'risk_scores' => [
            'id' => false, 'campaign_id' => false, 'status' => false, 'input_features' => false,
            'probability_of_default' => true, 'grade' => true, 'flagged' => true, 'top_factors' => true,
            'out_of_range' => true, 'model_version' => true, 'attempts' => false, 'error_message' => true,
            'scored_at' => true, 'created_at' => true, 'updated_at' => true,
            // PB-67: which model family made the score, and why an SME grade is only indicative.
            'model_family' => false, 'indicative' => true,
        ],
        'notifications' => [
            'id' => false, 'type' => false, 'notifiable_type' => false, 'notifiable_id' => false,
            'data' => false, 'read_at' => true, 'created_at' => true, 'updated_at' => true,
        ],
        'audit_logs' => [
            'id' => false, 'ref' => false, 'actor_id' => true, 'action' => false, 'subject_type' => true,
            'subject_id' => true, 'subject_ref' => true, 'details' => true, 'ip_address' => true, 'created_at' => false,
        ],
        // PB-69: what was read from a credit report and the checks on it.
        'credit_report_checks' => [
            'id' => false, 'kyc_document_id' => false, 'user_id' => false, 'status' => false, 'unreadable_reason' => true,
            'attempts' => false, 'report_number' => true, 'generated_on' => true, 'name' => true, 'date_of_birth' => true,
            'national_id' => true, 'overview' => true, 'open_accounts' => true, 'closed_accounts' => true, 'suits' => true,
            'dishonours' => true, 'inquiries' => true, 'checks' => true, 'checked_at' => true, 'created_at' => true, 'updated_at' => true,
        ],
        // PB-69: a file uploaded from a form that hasn't been sent yet.
        'staged_uploads' => [
            'id' => false, 'user_id' => false, 'purpose' => false, 'original_name' => false, 'storage_path' => false,
            'mime_type' => false, 'size_bytes' => false, 'created_at' => true, 'updated_at' => true,
        ],
        // PB-65: append-only, so no updated_at.
        'legal_acceptances' => [
            'id' => false, 'user_id' => false, 'document' => false, 'version' => false,
            'accepted_at' => false, 'ip_address' => true, 'source' => false, 'created_at' => false,
        ],
    ];

    public static function erdTables(): array
    {
        return array_combine(array_keys(self::ERD), array_map(fn ($t) => [$t], array_keys(self::ERD)));
    }

    #[DataProvider('erdTables')]
    public function test_table_columns_and_nullability_match_the_erd(string $table): void
    {
        $rows = DB::select(
            'select COLUMN_NAME as name, IS_NULLABLE as nullable from information_schema.COLUMNS
             where TABLE_SCHEMA = database() and TABLE_NAME = ?',
            [$table]
        );

        $actual = [];
        foreach ($rows as $row) {
            $actual[$row->name] = $row->nullable === 'YES';
        }

        $expected = self::ERD[$table];
        ksort($expected);
        ksort($actual);

        $this->assertSame($expected, $actual, "Columns of {$table} differ from docs/erd.md");
    }

    public function test_foreign_keys_match_the_erd_and_all_restrict_deletes(): void
    {
        $rows = DB::select(
            'select k.TABLE_NAME as t, k.COLUMN_NAME as c, k.REFERENCED_TABLE_NAME as rt,
                    k.REFERENCED_COLUMN_NAME as rc, r.DELETE_RULE as on_delete
             from information_schema.KEY_COLUMN_USAGE k
             join information_schema.REFERENTIAL_CONSTRAINTS r
               on r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA and r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
             where k.TABLE_SCHEMA = database() and k.REFERENCED_TABLE_NAME is not null'
        );

        $actual = [];
        foreach ($rows as $row) {
            $actual["{$row->t}.{$row->c}"] = "{$row->rt}.{$row->rc} ON DELETE {$row->on_delete}";
        }
        ksort($actual);

        $expected = [
            'audit_logs.actor_id' => 'users.id',
            'borrower_profiles.island_id' => 'islands.id',
            'borrower_profiles.user_id' => 'users.id',
            'business_reports.campaign_id' => 'campaigns.id',
            'business_reports.kyc_document_id' => 'kyc_documents.id',
            'business_reports.repayment_schedule_id' => 'repayment_schedules.id',
            'business_reports.reviewed_by' => 'users.id',
            'business_reports.submitted_by' => 'users.id',
            'campaign_business_details.bank_statement_id' => 'kyc_documents.id',
            'campaign_business_details.campaign_id' => 'campaigns.id',
            'campaign_financials.campaign_id' => 'campaigns.id',
            'campaigns.borrower_id' => 'users.id',
            'campaigns.credit_report_document_id' => 'kyc_documents.id',
            'campaigns.shariah_rule_version_id' => 'shariah_rule_versions.id',
            'credit_report_checks.kyc_document_id' => 'kyc_documents.id',
            'credit_report_checks.user_id' => 'users.id',
            'investor_payouts.business_report_id' => 'business_reports.id',
            'investor_payouts.campaign_id' => 'campaigns.id',
            'investor_payouts.investor_id' => 'users.id',
            'investor_payouts.pledge_id' => 'pledges.id',
            'investor_payouts.repayment_id' => 'repayments.id',
            'investor_profiles.island_id' => 'islands.id',
            'investor_profiles.user_id' => 'users.id',
            'islands.atoll_id' => 'atolls.id',
            'kyc_documents.campaign_id' => 'campaigns.id',
            'kyc_documents.kyc_update_id' => 'kyc_updates.id',
            'kyc_documents.reviewed_by' => 'users.id',
            'kyc_documents.user_id' => 'users.id',
            'kyc_updates.reviewed_by' => 'users.id',
            'kyc_updates.user_id' => 'users.id',
            'legal_acceptances.user_id' => 'users.id',
            'pledges.campaign_id' => 'campaigns.id',
            'pledges.investor_id' => 'users.id',
            'repayment_schedules.campaign_id' => 'campaigns.id',
            'repayments.repayment_schedule_id' => 'repayment_schedules.id',
            'risk_notes.author_id' => 'users.id',
            'risk_notes.campaign_id' => 'campaigns.id',
            'risk_notes.risk_score_id' => 'risk_scores.id',
            'risk_scores.campaign_id' => 'campaigns.id',
            'shariah_rule_versions.created_by' => 'users.id',
            'staged_uploads.user_id' => 'users.id',
            'verification_decisions.admin_id' => 'users.id',
            'verification_decisions.audit_log_id' => 'audit_logs.id',
            'verification_decisions.user_id' => 'users.id',
            'wallet_accounts.campaign_id' => 'campaigns.id',
            'wallet_accounts.user_id' => 'users.id',
            'wallet_transactions.business_report_id' => 'business_reports.id',
            'wallet_transactions.pledge_id' => 'pledges.id',
            'wallet_transactions.repayment_id' => 'repayments.id',
            'wallet_transactions.wallet_account_id' => 'wallet_accounts.id',
            // PB-18: the second column of the composite key (wallet_account_id, wallet_type).
            'wallet_transactions.wallet_type' => 'wallet_accounts.type',
        ];
        $expected = array_map(fn ($target) => "{$target} ON DELETE RESTRICT", $expected);

        $this->assertSame($expected, $actual);
    }

    public function test_check_constraints_from_the_erd_exist(): void
    {
        $actual = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('TABLE_SCHEMA = database()')
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->orderBy('CONSTRAINT_NAME')
            ->pluck('CONSTRAINT_NAME')
            ->all();

        $this->assertSame([
            'borrower_profiles_business_figures_check',
            'borrower_profiles_employees_check',
            'borrower_profiles_employment_years_check',
            'borrower_profiles_monthly_income_check',
            'borrower_profiles_postcode_check',
            'business_reports_amounts_check',
            'business_reports_loss_cause_check',
            'business_reports_outcome_check',
            'business_reports_profit_check',
            'business_reports_reason_check',
            'business_reports_review_check',
            'campaign_business_details_amounts_check',
            'campaign_financials_employment_years_check',
            'campaign_financials_monthly_debt_check',
            'campaign_financials_monthly_income_check',
            'campaigns_amount_requested_check',
            'campaigns_conventional_terms_check',
            'campaigns_mudarabah_terms_check',
            'campaigns_murabahah_terms_check',
            'campaigns_tenure_months_check',
            'investor_payouts_amounts_check',
            'investor_payouts_source_check',
            'investor_payouts_transfer_check',
            'investor_profiles_postcode_check',
            'kyc_documents_campaign_link_check',
            'kyc_updates_decision_check',
            'pledges_amount_check',
            'repayment_schedules_capital_due_check',
            'repayment_schedules_return_due_check',
            'repayments_amount_check',
            'repayments_breakdown_check',
            'risk_scores_model_family_check',
            'risk_scores_probability_check',
            'shariah_rule_versions_contracts_check',
            'shariah_rule_versions_version_check',
            'wallet_accounts_owner_check',
            'wallet_transactions_amount_check',
            'wallet_transactions_balance_after_check',
            'wallet_transactions_mudarabah_payment_check',
            'wallet_transactions_mudarabah_payout_check',
            'wallet_transactions_repayment_check',
            'wallet_transactions_return_payout_check',
        ], $actual);
    }

    public function test_national_id_columns_are_text_so_ciphertext_fits(): void
    {
        $this->assertSame('text', Schema::getColumnType('borrower_profiles', 'national_id_no'));
        $this->assertSame('text', Schema::getColumnType('investor_profiles', 'national_id_no'));
    }
}
