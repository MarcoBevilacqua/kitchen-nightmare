<?php

namespace App\Actions\Catalog\Import;

use App\Enums\CatalogUnit;

/**
 * A valid row of the file, with prices already converted per unit (decimal strings, 4 decimals).
 */
final readonly class ParsedRow
{
    public function __construct(
        public int $line,
        public string $rawProduct,
        public string $name,
        public CatalogUnit $unit,
        public ?string $category,
        public int $provinceId,
        public string $provinceCode,
        public int $year,
        public int $month,
        public string $priceAvg,
        public ?string $priceMin,
        public ?string $priceMax,
        public ?ImportRowIssue $warning = null,
    ) {}
}
