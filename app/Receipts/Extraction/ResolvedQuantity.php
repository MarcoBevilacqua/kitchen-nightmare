<?php

namespace App\Receipts\Extraction;

use App\Enums\CatalogUnit;
use App\Enums\QuantitySource;

final readonly class ResolvedQuantity
{
    public function __construct(
        public ?string $quantity,
        public ?CatalogUnit $unit,
        public QuantitySource $source,
    ) {}
}
