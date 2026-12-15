<?php

namespace App\Receipts\Matching;

use App\Enums\CatalogUnit;

/**
 * A catalog product the matcher may link to. The caller passes only products visible to the User (plan D8).
 */
final readonly class MatchCandidate
{
    public function __construct(
        public int $id,
        public string $name,
        public CatalogUnit $unit,
    ) {}
}
