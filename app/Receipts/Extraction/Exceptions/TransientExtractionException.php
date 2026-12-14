<?php

namespace App\Receipts\Extraction\Exceptions;

use RuntimeException;

/**
 * The provider could not answer right now (rate limit, overload, timeout): the job retries with backoff.
 */
class TransientExtractionException extends RuntimeException {}
