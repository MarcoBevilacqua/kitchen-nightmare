<?php

namespace App\Actions\Catalog\Import;

use App\Enums\CatalogUnit;
use BcMath\Number;

/**
 * A product name split from its trailing unit suffix. The printed price refers to `$divisor` units.
 */
final readonly class ParsedProductName
{
    public function __construct(
        public string $name,
        public CatalogUnit $unit,
        public Number $divisor,
    ) {}
}
