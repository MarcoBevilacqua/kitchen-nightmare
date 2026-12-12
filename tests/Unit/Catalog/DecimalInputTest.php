<?php

namespace Tests\Unit\Catalog;

use App\Concerns\NormalizesDecimalInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Spec 001, AC-3 and plan section 3: `NormalizesDecimalInput::normaliseDecimal`.
 */
class DecimalInputTest extends TestCase
{
    /**
     * @return array<string, array{?string, ?string}>
     */
    public static function inputs(): array
    {
        return [
            'null' => [null, null],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
            'italian decimal' => ['2,00', '2.00'],
            'euro suffix' => ['1,50 €', '1.50'],
            'euro prefix' => ['€ 3', '3'],
            'dot decimal' => ['2.5', '2.5'],
            'integer' => ['7', '7'],
            'thousands dot and decimal comma' => ['1.234,56', '1234.56'],
            'surrounding spaces' => [' 2.5 ', '2.5'],
            'negative' => ['-1', '-1'],
            'text' => ['abc', null],
            'two commas' => ['1,2,3', null],
            'two dots' => ['1.2.3', null],
            'exponent' => ['1e3', null],
            'trailing comma' => ['1,', null],
        ];
    }

    #[DataProvider('inputs')]
    public function test_ac3_normalise_decimal(?string $input, ?string $expected): void
    {
        $subject = new class
        {
            use NormalizesDecimalInput;
        };

        $this->assertSame($expected, $subject::normaliseDecimal($input));
    }
}
