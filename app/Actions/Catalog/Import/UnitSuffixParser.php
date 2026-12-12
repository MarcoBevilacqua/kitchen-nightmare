<?php

namespace App\Actions\Catalog\Import;

use App\Enums\CatalogUnit;
use BcMath\Number;

/**
 * Splits `Banane (1000 Gr)` into the name and the unit the price refers to (spec 001 AC-11, AC-12, R4).
 * Only the last bracketed group at the end of the name counts; inner brackets stay in the name.
 */
class UnitSuffixParser
{
    private const PATTERN = '/^(?<name>.*?)\s*\(\s*(?:(?<amount>\d+(?:[.,]\d+)?)\s*)?(?<token>\p{L}+)\.?\s*\)\s*$/u';

    /**
     * Unit and factor (kg, l or pieces per printed unit) of each accepted token, lowercase.
     *
     * @var array<string, array{CatalogUnit, string}>
     */
    private const TOKENS = [
        'gr' => [CatalogUnit::Kg, '0.001'],
        'g' => [CatalogUnit::Kg, '0.001'],
        'hg' => [CatalogUnit::Kg, '0.1'],
        'kg' => [CatalogUnit::Kg, '1'],
        'ml' => [CatalogUnit::L, '0.001'],
        'cl' => [CatalogUnit::L, '0.01'],
        'lt' => [CatalogUnit::L, '1'],
        'l' => [CatalogUnit::L, '1'],
        'pz' => [CatalogUnit::Piece, '1'],
        'nr' => [CatalogUnit::Piece, '1'],
    ];

    public function parse(string $product): ?ParsedProductName
    {
        if (preg_match(self::PATTERN, trim($product), $matches) !== 1) {
            return null;
        }

        $token = self::TOKENS[mb_strtolower($matches['token'])] ?? null;

        if ($token === null) {
            return null;
        }

        /** @var numeric-string $amountText */
        $amountText = str_replace(',', '.', $matches['amount'] !== '' ? $matches['amount'] : '1');
        $amount = new Number($amountText);

        if ($amount->compare(0) <= 0) {
            return null;
        }

        return new ParsedProductName(
            name: $matches['name'],
            unit: $token[0],
            divisor: $amount * new Number($token[1]),
        );
    }
}
