<?php

namespace App\Receipts\Extraction;

use App\Concerns\NormalizesDecimalInput;

/**
 * BcMath helpers for non-negative decimal strings (half-up rounding, as the plan requires).
 *
 * The trait is used only for its static `normaliseDecimal()` (calling a trait's static method directly is deprecated in PHP 8.1+);
 * the two methods below exist for its form-request-only `prepareForValidation()`, which is never called here.
 *
 * @method mixed input(string $key)
 * @method $this merge(array<string, mixed> $input)
 */
final class DecimalMath
{
    use NormalizesDecimalInput;

    /**
     * Parse a printed number ("1,50", "1.234,56 €", "2.5") into a plain decimal string, or null.
     *
     * @return numeric-string|null
     */
    public static function parse(?string $value): ?string
    {
        $clean = self::normaliseDecimal($value);

        if ($clean === null) {
            return null;
        }

        /** @var numeric-string $clean */
        return $clean;
    }

    /**
     * @param  numeric-string  $value
     */
    public static function isNegative(string $value): bool
    {
        return bccomp($value, '0', self::fractionLength($value)) < 0;
    }

    /**
     * Round a non-negative value half-up to `$scale` decimals (always returned with exactly `$scale` decimals).
     *
     * @param  numeric-string  $value
     * @return numeric-string
     */
    public static function round(string $value, int $scale): string
    {
        $work = self::fractionLength($value) + $scale + 2;
        $half = bcdiv('5', bcpow('10', (string) ($scale + 1)), $scale + 1);

        return bcadd(bcadd($value, $half, $work), '0', $scale);
    }

    /**
     * @param  numeric-string  $a
     * @param  numeric-string  $b
     */
    public static function lessThan(string $a, string $b): bool
    {
        return bccomp($a, $b, 12) < 0;
    }

    /**
     * @param  numeric-string  $value
     */
    private static function fractionLength(string $value): int
    {
        $dot = strpos($value, '.');

        return $dot === false ? 0 : strlen($value) - $dot - 1;
    }
}
