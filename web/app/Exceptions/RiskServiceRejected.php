<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The risk service refused the features themselves (422). Trying again with the same features
 * would get the same answer, so the score is marked failed at once rather than retried (PB-25).
 *
 * @property-read array<string, list<string>> $errors
 */
class RiskServiceRejected extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors  the field errors from the service
     */
    public function __construct(public readonly array $errors)
    {
        $fields = implode(', ', array_keys($errors));
        parent::__construct("The risk service refused the features ({$fields}).");
    }
}
