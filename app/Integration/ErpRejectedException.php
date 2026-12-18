<?php

namespace App\Integration;

use RuntimeException;

/** The ERP answered and refused. Not retryable: the reason decides the outcome. */
class ErpRejectedException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
