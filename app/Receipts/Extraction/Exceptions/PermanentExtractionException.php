<?php

namespace App\Receipts\Extraction\Exceptions;

use App\Enums\ReceiptFailureReason;
use RuntimeException;
use Throwable;

/**
 * Extraction failed and trying again will not help: the Receipt becomes `failed` with this reason (AC-21).
 */
class PermanentExtractionException extends RuntimeException
{
    public function __construct(public readonly ReceiptFailureReason $reason, string $message = '', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
