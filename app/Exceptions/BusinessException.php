<?php

namespace App\Exceptions;

use Exception;

/**
 * A rule the shop owner can read in Arabic and act on. Rendered as HTTP 422.
 */
class BusinessException extends Exception
{
    public function __construct(string $message, public readonly array $context = [])
    {
        parent::__construct($message);
    }

    public function render($request)
    {
        return response()->json([
            'message' => $this->getMessage(),
            'context' => $this->context,
        ], 422);
    }
}
