<?php

namespace App\Actions\Catalog\Import;

use App\Concerns\NormalizesDecimalInput;
use App\Enums\ImportRowReason;
use BcMath\Number;
use Illuminate\Support\Str;

/**
 * Turns one raw CSV row into a {@see ParsedRow} or the {@see ImportRowIssue} that skips it (spec 001 AC-10 to
 * AC-12, AC-24). The first failing check, in the order of plan 3b step 4, is the reason.
 */
class CatalogRowParser
{
    private const MAX_PRICE = '100000';

    private readonly UnitSuffixParser $unitParser;

    /**
     * @param  array<string, int>  $provinceIdsByCode  ISTAT code (3 digits) => province id
     */
    public function __construct(private readonly array $provinceIdsByCode)
    {
        $this->unitParser = new UnitSuffixParser;
    }

    /**
     * @param  array<string, string>  $row
     */
    public function parse(int $line, array $row): ParsedRow|ImportRowIssue
    {
        $rawProduct = $row['product'] ?? '';
        $rawProvince = trim($row['province_istat'] ?? '');
        $skip = fn (ImportRowReason $reason): ImportRowIssue => new ImportRowIssue($line, $rawProduct, $rawProvince, $reason);

        $year = trim($row['year'] ?? '');
        $month = trim($row['month'] ?? '');

        if (preg_match('/^\d{4}$/', $year) !== 1 || preg_match('/^\d{1,2}$/', $month) !== 1 || ! checkdate((int) $month, 1, (int) $year)) {
            return $skip(ImportRowReason::InvalidMonth);
        }

        $provinceCode = preg_match('/^\d{1,2}$/', $rawProvince) === 1 ? str_pad($rawProvince, 3, '0', STR_PAD_LEFT) : $rawProvince;
        $provinceId = $this->provinceIdsByCode[$provinceCode] ?? null;

        if ($provinceId === null) {
            return $skip(ImportRowReason::UnknownProvince);
        }

        if (Str::squish($rawProduct) === '') {
            return $skip(ImportRowReason::EmptyProductName);
        }

        $parsedName = $this->unitParser->parse($rawProduct);

        if ($parsedName === null) {
            return $skip(ImportRowReason::UnitNotRecognised);
        }

        $name = Str::squish($parsedName->name);

        if ($name === '') {
            return $skip(ImportRowReason::EmptyProductName);
        }

        $average = $this->decimal($row['price_avg'] ?? '');

        if ($average === null || $average->compare(0) <= 0) {
            return $skip(ImportRowReason::InvalidAveragePrice);
        }

        $priceAvg = $this->perUnit($average, $parsedName->divisor);

        if ($priceAvg->compare(0) <= 0 || $priceAvg->compare(self::MAX_PRICE) >= 0) {
            return $skip(ImportRowReason::PriceOutOfRange);
        }

        $priceMin = $this->rangeBound($row['price_min'] ?? '', $parsedName->divisor);
        $priceMax = $this->rangeBound($row['price_max'] ?? '', $parsedName->divisor);
        $warningReason = null;
        $formattedMin = null;
        $formattedMax = null;

        if ($priceMin === null || $priceMax === null) {
            $warningReason = ImportRowReason::PriceRangeMissing;
        } elseif ($priceMin->compare($priceAvg) > 0 || $priceMax->compare($priceAvg) < 0) {
            $warningReason = ImportRowReason::PriceRangeInconsistent;
        } else {
            $formattedMin = $this->format($priceMin);
            $formattedMax = $this->format($priceMax);
        }

        $category = mb_strtolower(trim($row['category'] ?? ''));

        return new ParsedRow(
            line: $line,
            rawProduct: $rawProduct,
            name: $name,
            unit: $parsedName->unit,
            category: $category === '' ? null : $category,
            provinceId: $provinceId,
            provinceCode: $provinceCode,
            year: (int) $year,
            month: (int) $month,
            priceAvg: $this->format($priceAvg),
            priceMin: $formattedMin,
            priceMax: $formattedMax,
            warning: $warningReason === null ? null : $skip($warningReason),
        );
    }

    /**
     * The converted min or max, or null when it is missing, not numeric, not positive or out of range.
     */
    private function rangeBound(string $value, Number $divisor): ?Number
    {
        $number = $this->decimal($value);

        if ($number === null || $number->compare(0) <= 0) {
            return null;
        }

        $converted = $this->perUnit($number, $divisor);

        return $converted->compare(0) <= 0 || $converted->compare(self::MAX_PRICE) >= 0 ? null : $converted;
    }

    /**
     * Price per unit, rounded half-up to 4 decimals.
     */
    private function perUnit(Number $price, Number $divisor): Number
    {
        return $price->div($divisor, 12)->round(4);
    }

    private function format(Number $price): string
    {
        return bcadd((string) $price, '0', 4);
    }

    /**
     * Same rules as {@see NormalizesDecimalInput::normaliseDecimal()}: "1,20", "1.2" and "1.234,5" are accepted.
     */
    private function decimal(string $value): ?Number
    {
        $clean = str_replace(['€', ' ', "\u{00A0}"], '', trim($value));

        if (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', str_replace('.', '', $clean));
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $clean) !== 1) {
            return null;
        }

        /** @var numeric-string $clean */
        return new Number($clean);
    }
}
