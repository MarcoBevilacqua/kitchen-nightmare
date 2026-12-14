<?php

namespace App\Receipts\Extraction;

use App\Enums\CatalogUnit;
use App\Enums\QuantitySource;

/**
 * The quantity-relevant part of a line. `netPrice` is max(line price - discount, 0).
 */
final readonly class LineQuantityState
{
    public function __construct(
        public ?string $quantity,
        public ?CatalogUnit $unit,
        public QuantitySource $source,
        public ?string $netPrice,
        public ?string $catalogProductId,
    ) {}
}
