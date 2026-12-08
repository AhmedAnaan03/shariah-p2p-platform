<?php

namespace App\Services;

use App\Exceptions\RiskServiceUnavailable;
use App\Jobs\CheckCreditReport;
use App\Models\AuditLog;
use App\Models\CreditReportCheck;
use App\Models\KycDocument;
use App\Models\KycUpdate;
use App\Models\User;
use App\Support\Age;
use App\Support\KycFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PB-69: runs the automatic checks on an uploaded credit report.
 *
 * An upload never waits for them. KycDocumentStore saves the document and a "Checking" row, and a
 * queued job (after the commit) sends the PDF to the risk service, which reads it, and then
 * CreditReportChecker compares what was read with the application. If the risk service is down,
 * the job tries again later, like scoring (PB-25): the tries are counted on the row, and after
 * the last one the status is "Couldn't check automatically", which counts as Manual review
 * needed. An administrator can re-run the checks at any time.
 *
 * Only the whitelisted fields are kept, the identity fields and the checks encrypted. The audit
 * log records that a check ran and which checks failed, never a value from the report.
 */
class CreditReportChecks
{
    public const MAX_ATTEMPTS = 5;

    public const BACKOFF_SECONDS = [30, 120, 600, 1800];

    public function __construct(
        private readonly CreditReportClient $client,
        private readonly KycDocumentStore $documents,
    ) {}

    /**
     * A new "Checking" row for a credit report just stored, and the job that checks it. Called
     * inside the upload's transaction; the job only runs once it has committed.
     */
    public static function begin(KycDocument $document): CreditReportCheck
    {
        $check = new CreditReportCheck;
        $check->forceFill([
            'kyc_document_id' => $document->id,
            'user_id' => $document->user_id,
            'status' => CreditReportCheck::STATUS_CHECKING,
            'attempts' => 0,
        ])->save();

        CheckCreditReport::dispatch($check);

        return $check;
    }

    /**
     * One try. Still "Checking" afterwards means the risk service didn't answer and there are
     * tries left: the job releases itself and comes back after the backoff.
     */
    public function attempt(CreditReportCheck $check): CreditReportCheck
    {
        $check = CreditReportCheck::with('document.user', 'document.kycUpdate')->findOrFail($check->id);
        if ($check->status !== CreditReportCheck::STATUS_CHECKING) {
            return $check;
        }

        $check->attempts++;
        try {
            $answer = $this->client->parse($this->documents->contents($check->document));
        } catch (RiskServiceUnavailable) {
            if ($check->attempts >= self::MAX_ATTEMPTS) {
                return $this->giveUp($check);
            }
            $check->save();

            return $check;
        }

        $answer['readable'] ? $this->record($check, $answer['report']) : $this->recordUnreadable($check, $answer['reason']);

        return $check;
    }

    /**
     * The last try failed, or the job itself did: "Couldn't check automatically".
     */
    public function giveUp(CreditReportCheck $check): CreditReportCheck
    {
        $check->forceFill([
            'status' => CreditReportCheck::STATUS_REVIEW,
            'unreadable_reason' => CreditReportCheck::UNAVAILABLE,
            'checks' => CreditReportChecker::unreadable(CreditReportCheck::UNAVAILABLE),
            'checked_at' => now(),
        ])->save();

        AuditLog::record('credit_report.unavailable', $check->document, ['check_id' => $check->id, 'attempts' => $check->attempts]);

        return $check;
    }

    /**
     * An administrator's "Re-run checks": back to Checking, from the first try. The figures read
     * last time stay until the new answer replaces them.
     */
    public function recheck(CreditReportCheck $check, User $admin): CreditReportCheck
    {
        DB::transaction(function () use ($check, $admin) {
            $check->forceFill(['status' => CreditReportCheck::STATUS_CHECKING, 'unreadable_reason' => null, 'attempts' => 0])->save();
            AuditLog::record('credit_report.rechecked', $check->document, ['check_id' => $check->id], $admin);
            CheckCreditReport::dispatch($check);
        });

        return $check->refresh();
    }

