<?php

namespace App\Receipts\Extraction;

/**
 * One printed line as read by the extractor. The amount is as printed, sign kept.
 */
final readonly class ExtractedLine
{
    public function __construct(
        public ExtractedLineKind $kind,
        public string $rawText,
        public ?string $description,
        public ?string $amount,
        public ExtractedNotation $notation,
    ) {}
}
