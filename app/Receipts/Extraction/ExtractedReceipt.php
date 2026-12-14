<?php

namespace App\Receipts\Extraction;

/**
 * The raw, untrusted result of an extraction.
 */
final readonly class ExtractedReceipt
{
    /**
     * @param  list<ExtractedLine>  $lines
     */
    public function __construct(
        public bool $isReceipt,
        public bool $legible,
        public ?string $storeName,
        public ?string $purchaseDate,
        public ?string $printedTotal,
        public array $lines,
    ) {}
}
