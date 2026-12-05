<?php

namespace App\Services;

use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Notifications\PaymentReminder;
use Illuminate\Support\Carbon;

/**
 * PB-39: the borrowers' payment reminders, each sent once per instalment or period.
 *
 *  - Conventional and Murabahah: 3 days or fewer before an unpaid instalment's due date
 *    (due_soon_reminded_at), and once it is late, the day after its due date
 *    (due_reminded_at). An instalment first seen already late gets only the late one.
 *  - Mudarabah: once a period reaches its planned date and no report for it is waiting for
 *    review, "you can submit the report" (due_reminded_at). Never "late": a planned capital
 *    return is not a debt.
 *
 * Dates are Maldives dates (Campaign::today()), like `repayments:mark-late`. Run every morning by
 * `repayments:remind` (routes/console.php); the demo tool runs it for one campaign straight after
 * moving its schedule. Running it twice sends nothing new.
 */
class RepaymentReminders
{
    public const DAYS_BEFORE = 3;

    /**
     * @return array{due_soon: int, late: int, report_open: int}
     */
    public function run(?Campaign $campaign = null): array
    {
        $sent = [PaymentReminder::DUE_SOON => 0, PaymentReminder::LATE => 0, PaymentReminder::REPORT_OPEN => 0];
        $horizon = Carbon::parse(Campaign::today())->addDays(self::DAYS_BEFORE)->toDateString();

        RepaymentSchedule::query()
            ->with('campaign.borrower')
            ->when($campaign, fn ($q) => $q->where('campaign_id', $campaign->id))
            ->whereHas('campaign', fn ($q) => $q->where('status', Campaign::STATUS_REPAYING))
            ->where('status', '!=', 'paid')
            ->whereNull('due_reminded_at')
            ->whereDate('due_date', '<=', $horizon)
            ->chunkById(200, function ($rows) use (&$sent) {
                foreach ($rows as $row) {
                    if ($kind = $this->remind($row)) {
                        $sent[$kind]++;
                    }
                }
            });

        return $sent;
    }

    /**
     * Send this row's reminder, if one is due and hasn't gone out. Returns which, or null.
     */
    public function remind(RepaymentSchedule $row): ?string
    {
        $today = Campaign::today();
        $due = $row->due_date->toDateString();
        $campaign = $row->campaign;

        if ($campaign->isMudarabah()) {
            if ($due > $today || $row->businessReports()->where('status', BusinessReport::STATUS_SUBMITTED)->exists()) {
                return null;
            }

            return $this->send($row, PaymentReminder::REPORT_OPEN, 'due_reminded_at');
        }

        if ($due < $today) {
            return $this->send($row, PaymentReminder::LATE, 'due_reminded_at');
        }
        if ($row->due_soon_reminded_at === null) {
            return $this->send($row, PaymentReminder::DUE_SOON, 'due_soon_reminded_at');
        }

        return null;
    }

    private function send(RepaymentSchedule $row, string $kind, string $column): string
    {
        // Marked first, so a failure sending can't make a second run send it twice.
        $row->forceFill([$column => now()])->save();
        $row->campaign->borrower->notify(new PaymentReminder($row, $kind));

        return $kind;
    }
}