    /**
     * What the report is compared with: the application under review. For a report sent with a
     * KYC update or a financing application that is still waiting, the values proposed in it;
     * otherwise what is on file.
     *
     * @return array{name: ?string, date_of_birth: ?string, national_id: ?string, monthly_debt_repayments: ?string}
     */
    public static function application(KycDocument $document): array
    {
        $user = $document->user;
        $update = $document->kycUpdate;
        $changes = $update?->status === KycUpdate::STATUS_PENDING ? $update->changeList() : [];
        $value = fn (string $field) => array_key_exists($field, $changes) ? $changes[$field]['new'] : KycFields::current($user, $field);

        return [
            'name' => $user->name,
            'date_of_birth' => $value('date_of_birth'),
            'national_id' => $value('national_id_no'),
            'monthly_debt_repayments' => KycFields::normalise('monthly_debt_repayments', $value('monthly_debt_repayments')),
        ];
    }

    /** @param  array<string, mixed>  $report */
    private function record(CreditReportCheck $check, array $report): void
    {
        $document = $check->document;
        $duplicate = $report['report_number'] === null ? null : CreditReportCheck::with('user')
            ->where('report_number', $report['report_number'])
            ->where('user_id', '!=', $check->user_id)
            ->first();

        $checks = CreditReportChecker::run(
            $report,
            self::application($document),
            CarbonImmutable::parse($document->created_at)->setTimezone(Age::TIMEZONE),
            $duplicate?->user?->ref,
        );
        $failed = array_values(array_column(array_filter($checks, fn ($c) => ! $c['passed']), 'key'));

        // Only the whitelisted fields, named here one by one.
        $check->forceFill([
            'status' => $failed === [] ? CreditReportCheck::STATUS_CLEAR : CreditReportCheck::STATUS_REVIEW,
            'unreadable_reason' => null,
            'report_number' => $report['report_number'],
            'generated_on' => $report['generated_on'],
            'name' => $report['name'],
            'date_of_birth' => $report['date_of_birth'],
            'national_id' => $report['national_id'],
            'overview' => $report['overview'],
            'open_accounts' => array_map(fn (array $account) => array_intersect_key($account, array_flip(self::OPEN_ACCOUNT_FIELDS)), $report['open_accounts']),
            'closed_accounts' => array_map(fn (array $account) => array_intersect_key($account, array_flip(self::CLOSED_ACCOUNT_FIELDS)), $report['closed_accounts']),
            'suits' => $report['suits'] ?? null,
            'dishonours' => $report['dishonours'] ?? null,
            'inquiries' => $report['inquiries'] ?? null,
            'checks' => $checks,
            'checked_at' => now(),
        ])->save();

        AuditLog::record('credit_report.checked', $document, ['check_id' => $check->id, 'status' => $check->status, 'failed' => $failed, 'attempts' => $check->attempts]);
    }

    private function recordUnreadable(CreditReportCheck $check, string $reason): void
    {
        $check->forceFill([
            'status' => CreditReportCheck::STATUS_REVIEW,
            'unreadable_reason' => $reason,
            'checks' => CreditReportChecker::unreadable($reason),
            'checked_at' => now(),
        ])->save();

        AuditLog::record('credit_report.checked', $check->document, ['check_id' => $check->id, 'status' => $check->status, 'failed' => ['readable'], 'reason' => $reason, 'attempts' => $check->attempts]);
    }

    private const OPEN_ACCOUNT_FIELDS = ['product', 'sanctioned', 'outstanding', 'instalment', 'overdue', 'classification', 'restructured_on', 'days_past_due'];

    private const CLOSED_ACCOUNT_FIELDS = ['classification_at_closure', 'written_off'];

    public static function backoffFor(int $attempts): int
    {
        return self::BACKOFF_SECONDS[min(max($attempts, 1), count(self::BACKOFF_SECONDS)) - 1];
    }
}
