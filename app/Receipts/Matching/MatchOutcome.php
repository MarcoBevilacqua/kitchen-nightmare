<?php

namespace App\Receipts\Matching;

/**
 * Result of one match: the linked product id (or null), the reason and the two best scores (rounded to 4 decimals).
 */
final readonly class MatchOutcome
{
    public function __construct(
        public ?int $catalogProductId,
        public MatchReason $reason,
        public float $bestScore,
        public float $secondScore,
    ) {}
}
