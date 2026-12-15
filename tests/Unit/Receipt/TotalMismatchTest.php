<?php

namespace Tests\Unit\Receipt;

use App\Receipts\Confirmation\TotalMismatch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Spec 002 task A11, AC-64 and R6: the printed total and the computed total differ when |printed - computed| > 0.01.
 * `TotalMismatch::exceeds(string $printed, string $computed): bool` is pure (BcMath). "Total not read" never reaches it:
 * the caller skips the check when the printed total is null (feature test `ExtractReceiptTest::test_ac64_*`).
 */
class TotalMismatchTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function totals(): array
    {
        return [
            'equal' => ['3.50', '3.50', false],
            'exactly 0.01 above' => ['3.51', '3.50', false],
            'exactly 0.01 below' => ['3.49', '3.50', false],
            'just over: 0.02 above' => ['3.52', '3.50', true],
            'just over: 0.02 below' => ['3.48', '3.50', true],
            'large difference' => ['100.00', '3.50', true],
            'computed zero (no priced lines)' => ['0.01', '0.00', false],
            'computed zero, printed 0.02' => ['0.02', '0.00', true],
            'extra decimals in the computed total' => ['3.50', '3.5100', false],
            'extra decimals, over the limit' => ['3.50', '3.5101', true],
            'large amounts, exact cent' => ['99999.99', '99999.98', false],
            'large amounts, two cents' => ['99999.99', '99999.97', true],
        ];
    }

    #[DataProvider('totals')]
    public function test_ac64_a_difference_above_one_cent_exceeds(string $printed, string $computed, bool $expected): void
    {
        $this->assertSame($expected, TotalMismatch::exceeds($printed, $computed));
    }
}
