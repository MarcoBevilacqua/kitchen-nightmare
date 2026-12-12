<?php

namespace Tests\Unit\Catalog;

use App\Actions\Catalog\Import\CatalogRowParser;
use App\Actions\Catalog\Import\ImportRowIssue;
use App\Actions\Catalog\Import\ParsedRow;
use App\Enums\CatalogUnit;
use App\Enums\ImportRowReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Spec 001 AC-11, AC-12, AC-24 and plan 3b step 4: `new CatalogRowParser(array $provinceIdsByCode)`
 * (`['058' => 1, '072' => 2]`) and `parse(int $line, array $row): ParsedRow|ImportRowIssue`.
 *
 * `$row` holds the raw strings of year, month, category, province_istat, product, price_min, price_max, price_avg.
 *
 * - `ImportRowIssue` (readonly): `int $line`, `string $product` (raw product as read), `string $provinceCode`
 *   (raw province_istat, trimmed), `ImportRowReason $reason`. A skip is returned, never thrown.
 * - `ParsedRow` (readonly): `int $line`, `string $rawProduct`, `string $name` (squished, suffix removed),
 *   `CatalogUnit $unit`, `?string $category` (trimmed, lowercased, null when empty), `int $provinceId`,
 *   `string $provinceCode` (3 digits), `int $year`, `int $month`, `string $priceAvg`, `?string $priceMin`,
 *   `?string $priceMax` (decimal strings with exactly 4 decimals, half-up), `?ImportRowIssue $warning = null`
 *   (a warning issue carries the same line, raw product, province code and a `price_range_*` reason).
 * - `ImportRowReason` (string backed enum in `App\Enums`): `invalid_month`, `unknown_province`, `empty_product_name`,
 *   `unit_not_recognised`, `invalid_average_price`, `price_out_of_range`, `duplicate_row`, `older_month_in_file`,
 *   `price_range_missing`, `price_range_inconsistent`; method `isWarning(): bool` is true for the last two.
 */
