<?php

namespace App\Exceptions;

use App\Models\Campaign;
use DomainException;

/**
 * A Murabahah or Mudarabah that breaks the platform's Shariah rules, found by ShariahCompliance
 * (PB-30) at one of its three stages: when a request is created, when an investor pledges, or
 * when a borrower pays. The message is the one the user sees; the stage and reason code go into
 * the `shariah.violation` audit entry.
 *
 * Thrown inside the stage's database transaction, so everything rolls back. The service that
 * started the transaction catches it outside, logs it (ShariahCompliance::log) and turns it into
 * its own refusal (PledgeRefused, RepaymentRefused or a validation error).
 */
class ShariahViolation extends DomainException
{
    public function __construct(
        public readonly string $stage,
        public readonly string $reason,
        string $message,
        public readonly ?Campaign $campaign = null,
        /** @var array<string, mixed> */
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
