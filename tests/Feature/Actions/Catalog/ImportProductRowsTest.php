<?php

namespace Tests\Feature\Actions\Catalog;

use App\Actions\Catalog\Import\ImportProductRows;
use App\Actions\Catalog\Import\ParsedRow;
use App\Enums\CatalogUnit;
use App\Models\CatalogProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec 001 AC-13 and plan 3b step 6: `ImportProductRows::__invoke(array $rows): int` takes the winning
 * `ParsedRow`s, inserts the missing catalog products with `insertOrIgnore` (rows built with
 * `CatalogProduct::nameKey($row->name)` and a new lowercase ULID `public_id`) in chunks of
 * `config('catalog.import_chunk_size')`, and returns the number of products created. Existing products
 * (same name key and unit) are never changed. The first row of a name key and unit gives name and category.
 */
class ImportProductRowsTest extends TestCase
{
    use RefreshDatabase;

    private function row(int $line, string $name, CatalogUnit $unit = CatalogUnit::Kg, ?string $category = 'orto'): ParsedRow
    {
        return new ParsedRow(
            line: $line,
            rawProduct: $name,
            name: $name,
            unit: $unit,
            category: $category,
            provinceId: 1,
            provinceCode: '072',
            year: 2026,
            month: 10,
            priceAvg: '2.0000',
            priceMin: null,
            priceMax: null,
        );
    }

    public function test_ac13_inserted_products_use_name_key(): void
    {
        $decomposed = "Cafe\u{0301} FORTE";

        $created = (new ImportProductRows)([
            $this->row(2, '  Caffè   Forte '),
            $this->row(3, 'ÉCLAIR Alla   Crema'),
            $this->row(4, $decomposed, CatalogUnit::L),
        ]);

        $this->assertSame(3, $created);
        $this->assertSame(3, CatalogProduct::query()->count());

        foreach (CatalogProduct::query()->get() as $product) {
            $this->assertSame(CatalogProduct::nameKey($product->name), $product->name_key);
            $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $product->public_id);
        }

        $this->assertDatabaseHas('catalog_products', ['name' => 'Caffè Forte', 'name_key' => CatalogProduct::nameKey('caffè forte'), 'unit' => 'kg', 'category' => 'orto']);
        $this->assertDatabaseHas('catalog_products', ['name' => 'ÉCLAIR Alla Crema', 'name_key' => CatalogProduct::nameKey('éclair alla crema')]);
        $this->assertDatabaseHas('catalog_products', ['name_key' => CatalogProduct::nameKey('café forte'), 'unit' => 'l']);
    }

    public function test_ac13_a_product_with_the_same_name_key_and_unit_is_not_inserted_twice(): void
    {
        $existing = CatalogProduct::factory()->kg()->category('altro')->create(['name' => 'Caffè Forte']);

        $created = (new ImportProductRows)([
            $this->row(2, "CAFFE\u{0300} forte"),
            $this->row(3, 'Caffe Forte'),
            $this->row(4, 'Caffè  Forte', CatalogUnit::L),
        ]);

        $this->assertSame(2, $created, '"Caffe" stays different from "Caffè" and the litre product is new');
        $this->assertSame(3, CatalogProduct::query()->count());
        $existing->refresh();
        $this->assertSame('Caffè Forte', $existing->name);
        $this->assertSame('altro', $existing->category);
    }

    public function test_ac13_the_first_row_of_a_product_gives_name_and_category_and_chunks_are_honoured(): void
    {
        config(['catalog.import_chunk_size' => 1]);

        $created = (new ImportProductRows)([
            $this->row(2, 'Banane Gialle', category: 'orto'),
            $this->row(3, 'BANANE gialle', category: 'frutta'),
            $this->row(4, 'Mele'),
        ]);

        $this->assertSame(2, $created);
        $this->assertDatabaseHas('catalog_products', ['name' => 'Banane Gialle', 'category' => 'orto']);
        $this->assertDatabaseMissing('catalog_products', ['name' => 'BANANE gialle']);
    }
}