class CatalogRowParserTest extends TestCase
{
    private function parser(): CatalogRowParser
    {
        return new CatalogRowParser(['058' => 1, '072' => 2]);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'year' => '2026',
            'month' => '10',
            'category' => 'orto',
            'province_istat' => '072',
            'product' => 'Banane (1000 Gr)',
            'price_min' => '1.4',
            'price_max' => '3.0',
            'price_avg' => '2.0',
        ], $overrides);
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function parse(array $overrides = []): ParsedRow|ImportRowIssue
    {
        return $this->parser()->parse(7, $this->row($overrides));
    }

    public function test_ac10_a_valid_row_is_parsed(): void
    {
        $row = $this->parse(['category' => ' Orto ', 'product' => '  Banane   Gialle (1000 Gr) ']);

        $this->assertInstanceOf(ParsedRow::class, $row);
        $this->assertSame(7, $row->line);
        $this->assertSame('Banane Gialle', $row->name);
        $this->assertSame(CatalogUnit::Kg, $row->unit);
        $this->assertSame('orto', $row->category);
        $this->assertSame(2, $row->provinceId);
        $this->assertSame('072', $row->provinceCode);
        $this->assertSame(2026, $row->year);
        $this->assertSame(10, $row->month);
        $this->assertSame('2.0000', $row->priceAvg);
        $this->assertSame('1.4000', $row->priceMin);
        $this->assertSame('3.0000', $row->priceMax);
        $this->assertNull($row->warning);
    }

    public function test_ac10_empty_category_becomes_null_and_short_province_codes_are_left_padded(): void
    {
        $row = $this->parse(['category' => '  ', 'province_istat' => '58']);

        $this->assertInstanceOf(ParsedRow::class, $row);
        $this->assertNull($row->category);
        $this->assertSame('058', $row->provinceCode);
        $this->assertSame(1, $row->provinceId);
    }

    /**
     * Each row has its first failure plus every later one, so the reason shows the checking order.
     *
     * @return array<string, array{array<string, string>, ImportRowReason}>
     */
    public static function reasonOrder(): array
    {
        $everythingWrong = [
            'year' => '2026', 'month' => '10', 'province_istat' => '072',
            'product' => '', 'price_min' => 'x', 'price_max' => 'y', 'price_avg' => 'z',
        ];

        return [
            'month 13 beats everything else' => [array_merge($everythingWrong, ['month' => '13', 'province_istat' => '999']), ImportRowReason::InvalidMonth],
            'month 0' => [array_merge($everythingWrong, ['month' => '0']), ImportRowReason::InvalidMonth],
            'month empty' => [array_merge($everythingWrong, ['month' => '']), ImportRowReason::InvalidMonth],
            'year with two digits' => [array_merge($everythingWrong, ['year' => '26']), ImportRowReason::InvalidMonth],
            'year not numeric' => [array_merge($everythingWrong, ['year' => 'abcd']), ImportRowReason::InvalidMonth],
            'unknown province beats empty product' => [array_merge($everythingWrong, ['province_istat' => '999']), ImportRowReason::UnknownProvince],
            'province empty' => [array_merge($everythingWrong, ['province_istat' => '']), ImportRowReason::UnknownProvince],
            'blank product beats missing unit and bad price' => [array_merge($everythingWrong, ['product' => '   ']), ImportRowReason::EmptyProductName],
            'missing unit beats bad price' => [array_merge($everythingWrong, ['product' => 'Banane']), ImportRowReason::UnitNotRecognised],
            'unaccepted unit beats bad price' => [array_merge($everythingWrong, ['product' => 'Pane (Conf)']), ImportRowReason::UnitNotRecognised],
            'empty name after the suffix beats bad price' => [array_merge($everythingWrong, ['product' => '(1000 Gr)']), ImportRowReason::EmptyProductName],
            'average empty' => [array_merge($everythingWrong, ['product' => 'Banane (1000 Gr)', 'price_avg' => '']), ImportRowReason::InvalidAveragePrice],
            'average not numeric' => [array_merge($everythingWrong, ['product' => 'Banane (1000 Gr)']), ImportRowReason::InvalidAveragePrice],
            'average zero' => [array_merge($everythingWrong, ['product' => 'Banane (1000 Gr)', 'price_avg' => '0']), ImportRowReason::InvalidAveragePrice],
            'average negative' => [array_merge($everythingWrong, ['product' => 'Banane (1000 Gr)', 'price_avg' => '-1.5']), ImportRowReason::InvalidAveragePrice],
            'average rounds to zero after conversion' => [array_merge($everythingWrong, ['product' => 'Sale (100000 Kg)', 'price_avg' => '0.5']), ImportRowReason::PriceOutOfRange],
            'average reaches 100000 after conversion' => [array_merge($everythingWrong, ['product' => 'Sale (1 Gr)', 'price_avg' => '100']), ImportRowReason::PriceOutOfRange],
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     */
    #[DataProvider('reasonOrder')]
    public function test_ac12_reason_order(array $overrides, ImportRowReason $expected): void
    {
        $result = $this->parse($overrides);

        $this->assertInstanceOf(ImportRowIssue::class, $result);
        $this->assertSame($expected, $result->reason);
        $this->assertSame(7, $result->line);
        $this->assertSame($overrides['product'], $result->product);
        $this->assertSame($overrides['province_istat'], $result->provinceCode);
    }

    public function test_ac12_the_largest_price_still_in_range_is_accepted(): void
    {
        $row = $this->parse(['product' => 'Sale (1 Gr)', 'price_avg' => '99.9999', 'price_min' => '', 'price_max' => '']);

        $this->assertInstanceOf(ParsedRow::class, $row);
        $this->assertSame('99999.9000', $row->priceAvg);
    }

    /**
     * @return array<string, array{string, string, string, string, string, string}>
     */
    public static function conversions(): array
    {
        return [
            '(1000 Gr) 1,20' => ['Patate Comuni Lunghe (1000 Gr)', '1,20', '1.2000', 'kg', '1.0', '1.0000'],
            '(500 Gr) 1,00' => ['Farina (500 Gr)', '1.00', '2.0000', 'kg', '0.50', '1.0000'],
            '(1 Kg) 2,00' => ['Zucchero (1 Kg)', '2.00', '2.0000', 'kg', '1.5', '1.5000'],
            '(750 Ml) 3,00' => ['Acqua (750 Ml)', '3.00', '4.0000', 'l', '2.25', '3.0000'],
            '(1 Lt) 0,90' => ['Latte (1 Lt)', '0.90', '0.9000', 'l', '0.5', '0.5000'],
            '(6 Pz) 1,80' => ['Uova (6 Pz)', '1.80', '0.3000', 'piece', '1.2', '0.2000'],
            'half-up (3 Pz) 2,00' => ['Mele (3 Pz)', '2.00', '0.6667', 'piece', '1.00', '0.3333'],
        ];
    }

    #[DataProvider('conversions')]
    public function test_ac11_conversion_examples_of_the_spec(string $product, string $avg, string $expectedAvg, string $unit, string $min, string $expectedMin): void
    {
        $row = $this->parse(['product' => $product, 'price_avg' => $avg, 'price_min' => $min, 'price_max' => '99']);

        $this->assertInstanceOf(ParsedRow::class, $row);
        $this->assertSame($unit, $row->unit->value);
        $this->assertSame($expectedAvg, $row->priceAvg);
        $this->assertSame($expectedMin, $row->priceMin);
    }

    public function test_ac11_max_is_converted_too_and_prices_with_a_comma_are_accepted(): void
    {
        $row = $this->parse(['product' => 'Farina (500 Gr)', 'price_min' => '0,80', 'price_max' => '1,20', 'price_avg' => '1,00']);

        $this->assertInstanceOf(ParsedRow::class, $row);
        $this->assertSame('1.6000', $row->priceMin);
        $this->assertSame('2.4000', $row->priceMax);
        $this->assertSame('2.0000', $row->priceAvg);
    }

    /**
     * @return array<string, array{array<string, string>, ?ImportRowReason}>
     */
    public static function ranges(): array
    {
        return [
            'consistent' => [['price_min' => '1', 'price_max' => '3', 'price_avg' => '2'], null],
            'min and max equal to the average are consistent' => [['price_min' => '2', 'price_max' => '2', 'price_avg' => '2'], null],
            'min missing' => [['price_min' => '', 'price_max' => '3', 'price_avg' => '2'], ImportRowReason::PriceRangeMissing],
            'max missing' => [['price_min' => '1', 'price_max' => '', 'price_avg' => '2'], ImportRowReason::PriceRangeMissing],
            'min not numeric' => [['price_min' => 'abc', 'price_max' => '3', 'price_avg' => '2'], ImportRowReason::PriceRangeMissing],
            'max not numeric' => [['price_min' => '1', 'price_max' => 'abc', 'price_avg' => '2'], ImportRowReason::PriceRangeMissing],
            'min zero' => [['price_min' => '0', 'price_max' => '3', 'price_avg' => '2'], ImportRowReason::PriceRangeMissing],
            'max negative' => [['price_min' => '1', 'price_max' => '-3', 'price_avg' => '2'], ImportRowReason::PriceRangeMissing],
            'min above the average' => [['price_min' => '2.5', 'price_max' => '3', 'price_avg' => '2'], ImportRowReason::PriceRangeInconsistent],
            'max below the average' => [['price_min' => '1', 'price_max' => '1.5', 'price_avg' => '2'], ImportRowReason::PriceRangeInconsistent],
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     */
    #[DataProvider('ranges')]
    public function test_ac24_range_warnings(array $overrides, ?ImportRowReason $warning): void
    {
        $row = $this->parse($overrides);

        $this->assertInstanceOf(ParsedRow::class, $row, 'a bad range never skips the row');
        $this->assertSame('2.0000', $row->priceAvg);

        if ($warning === null) {
            $this->assertNull($row->warning);
            $this->assertNotNull($row->priceMin);
            $this->assertNotNull($row->priceMax);

            return;
        }

        $this->assertNull($row->priceMin);
        $this->assertNull($row->priceMax);
        $this->assertInstanceOf(ImportRowIssue::class, $row->warning);
        $this->assertSame($warning, $row->warning->reason);
        $this->assertSame(7, $row->warning->line);
        $this->assertSame('Banane (1000 Gr)', $row->warning->product);
        $this->assertSame('072', $row->warning->provinceCode);
    }

    public function test_ac24_a_max_that_reaches_100000_after_conversion_is_a_missing_range(): void
    {
        $row = $this->parse(['product' => 'Sale (1 Gr)', 'price_min' => '0.001', 'price_max' => '200', 'price_avg' => '0.5']);

        $this->assertInstanceOf(ParsedRow::class, $row);
        $this->assertNull($row->priceMax);
        $this->assertSame(ImportRowReason::PriceRangeMissing, $row->warning?->reason);
    }

    public function test_ac24_inconsistency_is_judged_after_conversion(): void
    {
        // avg 1.00 / 0.5 kg = 2.0000; min 1.30 / 0.5 = 2.6000 > avg: inconsistent.
        $row = $this->parse(['product' => 'Farina (500 Gr)', 'price_min' => '1.30', 'price_max' => '1.60', 'price_avg' => '1.00']);

        $this->assertInstanceOf(ParsedRow::class, $row);
        $this->assertSame(ImportRowReason::PriceRangeInconsistent, $row->warning?->reason);
    }
}
