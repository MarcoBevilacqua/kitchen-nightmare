<?php

namespace App\Enums;

/**
 * Why a row of the Starter catalog file was skipped, or imported with a warning (spec 001 AC-12, AC-23, AC-24).
 */
enum ImportRowReason: string
{
    case InvalidMonth = 'invalid_month';
    case UnknownProvince = 'unknown_province';
    case EmptyProductName = 'empty_product_name';
    case UnitNotRecognised = 'unit_not_recognised';
    case InvalidAveragePrice = 'invalid_average_price';
    case PriceOutOfRange = 'price_out_of_range';
    case DuplicateRow = 'duplicate_row';
    case OlderMonthInFile = 'older_month_in_file';
    case PriceRangeMissing = 'price_range_missing';
    case PriceRangeInconsistent = 'price_range_inconsistent';

    /**
     * A warning row is still imported (with the average only); every other reason skips the row.
     */
    public function isWarning(): bool
    {
        return $this === self::PriceRangeMissing || $this === self::PriceRangeInconsistent;
    }
}
