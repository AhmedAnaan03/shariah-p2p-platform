<?php

namespace App\Models;

use App\Exceptions\ContractRuleViolation;
use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One row of a funded campaign's schedule, created when it is paid out (PB-34):
 *
 * - Conventional and Murabahah: an instalment the borrower owes (capital + interest or markup).
 * - Mudarabah: a planned capital return, not a debt. Capital is returned according to the
 *   business's results; in a genuine business loss investors bear the loss of capital in
 *   proportion to their share, except negligence or misconduct (PB-29). Pages call it a
 *   "Planned capital return" and never show it as late (SchedulePresenter).
 */
#[Fillable(['instalment_no', 'due_date', 'capital_due', 'return_due'])]
class RepaymentSchedule extends Model
{
    use HasReference;

    /** PB-68: e.g. INS-7K2Q9D. */
    public const REFERENCE_PREFIX = 'INS';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'due',
    ];

    protected function casts(): array
    {
        return [
            'instalment_no' => 'integer',
            'due_date' => 'date',
            'capital_due' => 'decimal:2',
            'return_due' => 'decimal:2',
            'paid_at' => 'datetime',
            'due_soon_reminded_at' => 'datetime',
            'due_reminded_at' => 'datetime',
        ];
    }

    /**
     * Model events: "saving" runs before every insert and update made through Eloquent.
     */
    protected static function booted(): void
    {
        static::saving(function (RepaymentSchedule $schedule) {
            $schedule->ensureReturnMatchesContract();
        });
    }

    /**
     * The two-way return_due rule:
     *  - Mudarabah: return_due must be NULL (not even 0). Investors' returns come from profit
     *    the business reports later (PB-29), so any fixed figure would be a guaranteed return.
     *  - Conventional and Murabahah: return_due is required and must be zero or more (the
     *    interest or markup share of this instalment).
     * MySQL can't check this, because the contract type lives in another table.
     *
     * @throws ContractRuleViolation
     */
    public function ensureReturnMatchesContract(): void
    {
        // Read the contract type fresh from the database rather than a cached relation.
        $contractType = $this->campaign()->value('contract_type');

        if ($contractType === null) {
            return; // No such campaign: the campaign_id foreign key rejects the row instead.
        }

        if ($contractType === Campaign::CONTRACT_MUDARABAH && $this->return_due !== null) {
            throw new ContractRuleViolation(
                'A Mudarabah instalment cannot have a predetermined return_due; '
                .'returns depend on the profit the business reports.'
            );
        }

        if ($contractType === Campaign::CONTRACT_MUDARABAH) {
            return;
        }

        if ($this->return_due === null) {
            throw new ContractRuleViolation("A {$contractType} instalment must state its return_due.");
        }

        // return_due comes back from the decimal cast as a string such as "-0.01".
        if ((float) $this->return_due < 0) {
            throw new ContractRuleViolation("A {$contractType} instalment's return_due must be zero or more.");
        }
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(Repayment::class);
    }

    /**
     * A Mudarabah period's reports (PB-29): at most one submitted or approved at a time.
     */
    public function businessReports(): HasMany
    {
        return $this->hasMany(BusinessReport::class);
    }
}
