<?php

namespace Tests\Unit\Catalog;

use App\Actions\Catalog\Import\UnitSuffixParser;
use App\Enums\CatalogUnit;
use BcMath\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Spec 001 AC-11, AC-12, R4 and plan 3b: `UnitSuffixParser::parse(string): ?ParsedProductName`.
 *
 * `ParsedProductName` is a readonly value object with `string $name` (without the suffix),
 * `CatalogUnit $unit` and `BcMath\Number $divisor` (= amount x factor: the quantity in kg, l or pieces
 * that the printed price refers to). The per-unit price is price / divisor.
 */
class UnitSuffixParserTest extends TestCase
{
    /**
     * @return array<string, array{string, string, CatalogUnit, string}>
     */
    public static function acceptedSpellings(): array
    {
        return [
            'Gr' => ['Banane (1000 Gr)', 'Banane', CatalogUnit::Kg, '1'],
            'G' => ['Banane (500 G)', 'Banane', CatalogUnit::Kg, '0.5'],
            'Hg' => ['Prosciutto (2 Hg)', 'Prosciutto', CatalogUnit::Kg, '0.2'],
            'Kg' => ['Zucchero (1 Kg)', 'Zucchero', CatalogUnit::Kg, '1'],
            'Ml' => ['Acqua (750 Ml)', 'Acqua', CatalogUnit::L, '0.75'],
            'Cl' => ['Vino (75 Cl)', 'Vino', CatalogUnit::L, '0.75'],
            'Lt' => ['Latte (1 Lt)', 'Latte', CatalogUnit::L, '1'],
            'L' => ['Latte (2 L)', 'Latte', CatalogUnit::L, '2'],
            'Pz' => ['Uova (6 Pz)', 'Uova', CatalogUnit::Piece, '6'],
            'Nr' => ['Uova (12 Nr)', 'Uova', CatalogUnit::Piece, '12'],
            'upper case' => ['Banane (1000 GR)', 'Banane', CatalogUnit::Kg, '1'],
            'lower case' => ['Banane (1000 gr)', 'Banane', CatalogUnit::Kg, '1'],
            'mixed case Kg' => ['Zucchero (1 kG)', 'Zucchero', CatalogUnit::Kg, '1'],
            'decimal amount with comma' => ['Olio (0,5 Lt)', 'Olio', CatalogUnit::L, '0.5'],
            'decimal amount with dot' => ['Olio (1.5 Lt)', 'Olio', CatalogUnit::L, '1.5'],
            'no amount defaults to 1' => ['Banane (Kg)', 'Banane', CatalogUnit::Kg, '1'],
            'no space between amount and token' => ['Banane (1000Gr)', 'Banane', CatalogUnit::Kg, '1'],
            'trailing dot on token' => ['Banane (1000 Gr.)', 'Banane', CatalogUnit::Kg, '1'],
            'surrounding spaces' => ['  Banane   ( 1000 Gr )  ', 'Banane', CatalogUnit::Kg, '1'],
            'inner brackets stay in the name' => ['Cicoria Witlof (belga) (1000 Gr)', 'Cicoria Witlof (belga)', CatalogUnit::Kg, '1'],
            'inner brackets with comma' => ['Fagiolini Metis (filiformi, Cornetti) (1000 Gr)', 'Fagiolini Metis (filiformi, Cornetti)', CatalogUnit::Kg, '1'],
            'empty name before the suffix' => ['(1000 Gr)', '', CatalogUnit::Kg, '1'],
        ];
    }

    #[DataProvider('acceptedSpellings')]
    public function test_ac11_accepted_spellings_map_to_unit_and_factor(string $input, string $name, CatalogUnit $unit, string $divisor): void
    {
        $parsed = (new UnitSuffixParser)->parse($input);

        $this->assertNotNull($parsed);
        $this->assertSame($name, $parsed->name);
        $this->assertSame($unit, $parsed->unit);
        $this->assertSame(0, $parsed->divisor->compare(new Number($divisor)), "divisor was {$parsed->divisor}, expected {$divisor}");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unrecognised(): array
    {
        return [
            'no brackets' => ['Banane'],
            'empty' => [''],
            'unaccepted token Conf' => ['Pane (Conf)'],
            'unaccepted token at the end after inner bracket' => ['Cicoria (1000 Gr) (belga)'],
            'unaccepted token Oz' => ['Birra (12 Oz)'],
            'unaccepted token Mg' => ['Sale (500 Mg)'],
            'unaccepted token Gram' => ['Sale (500 Grammi)'],
            'zero amount' => ['Banane (0 Gr)'],
            'only an amount' => ['Banane (1000)'],
            'suffix not at the end' => ['Banane (1000 Gr) extra'],
            'unclosed bracket' => ['Banane (1000 Gr'],
        ];
    }

    #[DataProvider('unrecognised')]
    public function test_ac12_unaccepted_or_missing_suffix_is_not_recognised(string $input): void
    {
        $this->assertNull((new UnitSuffixParser)->parse($input));
    }
}
