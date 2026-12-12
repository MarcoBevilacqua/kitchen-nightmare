<?php

namespace Tests\Unit\Catalog;

use App\Models\CatalogProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Spec 001 R5 / AC-13: the one normalisation function behind product identity.
 * Squish, Unicode NFC (not NFKC), case folding, squish again; accents are kept.
 */
class NameKeyTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'composed lowercase' => ["caff\u{E8}", "caff\u{E8}"],
            'decomposed becomes composed' => ["caffe\u{300}", "caff\u{E8}"],
            'uppercase composed' => ["CAFF\u{C8}", "caff\u{E8}"],
            'uppercase decomposed' => ["CAFFE\u{300}", "caff\u{E8}"],
            'non-breaking space' => ["caff\u{E8}\u{A0}latte", "caff\u{E8} latte"],
            'tabs' => ["caff\u{E8}\tlatte\t", "caff\u{E8} latte"],
            'repeated spaces' => ['Pasta    di   semola', 'pasta di semola'],
            'surrounding spaces' => ['   Latte intero  ', 'latte intero'],
            'sharp s folds to ss' => ["Stra\u{DF}e", 'strasse'],
            'superscript two is not folded to 2 (NFC, not NFKC)' => ["M\u{B2}", "m\u{B2}"],
            'vulgar fraction is not folded (NFC, not NFKC)' => ["\u{BD} Pollo", "\u{BD} pollo"],
        ];
    }

    #[DataProvider('names')]
    public function test_ac13_name_key_normalises_case_space_and_encoding_but_keeps_accents(string $name, string $expected): void
    {
        $this->assertSame($expected, CatalogProduct::nameKey($name));
    }

    public function test_ac13_decomposed_and_composed_spellings_share_one_key(): void
    {
        $this->assertSame(
            CatalogProduct::nameKey("Caffe\u{300}  Espresso"),
            CatalogProduct::nameKey("caff\u{E8} espresso"),
        );
    }

    public function test_ac13_accents_are_kept_so_caffe_differs_from_caffe_grave(): void
    {
        $this->assertNotSame(CatalogProduct::nameKey('caffe'), CatalogProduct::nameKey("caff\u{E8}"));
    }

    public function test_ac13_name_key_is_idempotent(): void
    {
        $key = CatalogProduct::nameKey("  CAFFE\u{300}\u{A0}\tStra\u{DF}e ");

        $this->assertSame($key, CatalogProduct::nameKey($key));
    }
}
