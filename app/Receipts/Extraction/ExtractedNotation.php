<?php

namespace App\Receipts\Extraction;

/**
 * The quantity notation printed on a line: `type` is none, pack ("4 x 660 ml"), multi ("2 x 1,20") or weighed ("350 g x 12,90 EUR/kg").
 */
final readonly class ExtractedNotation
{
    public function __construct(
        public string $type = 'none',
        public ?int $count = null,
        public ?string $size = null,
        public ?string $sizeUnit = null,
        public ?string $unitPrice = null,
        public ?string $weight = null,
        public ?string $weightUnit = null,
    ) {}
}
