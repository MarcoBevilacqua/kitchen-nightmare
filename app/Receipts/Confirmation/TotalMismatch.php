<?php

namespace App\Receipts\Confirmation;

/**
 * The printed and the computed total differ when they are more than one cent apart (AC-64, R6).
 */
final class TotalMismatch
{
    public static function exceeds(string $printed, string $computed): bool
    {
        /** @var numeric-string $printed */
        /** @var numeric-string $computed */
        $difference = bcsub($printed, $computed, 4);

        if (bccomp($difference, '0', 4) < 0) {
            $difference = bcmul($difference, '-1', 4);
        }

        return bccomp($difference, '0.01', 4) > 0;
    }
}
