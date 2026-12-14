<?php

namespace App\Receipts\Extraction\Claude;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use App\Enums\ReceiptFailureReason;
use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\Exceptions\TransientExtractionException;
use Throwable;

/**
 * Maps an SDK failure to the extractor contract (AC-21). Messages are generic on purpose: the original is kept
 * as `previous` and nothing from the request (API key, file content) is copied into them.
 */
class ClaudeErrorClassifier
{
    private const TRANSIENT_TYPES = ['rate_limit_error', 'overloaded_error', 'api_error', 'timeout_error'];

    public function classify(Throwable $error): TransientExtractionException|PermanentExtractionException
    {
        if ($error instanceof APITimeoutException || $error instanceof APIConnectionException) {
            return new TransientExtractionException('The extraction service could not be reached.', 0, $error);
        }

        if ($error instanceof APIStatusException) {
            $status = $error->status ?? 0;

            if ($status === 429 || $status >= 500 || in_array($error->getType(), self::TRANSIENT_TYPES, true)) {
                return new TransientExtractionException("The extraction service is unavailable (HTTP {$status}).", 0, $error);
            }

            if ($error->getType() === 'invalid_request_error') {
                return new PermanentExtractionException(ReceiptFailureReason::Unreadable, 'The extraction service refused the file.', $error);
            }

            return new PermanentExtractionException(ReceiptFailureReason::ExtractionFailed, "The extraction service returned HTTP {$status}.", $error);
        }

        return new PermanentExtractionException(ReceiptFailureReason::ExtractionFailed, 'Extraction failed unexpectedly.', $error);
    }
}
