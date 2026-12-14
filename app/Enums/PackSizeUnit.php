<?php

namespace App\Enums;

/**
 * The unit of a pack size as printed on the receipt (AC-10, R3).
 */
enum PackSizeUnit: string
{
    case G = 'g';
    case Hg = 'hg';
    case Kg = 'kg';
    case Ml = 'ml';
    case Cl = 'cl';
    case L = 'l';

    /**
     * The catalog unit and the factor that converts one printed unit into it (g x0.001 kg, ml x0.001 l, ...).
     *
     * @return array{0: CatalogUnit, 1: numeric-string}
     */
    public function toBase(): array
    {
        return match ($this) {
            self::G => [CatalogUnit::Kg, '0.001'],
            self::Hg => [CatalogUnit::Kg, '0.1'],
            self::Kg => [CatalogUnit::Kg, '1'],
            self::Ml => [CatalogUnit::L, '0.001'],
            self::Cl => [CatalogUnit::L, '0.01'],
            self::L => [CatalogUnit::L, '1'],
        };
    }
}
