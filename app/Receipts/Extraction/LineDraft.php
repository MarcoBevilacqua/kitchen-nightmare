<?php

namespace App\Receipts\Extraction;

use App\Enums\CatalogUnit;
use App\Enums\PackSizeUnit;
use App\Enums\QuantitySource;
use App\Enums\ReceiptLineKind;

/**
 * The columns of a `receipt_lines` row, before a product is linked.
 */
final readonly class LineDraft
{
    public function __construct(
        public ReceiptLineKind $kind,
        public bool $isVoidOrReturn,
        public string $rawText,
        public string $description,
        public ?string $quantity,
        public ?CatalogUnit $unit,
        public QuantitySource $quantitySource,
        public ?int $packCount,
        public ?string $packSize,
        public ?PackSizeUnit $packSizeUnit,
        public ?string $unitPrice,
        public ?string $linePrice,
        public string $discount,
    ) {}
}
