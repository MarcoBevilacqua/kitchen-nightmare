<?php

namespace App\Contracts;

use App\Receipts\Extraction\Exceptions\PermanentExtractionException;
use App\Receipts\Extraction\Exceptions\TransientExtractionException;
use App\Receipts\Extraction\ExtractedReceipt;

/**
 * Reads a receipt file and returns what is printed on it, untrusted. The provider behind it can change (R14).
 */
interface ReceiptExtractor
{
    /**
     * @throws TransientExtractionException when trying again later may work
     * @throws PermanentExtractionException when it never will
     */
    public function extract(string $absolutePath, string $mimeType): ExtractedReceipt;
}
