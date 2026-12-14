<?php

namespace App\Receipts\Extraction;

use App\Enums\CatalogUnit;

/**
 * R1: quantity = net price / effective price. kg and l to 3 decimals, pieces to a whole number (minimum 1), half-up.
 */
final class QuantityEstimator
{
    public function estimate(string $net, string $effective, CatalogUnit $unit): string
    {
        /** @var numeric-string $net */
        /** @var numeric-string $effective */
        $quotient = bcdiv($net, $effective, 12);

        if ($unit === CatalogUnit::Piece) {
            $pieces = DecimalMath::round($quotient, 0);

            return bccomp($pieces, '1', 0) < 0 ? '1.000' : bcadd($pieces, '0', 3);
        }

        return DecimalMath::round($quotient, 3);
    }
}
