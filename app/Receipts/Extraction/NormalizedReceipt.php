<?php

namespace App\Receipts\Extraction;

/**
 * A header and line drafts that already respect the column bounds of the database (B2).
 */
final readonly class NormalizedReceipt
{
    /**
     * @param  list<LineDraft>  $lines
     */
    public function __construct(
        public ?string $storeName,
        public ?string $purchaseDate,
        public ?string $printedTotal,
        public array $lines,
    ) {}
}
